<?php

use App\Models\QuoteModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La decisione di un cliente sul preventivo passa dal punto unico `decide()`:
 * cambia lo stato, lascia una voce nel registro e non si rompe se la mail al
 * titolare non può partire (qui non c'è nessuna casella configurata).
 *
 * @internal
 */
final class QuoteDecisionAuditTest extends CIUnitTestCase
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
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $this->testDb->table('ip_audit_log')->where('entity_label', 'Q-AUDIT-TEST')->delete();
            $this->testDb->table('ip_quotes')->where('quote_number', 'Q-AUDIT-TEST')->delete();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testApprovareDalLinkCambiaLoStatoELasciaLaVoce(): void
    {
        $id = $this->preventivo(2);

        $this->assertTrue((new QuoteModel())->approveQuoteById($id));

        $stato = (int) $this->testDb->table('ip_quotes')->select('quote_status_id')->where('quote_id', $id)->get()->getRow('quote_status_id');
        $this->assertSame(4, $stato);

        $voce = $this->testDb->table('ip_audit_log')->where('entity_table', 'ip_quotes')->where('entity_id', $id)->get()->getRowArray();
        $this->assertNotNull($voce);
        $this->assertSame('update', $voce['action']);
        $this->assertSame('link', $voce['source']);
        $this->assertSame(['quote_status_id' => ['2', '4']], json_decode($voce['changes'], true));
    }

    public function testUnaSecondaDecisioneNonScriveNullaDiNuovo(): void
    {
        $id = $this->preventivo(2);
        $m  = new QuoteModel();

        $this->assertTrue($m->rejectQuoteById($id));
        $this->assertFalse($m->approveQuoteById($id));

        $n = $this->testDb->table('ip_audit_log')->where('entity_table', 'ip_quotes')->where('entity_id', $id)->countAllResults();
        $this->assertSame(1, $n);
    }

    private function preventivo(int $stato): int
    {
        $this->testDb->table('ip_quotes')->insert([
            'quote_number' => 'Q-AUDIT-TEST', 'quote_status_id' => $stato, 'user_id' => 1, 'client_id' => 1,
            'invoice_group_id' => 1, 'company_id' => 1, 'quote_url_key' => bin2hex(random_bytes(16)),
        ]);

        return (int) $this->testDb->insertID();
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
