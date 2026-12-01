<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * Magazzino, bonifici, autofatture, proforma e IVA: dal POST alla riga e di
 * nuovo alla pagina, passando dai filtri veri. Ogni prova gira in una
 * transazione chiusa con rollback.
 *
 * @internal
 */
final class FiscalAndStockPagesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $utente = 1;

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
            $this->testDb->query('SELECT 1 FROM ip_units LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $row          = $this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow();
        $this->utente = (int) ($row->user_id ?? 1);

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        // La connessione si chiude qui e non si lascia al garbage collector:
        // ogni prova ne apre una nuova, e su MariaDB il contatore delle
        // connessioni aperte resta alto finché gli oggetti non vengono
        // liberati. Con le altre prove del file la suite intera arrivava a
        // «Too many connections», e i test che venivano dopo — fornitori,
        // stato del sistema, anno — si saltavano da soli: in CI un salto vale
        // come un guasto, quindi il rosso finiva su prove che non c'entravano.
        if ($this->testDb !== null) {
            $this->testDb->close();
            $this->testDb = null;
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testIlMagazzinoRegistraUnInventario(): void
    {
        $this->testDb->table('ip_products')->insert([
            'company_id' => 1, 'product_name' => 'Collaudo Merce', 'product_price' => 10, 'purchase_price' => 4,
        ]);
        $id = (int) $this->testDb->insertID();

        $response = $this->inviaConToken('/stock/save', [
            'product_id' => $id, 'movement_type' => 'inventario', 'movement_date' => date_from_mysql(date('Y-m-d')),
            'quantity' => '7', 'movement_note' => '',
        ], '/stock');

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertStringContainsString('Collaudo Merce', $this->pagina('/stock'));
        $this->assertStringContainsString('Collaudo Merce', $this->pagina('/stock/view/' . $id));
    }

    public function testUnaSpesaFinisceInDistintaEInAutofattura(): void
    {
        $this->testDb->table('ip_suppliers')->insert([
            'company_id' => 1, 'supplier_name' => 'Collaudo Vendor', 'supplier_country' => 'IE',
            'supplier_iban' => 'IT60X0542811101000000123456', 'supplier_vat_id' => 'IE1234567AB',
            'supplier_address_1' => '1 Main Street', 'supplier_city' => 'Dublin',
        ]);
        $supplier = (int) $this->testDb->insertID();
        $this->testDb->table('ip_expenses')->insert([
            'company_id' => 1, 'supplier_id' => $supplier, 'supplier_name' => 'Collaudo Vendor',
            'expense_date' => '2031-03-05', 'expense_number' => 'COLL-1', 'expense_amount' => 100,
            'expense_tax' => 0, 'expense_total' => 100, 'expense_paid' => 0, 'expense_note' => 'Servizi',
        ]);
        $expense = (int) $this->testDb->insertID();

        $this->assertStringContainsString('IT60X0542811101000000123456', $this->pagina('/sepa'));

        $url      = '/self_invoices/form/' . $expense;
        $response = $this->inviaConToken($url, [
            'doc_type' => 'TD17', 'doc_date' => date_from_mysql('2031-03-31'), 'original_number' => 'COLL-1',
            'original_date' => date_from_mysql('2031-03-05'), 'supplier_name' => 'Collaudo Vendor',
            'supplier_vat' => 'IE1234567AB', 'supplier_country' => 'IE', 'supplier_address' => '1 Main Street',
            'supplier_zip' => '', 'supplier_city' => 'Dublin', 'supplier_state' => '',
            'description' => 'Servizi', 'taxable' => '100', 'tax_rate' => '22', 'natura' => '',
        ], $url);

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertStringContainsString('AF-1/2031', $this->pagina($url));
        $this->assertStringContainsString('AF-1/2031', $this->pagina('/vat/register/sales?year=2031'));
        $this->assertStringContainsString('AF-1/2031', $this->pagina('/vat/register/purchases?year=2031'));

        // Debito e credito si compensano: nel periodo non resta nulla da versare.
        $_SESSION['active_company_id'] = 1;
        $march = (new \App\Libraries\VatReport())->settlement(2031, 'mensile', 0)[2];
        $this->assertEqualsWithDelta(22.0, $march['debit'], 0.001);
        $this->assertEqualsWithDelta(22.0, $march['credit'], 0.001);
    }

    public function testLaProformaHaUnNumeroStabile(): void
    {
        $model = new \App\Models\QuoteModel();
        $row   = $this->testDb->query('SELECT quote_id FROM ip_quotes WHERE company_id = 1 ORDER BY quote_id DESC LIMIT 1')->getRow();
        $this->assertNotNull($row, 'Serve un preventivo nella copia');

        $quote = $model->getByIdScoped((int) $row->quote_id);
        $first = $model->assignProforma($quote);
        $again = $model->assignProforma($model->getByIdScoped((int) $row->quote_id));

        $this->assertMatchesRegularExpression('#^PF-\d+/\d{4}$#', $first['number']);
        $this->assertSame($first['number'], $again['number']);
    }

    public function testLePagineDeiRiepiloghiSiAprono(): void
    {
        foreach (['/stamp_duty', '/vat', '/vat/register/sales', '/calendar'] as $url) {
            $response = $this->withSession($this->sessione())->get($url);

            $this->assertSame(200, $response->response()->getStatusCode(), $url);
        }
    }

    private function pagina(string $url): string
    {
        return (string) $this->withSession($this->sessione())->get($url)->response()->getBody();
    }

    private function inviaConToken(string $url, array $dati, string $paginaModulo): TestResponse
    {
        $pagina = $this->withSession($this->sessione())->get($paginaModulo);
        $html   = (string) $pagina->response()->getBody();

        $token = null;

        foreach ([
            '/name="csrf_test_name"[^>]*value="([^"]+)"/',
            '/value="([^"]+)"[^>]*name="csrf_test_name"/',
        ] as $schema) {
            if (preg_match($schema, $html, $trovato)) {
                $token = $trovato[1];
                break;
            }
        }

        $this->assertNotNull($token, "Nessun token CSRF nella pagina {$paginaModulo}");

        return $this->withSession($this->sessione())
            ->post($url, $dati + ['csrf_test_name' => $token]);
    }

    /** @return array<string, mixed> */
    private function sessione(): array
    {
        return [
            'user_id'           => $this->utente,
            'user_type'         => 1,
            'user_name'         => 'Admin',
            'active_company_id' => 1,
        ];
    }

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
