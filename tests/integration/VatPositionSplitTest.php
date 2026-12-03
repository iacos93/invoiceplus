<?php

use App\Libraries\VatReport;
use App\Models\InvoiceAmountModel;
use App\Models\InvoiceModel;
use App\Models\ItemAmountModel;
use App\Models\ItemModel;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La riga «versata da enti» della card IVA con l'esigibilità «S».
 *
 * Prima si contava con una query che guardava solo il cliente: un'IVA in split
 * scelta in fattura restava fuori dal conteggio pur essendo esclusa dal debito
 * della liquidazione. Il caso vero è la stessa fattura letta due volte, con e
 * senza l'esigibilità «S»: l'IVA deve passare da una parte all'altra, senza
 * perdersi né contarsi due volte.
 *
 * Ogni prova gira in una transazione chiusa con rollback.
 *
 * @internal
 */
final class VatPositionSplitTest extends CIUnitTestCase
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

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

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

        parent::tearDown();
    }

    public function testUnaFatturaConEsigibilitaSUscaDalDebitoEEntraNelloSplit(): void
    {
        $fattura = $this->fattura('S');

        $prima = (new VatReport())->position(2037);

        // Esigibilità ordinaria: cambia solo la classificazione, l'importo è
        // lo stesso (100 € al 22%).
        $this->testDb->table('ip_invoices')->where('invoice_id', $fattura)->update(['invoice_vat_exigibility' => '']);
        $dopo = (new VatReport())->position(2037);

        $this->assertSame(22.0, round($prima['split'] - $dopo['split'], 2), 'L\'IVA in split deve stare nel conteggio «versata da enti»');
        $this->assertSame(22.0, round($dopo['debit'] - $prima['debit'], 2), 'La stessa IVA, da ordinaria, deve entrare nel debito');
    }

    private function fattura(string $esigibilita): int
    {
        $this->testDb->table('ip_clients')->insert([
            'client_name'          => 'Cliente split S.r.l.',
            'client_type'          => 'company',
            'client_split_payment' => 'no',
            'client_country'       => 'IT',
            'client_date_created'  => date('Y-m-d H:i:s'),
            'client_date_modified' => date('Y-m-d H:i:s'),
            'company_id'           => 1,
        ]);
        $cliente = (int) $this->testDb->insertID();

        $gruppo   = (int) $this->testDb->query('SELECT MIN(invoice_group_id) AS id FROM ip_invoice_groups')->getRow()->id;
        $aliquota = (int) $this->testDb->query('SELECT tax_rate_id AS id FROM ip_tax_rates WHERE tax_rate_percent = 22 ORDER BY tax_rate_id LIMIT 1')->getRow()->id;

        $id = (int) (new InvoiceModel())->create([
            'company_id'              => 1,
            'client_id'               => $cliente,
            'invoice_group_id'        => $gruppo,
            'invoice_number'          => 'SPLIT-1',
            'invoice_date_created'    => '2037-03-10',
            'invoice_date_due'        => '2037-04-10',
            'invoice_status_id'       => 2,
            'invoice_vat_exigibility' => $esigibilita,
        ], false);

        $riga = (int) (new ItemModel())->insert([
            'invoice_id'       => $id,
            'item_name'        => 'Consulenza split',
            'item_quantity'    => 1,
            'item_price'       => 100,
            'item_tax_rate_id' => $aliquota,
            'item_order'       => 1,
        ], true);

        (new ItemAmountModel())->calculate($riga);
        (new InvoiceAmountModel())->calculate($id);

        return $id;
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
