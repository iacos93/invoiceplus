<?php

use App\Libraries\VatReport;
use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La stima del pro rata sulla copia del database: la query sulle vendite e
 * sugli acquisti deve girare su entrambi i motori e restituire valori
 * coerenti fra loro, qualunque dato ci sia.
 *
 * Se la copia non c'è, il test si salta.
 *
 * @internal
 */
final class VatProRataStimaTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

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
            \Config\Database::connect()->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile');
        }

        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testLaStimaHaValoriCoerenti(): void
    {
        foreach ([false, true] as $cassa) {
            $stima = (new VatReport())->proRataEstimate((int) date('Y'), 100.0, $cassa);

            $this->assertSame(100.0, $stima['provisional']);

            if ($stima['percent'] === null) {
                $this->assertNull($stima['adjustment']);

                continue;
            }

            $this->assertGreaterThanOrEqual(0, $stima['percent']);
            $this->assertLessThanOrEqual(100, $stima['percent']);
            // Con il provvisorio a 100 il conguaglio non può essere positivo:
            // la definitiva non supera il 100.
            $this->assertLessThanOrEqual(0.0, $stima['adjustment']);
        }
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Chiuse prima di dimenticarle: su MariaDB le connessioni aperte
        // esaurirebbero max_connections negli ultimi test della suite.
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
