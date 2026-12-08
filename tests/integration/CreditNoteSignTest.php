<?php

use App\Models\InvoiceAmountModel;
use App\Models\InvoiceModel;
use App\Models\ItemAmountModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Una nota di credito arrivata da un import (TD04 con fattura d'origine, ma
 * senza passare da «Crea nota di credito») deve avere segno -1 dopo il
 * ricalcolo, e in elenco non risultare mai scaduta: non è un credito da
 * incassare. Dati fittizi, in una transazione chiusa con rollback.
 *
 * @internal
 */
final class CreditNoteSignTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $cliente = 0;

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
            $this->testDb->query('SELECT invoice_doc_type FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non aggiornata: ' . $config->tests['database']);
        }

        $_SESSION['active_company_id'] = 1;
        helper(['ip_helpers', 'setting']);

        $this->testDb->transBegin();

        $this->testDb->table('ip_clients')->insert([
            'client_name' => 'Cliente Nota Esempio', 'client_active' => 1, 'company_id' => 1,
        ]);
        $this->cliente = (int) $this->testDb->insertID();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testLaNotaImportataHaSegnoNegativoENonScade(): void
    {
        $fattura = $this->documento('NC-TEST/900', 100.0, null, 'TD01');
        $nota    = $this->documento('NC-TEST/1', -100.0, $fattura, 'TD04');

        $segni = array_column($this->testDb->table('ip_invoice_amounts')
            ->select('invoice_id, invoice_sign')
            ->whereIn('invoice_id', [$fattura, $nota])
            ->get()->getResultArray(), 'invoice_sign', 'invoice_id');

        $this->assertSame('-1', (string) $segni[$nota]);
        $this->assertSame('1', (string) $segni[$fattura]);

        $model = new InvoiceModel();
        $this->assertSame(1, (int) $model->getById($fattura)['is_overdue'], 'La fattura con scadenza passata resta scaduta');
        $this->assertSame(0, (int) $model->getById($nota)['is_overdue'], 'La nota di credito non è mai scaduta');
    }

    private function documento(string $numero, float $importo, ?int $padre, string $tipo): int
    {
        $this->testDb->table('ip_invoices')->insert([
            'user_id'                 => 1,
            'client_id'               => $this->cliente,
            'invoice_group_id'        => 1,
            'invoice_status_id'       => 2,
            'invoice_date_created'    => '2026-03-01',
            'invoice_date_due'        => '2026-03-31',
            'invoice_number'          => $numero,
            'invoice_url_key'         => md5($numero . microtime()),
            'invoice_doc_type'        => $tipo,
            'creditinvoice_parent_id' => $padre,
            'company_id'              => 1,
        ]);
        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_items')->insert([
            'invoice_id' => $id, 'item_name' => 'Servizio di prova', 'item_quantity' => $importo < 0 ? -1 : 1,
            'item_price' => abs($importo), 'item_order' => 1,
        ]);

        (new ItemAmountModel())->calculate((int) $this->testDb->insertID());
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
