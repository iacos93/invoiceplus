<?php

use App\Libraries\Mcp\McpTools;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Tool di magazzino del server MCP: list_products, get_product_stock,
 * list_stock_movements e stock_summary.
 *
 * La giacenza non è una colonna ma un conto (carichi e scarichi a mano meno
 * quanto venduto in fattura), quindi il test crea prodotti, movimenti e una
 * vendita fatturata e guarda il numero che l'agente riceve. Gira sulla copia
 * del database, in transazione: ciò che crea sparisce al rollback.
 *
 * @internal
 */
final class McpMagazzinoTest extends CIUnitTestCase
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
            $this->testDb->query('SELECT count(*) AS n FROM ip_products');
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

    public function testLaGiacenzaSommaCarichiEScarichiEMenoLeVendite(): void
    {
        $prodotto = $this->prodotto('Cavo di prova', ['product_min_stock' => 5, 'purchase_price' => 2.5]);

        $this->movimento($prodotto, '2026-01-10', 'carico', 10);
        $this->movimento($prodotto, '2026-01-20', 'scarico', 3);
        $this->vendita($prodotto, '2026-02-01', 4);

        // 10 - 3 - 4 = 3, sotto la scorta minima di 5.
        $scheda = $this->tool('get_product_stock', ['product_id' => $prodotto]);

        $this->assertEqualsWithDelta(3.0, $scheda['level'], 0.0001);
        $this->assertTrue($scheda['below_minimum']);
        $this->assertEqualsWithDelta(5.0, $scheda['product_min_stock'], 0.0001);
        $this->assertCount(2, $scheda['movements']);
        $this->assertCount(1, $scheda['sales']);
        $this->assertEqualsWithDelta(7.5, $scheda['value'], 0.0001);
    }

    public function testLaVenditaPrecedenteAllAperturaDelMagazzinoNonConta(): void
    {
        $prodotto = $this->prodotto('Prodotto importato');

        // Archivio fatture importato prima che il magazzino esistesse: senza
        // la soglia del primo movimento il prodotto sarebbe subito sotto zero.
        $this->vendita($prodotto, '2025-06-01', 9);
        $this->movimento($prodotto, '2026-01-10', 'carico', 6);

        $scheda = $this->tool('get_product_stock', ['product_id' => $prodotto]);

        $this->assertEqualsWithDelta(6.0, $scheda['level'], 0.0001);
        $this->assertFalse($scheda['below_minimum']);
        $this->assertCount(0, $scheda['sales']);
    }

    public function testUnProdottoSenzaMovimentiNonRisultaSottoScorta(): void
    {
        $prodotto = $this->prodotto('Mai entrato in magazzino', ['product_min_stock' => 100]);

        $elenco = $this->tool('list_products', ['query' => 'Mai entrato']);

        $this->assertCount(1, $elenco);
        $this->assertSame(0, $elenco[0]['stock']['movements']);
        $this->assertFalse($elenco[0]['stock']['below_minimum']);
    }

    public function testSoloSottoScortaRestituisceQuelliDaRiordinare(): void
    {
        $sotto = $this->prodotto('Sotto scorta', ['product_min_stock' => 5]);
        $sopra = $this->prodotto('Sopra scorta', ['product_min_stock' => 1]);
        $mai   = $this->prodotto('Senza movimenti', ['product_min_stock' => 99]);

        $this->movimento($sotto, '2026-01-10', 'carico', 2);
        $this->movimento($sopra, '2026-01-10', 'carico', 20);

        $elenco = $this->tool('list_products', ['below_minimum' => true, 'limit' => 500]);
        $nomi   = array_column($elenco, 'product_name');

        $this->assertContains('Sotto scorta', $nomi);
        $this->assertNotContains('Sopra scorta', $nomi);
        $this->assertNotContains('Senza movimenti', $nomi);

        // L'ordine è per nome: il taglio lo rispetta.
        $tagliato = $this->tool('list_products', ['below_minimum' => true, 'limit' => 1]);
        $this->assertCount(1, $tagliato);
        $this->assertSame($nomi[0], $tagliato[0]['product_name']);
    }

    public function testIMovimentiSiFiltranoPerProdottoTipoEData(): void
    {
        $prodotto = $this->prodotto('Filtro movimenti');
        $altro    = $this->prodotto('Altro prodotto');

        $this->movimento($prodotto, '2026-01-10', 'carico', 10);
        $this->movimento($prodotto, '2026-02-10', 'scarico', 2);
        $this->movimento($altro, '2026-02-11', 'carico', 5);

        $tutti = $this->tool('list_stock_movements', ['product_id' => $prodotto]);
        $this->assertCount(2, $tutti);
        // Dal più recente.
        $this->assertSame('2026-02-10', $tutti[0]['movement_date']);
        $this->assertSame('Filtro movimenti', $tutti[0]['product_name']);

        $scarichi = $this->tool('list_stock_movements', ['product_id' => $prodotto, 'type' => 'scarico']);
        $this->assertCount(1, $scarichi);

        $gennaio = $this->tool('list_stock_movements', ['from' => '2026-01-01', 'to' => '2026-01-31']);
        $this->assertCount(1, $gennaio);
        $this->assertSame('2026-01-10', $gennaio[0]['movement_date']);
    }

    public function testUnTipoDiMovimentoSconosciutoVieneRifiutato(): void
    {
        $esito = McpTools::call('list_stock_movements', ['type' => 'boh']);

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('carico', $esito['content'][0]['text']);
    }

    public function testUnIntervalloAlContrarioVieneRifiutato(): void
    {
        $esito = McpTools::call('list_stock_movements', ['from' => '2026-03-01', 'to' => '2026-02-01']);

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('from', $esito['content'][0]['text']);
    }

    public function testUnProdottoInesistenteNonDiventaUnaGiacenzaZero(): void
    {
        $esito = McpTools::call('get_product_stock', ['product_id' => 999999]);

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('999999', $esito['content'][0]['text']);
    }

    public function testIlRiepilogoContaNegativiEValore(): void
    {
        $positivo = $this->prodotto('Riepilogo positivo', [
            'product_min_stock' => 1,
            'purchase_price'    => 3,
        ]);
        $negativo = $this->prodotto('Riepilogo negativo', ['purchase_price' => 10]);

        $this->movimento($positivo, '2026-01-10', 'carico', 10);
        $this->movimento($positivo, '2026-01-15', 'scarico', 2);
        $this->movimento($negativo, '2026-01-10', 'carico', 1);
        $this->movimento($negativo, '2026-01-15', 'scarico', 4);

        $riepilogo = $this->tool('stock_summary', []);

        $this->assertGreaterThanOrEqual(2, $riepilogo['products_with_movements']);
        $this->assertGreaterThanOrEqual(1, $riepilogo['negative']);
        $this->assertGreaterThanOrEqual(24.0, $riepilogo['total_value']);

        $negativi = array_column($riepilogo['below_minimum'], 'product_name');
        $this->assertContains('Riepilogo negativo', $negativi);
        $this->assertNotContains('Riepilogo positivo', $negativi);
    }

    /** @param array<string, mixed> $extra */
    private function prodotto(string $nome, array $extra = []): int
    {
        $this->testDb->table('ip_products')->insert($extra + [
            'company_id'   => 1,
            'product_name' => $nome,
            'product_sku'  => 'SKU-' . md5($nome),
        ]);

        return (int) $this->testDb->insertID();
    }

    private function movimento(int $prodotto, string $data, string $tipo, float $quantita): void
    {
        // Come il controller: in tabella la quantità è col segno del movimento.
        $this->testDb->table('ip_stock_movements')->insert([
            'company_id'    => 1,
            'product_id'    => $prodotto,
            'movement_date' => $data,
            'movement_type' => $tipo,
            'quantity'      => \App\Services\StockService::signedQuantity($tipo, $quantita, [], [], $data),
        ]);
    }

    /** Fattura emessa (non bozza) con una riga del prodotto: scarica il magazzino. */
    private function vendita(int $prodotto, string $data, float $quantita): void
    {
        $cliente = $this->testDb->query(
            'SELECT client_id FROM ip_clients WHERE company_id = 1 LIMIT 1'
        )->getRow();

        if ($cliente === null) {
            $this->testDb->table('ip_clients')->insert([
                'company_id' => 1, 'client_name' => 'Cliente magazzino', 'client_active' => 1,
            ]);
            $clientId = (int) $this->testDb->insertID();
        } else {
            $clientId = (int) $cliente->client_id;
        }

        $utente = (int) ($this->testDb->query('SELECT MIN(user_id) AS id FROM ip_users')->getRow()->id ?? 1);
        $gruppo = (int) ($this->testDb->query(
            'SELECT MIN(invoice_group_id) AS id FROM ip_invoice_groups WHERE company_id = 1'
        )->getRow()->id ?? 0);

        if ($gruppo === 0) {
            $gruppo = (int) ($this->testDb->query('SELECT MIN(invoice_group_id) AS id FROM ip_invoice_groups')->getRow()->id ?? 1);
        }

        $this->testDb->table('ip_invoices')->insert([
            'company_id'                => 1,
            'user_id'                   => $utente,
            'client_id'                 => $clientId,
            'invoice_group_id'          => $gruppo,
            'invoice_status_id'         => 2,
            'invoice_date_created'      => $data,
            'invoice_date_due'          => $data,
            'invoice_number'            => 'MCP-' . md5($prodotto . $data),
        ]);
        $fattura = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_items')->insert([
            'invoice_id'       => $fattura,
            'item_product_id'  => $prodotto,
            'item_name'        => 'Vendita di prova',
            'item_quantity'    => $quantita,
            'item_price'       => 1,
            'item_order'       => 1,
        ]);
    }

    /**
     * @param array<string, mixed> $argomenti
     *
     * @return array<string, mixed>
     */
    private function tool(string $nome, array $argomenti): array
    {
        $esito = McpTools::call($nome, $argomenti);

        $this->assertFalse($esito['isError'], $esito['content'][0]['text']);

        $dati = json_decode($esito['content'][0]['text'], true);
        $this->assertIsArray($dati);

        return $dati;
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
