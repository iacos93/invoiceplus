<?php

use App\Services\ContactImporter;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Import CSV dei fornitori con il paese scritto per esteso: la colonna è da
 * cinque caratteri e MySQL rifiutava «Italia», fermando l'import. Ora si
 * salva il codice ISO, e un paese sconosciuto resta vuoto ed è segnalato.
 *
 * Transazione chiusa con rollback; dati fittizi.
 *
 * @internal
 */
final class ContactImportCountryTest extends CIUnitTestCase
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
            $this->testDb->query('SELECT supplier_country FROM ip_suppliers LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        helper(['ip_helpers', 'setting']);
        $this->testDb->transBegin();
        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }
        $this->restoreConnections();
        parent::tearDown();
    }

    public function testIlPaeseSiSalvaComeCodice(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'forn');
        file_put_contents($csv, "Ragione sociale;Partita IVA;Paese\n"
            . "Fornitore Paese Esempio;;Italia\n"
            . "Fornitore Lontano Esempio;;Atlantide\n");

        try {
            $esito = (new ContactImporter())->importSuppliers($csv);
        } finally {
            unlink($csv);
        }

        $this->assertSame(2, $esito['imported'], implode(' ', $esito['errors']));
        $paese = fn(string $nome) => $this->testDb->table('ip_suppliers')->select('supplier_country')
            ->where('supplier_name', $nome)->get()->getRow()->supplier_country;
        $this->assertSame('IT', $paese('Fornitore Paese Esempio'));
        $this->assertSame('', (string) $paese('Fornitore Lontano Esempio'));
        $this->assertStringContainsString('Atlantide', implode(' ', $esito['errors']));
    }

    public function testCodiciENomiInglesi(): void
    {
        $this->assertSame('DE', ContactImporter::countryCode('de'));
        $this->assertSame('GB', ContactImporter::countryCode('Regno Unito'));
        $this->assertSame('', ContactImporter::countryCode('  '));
        $this->assertNull(ContactImporter::countryCode('XX'));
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
