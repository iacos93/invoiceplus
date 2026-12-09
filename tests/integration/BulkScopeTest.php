<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * Selezione di tutte le righe filtrate nelle quattro liste.
 *
 * Le caselle conoscono una pagina; con «tutte» l'azione di gruppo deve agire
 * sull'elenco che i filtri lasciano vedere, dirlo nella barra e chiederlo
 * nella conferma. Qui si verifica il contratto del markup — conti, filtri che
 * viaggiano col modulo — e, per ogni lista, che il POST con scope=all tocchi
 * anche le righe fuori pagina e non quelle che i filtri escludono.
 *
 * Le righe di prova stanno in due anni che nessun dato reale usa, e la pagina
 * è portata a una riga sola perché «fuori pagina» abbia un senso.
 *
 * @internal
 */
final class BulkScopeTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private const ANNO = 2199;

    private const ALTRO_ANNO = 2198;

    // $testDb e non $db: CIUnitTestCase dichiara già $db senza tipo.
    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var list<int> */
    private array $fatture = [];

    /** @var list<int> */
    private array $altreFatture = [];

    /** @var list<int> */
    private array $preventivi = [];

    /** @var list<int> */
    private array $altriPreventivi = [];

    /** @var list<int> */
    private array $spese = [];

    /** @var list<int> */
    private array $altreSpese = [];

    private int $cliente = 0;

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
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $this->resetSettingsCache();

        $_SESSION['active_company_id'] = 1;

        $this->testDb->table('ip_clients')->insert(['client_name' => 'Cliente Prova Scope']);
        $this->cliente = (int) $this->testDb->insertID();

        $this->fatture[]      = $this->creaFattura('SCOPE-1', self::ANNO);
        $this->fatture[]      = $this->creaFattura('SCOPE-2', self::ANNO);
        $this->fatture[]      = $this->creaFattura('SCOPE-3', self::ANNO);
        $this->altreFatture[] = $this->creaFattura('SCOPE-VECCHIA', self::ALTRO_ANNO);

        $this->preventivi[]     = $this->creaPreventivo('PSCOPE-1', self::ANNO);
        $this->preventivi[]     = $this->creaPreventivo('PSCOPE-2', self::ANNO);
        $this->altriPreventivi[] = $this->creaPreventivo('PSCOPE-VECCHIO', self::ALTRO_ANNO);

        $this->spese[]     = $this->creaSpesa('SSCOPE-1', self::ANNO);
        $this->spese[]     = $this->creaSpesa('SSCOPE-2', self::ANNO);
        $this->altreSpese[] = $this->creaSpesa('SSCOPE-VECCHIA', self::ALTRO_ANNO);

        $this->creaPagamento($this->fatture[0], self::ANNO);
        $this->creaPagamento($this->fatture[1], self::ANNO);
        $this->creaPagamento($this->altreFatture[0], self::ALTRO_ANNO);

        // Una riga per pagina: tre righe filtrate bastano a lasciarne fuori due.
        $this->testDb->table('ip_settings')->where('setting_key', 'default_list_limit')->delete();
        $this->testDb->table('ip_settings')->insert(['setting_key' => 'default_list_limit', 'setting_value' => '1']);
        $this->resetSettingsCache();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $fatture = [...$this->fatture, ...$this->altreFatture];

            $this->testDb->table('ip_payments')->whereIn('invoice_id', $this->elenco($fatture))->delete();
            $this->testDb->table('ip_invoice_amounts')->whereIn('invoice_id', $this->elenco($fatture))->delete();
            $this->testDb->table('ip_invoices')->whereIn('invoice_id', $this->elenco($fatture))->delete();

            $preventivi = [...$this->preventivi, ...$this->altriPreventivi];

            $this->testDb->table('ip_quote_amounts')->whereIn('quote_id', $this->elenco($preventivi))->delete();
            $this->testDb->table('ip_quotes')->whereIn('quote_id', $this->elenco($preventivi))->delete();

            $this->testDb->table('ip_expenses')->whereIn('expense_id', $this->elenco([...$this->spese, ...$this->altreSpese]))->delete();

            if ($this->cliente > 0) {
                $this->testDb->table('ip_clients')->where('client_id', $this->cliente)->delete();
            }

            $this->testDb->close();
        }

        if ($this->testDb !== null) {
            $this->testDb->table('ip_settings')->where('setting_key', 'default_list_limit')->delete();
            $this->resetSettingsCache();
        }

        config('Database')->tests = $this->originalTests;

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testLaBarraDiceQuanteRigheRestanoFuoriDallaPagina(): void
    {
        $html = $this->apri('/invoices/status/all?year=' . self::ANNO);

        $this->assertStringContainsString('data-total="3"', $html, 'Il totale è quello dell\'elenco filtrato, non della pagina');
        $this->assertStringContainsString('data-page="1"', $html, 'La pagina mostra una riga sola');
        // Il testo è un modello col numero dentro: lo riempie lo script, così
        // la cifra resta quella del server. Il testo tradotto in sé lo
        // verificano le altre prove sulle lingue; qui conta che manchi il
        // numero scritto a mano.
        // esc(.., 'attr') scrive gli spazi e i segnaposto come entità: il
        // browser li rilegge, i test devono guardarli decodificati.
        $decodificato = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertMatchesRegularExpression(
            '/data-template-all="[^"]*%d[^"]*"/',
            $decodificato,
            'La barra deve offrire esplicitamente la selezione di tutto l\'elenco filtrato'
        );
        $this->assertStringContainsString(
            'name="scope" id="ip-bulk-scope-input" value="page"',
            $html,
            'Lo scope parte dalla pagina finché non lo si cambia'
        );
        $this->assertMatchesRegularExpression(
            '/data-template-confirm="[^"]*%d[^"]*%d[^"]*"/',
            $decodificato,
            'La conferma deve poter dire quante righe sono in tutto e quante fuori pagina'
        );
        // Lo stato nella lista è un segmento dell'indirizzo: nel modulo deve
        // viaggiare come campo, o il controller non saprebbe quale elenco
        // rileggere.
        $this->assertStringContainsString('name="status" value="all"', $html);
    }

    public function testConTutteLeFattureCambianoAncheQuelleFuoriPagina(): void
    {
        $this->invia('/invoices/bulk', [
            'bulk_action' => 'favourite_on',
            'scope'       => 'all',
            'status'      => 'all',
            'year'        => (string) self::ANNO,
        ], '/invoices/status/all?year=' . self::ANNO);

        foreach ($this->fatture as $id) {
            $this->assertTrue(
                $this->booleano('ip_invoices', 'invoice_id', $id, 'invoice_is_favourite'),
                "La fattura {$id} è fuori pagina ma doveva essere toccata"
            );
        }

        $this->assertFalse(
            $this->booleano('ip_invoices', 'invoice_id', $this->altreFatture[0], 'invoice_is_favourite'),
            'La fattura di un altro anno è fuori dai filtri: non va toccata'
        );
    }

    public function testSenzaTutteRestaLaSelezioneDellaPagina(): void
    {
        $this->invia('/invoices/bulk', [
            'bulk_action' => 'favourite_on',
            'ids'         => [(string) $this->fatture[0]],
            'year'        => (string) self::ANNO,
        ], '/invoices/status/all?year=' . self::ANNO);

        $this->assertTrue($this->booleano('ip_invoices', 'invoice_id', $this->fatture[0], 'invoice_is_favourite'));

        foreach ([$this->fatture[1], $this->fatture[2]] as $id) {
            $this->assertFalse(
                $this->booleano('ip_invoices', 'invoice_id', $id, 'invoice_is_favourite'),
                'Senza scope=all si agisce solo su ciò che è stato spuntato'
            );
        }
    }

    public function testConTutteIPreventiviCambianoAncheQuelliFuoriPagina(): void
    {
        $this->invia('/quotes/bulk', [
            'bulk_action' => 'favourite_on',
            'scope'       => 'all',
            'status'      => 'all',
            'year'        => (string) self::ANNO,
        ], '/quotes/status/all?year=' . self::ANNO);

        foreach ($this->preventivi as $id) {
            $this->assertTrue(
                $this->booleano('ip_quotes', 'quote_id', $id, 'quote_is_favourite'),
                "Il preventivo {$id} è fuori pagina ma doveva essere toccato"
            );
        }

        $this->assertFalse(
            $this->booleano('ip_quotes', 'quote_id', $this->altriPreventivi[0], 'quote_is_favourite'),
            'Il preventivo di un altro anno resta fuori'
        );
    }

    public function testConTutteLeSpeseSegnaPagatoAncheFuoriPagina(): void
    {
        $this->invia('/expenses/bulk', [
            'bulk_action' => 'mark_paid',
            'scope'       => 'all',
            'year'        => (string) self::ANNO,
        ], '/expenses?year=' . self::ANNO);

        foreach ($this->spese as $id) {
            $this->assertSame(
                61.0,
                $this->numero('ip_expenses', 'expense_id', $id, 'expense_paid'),
                "La spesa {$id} doveva risultare pagata"
            );
        }

        $this->assertSame(
            0.0,
            $this->numero('ip_expenses', 'expense_id', $this->altreSpese[0], 'expense_paid'),
            'La spesa di un altro anno resta com\'era'
        );
    }

    /**
     * Il filtro magazzino viaggia col modulo come gli altri: «tutte» con
     * «Da caricare» acceso tocca solo le spese con righe da abbinare.
     */
    public function testConTutteEDaCaricareSegnaPagatoSoloQuelleDaCaricare(): void
    {
        $this->testDb->table('ip_expenses')->where('expense_id', $this->spese[1])->update(['expense_stock_pending' => 2]);

        $this->invia('/expenses/bulk', [
            'bulk_action' => 'mark_paid',
            'scope'       => 'all',
            'year'        => (string) self::ANNO,
            'stock'       => 'pending',
        ], '/expenses?year=' . self::ANNO . '&stock=pending');

        $this->assertSame(61.0, $this->numero('ip_expenses', 'expense_id', $this->spese[1], 'expense_paid'), 'La spesa da caricare doveva risultare pagata');
        $this->assertSame(0.0, $this->numero('ip_expenses', 'expense_id', $this->spese[0], 'expense_paid'), 'Una spesa senza righe da caricare resta com\'era');
    }

    /**
     * La lista filtrata mostra solo le spese da caricare, con il rimando al
     * carico nella colonna Stato e non più sotto il numero; i totali del
     * periodo seguono lo stesso filtro.
     */
    public function testIlFiltroDaCaricareMostraSoloLeSpeseDaCaricare(): void
    {
        $this->testDb->table('ip_expenses')->where('expense_id', $this->spese[1])->update(['expense_stock_pending' => 2]);

        $html = $this->apri('/expenses?year=' . self::ANNO . '&stock=pending&per_page=100');

        $this->assertStringContainsString('SSCOPE-2', $html);
        $this->assertStringNotContainsString('SSCOPE-1', $html, 'Una spesa senza righe da caricare non doveva comparire');
        $this->assertMatchesRegularExpression(
            '#<td data-cell="status".*?class="ip-expense-stock" href="[^"]*stock/receive/' . $this->spese[1] . '"#s',
            $html,
            'Il rimando al carico doveva stare nella colonna Stato'
        );
        $this->assertStringNotContainsString('ip-num-tags', $html, 'Sotto il numero non devono più esserci segni');

        $totali = (new \App\Models\ExpenseModel())->getPeriodTotals(self::ANNO, 0, '', '', 'pending');
        $this->assertSame(1, $totali['count']);
    }

    /**
     * L'XLS delle spese contiene le righe che la lista mostra: con Stato e
     * Magazzino accesi usciva anche quello che i due filtri escludevano.
     */
    public function testLEsportazioneSpeseRispettaStatoEMagazzino(): void
    {
        $this->testDb->table('ip_expenses')->where('expense_id', $this->spese[0])->update(['expense_paid' => 61.00]);
        $this->testDb->table('ip_expenses')->where('expense_id', $this->spese[1])->update(['expense_stock_pending' => 2]);

        $daPagare = $this->apri('/exports/expenses?year=' . self::ANNO . '&paid=open');
        $this->assertStringContainsString('SSCOPE-2', $daPagare);
        $this->assertStringNotContainsString('SSCOPE-1', $daPagare, 'Una spesa pagata non doveva uscire fra quelle da pagare');

        $pagate = $this->apri('/exports/expenses?year=' . self::ANNO . '&paid=paid');
        $this->assertStringContainsString('SSCOPE-1', $pagate);
        $this->assertStringNotContainsString('SSCOPE-2', $pagate);

        $daCaricare = $this->apri('/exports/expenses?year=' . self::ANNO . '&stock=pending');
        $this->assertStringContainsString('SSCOPE-2', $daCaricare);
        $this->assertStringNotContainsString('SSCOPE-1', $daCaricare, 'Una spesa senza righe da caricare non doveva uscire');

        // Senza filtri, il periodo intero.
        $tutte = $this->apri('/exports/expenses?year=' . self::ANNO);
        $this->assertStringContainsString('SSCOPE-1', $tutte);
        $this->assertStringContainsString('SSCOPE-2', $tutte);
    }

    public function testIlLinkDiEsportazionePortaStatoEMagazzino(): void
    {
        $this->testDb->table('ip_expenses')->where('expense_id', $this->spese[1])->update(['expense_stock_pending' => 2]);

        $html = $this->apri('/expenses?year=' . self::ANNO . '&paid=open&stock=pending');

        // L'indirizzo è nell'attributo, codificato: lo si legge decodificato.
        $this->assertSame(1, preg_match('#<div class="ip-list-export"[^>]*>\s*<a[^>]*href="([^"]+)"#', $html, $m), 'Manca il link di esportazione');
        $href = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString('exports/expenses?year=' . self::ANNO, $href);
        $this->assertStringContainsString('paid=open', $href);
        $this->assertStringContainsString('stock=pending', $href);
    }

    /**
     * L'XLS esce nell'ordine della lista: la colonna e il verso scelti
     * viaggiano nel link e l'esportazione li applica alla stessa query.
     */
    public function testLEsportazioneSpeseSegueLOrdinamentoDellaLista(): void
    {
        $crescente = $this->apri('/exports/expenses?year=' . self::ANNO . '&sort=number&dir=asc');
        $this->assertLessThan(strpos($crescente, 'SSCOPE-2'), strpos($crescente, 'SSCOPE-1'), 'Per numero crescente SSCOPE-1 viene prima');

        $decrescente = $this->apri('/exports/expenses?year=' . self::ANNO . '&sort=number&dir=desc');
        $this->assertLessThan(strpos($decrescente, 'SSCOPE-1'), strpos($decrescente, 'SSCOPE-2'), 'Per numero decrescente SSCOPE-2 viene prima');

        $html = $this->apri('/expenses?year=' . self::ANNO . '&sort=number&dir=asc');
        $this->assertSame(1, preg_match('#<div class="ip-list-export"[^>]*>\s*<a[^>]*href="([^"]+)"#', $html, $m), 'Manca il link di esportazione');
        $href = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('sort=number', $href);
        $this->assertStringContainsString('dir=asc', $href);
    }

    public function testConTutteIPagamentiCancellaAncheFuoriPagina(): void
    {
        $this->invia('/payments/bulk', [
            'bulk_action' => 'delete',
            'scope'       => 'all',
            'year'        => (string) self::ANNO,
        ], '/payments?year=' . self::ANNO);

        $this->assertSame(0, $this->pagamentiDi($this->fatture[0]), 'Il primo incasso del periodo doveva sparire');
        $this->assertSame(0, $this->pagamentiDi($this->fatture[1]), 'Il secondo incasso del periodo doveva sparire');
        $this->assertSame(1, $this->pagamentiDi($this->altreFatture[0]), 'L\'incasso dell\'altro anno resta');
    }

    private function creaFattura(string $numero, int $anno): int
    {
        $this->testDb->table('ip_invoices')->insert([
            'user_id'              => 1,
            'client_id'            => $this->cliente,
            'invoice_group_id'     => 1,
            'invoice_status_id'    => 2,
            'invoice_date_created' => $anno . '-05-01',
            'invoice_date_due'     => $anno . '-06-01',
            'invoice_number'       => $numero,
            'invoice_url_key'      => md5($numero . $anno),
            'company_id'           => 1,
        ]);

        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_amounts')->insert([
            'invoice_id'            => $id,
            'invoice_item_subtotal' => 100.00,
            'invoice_total'         => 122.00,
            'invoice_paid'          => 0.00,
            'invoice_balance'       => 122.00,
        ]);

        return $id;
    }

    private function creaPreventivo(string $numero, int $anno): int
    {
        $this->testDb->table('ip_quotes')->insert([
            'user_id'            => 1,
            'client_id'          => $this->cliente,
            'invoice_group_id'   => 1,
            'quote_status_id'    => 1,
            'quote_date_created' => $anno . '-05-01',
            'quote_date_expires' => $anno . '-06-01',
            'quote_number'       => $numero,
            'quote_url_key'      => md5('q' . $numero . $anno),
            'company_id'         => 1,
        ]);

        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_quote_amounts')->insert([
            'quote_id'            => $id,
            'quote_item_subtotal' => 100.00,
            'quote_total'         => 122.00,
        ]);

        return $id;
    }

    private function creaSpesa(string $numero, int $anno): int
    {
        $this->testDb->table('ip_expenses')->insert([
            'expense_date'   => $anno . '-05-03',
            'supplier_name'  => 'Fornitore ' . $numero,
            'expense_number' => $numero,
            'expense_amount' => 50.00,
            'expense_tax'    => 11.00,
            'expense_total'  => 61.00,
            'expense_paid'   => 0.00,
            'company_id'     => 1,
        ]);

        return (int) $this->testDb->insertID();
    }

    private function creaPagamento(int $fattura, int $anno): void
    {
        $this->testDb->table('ip_payments')->insert([
            'invoice_id'     => $fattura,
            'payment_date'   => $anno . '-05-10',
            'payment_amount' => 10.00,
        ]);
    }

    private function pagamentiDi(int $fattura): int
    {
        return $this->testDb->table('ip_payments')->where('invoice_id', $fattura)->countAllResults();
    }

    private function booleano(string $tabella, string $chiave, int $id, string $colonna): bool
    {
        $row = (array) $this->testDb->table($tabella)->where($chiave, $id)->get()->getRowArray();

        // Postgre restituisce 't'/'f': non tutto ciò che non è vuoto è vero.
        return in_array($row[$colonna] ?? false, [true, 1, '1', 't', 'true'], true);
    }

    private function numero(string $tabella, string $chiave, int $id, string $colonna): float
    {
        $row = (array) $this->testDb->table($tabella)->where($chiave, $id)->get()->getRowArray();

        return (float) ($row[$colonna] ?? 0);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function elenco(array $ids): array
    {
        return $ids === [] ? [0] : $ids;
    }

    private function apri(string $url): string
    {
        return (string) $this->withSession($this->sessione())
            ->get($url)
            ->response()
            ->getBody();
    }

    /**
     * POST con un token CSRF vero, preso dalla pagina che contiene il modulo:
     * il flusso passa dai filtri reali, non da una protezione spenta.
     *
     * @param array<string, mixed> $dati
     */
    private function invia(string $url, array $dati, string $pagina): TestResponse
    {
        $html = $this->apri($pagina);

        $this->assertMatchesRegularExpression('/name="csrf_test_name"[^>]*value="([^"]+)"/', $html, 'Nessun token CSRF nella pagina ' . $pagina);

        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $html, $trovato);

        return $this->withSession($this->sessione())->post($url, $dati + ['csrf_test_name' => $trovato[1]]);
    }

    /** @return array<string, mixed> */
    private function sessione(): array
    {
        return [
            'user_id'           => 1,
            'user_type'         => 1,
            'user_name'         => 'Prova',
            'user_email'        => 'prova@example.test',
            'user_company_id'   => 1,
            'active_company_id' => 1,
        ];
    }

    private function resetSettingsCache(): void
    {
        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);
    }

    private function restoreConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }

    private function resetConnections(): void
    {
        $this->restoreConnections();
    }
}
