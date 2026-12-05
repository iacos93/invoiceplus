<?php

use App\Libraries\Mcp\McpTools;
use App\Models\InvoiceAmountModel;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * create_payment del server MCP: l'importo salvato deve essere quello
 * passato, non superare il saldo e avere il segno del documento.
 *
 * Ogni test gira in una transazione chiusa con rollback.
 *
 * @internal
 */
final class McpPagamentiTest extends CIUnitTestCase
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
            $this->testDb->query('SELECT 1 FROM ip_payments LIMIT 1');
        } catch (\Throwable $e) {
            $this->testDb = null;
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        SettingModel::resetCache();
        $_SESSION = ['active_company_id' => 1];

        $this->testDb->transBegin();

        // I separatori italiani sono il caso che conta: con il punto per le
        // migliaia un importo letto come testo perde la virgola decimale.
        $this->separatori(',', '.');
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            while ($this->testDb->transDepth > 0) {
                $this->testDb->transRollback();
            }

            // Il rollback riporta le righe, non le copie in cache.
            SettingModel::resetCache();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    /** @return array<string, array{string, string, int|float|string, float}> */
    public static function importi(): array
    {
        return [
            'numero con decimali'      => [',', '.', 100.5, 100.5],
            'due decimali'             => [',', '.', 1234.56, 1234.56],
            'intero'                   => [',', '.', 100, 100.0],
            'testo con il punto'       => [',', '.', '100.50', 100.5],
            'testo in formato locale'  => [',', '.', '1.234,50', 1234.5],
            'separatori anglosassoni'  => ['.', ',', 100.5, 100.5],
        ];
    }

    #[DataProvider('importi')]
    public function testLImportoSalvatoEQuelloPassato(string $decimale, string $migliaia, int|float|string $importo, float $atteso): void
    {
        $this->separatori($decimale, $migliaia);

        // Saldo capiente: è qui che l'importo moltiplicato passava il controllo.
        $fattura = $this->fattura(200000.0);

        $this->registra($fattura, $importo);

        $this->assertEqualsWithDelta($atteso, $this->incassato($fattura), 0.001);
        $this->assertEqualsWithDelta(200000.0 - $atteso, $this->saldo($fattura), 0.001);
    }

    public function testLImportoEntroIlSaldoNonVieneRifiutato(): void
    {
        $fattura = $this->fattura(200.0);

        $this->registra($fattura, 100.5);

        $this->assertEqualsWithDelta(99.5, $this->saldo($fattura), 0.001);
    }

    public function testLImportoOltreIlSaldoVieneRifiutato(): void
    {
        $fattura = $this->fattura(200.0);

        $esito = $this->chiama($fattura, 200.01);

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('non può superare il saldo', $esito['content'][0]['text']);
        $this->assertSame(0, $this->pagamenti($fattura));
    }

    /** Chi lo scrive in positivo, come sull'estratto conto, registra un rimborso. */
    #[DataProvider('versi')]
    public function testSullaNotaDiCreditoIlRimborsoPrendeIlSegnoDelDocumento(float $importo): void
    {
        $nota = $this->fattura(-200.0);

        $this->registra($nota, $importo);

        $this->assertEqualsWithDelta(-50.5, $this->incassato($nota), 0.001);
        $this->assertEqualsWithDelta(-149.5, $this->saldo($nota), 0.001);
    }

    /** @return array<string, array{float}> */
    public static function versi(): array
    {
        return ['positivo' => [50.5], 'negativo' => [-50.5]];
    }

    public function testSullaNotaDiCreditoIlRimborsoNonSuperaIlResiduo(): void
    {
        $nota = $this->fattura(-200.0);

        $esito = $this->chiama($nota, 200.01);

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('residuo della nota di credito', $esito['content'][0]['text']);
        $this->assertSame(0, $this->pagamenti($nota));
    }

    public function testUnImportoNonNumericoVieneRifiutato(): void
    {
        $fattura = $this->fattura(200.0);

        $this->assertTrue($this->chiama($fattura, 'cento')['isError']);
        $this->assertSame(0, $this->pagamenti($fattura));
    }

    /**
     * Fattura dell'azienda 1 con una riga senza aliquota, di segno a scelta.
     */
    private function fattura(float $totale): int
    {
        $this->testDb->table('ip_clients')->insert([
            'company_id' => 1, 'client_name' => 'Cliente di prova pagamenti', 'client_active' => 1,
            'client_date_created' => date('Y-m-d H:i:s'), 'client_date_modified' => date('Y-m-d H:i:s'),
        ]);

        $esito = McpTools::call('create_invoice', [
            'client_id'         => (int) $this->testDb->insertID(),
            'invoice_group_id'  => $this->numero('SELECT MIN(invoice_group_id) FROM ip_invoice_groups WHERE company_id = 1'),
            'invoice_status_id' => 2,
            // La nota di credito ha le quantità negative.
            'items'             => [['item_name' => 'Voce', 'item_quantity' => $totale < 0 ? -1 : 1, 'item_price' => abs($totale)]],
        ]);

        $this->assertFalse($esito['isError'], $esito['content'][0]['text']);
        $id = (int) json_decode($esito['content'][0]['text'], true)['invoice_id'];

        // Le imposte predefinite dell'azienda dipendono dalla copia: qui conta
        // solo il totale.
        $this->testDb->table('ip_invoice_tax_rates')->where('invoice_id', $id)->delete();

        (new InvoiceAmountModel())->calculate($id);
        $this->assertEqualsWithDelta($totale, $this->saldo($id), 0.001, 'Preparazione: totale inatteso');

        return $id;
    }

    /** @return array<string, mixed> */
    private function chiama(int $fattura, int|float|string $importo): array
    {
        return McpTools::call('create_payment', ['invoice_id' => $fattura, 'payment_amount' => $importo]);
    }

    private function registra(int $fattura, int|float|string $importo): void
    {
        $esito = $this->chiama($fattura, $importo);

        $this->assertFalse($esito['isError'], $esito['content'][0]['text']);
    }

    private function incassato(int $fattura): float
    {
        return (float) $this->valore("SELECT SUM(payment_amount) FROM ip_payments WHERE invoice_id = {$fattura}");
    }

    private function saldo(int $fattura): float
    {
        return (float) $this->valore("SELECT invoice_balance FROM ip_invoice_amounts WHERE invoice_id = {$fattura}");
    }

    private function pagamenti(int $fattura): int
    {
        return $this->numero("SELECT COUNT(*) FROM ip_payments WHERE invoice_id = {$fattura}");
    }

    private function numero(string $sql): int
    {
        return (int) $this->valore($sql);
    }

    private function valore(string $sql): mixed
    {
        $row = (array) $this->testDb->query($sql)->getRow();

        return array_values($row)[0];
    }

    private function separatori(string $decimale, string $migliaia): void
    {
        (new SettingModel())->setSettings(['decimal_point' => $decimale, 'thousands_separator' => $migliaia]);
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
