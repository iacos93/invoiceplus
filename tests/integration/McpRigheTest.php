<?php

use App\Libraries\Mcp\McpTools;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * create_invoice e create_quote del server MCP: i campi dichiarati dallo
 * schema delle righe devono arrivare sulla riga con il valore passato.
 *
 * Le scritture sono vere (McpTools apre la propria transazione) e tearDown()
 * toglie ciò che è nato durante il test.
 *
 * @internal
 */
final class McpRigheTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var array<string, int> ultimo id presente prima del test, per tabella */
    private array $ultimi = [];

    /** @var list<array<string, mixed>> */
    private array $serie = [];

    private int $cliente = 0;

    /** @var array<string, string> separatori presenti prima del test */
    private array $separatori = [];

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
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->testDb = null;
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        foreach (['ip_invoices' => 'invoice_id', 'ip_quotes' => 'quote_id', 'ip_clients' => 'client_id'] as $tabella => $chiave) {
            $this->ultimi[$tabella] = $this->numero("SELECT MAX({$chiave}) FROM {$tabella}");
        }

        $this->serie = $this->testDb
            ->query('SELECT invoice_group_id, invoice_group_next_id FROM ip_invoice_groups')
            ->getResultArray();

        // I separatori italiani sono il caso che conta: con il punto per le
        // migliaia un importo letto come testo perde la virgola decimale.
        $this->svuotaCacheImpostazioni();
        $impostazioni = new SettingModel();

        foreach (['decimal_point' => ',', 'thousands_separator' => '.'] as $chiave => $valore) {
            $this->separatori[$chiave] = (string) $impostazioni->setting($chiave, $valore);
            $impostazioni->setSetting($chiave, $valore);
        }

        $_SESSION = ['active_company_id' => 1];

        $this->testDb->table('ip_clients')->insert([
            'company_id' => 1, 'client_name' => 'Cliente di prova MCP', 'client_active' => 1,
            'client_date_created' => date('Y-m-d H:i:s'), 'client_date_modified' => date('Y-m-d H:i:s'),
        ]);
        $this->cliente = (int) $this->testDb->insertID();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $this->pulisci();

            foreach ($this->separatori as $chiave => $valore) {
                (new SettingModel())->setSetting($chiave, $valore);
            }

            $this->svuotaCacheImpostazioni();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function documenti(): array
    {
        return ['fattura' => ['invoice'], 'preventivo' => ['quote']];
    }

    #[DataProvider('documenti')]
    public function testICampiDelloSchemaArrivanoSullaRiga(string $tipo): void
    {
        $aliquota = $this->numero('SELECT MIN(tax_rate_id) FROM ip_tax_rates WHERE tax_rate_percent = 0');
        $id       = $this->crea($tipo, [
            [
                'item_name'             => 'Prima',
                'item_description'      => 'Note della prima',
                'item_quantity'         => 2.5,
                'item_price'            => 100.5,
                'item_tax_rate_id'      => $aliquota,
                'item_discount_percent' => 12.5,
            ],
            ['item_name' => 'Seconda', 'item_price' => 10.25, 'item_discount_amount' => 0.25],
        ]);

        [$prima, $seconda] = $this->righe($tipo, $id);

        $this->assertSame('Note della prima', $prima['item_description']);
        $this->assertSame($aliquota, (int) $prima['item_tax_rate_id']);
        $this->assertEqualsWithDelta(2.5, (float) $prima['item_quantity'], 0.001);
        $this->assertEqualsWithDelta(100.5, (float) $prima['item_price'], 0.001);
        $this->assertEqualsWithDelta(12.5, (float) $prima['item_discount_percent'], 0.001);

        // Quantità omessa: lo schema promette 1.
        $this->assertEqualsWithDelta(1.0, (float) $seconda['item_quantity'], 0.001);
        $this->assertEqualsWithDelta(10.25, (float) $seconda['item_price'], 0.001);
        $this->assertEqualsWithDelta(0.25, (float) $seconda['item_discount_amount'], 0.001);

        // 2,5 × 100,50 = 251,25, meno il 12,5% (31,41) = 219,84; più 10,00.
        $totale = (array) $this->testDb->query("SELECT {$tipo}_total AS t FROM ip_{$tipo}_amounts WHERE {$tipo}_id = {$id}")->getRow();
        $this->assertEqualsWithDelta(229.84, (float) $totale['t'], 0.001);
    }

    #[DataProvider('documenti')]
    public function testLeRigheSonoNumerateNellOrdineRicevuto(string $tipo): void
    {
        $id = $this->crea($tipo, [['item_name' => 'A'], ['item_name' => 'B'], ['item_name' => 'C']]);

        $righe = $this->righe($tipo, $id);

        $this->assertSame(['A', 'B', 'C'], array_column($righe, 'item_name'));
        $this->assertSame([1, 2, 3], array_map('intval', array_column($righe, 'item_order')));
    }

    /** Un importo scritto come testo con la virgola resta accettato. */
    public function testLImportoConLaVirgolaVieneNormalizzato(): void
    {
        $id = $this->crea('quote', [['item_name' => 'A', 'item_quantity' => '1', 'item_price' => '1.234,50']]);

        $this->assertEqualsWithDelta(1234.5, (float) $this->righe('quote', $id)[0]['item_price'], 0.001);
    }

    /** @param list<array<string, mixed>> $righe */
    private function crea(string $tipo, array $righe): int
    {
        $esito = McpTools::call("create_{$tipo}", [
            'client_id'        => $this->cliente,
            'invoice_group_id' => $this->numero('SELECT MIN(invoice_group_id) FROM ip_invoice_groups WHERE company_id = 1'),
            'items'            => $righe,
        ]);

        $this->assertFalse($esito['isError'], $esito['content'][0]['text']);

        return (int) json_decode($esito['content'][0]['text'], true)["{$tipo}_id"];
    }

    /** @return list<array<string, mixed>> */
    private function righe(string $tipo, int $id): array
    {
        return $this->testDb
            ->query("SELECT * FROM ip_{$tipo}_items WHERE {$tipo}_id = {$id} ORDER BY item_id")
            ->getResultArray();
    }

    private function numero(string $sql): int
    {
        $row = (array) $this->testDb->query($sql)->getRow();

        return (int) array_values($row)[0];
    }

    private function pulisci(): void
    {
        foreach (['invoice' => 'ip_invoices', 'quote' => 'ip_quotes'] as $tipo => $tabella) {
            $ultimo = $this->ultimi[$tabella];
            $righe  = array_column(
                $this->testDb->table("ip_{$tipo}_items")->select('item_id')->where("{$tipo}_id >", $ultimo)->get()->getResultArray(),
                'item_id'
            );

            if ($righe !== []) {
                $this->testDb->table("ip_{$tipo}_item_amounts")->whereIn('item_id', $righe)->delete();
            }

            foreach (['items', 'amounts', 'tax_rates', 'custom'] as $figlia) {
                $this->testDb->table("ip_{$tipo}_{$figlia}")->where("{$tipo}_id >", $ultimo)->delete();
            }

            $this->testDb->table($tabella)->where("{$tipo}_id >", $ultimo)->delete();
        }

        $this->testDb->table('ip_user_clients')->where('client_id >', $this->ultimi['ip_clients'])->delete();
        $this->testDb->table('ip_clients')->where('client_id >', $this->ultimi['ip_clients'])->delete();

        foreach ($this->serie as $serie) {
            $this->testDb->table('ip_invoice_groups')
                ->where('invoice_group_id', $serie['invoice_group_id'])
                ->update(['invoice_group_next_id' => $serie['invoice_group_next_id']]);
        }
    }

    private function svuotaCacheImpostazioni(): void
    {
        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);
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
