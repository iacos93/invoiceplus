<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Trasporto del server MCP: autenticazione, batch e id di sessione.
 *
 * Le risposte di errore del protocollo non devono mai diventare un 500 (un
 * batch con dentro un numero faceva esplodere il type hint di dispatch()) e
 * un rifiuto del tool deve arrivare al client con la sua spiegazione.
 *
 * Gira sulla copia del database, in transazione.
 *
 * @internal
 */
final class McpEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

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
            $this->testDb->query('SELECT count(*) AS n FROM ip_settings');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        SettingModel::resetCache();
        $_SESSION = [];

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
            SettingModel::resetCache();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testSenzaChiaveNonSiEntra(): void
    {
        // In .env la chiave può esserci: il test la toglie dal processo,
        // altrimenti l'autenticazione riuscirebbe comunque.
        putenv('mcp.key');
        unset($_ENV['mcp.key'], $_SERVER['mcp.key']);

        $this->testDb->query("DELETE FROM ip_settings WHERE setting_key = 'mcp_key'");
        SettingModel::resetCache();

        $risposta = $this->chiama(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], conChiave: false);

        $this->assertSame(401, $risposta->getStatusCode());
        $this->assertSame(-32001, $this->json($risposta)['error']['code'] ?? null);
    }

    public function testUnBatchConElementiNonOggettiNonDiventaUn500(): void
    {
        $risposta = $this->chiama([1, 2]);
        $corpo    = $this->json($risposta);

        $this->assertSame(200, $risposta->getStatusCode());
        $this->assertCount(2, $corpo);
        $this->assertSame(-32600, $corpo[0]['error']['code'] ?? null);
        $this->assertSame(-32600, $corpo[1]['error']['code'] ?? null);
    }

    public function testUnBatchVuotoVieneRifiutatoComeRichiestaInvalida(): void
    {
        $risposta = $this->chiama([]);

        $this->assertSame(200, $risposta->getStatusCode());
        $this->assertSame(-32600, $this->json($risposta)['error']['code'] ?? null);
    }

    public function testLIdDiSessioneDelClientVieneRestituitoUguale(): void
    {
        $risposta = $this->chiama(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            'sessione-di-prova'
        );

        $this->assertSame('sessione-di-prova', $risposta->getHeaderLine('Mcp-Session-Id'));
    }

    public function testSenzaIdDiSessioneNonSeNeInventaUno(): void
    {
        $risposta = $this->chiama(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);

        $this->assertSame('', $risposta->getHeaderLine('Mcp-Session-Id'));
    }

    public function testUnCorpoOltreUnMegabyteVieneRifiutato(): void
    {
        $risposta = $this->withHeaders(['Authorization' => 'Bearer ' . $this->chiave()])
            ->withBody(str_repeat('a', 1_000_001))
            ->post('/mcp')
            ->response();

        $this->assertSame(413, $risposta->getStatusCode());
        $this->assertSame(-32600, $this->json($risposta)['error']['code'] ?? null);
    }

    public function testUnRifiutoDelToolArrivaAlClientConIlMessaggio(): void
    {
        $risposta = $this->chiama([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/call',
            'params'  => ['name' => 'create_client', 'arguments' => []],
        ]);

        $risultato = $this->json($risposta)['result'] ?? [];

        $this->assertSame(200, $risposta->getStatusCode());
        $this->assertTrue($risultato['isError'] ?? false);
        $this->assertStringContainsString('client_name è obbligatorio', $risultato['content'][0]['text'] ?? '');
    }

    /**
     * @param array<string, mixed>|list<mixed> $payload
     */
    private function chiama(array $payload, ?string $sessionId = null, bool $conChiave = true): \CodeIgniter\HTTP\ResponseInterface
    {
        $headers = $conChiave ? ['Authorization' => 'Bearer ' . $this->chiave()] : [];

        if ($sessionId !== null) {
            $headers['Mcp-Session-Id'] = $sessionId;
        }

        return $this->withHeaders($headers)
            ->withBody(json_encode($payload, JSON_UNESCAPED_UNICODE))
            ->post('/mcp')
            ->response();
    }

    /**
     * La chiave che il server accetta davvero: .env se c'è (vince sul
     * database), altrimenti quella scritta in transazione nelle impostazioni.
     */
    private function chiave(): string
    {
        $envKey = trim((string) env('mcp.key', ''));

        if ($envKey !== '') {
            return $envKey;
        }

        $chiave = 'CHIAVE-DI-PROVA-MCP';

        (new SettingModel())->setSetting('mcp_key', encrypt_secret($chiave));
        SettingModel::resetCache();

        return $chiave;
    }

    /** @return array<string, mixed>|list<mixed> */
    private function json(\CodeIgniter\HTTP\ResponseInterface $risposta): array
    {
        return json_decode($risposta->getBody(), true) ?? [];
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
