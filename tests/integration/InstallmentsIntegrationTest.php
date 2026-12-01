<?php

use App\Models\InstallmentModel;
use App\Models\InvoiceAmountModel;
use App\Models\InvoiceModel;
use App\Models\SettingModel;
use App\Services\FatturaPaXmlService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Le rate attraverso il ricalcolo e il tracciato, su una fattura della copia.
 * Gira in una transazione chiusa con rollback.
 *
 * @internal
 */
final class InstallmentsIntegrationTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');

        // In ambiente di test ogni connessione senza gruppo esplicito usa il
        // gruppo 'tests' (lo impone Database\Config::connect()), quindi è quel
        // gruppo che va puntato alla copia. Le credenziali arrivano da
        // 'default', lette dall'ambiente: nel progetto entra solo il nome del
        // database.
        $this->originalTests = $config->tests;
        $config->tests = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile');
        }

        // Le impostazioni (denominazione emittente, valuta, numerazione) sono
        // in una cache statica condivisa nel processo: va svuotata, altrimenti
        // il test legge quelle lasciate da un test precedente.
        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        // I model del conto bancario filtrano per azienda attiva.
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

    public function testLeRateGuidanoScadenzaETracciato(): void
    {
        $row = $this->testDb->query(
            'SELECT i.invoice_id FROM ip_invoices i
             JOIN ip_invoice_amounts a ON a.invoice_id = i.invoice_id
             JOIN ip_invoice_items it ON it.invoice_id = i.invoice_id
             WHERE i.company_id = 1 AND a.invoice_paid = 0 AND a.invoice_balance > 10
                   AND i.payment_method > 0
             ORDER BY i.invoice_id DESC LIMIT 1'
        )->getRow();

        $this->assertNotNull($row, 'Serve una fattura aperta con metodo di pagamento nella copia');

        $id      = (int) $row->invoice_id;
        $model   = new InstallmentModel();
        // Importi volutamente sbagliati: il ricalcolo li deve riportare al dovuto.
        $model->savePlan($id, [
            ['date' => '2027-01-31', 'amount' => 1.0],
            ['date' => '2027-02-28', 'amount' => 1.0],
        ]);
        (new InvoiceAmountModel())->calculate($id);

        $invoice = (new InvoiceModel())->getByIdScoped($id);
        $rows    = $model->rows($id);

        $this->assertSame('2027-01-31', substr((string) $invoice['invoice_date_due'], 0, 10));
        $this->assertEqualsWithDelta((float) $invoice['invoice_balance'], array_sum(array_column($rows, 'amount')), 0.001);

        $xml = (new FatturaPaXmlService())->build($id)['xml'];
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml));

        if ($dom->getElementsByTagNameNS('*', 'DatiPagamento')->length === 0) {
            $this->markTestIncomplete('Il metodo di pagamento della fattura non ha un codice SdI');
        }

        $this->assertSame('TP01', $dom->getElementsByTagNameNS('*', 'CondizioniPagamento')->item(0)->textContent);
        $this->assertSame(2, $dom->getElementsByTagNameNS('*', 'DettaglioPagamento')->length);
    }

    /**
     * Svuota la cache statica delle connessioni: senza, quella già aperta
     * verrebbe riusata al posto della copia.
     */
    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Le connessioni si chiudono prima di dimenticarle: lasciate aperte
        // restano vive fino alla fine della suite, e su MariaDB, con un test
        // in piu', esauriscono max_connections e gli ultimi test si saltano.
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
