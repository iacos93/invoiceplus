<?php

use App\Libraries\VatReport;
use App\Models\InvoiceAmountModel;
use App\Models\InvoiceModel;
use App\Models\ItemAmountModel;
use App\Models\ItemModel;
use App\Models\SettingModel;
use App\Services\VatService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * L'acconto di dicembre suggerito per un anno è l'88% del saldo di dicembre
 * dell'anno prima, calcolato con le impostazioni di quell'anno: credito
 * portato, acconto già versato, pro rata, periodicità e IVA per cassa.
 *
 * Qui l'anno in corso ha un credito d'apertura enorme e un acconto già
 * versato: riusarli per l'anno prima azzererebbe il suggerimento, quindi il
 * test si accorge se la liquidazione di dicembre viene calcolata con i
 * parametri sbagliati.
 *
 * Ogni prova gira in una transazione chiusa con rollback.
 *
 * @internal
 */
final class VatSuggestedAdvanceTest extends CIUnitTestCase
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

    public function testLAccontoSuggeritoUsaLeImpostazioniDellAnnoPrima(): void
    {
        (new SettingModel())->setSettings([
            'vat_periodicity_c1'  => VatService::MONTHLY,
            'vat_cash_c1'         => '0',
            // Anno in corso: valori che usati per sbaglio azzererebbero l'acconto.
            'vat_credit_2042_c1'  => '9999',
            'vat_advance_2042_c1' => '500',
            'vat_prorata_2042_c1' => '50',
            // Anno prima: i valori che valgono per l'acconto.
            'vat_credit_2041_c1'  => '0',
            'vat_advance_2041_c1' => '0',
            'vat_prorata_2041_c1' => '100',
        ]);

        $this->fatturaDicembre(2041);

        $report = new VatReport();

        // 220 € di IVA a dicembre: 88% = 193,60.
        $this->assertSame(193.6, $report->suggestedAdvance(2042));

        // Con i parametri dell'anno in corso il saldo di dicembre sarebbe a
        // credito e la suggerimento sparirebbe: è il caso che il test esclude.
        $sbagliato = $report->settlement(2041, VatService::MONTHLY, 9999.0, 500.0, 50.0, false);

        $this->assertSame(0.0, VatService::suggestedAdvance($sbagliato[array_key_last($sbagliato)]));
    }

    /** Fattura di 1.000 € al 22% emessa a dicembre dell'anno indicato. */
    private function fatturaDicembre(int $anno): void
    {
        $this->testDb->table('ip_clients')->insert([
            'client_name'          => 'Cliente acconto S.r.l.',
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
            'invoice_number'       => 'ACC-1',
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
