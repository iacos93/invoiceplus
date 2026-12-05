<?php

use App\Models\ClientModel;
use App\Models\CompanyPrevidenzaModel;
use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il versato a previdenza complementare vale per l'anno, non per l'azienda.
 *
 * Era un campo solo sulla scheda: chi versava 1.000 € nel 2026 se li vedeva
 * dedurre anche dal prospetto del 2027, che quindi mostrava un'IRPEF più bassa
 * del vero. Qui si fissa il comportamento atteso — il versato di un anno non
 * tocca gli altri — e il fatto che togliendolo la stima torni quella di prima,
 * così una cache stantia non può far sembrare applicata una deduzione che non
 * c'è più.
 *
 * Il reddito dei due anni lo crea il test (una fattura per anno, stessa
 * cifra), perché la copia del database non basta a garantire che entrambi gli
 * anni abbiano qualcosa da tassare. Tutto gira in una transazione chiusa con
 * rollback.
 *
 * @internal
 */
final class PrevidenzaPerAnnoTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');

        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_company_previdenza LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile (manca ip_company_previdenza): ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testIlVersatoDiUnAnnoNonVieneDedottoLAnnoDopo(): void
    {
        $anno = (int) date('Y');
        $dopo = $anno + 1;

        // L'azienda che il test usa deve essere in regime ordinario: nel
        // forfettario la deduzione non si applica e il confronto non
        // dimostrerebbe niente.
        $this->testDb->table('ip_companies')->where('company_id', 1)->update([
            'company_form' => 'semplificato',
        ]);

        $cliente = $this->cliente('Previdenza Anni');
        $this->fattura($cliente, $anno, 'PVA-' . $anno);
        $this->fattura($cliente, $dopo, 'PVA-' . $dopo);

        $model = new CompanyPrevidenzaModel();

        $this->testDb->table('ip_company_previdenza')->where('company_id', 1)->delete();

        $irpefSenzaAnno    = $this->irpef($anno);
        $irpefSenzaLAltro  = $this->irpef($dopo);

        $this->assertGreaterThan(0.0, $irpefSenzaAnno, 'Il reddito dell\'anno deve produrre IRPEF');
        $this->assertGreaterThan(0.0, $irpefSenzaLAltro, 'Il reddito dell\'anno dopo deve produrre IRPEF');

        $this->assertTrue($model->saveAmount(1, $anno, 1000.0), 'Il versato dell\'anno non è stato salvato');

        $this->assertNull($model->amountFor($dopo, 1), 'Il versato del ' . $anno . ' non deve esistere anche nel ' . $dopo);

        $conVersato = $this->irpef($anno);
        $annoDopo   = $this->irpef($dopo);

        $this->assertLessThan($irpefSenzaAnno, $conVersato, 'Il versato dell\'anno non riduce l\'IRPEF dell\'anno');
        $this->assertEqualsWithDelta(
            $irpefSenzaLAltro,
            $annoDopo,
            0.01,
            'L\'IRPEF dell\'anno dopo non deve cambiare per un versato di un altro anno'
        );

        // Togliere il versato riporta la stima dell'anno a quella di prima:
        // se la cache non venisse buttata, il numero resterebbe dedotto.
        $this->assertTrue($model->saveAmount(1, $anno, null));

        $this->assertEqualsWithDelta(
            $irpefSenzaAnno,
            $this->irpef($anno),
            0.01,
            'Senza versato la stima dell\'anno deve tornare quella iniziale'
        );
    }

    public function testUnSoloVersatoAllaVoltaPerAnno(): void
    {
        $anno  = (int) date('Y');
        $model = new CompanyPrevidenzaModel();

        $this->assertTrue($model->saveAmount(1, $anno, 500.0));
        $this->assertTrue($model->saveAmount(1, $anno, 800.0), 'Il secondo salvataggio deve aggiornare, non fallire');

        $this->assertSame(1, $this->testDb->table('ip_company_previdenza')
            ->where('company_id', 1)->where('previdenza_year', $anno)->countAllResults());

        $this->assertEqualsWithDelta(800.0, (float) $model->amountFor($anno, 1), 0.01);
    }

    public function testUnVersatoNegativoNonSiSalva(): void
    {
        $model = new CompanyPrevidenzaModel();

        $this->assertFalse($model->saveAmount(1, (int) date('Y'), -100.0));
        $this->assertNull($model->amountFor((int) date('Y'), 1));
    }

    private function irpef(int $anno): float
    {
        cache()->delete("finance_1_{$anno}");

        $report = (new App\Services\FinanceReport())->forYear($anno);

        foreach ($report['taxes']['lines'] as $line) {
            if ($line['label'] === 'IRPEF (scaglioni)') {
                return (float) $line['amount'];
            }
        }

        $this->fail('Il prospetto del ' . $anno . ' non ha la riga IRPEF');
    }

    private function cliente(string $nome): int
    {
        $id = (int) (new ClientModel())->saveRecord(null, [
            'client_name'    => $nome,
            'client_country' => 'IT',
            'company_id'     => 1,
        ]);

        $this->assertGreaterThan(0, $id, 'Cliente non creato: ' . (new ClientModel())->saveErrorSummary());

        return $id;
    }

    private function fattura(int $cliente, int $anno, string $numero): void
    {
        $this->testDb->table('ip_invoices')->insert([
            'user_id'              => 1,
            'client_id'            => $cliente,
            'invoice_group_id'     => 1,
            'invoice_status_id'    => 2,
            'invoice_date_created' => $anno . '-06-15',
            'invoice_date_due'     => $anno . '-07-15',
            'invoice_number'       => $numero,
            'invoice_url_key'      => md5($numero . $cliente),
            'company_id'           => 1,
        ]);

        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_amounts')->insert([
            'invoice_id'             => $id,
            'invoice_item_subtotal'  => 30000,
            'invoice_item_tax_total' => 0,
            'invoice_tax_total'      => 0,
            'invoice_total'          => 30000,
            'invoice_paid'           => 0,
            'invoice_balance'        => 30000,
        ]);
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }

    private function restoreConnections(): void
    {
        config('Database')->tests = $this->originalTests;

        $this->resetConnections();
    }
}
