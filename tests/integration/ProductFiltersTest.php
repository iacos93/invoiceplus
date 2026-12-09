<?php

use App\Models\ProductModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * I filtri della testata della lista prodotti (famiglia, unità, imposta)
 * restringono davvero il catalogo, e il taglio sta nella query: il conteggio
 * del pager deve contare le righe filtrate e le pagine devono contenere quelle
 * righe, non le prime della lista intera.
 *
 * Il test crea i propri dati e li toglie alla fine: non dipende da cosa c'è
 * nella copia del database di lavoro. Senza la copia si salta, come gli altri
 * test d'integrazione.
 *
 * @internal
 */
final class ProductFiltersTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var list<int> */
    private array $prodotti = [];

    private ?int $famigliaA = null;
    private ?int $famigliaB = null;
    private ?int $unita = null;
    private ?int $imposta = null;

    protected function setUp(): void
    {
        parent::setUp();

        $config                    = config('Database');
        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            \Config\Database::connect()->query('SELECT 1 FROM ip_products LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();
            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }
    }

    protected function tearDown(): void
    {
        $db = \Config\Database::connect();

        if ($this->prodotti !== []) {
            $db->table('ip_products')->whereIn('product_id', $this->prodotti)->delete();
        }

        foreach (['ip_families' => [$this->famigliaA, $this->famigliaB, 'family_id'], 'ip_units' => [$this->unita, 'unit_id'], 'ip_tax_rates' => [$this->imposta, 'tax_rate_id']] as $tabella => $valori) {
            $chiave = array_pop($valori);

            foreach (array_filter($valori) as $id) {
                $db->table($tabella)->where($chiave, $id)->delete();
            }
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testOgniFiltroRestringeLaLista(): void
    {
        $this->creaCatalogo();

        // Famiglia: le tre righe della famiglia A, e fra queste i tagli più
        // stretti.
        $this->assertCount(3, $this->nomi(['family' => (string) $this->famigliaA]), 'Il filtro famiglia non restringe la lista');
        $this->assertCount(2, $this->nomi(['family' => (string) $this->famigliaA, 'unit' => (string) $this->unita]), 'Famiglia e unità non si combinano');
        $this->assertCount(1, $this->nomi(['family' => (string) $this->famigliaA, 'unit' => 'none']), 'La voce «senza unità» non trova le righe senza unità');

        // Imposta: le tre righe che la portano, in entrambe le famiglie.
        $this->assertCount(3, $this->nomi(['tax' => (string) $this->imposta]), 'Il filtro imposta non restringe la lista');

        // «Senza imposta» non deve prendere le righe con l'imposta.
        $this->assertCount(1, $this->nomi(['family' => (string) $this->famigliaB, 'tax' => 'none']), 'La voce «senza imposta» non trova le righe senza imposta');
    }

    public function testLaPaginazioneContaLeRigheFiltrate(): void
    {
        $this->creaCatalogo();

        $prima = new ProductModel();
        $righe = $prima->getAllWithJoins(2, 1, '', 'asc', ['family' => (string) $this->famigliaA]);

        $this->assertCount(2, $righe, 'La prima pagina non contiene due righe della famiglia scelta');
        $this->assertSame(3, (int) $prima->pager->getTotal('ip_products'), 'Il pager conta la lista intera invece delle righe filtrate');

        $seconda = new ProductModel();
        $righe   = $seconda->getAllWithJoins(2, 2, '', 'asc', ['family' => (string) $this->famigliaA]);

        $this->assertCount(1, $righe, 'La seconda pagina non contiene l\'ultima riga della famiglia scelta');
        $this->assertSame(3, (int) $seconda->pager->getTotal('ip_products'), 'Il pager cambia totale fra le due pagine');

        // Il taglio vale su tutte le pagine: nessuna riga dell'altra famiglia
        // compare dove non deve.
        foreach ([[1, 2], [2, 1]] as [$pagina, $attese]) {
            $modello = new ProductModel();
            $nomi    = array_column($modello->getAllWithJoins(2, $pagina, '', 'asc', ['family' => (string) $this->famigliaA]), 'product_name');

            $this->assertCount($attese, $nomi);
            $this->assertNotContains('Filtro prova B', $nomi, 'Una riga dell\'altra famiglia è finita nella lista filtrata');
        }
    }

    /**
     * I nomi delle righe che il filtro restituisce, per contarle senza
     * dipendere da quanti prodotti ci sono nella copia del database.
     *
     * @param array<string, string> $filtri
     *
     * @return list<string>
     */
    private function nomi(array $filtri): array
    {
        $righe = (new ProductModel())->getAllWithJoins(null, 1, '', 'asc', $filtri);

        return array_column($righe, 'product_name');
    }

    private function creaCatalogo(): void
    {
        $db        = \Config\Database::connect();
        $compagnia = (int) active_company_id();
        $compagnia = $compagnia > 0 ? $compagnia : null;

        $db->table('ip_families')->insert(['family_name' => 'Filtro prova A']);
        $this->famigliaA = (int) $db->insertID();

        $db->table('ip_families')->insert(['family_name' => 'Filtro prova B']);
        $this->famigliaB = (int) $db->insertID();

        $db->table('ip_units')->insert(['unit_name' => 'flt', 'unit_name_plrl' => 'flt', 'unit_type' => 'pezzi']);
        $this->unita = (int) $db->insertID();

        $db->table('ip_tax_rates')->insert(['tax_rate_name' => 'Filtro prova IVA', 'tax_rate_percent' => 22]);
        $this->imposta = (int) $db->insertID();

        // Tre righe nella famiglia A (una senza unità, una senza imposta) e due
        // nella B, così ogni filtro ha qualcosa da escludere e da tenere.
        $righe = [
            ['product_name' => 'Filtro prova A uno', 'family_id' => $this->famigliaA, 'unit_id' => $this->unita, 'tax_rate_id' => $this->imposta],
            ['product_name' => 'Filtro prova A due', 'family_id' => $this->famigliaA, 'unit_id' => $this->unita, 'tax_rate_id' => null],
            ['product_name' => 'Filtro prova A tre', 'family_id' => $this->famigliaA, 'unit_id' => null, 'tax_rate_id' => $this->imposta],
            ['product_name' => 'Filtro prova B', 'family_id' => $this->famigliaB, 'unit_id' => $this->unita, 'tax_rate_id' => $this->imposta],
            ['product_name' => 'Filtro prova B due', 'family_id' => $this->famigliaB, 'unit_id' => null, 'tax_rate_id' => null],
        ];

        foreach ($righe as $riga) {
            $db->table('ip_products')->insert($riga + [
                'product_sku'         => 'FLT',
                'product_description' => 'Riga creata dal test dei filtri.',
                'product_price'       => 10,
                'company_id'          => $compagnia,
            ]);

            $this->prodotti[] = (int) $db->insertID();
        }
    }

    private function resetConnections(): void
    {
        $instances = new ReflectionProperty(\Config\Database::class, 'instances');
        $instances->setValue(null, []);
    }

    private function restoreConnections(): void
    {
        config('Database')->tests = $this->originalTests;
        $this->resetConnections();
    }
}
