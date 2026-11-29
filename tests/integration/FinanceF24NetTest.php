<?php

use App\Services\FinanceReport;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il netto del prospetto usa gli F24 pagati, non l'accantonamento stimato.
 *
 * Gira sulla copia del database (invoiceplane_posttest) e la legge senza
 * scriverci: verifica che il totale F24 calcolato dal modello sia lo stesso
 * che arriva al report e che il netto sia utile lordo meno quel totale.
 *
 * @internal
 */
final class FinanceF24NetTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');
        $this->originalTests = $config->tests;
        $config->tests = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_f24 LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();
            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        $this->restoreConnections();
        parent::tearDown();
    }

    public function testNetIsProfitMinusPaidF24(): void
    {
        $year = (int) date('Y');
        cache()->delete("finance_1_{$year}");

        $row = $this->testDb->query(
            'SELECT COALESCE(SUM(f24_amount), 0) AS paid
               FROM ip_f24
              WHERE company_id = 1
                AND f24_paid_date IS NOT NULL
                AND EXTRACT(YEAR FROM f24_due_date) = ?',
            [$year]
        )->getRowArray();
        $paid = (float) ($row['paid'] ?? 0);

        $report = (new FinanceReport())->forYear($year);

        $this->assertEqualsWithDelta($paid, (float) $report['f24_paid'], 0.01);
        $this->assertEqualsWithDelta($report['profit'] - $paid, (float) $report['taxes']['net'], 0.01);
        $estimateNet = $report['profit'] - (float) $report['taxes']['total'];
        $this->assertTrue(
            abs($estimateNet - (float) $report['taxes']['net']) > 0.01,
            'Il netto non deve essere ancora quello della sola stima'
        );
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
