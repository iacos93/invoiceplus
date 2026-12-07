<?php

use App\Services\ReminderService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il piano dei solleciti sul database: entrano solo i clienti che li hanno
 * scelti e solo le fatture scadute con saldo aperto; senza casella di invio
 * l'esecuzione non spedisce nulla e non consuma un sollecito.
 *
 * Gira sulla copia del database; cliente e fatture sono fittizi e si tolgono
 * alla fine.
 *
 * @internal
 */
final class ReminderPlanTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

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
            $this->testDb->query('SELECT client_auto_reminders FROM ip_clients LIMIT 1');
            $this->testDb->query('SELECT invoice_reminder_count FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile o senza le colonne dei solleciti');
        }

        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $ids = array_column($this->testDb->table('ip_invoices')->select('invoice_id')->like('invoice_number', 'SOLL-TEST', 'after')->get()->getResultArray(), 'invoice_id');

            if ($ids !== []) {
                $this->testDb->table('ip_invoice_amounts')->whereIn('invoice_id', $ids)->delete();
                $this->testDb->table('ip_audit_log')->where('entity_table', 'ip_invoices')->whereIn('entity_id', $ids)->delete();
                $this->testDb->table('ip_invoices')->whereIn('invoice_id', $ids)->delete();
            }

            $this->testDb->table('ip_clients')->like('client_name', 'Solleciti Test Srl', 'after')->delete();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testEntranoSoloIClientiCheHannoScelto(): void
    {
        $si = $this->cliente('Solleciti Test Srl SI', 'yes', 'si@example.test');
        $no = $this->cliente('Solleciti Test Srl NO', 'no', 'no@example.test');

        $this->fattura($si, 'SOLL-TEST-1', '2026-01-10', 500);
        $this->fattura($no, 'SOLL-TEST-2', '2026-01-10', 500);

        $numeri = array_column($this->piano(), 'invoice_number');

        $this->assertContains('SOLL-TEST-1', $numeri);
        $this->assertNotContains('SOLL-TEST-2', $numeri);
    }

    public function testNonEntranoFattureNonScaduteNePagate(): void
    {
        $c = $this->cliente('Solleciti Test Srl A', 'yes', 'a@example.test');

        $this->fattura($c, 'SOLL-TEST-3', date('Y-m-d', strtotime('+10 days')), 500);
        $this->fattura($c, 'SOLL-TEST-4', '2026-01-10', 0);

        $numeri = array_column($this->piano(), 'invoice_number');

        $this->assertNotContains('SOLL-TEST-3', $numeri, 'Non ancora scaduta');
        $this->assertNotContains('SOLL-TEST-4', $numeri, 'Saldo a zero');
    }

    public function testUnaFatturaScadutaDaTantoParteELaDecisioneEQuellaDellaRegola(): void
    {
        $c = $this->cliente('Solleciti Test Srl B', 'yes', 'b@example.test');
        $this->fattura($c, 'SOLL-TEST-5', '2026-01-10', 500);

        $riga = array_values(array_filter($this->piano(), static fn (array $r): bool => $r['invoice_number'] === 'SOLL-TEST-5'))[0];

        $this->assertSame(ReminderService::INVIO, $riga['decisione']['stato']);
    }

    public function testSenzaCasellaDiInvioNonSpedisceENonConsumaUnSollecito(): void
    {
        $c  = $this->cliente('Solleciti Test Srl C', 'yes', 'c@example.test');
        $id = $this->fattura($c, 'SOLL-TEST-6', '2026-01-10', 500);

        // Nessuna casella configurata sulla copia di prova: nessun invio.
        if (! empty(system_email_sender()['sender_email'])) {
            $this->markTestSkipped('La copia ha una casella di invio: il test non deve spedire email');
        }

        $this->assertFalse((new ReminderService())->send($id));

        $this->assertSame(0, (int) $this->testDb->table('ip_invoices')->select('invoice_reminder_count')->where('invoice_id', $id)->get()->getRow('invoice_reminder_count'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function piano(): array
    {
        return (new ReminderService())->plan(1, '2026-12-07');
    }

    private function cliente(string $nome, string $auto, string $email): int
    {
        $this->testDb->table('ip_clients')->insert([
            'client_name' => $nome, 'client_email' => $email, 'client_auto_reminders' => $auto, 'company_id' => 1,
        ]);

        return (int) $this->testDb->insertID();
    }

    private function fattura(int $clientId, string $numero, string $scadenza, float $saldo): int
    {
        $this->testDb->table('ip_invoices')->insert([
            'invoice_number' => $numero, 'invoice_status_id' => 2, 'user_id' => 1, 'client_id' => $clientId,
            'invoice_group_id' => 1, 'company_id' => 1, 'invoice_date_due' => $scadenza,
            'invoice_url_key' => bin2hex(random_bytes(16)),
        ]);
        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_amounts')->insert(['invoice_id' => $id, 'invoice_balance' => $saldo, 'invoice_total' => $saldo]);

        return $id;
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\Config\Database::class);

        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }

    private function restoreConnections(): void
    {
        $this->resetConnections();

        if ($this->originalTests !== []) {
            config('Database')->tests = $this->originalTests;
        }

        $this->testDb = null;
    }
}
