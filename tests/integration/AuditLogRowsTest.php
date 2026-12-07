<?php

use App\Models\ItemModel;
use App\Services\ContactImporter;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Le righe di un documento e le importazioni in blocco nel registro delle
 * modifiche: una riga scritta compare come modifica del documento con il nome
 * della riga davanti ai campi; un'importazione lascia una voce sola.
 *
 * Gira sulla copia del database; fattura e clienti sono fittizi e si tolgono
 * alla fine con le loro voci.
 *
 * @internal
 */
final class AuditLogRowsTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private string $csv = '';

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
            $this->testDb->query('SELECT 1 FROM ip_audit_log LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile o senza ip_audit_log');
        }

        $_SESSION['active_company_id'] = 1;
        $_SESSION['user_id']           = 1;
        $_SESSION['user_name']         = 'Utente di prova';
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $this->testDb->table('ip_audit_log')->groupStart()
                ->where('entity_label', 'Q-ROWS-TEST')->orLike('entity_label', 'Importazione', 'after')
                ->groupEnd()->delete();
            $this->testDb->table('ip_invoice_items')->where('item_name', 'Consulenza di prova')->delete();
            $this->testDb->table('ip_invoices')->where('invoice_number', 'Q-ROWS-TEST')->delete();
            $this->testDb->table('ip_clients')->like('client_name', 'Audit Import Srl', 'after')->delete();
        }

        if ($this->csv !== '' && is_file($this->csv)) {
            unlink($this->csv);
        }

        unset($_SESSION['user_id'], $_SESSION['user_name']);
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testUnaRigaDiFatturaSiRegistraSulDocumentoConIlNomeDellaRiga(): void
    {
        $this->testDb->table('ip_invoices')->insert([
            'invoice_number' => 'Q-ROWS-TEST', 'invoice_status_id' => 1, 'user_id' => 1, 'client_id' => 1,
            'invoice_group_id' => 1, 'company_id' => 1, 'invoice_url_key' => bin2hex(random_bytes(16)),
        ]);
        $invoiceId = (int) $this->testDb->insertID();

        $model = new ItemModel();
        $id    = $model->insert(['invoice_id' => $invoiceId, 'item_name' => 'Consulenza di prova', 'item_quantity' => 2, 'item_price' => 100, 'item_order' => 1]);
        $model->update($id, ['item_price' => 120]);
        $model->delete($id);

        $voci = $this->testDb->table('ip_audit_log')->where('entity_table', 'ip_invoices')->where('entity_id', $invoiceId)
            ->orderBy('audit_id')->get()->getResultArray();

        $this->assertCount(3, $voci, 'Una voce per ogni scrittura, tutte sulla fattura');
        $this->assertSame('Q-ROWS-TEST', $voci[0]['entity_label']);

        $inserita = json_decode($voci[0]['changes'], true);
        $this->assertArrayHasKey('Riga «Consulenza di prova»|item_price', $inserita);
        $this->assertArrayNotHasKey('Riga «Consulenza di prova»|item_order', $inserita, 'Ordine e riferimenti sono rumore');
        $this->assertArrayNotHasKey('Riga «Consulenza di prova»|invoice_id', $inserita);

        $this->assertSame(['Riga «Consulenza di prova»|item_price' => ['100', '120']], json_decode($voci[1]['changes'], true));
    }

    public function testUnImportazioneLasciaUnaVoceSola(): void
    {
        $this->csv = tempnam(sys_get_temp_dir(), 'imp') ?: '';
        file_put_contents($this->csv, "nome,email\nAudit Import Srl Uno,uno@example.test\nAudit Import Srl Due,due@example.test\n");

        $esito = (new ContactImporter())->importClients($this->csv, false);
        $this->assertSame(2, $esito['imported']);

        $voci = $this->testDb->table('ip_audit_log')->where('entity_table', 'ip_clients')->like('entity_label', 'Importazione', 'after')->get()->getResultArray();

        $this->assertCount(1, $voci);
        $this->assertSame(['importati' => [null, '2']], json_decode($voci[0]['changes'], true));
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
