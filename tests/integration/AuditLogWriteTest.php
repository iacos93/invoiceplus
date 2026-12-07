<?php

use App\Models\AuditLogModel;
use App\Models\ClientModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il registro alimentato dai modelli veri: creare, modificare ed eliminare un
 * cliente lascia tre voci, con le differenze giuste e senza segreti.
 *
 * Gira sulla copia del database; il cliente è fittizio e si toglie alla fine
 * insieme alle sue voci.
 *
 * @internal
 */
final class AuditLogWriteTest extends CIUnitTestCase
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
            $this->testDb->table('ip_audit_log')->like('entity_label', 'Audit Test Srl', 'after')->delete();
            $this->testDb->table('ip_clients')->like('client_name', 'Audit Test Srl', 'after')->delete();
        }

        unset($_SESSION['user_id'], $_SESSION['user_name']);
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testCreareModificareEdEliminareUnClienteLasciaTreVoci(): void
    {
        $model = new ClientModel();
        $id    = $model->insert(['client_name' => 'Audit Test Srl', 'client_city' => 'Milano', 'company_id' => 1]);
        $this->assertGreaterThan(0, (int) $id);

        $model->update($id, ['client_city' => 'Torino']);
        $model->delete($id);

        $voci = (new AuditLogModel())->where('entity_table', 'ip_clients')->where('entity_id', (int) $id)->orderBy('audit_id')->findAll();

        $this->assertSame(['insert', 'update', 'delete'], array_column($voci, 'action'));
        $this->assertSame('Audit Test Srl', $voci[0]['entity_label']);
        $this->assertSame('Utente di prova', $voci[1]['user_label']);
        $this->assertSame(1, (int) $voci[1]['company_id']);

        $cambi = json_decode($voci[1]['changes'], true);
        $this->assertSame(['client_city' => ['Milano', 'Torino']], $cambi);

        $this->assertArrayHasKey('client_name', json_decode($voci[2]['changes'], true));
    }

    public function testUnSalvataggioSenzaCambiamentiNonScriveNulla(): void
    {
        $model = new ClientModel();
        $id    = $model->insert(['client_name' => 'Audit Test Srl', 'client_city' => 'Milano', 'company_id' => 1]);

        $model->update($id, ['client_city' => 'Milano']);

        $azioni = array_column((new AuditLogModel())->where('entity_table', 'ip_clients')->where('entity_id', (int) $id)->findAll(), 'action');

        $this->assertSame(['insert'], $azioni);
    }

    public function testLaPaginaMostraSoloLeVociDellAziendaAttiva(): void
    {
        $model = new ClientModel();
        $model->insert(['client_name' => 'Audit Test Srl', 'company_id' => 1]);

        $this->testDb->table('ip_audit_log')->insert([
            'company_id' => 999, 'source' => 'web', 'action' => 'update', 'entity_table' => 'ip_clients',
            'entity_id' => 1, 'entity_label' => 'Audit Test Srl altra azienda', 'created_at' => date('Y-m-d H:i:s'),
        ]);

        $etichette = array_column((new AuditLogModel())->filtered([])->findAll(), 'entity_label');

        $this->assertContains('Audit Test Srl', $etichette);
        $this->assertNotContains('Audit Test Srl altra azienda', $etichette);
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
