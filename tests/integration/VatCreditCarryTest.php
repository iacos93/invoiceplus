<?php

use App\Libraries\VatReport;
use App\Models\F24LineModel;
use App\Models\InvoiceAmountModel;
use App\Models\InvoiceModel;
use App\Models\ItemAmountModel;
use App\Models\ItemModel;
use App\Models\SettingModel;
use App\Services\VatService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il credito IVA dall'anno prima, se per l'anno non è stato scritto, è quello
 * con cui l'app chiude l'anno precedente, e la catena risale anno per anno.
 * Una cifra scritta, zero compreso, vince sempre; un campo salvato vuoto torna
 * al riporto automatico.
 *
 * Gli anni sono lontani (2039-2042) per non incontrare documenti veri della
 * copia; il 2039 ha un credito scritto a zero, così la catena si ferma lì.
 * Ogni prova gira in una transazione chiusa con rollback.
 *
 * @internal
 */
final class VatCreditCarryTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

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
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $this->resetSettingsCache();

        $_SESSION['active_company_id'] = 1;

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        if ($this->testDb !== null) {
            $this->testDb->close();
            $this->testDb = null;
        }

        $this->restoreConnections();
        $this->resetSettingsCache();

        parent::tearDown();
    }

    public function testIlCreditoDiFineAnnoPassaDaSoloAllAnnoDopo(): void
    {
        $this->impostazioni(['vat_credit_2040_c1' => '1500']);
        $this->fatturaDicembre(2041);

        $report = new VatReport();

        // Il 2040 non ha documenti: chiude con i 1.500 € scritti.
        $this->assertSame(1500.0, $report->carriedCredit(2040));

        $s2041 = $report->yearSettings(2041);
        $this->assertTrue($s2041['opening_auto']);
        $this->assertSame(1500.0, $s2041['opening']);

        // Dicembre 2041: 220 € di IVA a debito scalano il credito a 1.280 €,
        // che a sua volta passa da solo al 2042.
        $this->assertSame(1280.0, $report->carriedCredit(2041));
        $this->assertSame(1280.0, $report->yearSettings(2042)['opening']);
    }

    public function testUnaCifraScrittaVinceSulRiporto(): void
    {
        // Zero scritto: il credito del 2040 è stato rimborsato.
        $this->impostazioni(['vat_credit_2040_c1' => '1500', 'vat_credit_2041_c1' => '0']);

        $s2041 = (new VatReport())->yearSettings(2041);

        $this->assertFalse($s2041['opening_auto']);
        $this->assertSame(0.0, $s2041['opening']);
    }

    public function testUnCampoSalvatoVuotoTornaAlRiporto(): void
    {
        $this->impostazioni(['vat_credit_2040_c1' => '1500', 'vat_credit_2041_c1' => '']);

        $s2041 = (new VatReport())->yearSettings(2041);

        $this->assertTrue($s2041['opening_auto']);
        $this->assertSame(1500.0, $s2041['opening']);
    }

    public function testIlCreditoUsatoFuoriDallaLiquidazioneSiTogliDalRiporto(): void
    {
        // 400 € del credito 2040 compensati in F24 nel 2041.
        $this->impostazioni(['vat_credit_2040_c1' => '1500', 'vat_credit_used_2041_c1' => '400']);

        $s2041 = (new VatReport())->yearSettings(2041);

        $this->assertTrue($s2041['opening_auto']);
        $this->assertSame(1500.0, $s2041['carried']);
        $this->assertSame(400.0, $s2041['credit_used']);
        $this->assertSame(1100.0, $s2041['opening']);
    }

    public function testIlCreditoUsatoNonScendeSottoZeroENonToccaUnaCifraScritta(): void
    {
        $this->impostazioni(['vat_credit_2040_c1' => '1500', 'vat_credit_used_2041_c1' => '2000']);
        $this->assertSame(0.0, (new VatReport())->yearSettings(2041)['opening']);

        // Con una cifra scritta a mano il conto l'ha già fatto chi la scrive.
        $this->impostazioni(['vat_credit_2041_c1' => '900', 'vat_credit_used_2041_c1' => '400']);
        $this->assertSame(900.0, (new VatReport())->yearSettings(2041)['opening']);
    }

    public function testIlCreditoCompensatoNelleRigheF24SiTogliDaSolo(): void
    {
        $this->impostazioni(['vat_credit_2040_c1' => '1500', 'vat_credit_used_2041_c1' => '100']);

        // Delega del 2041 con 300 € di credito 2040 compensati (6099) contro
        // ritenute; un'altra azienda e un altro anno di credito non contano.
        $lines = new F24LineModel();
        $this->assertTrue($lines->replaceFor($this->delega(1, '2041-06-16'), [
            ['f24_line_code' => '1040', 'f24_line_year' => 2041, 'f24_line_debit' => 500, 'f24_line_credit' => 0, 'f24_line_order' => 1],
            ['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_debit' => 0, 'f24_line_credit' => 300, 'f24_line_order' => 2],
        ]));
        $lines->replaceFor($this->delega(2, '2041-06-16'), [
            ['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_debit' => 0, 'f24_line_credit' => 999, 'f24_line_order' => 1],
        ]);
        $lines->replaceFor($this->delega(1, '2042-03-16'), [
            ['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_debit' => 0, 'f24_line_credit' => 50, 'f24_line_order' => 1],
        ]);

        $s2041 = (new VatReport())->yearSettings(2041);

        $this->assertSame(300.0, $s2041['credit_used_f24']);
        $this->assertSame(100.0, $s2041['credit_used']);
        $this->assertSame(1100.0, $s2041['opening']);
    }

    public function testEliminareLaDelegaTogliLeRighe(): void
    {
        $id    = $this->delega(1, '2041-06-16');
        $lines = new F24LineModel();
        $lines->replaceFor($id, [['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_debit' => 0, 'f24_line_credit' => 10, 'f24_line_order' => 1]]);

        $this->assertCount(1, $lines->forF24($id));
        $this->assertTrue($lines->deleteFor($id));
        $this->assertSame([], $lines->forF24($id));
    }

    private function delega(int $azienda, string $scadenza): int
    {
        $this->testDb->table('ip_f24')->insert([
            'company_id' => $azienda, 'f24_due_date' => $scadenza, 'f24_amount' => 0, 'f24_period' => 'Prova righe',
        ]);

        return (int) $this->testDb->insertID();
    }

    /** @param array<string, string> $extra */
    private function impostazioni(array $extra): void
    {
        (new SettingModel())->setSettings($extra + [
            'vat_periodicity_c1' => VatService::MONTHLY,
            'vat_cash_c1'        => '0',
            'vat_credit_2039_c1' => '0',
        ]);
        $this->resetSettingsCache();
    }

    /** Fattura di 1.000 € al 22% emessa a dicembre dell'anno indicato. */
    private function fatturaDicembre(int $anno): void
    {
        $this->testDb->table('ip_clients')->insert([
            'client_name'          => 'Cliente riporto S.r.l.',
            'client_type'          => 'company',
            'client_country'       => 'IT',
            'client_date_created'  => date('Y-m-d H:i:s'),
            'client_date_modified' => date('Y-m-d H:i:s'),
            'company_id'           => 1,
        ]);
        $cliente = (int) $this->testDb->insertID();

        $gruppo   = (int) $this->testDb->query('SELECT MIN(invoice_group_id) AS id FROM ip_invoice_groups')->getRow()->id;
        $aliquota = (int) $this->testDb->query('SELECT tax_rate_id AS id FROM ip_tax_rates WHERE tax_rate_percent = 22 ORDER BY tax_rate_id LIMIT 1')->getRow()->id;

        $id = (int) (new InvoiceModel())->create([
            'company_id'           => 1,
            'client_id'            => $cliente,
            'invoice_group_id'     => $gruppo,
            'invoice_number'       => 'RIP-1',
            'invoice_date_created' => $anno . '-12-15',
            'invoice_date_due'     => ($anno + 1) . '-01-15',
            'invoice_status_id'    => 2,
        ], false);

        $riga = (int) (new ItemModel())->insert([
            'invoice_id'       => $id,
            'item_name'        => 'Consulenza dicembre',
            'item_quantity'    => 1,
            'item_price'       => 1000,
            'item_tax_rate_id' => $aliquota,
            'item_order'       => 1,
        ], true);

        (new ItemAmountModel())->calculate($riga);
        (new InvoiceAmountModel())->calculate($id);
    }

    private function resetSettingsCache(): void
    {
        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);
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
