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

    private int $conto        = 0;
    private int $secondoConto = 0;
    private int $cliente      = 0;
    private int $fattura      = 0;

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
        $this->testDb->table('ip_expense_payments')->insert([
            'expense_id' => (int) $this->testDb->insertID(), 'payment_date' => '2199-03-10', 'payment_amount' => 120,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $this->testDb->table('ip_bank_transactions')->where('bank_account_id', $this->conto)->delete();
            $this->testDb->table('ip_payments')->where('bank_account_id', $this->conto)->delete();

            if ($this->secondoConto > 0) {
                $this->testDb->table('ip_payments')->where('bank_account_id', $this->secondoConto)->delete();
                $this->testDb->table('ip_bank_accounts')->where('bank_account_id', $this->secondoConto)->delete();
            }
            $this->testDb->query('DELETE FROM ip_expense_payments WHERE expense_id IN (SELECT expense_id FROM ip_expenses WHERE bank_account_id = ?)', [$this->conto]);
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

    public function testDuePagamentiDellaStessaSpesaNelloStessoGiornoSonoUnaRiga(): void
    {
        $spesa = (int) $this->testDb->table('ip_expenses')->where('bank_account_id', $this->conto)->get()->getRowArray()['expense_id'];
        $this->testDb->table('ip_expense_payments')->insert(['expense_id' => $spesa, 'payment_date' => '2199-03-10', 'payment_amount' => 0.01]);

        $righe = array_values(array_filter((new BankAccountModel())->ledgerEntries([$this->conto]), static fn (array $r): bool => $r['kind'] === 'expense'));

        $this->assertCount(1, $righe, 'Un arrotondamento da 0,01 € non è un movimento a sé');
        $this->assertEqualsWithDelta(-120.01, $righe[0]['amount'], 0.001);
    }

    public function testLaPrimaNotaChiudeAlSaldoDelConto(): void
    {
        $model   = new BankAccountModel();
        $account = $model->findScoped($this->conto);
        $this->assertNotNull($account);

        $nota = PrimaNota::build(
            (float) $account['bank_account_opening_balance'],
            $account['bank_account_opening_date'],
            $model->ledgerEntries([$this->conto])
        );

        $this->assertSame(1380.0, $nota['closing']);
        $this->assertSame($model->balances([$this->conto])[$this->conto]['balance'], $nota['closing']);
        $this->assertSame(1, $nota['before_opening']);
        $this->assertSame(['Incasso fattura PN-1 · Cliente Prova', 'Spesa · Fornitore Prova'], array_column($nota['rows'], 'description'));
    }

    public function testIMovimentiSenzaDocumentoEntranoESiTolgonoQuandoSiAbbinano(): void
    {
        $model = new BankAccountModel();
        $this->testDb->table('ip_bank_transactions')->insertBatch([
            ['bank_account_id' => $this->conto, 'transaction_date' => '2199-03-12', 'transaction_amount' => -30,
             'transaction_description' => 'COMMISSIONE PROVA', 'transaction_hash' => 'pn-t1', 'is_reconciled' => false, 'transaction_label' => null, 'invoice_id' => null, 'company_id' => 1],
            ['bank_account_id' => $this->conto, 'transaction_date' => '2199-03-13', 'transaction_amount' => -8,
             'transaction_description' => 'F24 PROVA', 'transaction_hash' => 'pn-t2', 'is_reconciled' => true,
             'transaction_label' => 'Imposte', 'invoice_id' => null, 'company_id' => 1],
            // Abbinato a una fattura: il suo effetto è già nel pagamento.
            ['bank_account_id' => $this->conto, 'transaction_date' => '2199-03-14', 'transaction_amount' => 500,
             'transaction_description' => 'BONIFICO PROVA', 'transaction_hash' => 'pn-t3', 'is_reconciled' => true,
             'transaction_label' => null, 'invoice_id' => $this->fattura, 'company_id' => 1],
            // Prima dell'apertura: nel saldo iniziale.
            ['bank_account_id' => $this->conto, 'transaction_date' => '2198-12-01', 'transaction_amount' => -99,
             'transaction_description' => 'VECCHIO PROVA', 'transaction_hash' => 'pn-t4', 'is_reconciled' => false, 'transaction_label' => null, 'invoice_id' => null, 'company_id' => 1],
        ]);

        $account = $model->findScoped($this->conto);
        $nota    = PrimaNota::build(
            (float) $account['bank_account_opening_balance'],
            $account['bank_account_opening_date'],
            $model->ledgerEntries([$this->conto])
        );

        $this->assertSame(1342.0, $nota['closing']);
        $this->assertSame($model->balances([$this->conto])[$this->conto]['balance'], $nota['closing']);
        $this->assertContains('COMMISSIONE PROVA · da abbinare', array_column($nota['rows'], 'description'));
        $this->assertContains('F24 PROVA · Imposte', array_column($nota['rows'], 'description'));
        $this->assertNotContains('BONIFICO PROVA', array_column($nota['rows'], 'description'));
    }

    public function testLaVistaTuttiIContiLeggeIPagamentiDiOgniConto(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert([
            'bank_account_name'            => 'Conto Secondo Prima Nota',
            'bank_account_iban'            => 'IT60X0542811101000000123456',
            'bank_account_opening_balance' => 50,
            'company_id'                   => 1,
        ]);
        $this->secondoConto = (int) $this->testDb->insertID();

        $this->testDb->table('ip_payments')->insert([
            'invoice_id' => $this->fattura, 'payment_date' => '2199-03-20', 'payment_amount' => 25,
            'bank_account_id' => $this->secondoConto, 'payment_method_id' => 0,
        ]);

        $model    = new BankAccountModel();
        $catalogo = [];

        foreach ($model->getAllOrdered() as $account) {
            $catalogo[] = [
                'id'           => (int) $account['bank_account_id'],
                'name'         => (string) $account['bank_account_name'],
                'opening'      => (float) $account['bank_account_opening_balance'],
                'opening_date' => $account['bank_account_opening_date'] ?? null,
            ];
        }

        $nota    = PrimaNota::buildAll($catalogo, $model->ledgerEntries());
        $secondo = $this->secondoConto;
        $righe   = array_values(array_filter(
            $nota['rows'],
            static fn (array $r): bool => $r['account_id'] === $secondo
        ));

        $this->assertCount(1, $righe);
        $this->assertSame('Conto Secondo Prima Nota', $righe[0]['account_name']);
        $this->assertSame(25.0, $righe[0]['amount']);

        $conto = null;

        foreach ($nota['accounts'] as $a) {
            if ($a['id'] === $this->secondoConto) {
                $conto = $a;
            }
        }

        $this->assertNotNull($conto);
        $this->assertSame(75.0, $conto['balance']);
        $this->assertSame($model->balances([$this->secondoConto])[$this->secondoConto]['balance'], $conto['balance']);
        $this->assertEqualsWithDelta(array_sum(array_column($nota['accounts'], 'balance')), $nota['closing'], 0.001);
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
