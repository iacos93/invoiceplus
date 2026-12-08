<?php

use App\Models\BankAccountModel;
use App\Models\SettingModel;
use App\Services\PrimaNota;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La prima nota senza limiti di periodo deve chiudere al saldo che Conti di
 * saldo mostra per lo stesso conto: se le due pagine divergono, una delle due
 * mente. Gira sulla copia PostgreSQL, come gli altri test d'integrazione.
 *
 * @internal
 */
final class PrimaNotaLedgerTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $conto   = 0;
    private int $cliente = 0;
    private int $fattura = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');
        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;
        $this->dropConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_bank_accounts LIMIT 1');
        } catch (\Throwable $e) {
            $this->dropConnections();
            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);
        $_SESSION['active_company_id'] = 1;

        $this->testDb->table('ip_bank_accounts')->insert([
            'bank_account_name'            => 'Conto Prova Prima Nota',
            'bank_account_iban'            => 'IT60X0542811101000000123456',
            'bank_account_opening_balance' => 1000,
            'bank_account_opening_date'    => '2199-01-01',
            'company_id'                   => 1,
        ]);
        $this->conto = (int) $this->testDb->insertID();

        $this->testDb->table('ip_clients')->insert(['client_name' => 'Cliente Prova']);
        $this->cliente = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoices')->insert([
            'user_id' => 1, 'client_id' => $this->cliente, 'invoice_group_id' => 1, 'invoice_status_id' => 2,
            'invoice_date_created' => '2199-03-01', 'invoice_date_due' => '2199-04-01',
            'invoice_number' => 'PN-1', 'invoice_url_key' => md5('PN-1-prima-nota'), 'company_id' => 1,
        ]);
        $this->fattura = (int) $this->testDb->insertID();

        $this->testDb->table('ip_payments')->insertBatch([
            ['invoice_id' => $this->fattura, 'payment_date' => '2199-03-05', 'payment_amount' => 500, 'bank_account_id' => $this->conto, 'payment_method_id' => 0],
            // Prima dell'apertura: già dentro il saldo iniziale, in entrambe le pagine.
            ['invoice_id' => $this->fattura, 'payment_date' => '2198-12-20', 'payment_amount' => 77, 'bank_account_id' => $this->conto, 'payment_method_id' => 0],
        ]);
        $this->testDb->table('ip_expenses')->insert([
            'expense_date' => '2199-03-10', 'expense_amount' => 120, 'expense_total' => 120, 'expense_tax' => 0, 'expense_paid' => 120,
            'bank_account_id' => $this->conto, 'company_id' => 1, 'supplier_name' => 'Fornitore Prova',
            'expense_date_created' => '2199-03-10 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $this->testDb->table('ip_payments')->where('bank_account_id', $this->conto)->delete();
            $this->testDb->table('ip_expenses')->where('bank_account_id', $this->conto)->delete();
            $this->testDb->table('ip_invoices')->where('invoice_id', $this->fattura)->delete();
            $this->testDb->table('ip_clients')->where('client_id', $this->cliente)->delete();
            $this->testDb->table('ip_bank_accounts')->where('bank_account_id', $this->conto)->delete();
            $this->testDb->close();
        }

        config('Database')->tests = $this->originalTests;
        $this->dropConnections();
        parent::tearDown();
    }

    public function testLaPrimaNotaChiudeAlSaldoDelConto(): void
    {
        $model   = new BankAccountModel();
        $account = $model->findScoped($this->conto);
        $this->assertNotNull($account);

        $nota = PrimaNota::build(
            (float) $account['bank_account_opening_balance'],
            $account['bank_account_opening_date'],
            $model->ledgerEntries($this->conto)
        );

        $this->assertSame(1380.0, $nota['closing']);
        $this->assertSame($model->balances([$this->conto])[$this->conto]['balance'], $nota['closing']);
        $this->assertSame(1, $nota['before_opening']);
        $this->assertSame(['Incasso fattura PN-1 · Cliente Prova', 'Spesa · Fornitore Prova'], array_column($nota['rows'], 'description'));
    }

    private function dropConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);
        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }
        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }
}
