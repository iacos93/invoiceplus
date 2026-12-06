<?php

use App\Models\ClientModel;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use App\Models\ProductModel;
use App\Models\QuoteModel;
use App\Models\StockMovementModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Le liste del server MCP devono tagliare nel database.
 *
 * Caricare l'archivio intero e scartare le righe in PHP costa memoria e tempo
 * in proporzione a quanto è cresciuto il database, non a quante righe
 * l'agente ha chiesto: qui si guarda la query eseguita, perché un risultato
 * corto da solo non direbbe se il taglio è avvenuto prima o dopo.
 *
 * Gira sulla copia del database, in transazione (non scrive nulla).
 *
 * @internal
 */
final class McpListeTest extends CIUnitTestCase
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
            $this->testDb->query('SELECT count(*) AS n FROM ip_clients');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $_SESSION = ['active_company_id' => 1];

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testClientiTagliatiNelDatabase(): void
    {
        (new ClientModel())->getAllOrdered(limit: 1);
        $this->assertTaglia(1);

        (new ClientModel())->filterByKeywords(['cliente'], 1);
        $this->assertTaglia(1);
    }

    public function testFattureEPreventiviTagliatiNelDatabase(): void
    {
        (new InvoiceModel())->getAllWithStatus('all', 0, 0, limit: 1);
        $this->assertTaglia(1);

        (new InvoiceModel())->filterByKeywords(['fattura'], 1);
        $this->assertTaglia(1);

        (new QuoteModel())->getAllWithStatus('all', 0, 0, limit: 1);
        $this->assertTaglia(1);

        (new QuoteModel())->filterByKeywords(['preventivo'], 1);
        $this->assertTaglia(1);
    }

    public function testPagamentiTagliatiNelDatabase(): void
    {
        (new PaymentModel())->getAllOrdered(1);
        $this->assertTaglia(1);

        (new PaymentModel())->getByInvoice(1, 1);
        $this->assertTaglia(1);

        (new PaymentModel())->byClient(1, 1);
        $this->assertTaglia(1);
    }

    public function testProdottiEMovimentiTagliatiNelDatabase(): void
    {
        (new ProductModel())->filterByKeywords(['prodotto'], 1);
        $this->assertTaglia(1);

        (new StockMovementModel())->recent(limit: 1);
        $this->assertTaglia(1);
    }

    /**
     * La query dell'ultima lettura deve portarsi il LIMIT.
     */
    private function assertTaglia(int $righe): void
    {
        $sql = (string) $this->testDb->getLastQuery();

        $this->assertMatchesRegularExpression(
            '/\bLIMIT\s+' . $righe . '\b/i',
            $sql,
            'Il taglio deve stare nella query: ' . $sql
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
