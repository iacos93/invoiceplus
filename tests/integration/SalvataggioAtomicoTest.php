<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Salvataggio, copia, storno e conversione di fatture e preventivi: o vanno a
 * buon fine per intero o non scrivono niente.
 *
 * Testata, righe, importi e numerazione sono scritture separate: un errore a
 * metà lasciava il documento salvato in parte, con totali che non tornavano
 * con le righe.
 *
 * A differenza degli altri test che scrivono, qui non c'è una transazione
 * esterna chiusa con rollback: quella del controller diventerebbe annidata, il
 * suo rollback non toccherebbe il database e il test non vedrebbe la
 * differenza. Le scritture sono vere, e tearDown() toglie i documenti nati
 * dopo l'inizio del test e rimette a posto i contatori delle serie.
 *
 * @internal
 */
final class SalvataggioAtomicoTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $utente = 1;

    private int $ultimaFattura = 0;

    private int $ultimoPreventivo = 0;

    /** @var list<array<string, mixed>> */
    private array $serie = [];

    private ?Closure $guasto = null;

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

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $this->utente           = $this->numero('SELECT MIN(user_id) FROM ip_users') ?: 1;
        $this->ultimaFattura    = $this->numero('SELECT MAX(invoice_id) FROM ip_invoices');
        $this->ultimoPreventivo = $this->numero('SELECT MAX(quote_id) FROM ip_quotes');
        $this->serie            = $this->testDb
            ->query('SELECT invoice_group_id, invoice_group_next_id FROM ip_invoice_groups')
            ->getResultArray();
    }

    protected function tearDown(): void
    {
        $this->ripara();

        if ($this->testDb !== null) {
            while ($this->testDb->transDepth > 0) {
                $this->testDb->transRollback();
            }

            $this->testDb->resetTransStatus();
            $this->pulisci();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    /**
     * I due modi in cui una scrittura può fallire: un errore PHP e una query
     * rifiutata dal database. Il secondo, dentro una transazione, non lancia
     * niente: su PostgreSQL le query successive falliscono a catena, su
     * MariaDB proseguono come se nulla fosse, ed è il controllo sullo stato
     * della transazione a doverlo intercettare.
     *
     * @return iterable<string, array{string}>
     */
    public static function guasti(): iterable
    {
        yield 'eccezione' => ['eccezione'];
        yield 'query rifiutata' => ['query'];
    }

    #[DataProvider('guasti')]
    public function testErroreSulleRigheNonLasciaLaFatturaSalvataAMeta(string $modo): void
    {
        $id     = $this->creaFattura();
        $righe  = $this->righeDiPartenza('/invoices/ajax/save', 'invoice', $id);
        $prima  = $this->fotografia('invoice', $id);
        $token  = $this->token('/invoices/view/' . $id);

        // Testata, uscita dalla bozza (che consuma il progressivo), una riga
        // rimossa, una modificata e due nuove: il guasto arriva sull'ultima.
        $this->rompi('INSERT INTO', 'ip_invoice_items', 2, $modo);

        $risposta = $this->invia('/invoices/ajax/save', [
            'invoice_id'               => $id,
            'invoice_status_id'        => 2,
            'invoice_terms'            => 'Condizioni cambiate',
            'invoice_discount_percent' => '10',
            'deleted_items'            => (string) $righe[1],
            'items'                    => json_encode([
                $this->riga('A modificata', '5') + ['item_id' => $righe[0]],
                $this->riga('C', '1'),
                $this->riga('D', '1'),
            ]),
        ], $token);

        $this->assertAnnullato($risposta, '/invoices/edit/' . $id);
        $this->assertSame($prima, $this->fotografia('invoice', $id));
    }

    /**
     * Il ramo a riga singola scrive la testata e solo dopo scopre che la riga
     * è di un altro documento: il 404 non deve lasciare la testata cambiata.
     */
    public function testRigaEstraneaNonLasciaLaTestataCambiata(): void
    {
        $id     = $this->creaFattura();
        $altra  = $this->creaFattura();
        $riga   = $this->righeDiPartenza('/invoices/ajax/save', 'invoice', $altra)[0];
        $prima  = $this->fotografia('invoice', $id);
        $token  = $this->token('/invoices/view/' . $id);
        $errore = null;

        try {
            $this->invia('/invoices/ajax/save', [
                'invoice_id'    => $id,
                'invoice_terms' => 'Condizioni cambiate',
                'item_id'       => $riga,
                'item_name'     => 'Intrusa',
            ], $token);
        } catch (PageNotFoundException $e) {
            $errore = $e;
        }

        $this->assertNotNull($errore, 'Riga di un altro documento: atteso un 404');
        $this->assertSame(0, $this->testDb->transDepth, 'Transazione rimasta aperta');
        $this->assertSame($prima, $this->fotografia('invoice', $id));
    }

    /** Il salvataggio riuscito resta scritto: la transazione si chiude con il commit. */
    public function testSalvataggioRiuscitoScriveTutto(): void
    {
        $id = $this->creaFattura();
        $this->righeDiPartenza('/invoices/ajax/save', 'invoice', $id);

        $this->assertNotEmpty($_SESSION['alert_success'] ?? null);
        $this->assertEmpty($_SESSION['alert_error'] ?? null);
        $this->assertSame(0, $this->testDb->transDepth, 'Transazione rimasta aperta');

        // Riletto da una connessione nuova: quella del test vedrebbe anche
        // righe scritte e mai confermate.
        $this->resetConnections();
        $this->testDb = \Config\Database::connect();

        $this->assertSame(2, $this->numero('SELECT COUNT(*) FROM ip_invoice_items WHERE invoice_id = ' . $id));
        $this->assertSame(300, $this->numero('SELECT invoice_total FROM ip_invoice_amounts WHERE invoice_id = ' . $id));
    }

    #[DataProvider('guasti')]
    public function testCreazioneConRigheFallitaNonLasciaDocumenti(string $modo): void
    {
        $token = $this->token('/invoices/form_create');
        $prima = $this->conteggi();

        $this->rompi('INSERT INTO', 'ip_invoice_items', 2, $modo);

        $risposta = $this->invia('/invoices/ajax/save', $this->nuovaFattura() + [
            'invoice_status_id' => 2,
            'items'             => json_encode([$this->riga('A', '1'), $this->riga('B', '1')]),
        ], $token);

        $this->assertAnnullato($risposta, '/invoices/form_create');
        $this->assertSame($prima, $this->conteggi());
    }

    #[DataProvider('guasti')]
    public function testCreazioneRapidaFallitaNonLasciaDocumenti(string $modo): void
    {
        $token = $this->token('/invoices/form_create');
        $prima = $this->conteggi();

        // La riga degli importi è la seconda scrittura di InvoiceModel::create().
        $this->rompi('INSERT INTO', 'ip_invoice_amounts', 1, $modo);

        $risposta = $this->invia('/invoices/ajax/create', $this->nuovaFattura() + ['invoice_status_id' => 2], $token);

        $this->assertAnnullato($risposta, '/invoices/form_create');
        $this->assertSame($prima, $this->conteggi());
    }

    #[DataProvider('guasti')]
    public function testErroreSulleRigheNonLasciaIlPreventivoSalvatoAMeta(string $modo): void
    {
        $id    = $this->creaPreventivo();
        $righe = $this->righeDiPartenza('/quotes/ajax/save', 'quote', $id);
        $prima = $this->fotografia('quote', $id);
        $token = $this->token('/quotes/view/' . $id);

        $this->rompi('INSERT INTO', 'ip_quote_items', 2, $modo);

        $risposta = $this->invia('/quotes/ajax/save', [
            'quote_id'           => $id,
            'quote_number'       => '',
            'quote_status_id'    => 2,
            'notes'              => 'Note cambiate',
            'deleted_items'      => (string) $righe[1],
            'items'              => json_encode([
                $this->riga('A modificata', '5') + ['item_id' => $righe[0]],
                $this->riga('C', '1'),
                $this->riga('D', '1'),
            ]),
        ], $token);

        $this->assertAnnullato($risposta, '/quotes/edit/' . $id);
        $this->assertSame($prima, $this->fotografia('quote', $id));
    }

    #[DataProvider('guasti')]
    public function testCreazionePreventivoFallitaNonLasciaDocumenti(string $modo): void
    {
        $token = $this->token('/quotes/form_create');
        $prima = $this->conteggi();

        $this->rompi('INSERT INTO', 'ip_quote_items', 2, $modo);

        $risposta = $this->invia('/quotes/ajax/create', $this->nuovoPreventivo() + [
            'items' => json_encode([$this->riga('A', '1'), $this->riga('B', '1')]),
        ], $token);

        $this->assertAnnullato($risposta, '/quotes/form_create');
        $this->assertSame($prima, $this->conteggi());
    }

    #[DataProvider('guasti')]
    public function testCopiaFatturaFallitaNonLasciaDocumenti(string $modo): void
    {
        $this->assertDuplicazioneAnnullata('invoice', '/invoices/ajax/copy_invoice', $modo);
    }

    #[DataProvider('guasti')]
    public function testNotaDiCreditoFallitaNonLasciaDocumenti(string $modo): void
    {
        $this->assertDuplicazioneAnnullata('invoice', '/invoices/ajax/create_credit', $modo);
    }

    #[DataProvider('guasti')]
    public function testCopiaPreventivoFallitaNonLasciaDocumenti(string $modo): void
    {
        $this->assertDuplicazioneAnnullata('quote', '/quotes/ajax/copy_quote', $modo);
    }

    #[DataProvider('guasti')]
    public function testConversioneInFatturaFallitaNonLasciaDocumenti(string $modo): void
    {
        $this->assertDuplicazioneAnnullata('quote', '/quotes/ajax/quote_to_invoice', $modo, 'invoice');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function duplicazioni(): iterable
    {
        yield 'copia fattura' => ['invoice', '/invoices/ajax/copy_invoice', 'invoice'];
        yield 'nota di credito' => ['invoice', '/invoices/ajax/create_credit', 'invoice'];
        yield 'copia preventivo' => ['quote', '/quotes/ajax/copy_quote', 'quote'];
        yield 'conversione in fattura' => ['quote', '/quotes/ajax/quote_to_invoice', 'invoice'];
    }

    #[DataProvider('duplicazioni')]
    public function testDuplicazioneRiuscitaScriveTutto(string $origine, string $url, string $nato): void
    {
        $id = $origine === 'invoice' ? $this->creaFattura() : $this->creaPreventivo();
        $this->righeDiPartenza("/{$origine}s/ajax/save", $origine, $id);

        $risposta  = $this->invia($url, [$origine . '_id' => $id], $this->token("/{$origine}s/view/{$id}"));
        $posizione = (string) $risposta?->response()->getHeaderLine('Location');

        $this->assertStringContainsString("/{$nato}s/view/", $posizione);
        $this->assertNotEmpty($_SESSION['alert_success'] ?? null);
        $this->assertSame(0, $this->testDb->transDepth, 'Transazione rimasta aperta');

        $nuovo = (int) basename((string) parse_url($posizione, PHP_URL_PATH));

        // Riletto da una connessione nuova, come per il salvataggio.
        $this->resetConnections();
        $this->testDb = \Config\Database::connect();

        $this->assertSame(2, $this->numero("SELECT COUNT(*) FROM ip_{$nato}_items WHERE {$nato}_id = {$nuovo}"));
        $this->assertSame(
            str_ends_with($url, 'create_credit') ? -300 : 300,
            $this->numero("SELECT {$nato}_total FROM ip_{$nato}_amounts WHERE {$nato}_id = {$nuovo}")
        );
    }

    // -----------------------------------------------------------------
    // Guasto
    // -----------------------------------------------------------------

    /**
     * Fa fallire il salvataggio subito dopo l'ennesima scrittura che
     * corrisponde: passa dalle richieste vere, senza model finti, e vale per
     * entrambi i motori.
     */
    private function rompi(string $verbo, string $tabella, int $occorrenza, string $modo): void
    {
        $viste  = 0;
        $schema = '/^\s*' . $verbo . '\s+\W?' . $tabella . '\b/i';

        $this->guasto = function ($query) use (&$viste, $schema, $occorrenza, $modo): void {
            if (! preg_match($schema, (string) $query) || ++$viste !== $occorrenza) {
                return;
            }

            if ($modo === 'eccezione') {
                throw new \RuntimeException('Guasto forzato dal test');
            }

            $this->testDb->query('SELECT * FROM tabella_che_non_esiste');
        };

        Events::on('DBQuery', $this->guasto);
    }

    private function ripara(): void
    {
        if ($this->guasto !== null) {
            Events::removeListener('DBQuery', $this->guasto);
            $this->guasto = null;
        }
    }

    /**
     * Un documento nato da un altro (copia, storno, conversione): il guasto
     * arriva sulla seconda riga, quando testata, importi, numero e una riga
     * sono già scritti. Non deve restare niente, e la sorgente va lasciata
     * com'era.
     */
    private function assertDuplicazioneAnnullata(string $origine, string $url, string $modo, ?string $nato = null): void
    {
        $nato ??= $origine;

        $id = $origine === 'invoice' ? $this->creaFattura() : $this->creaPreventivo();
        $this->righeDiPartenza("/{$origine}s/ajax/save", $origine, $id);

        $fotografia = $this->fotografia($origine, $id);
        $conteggi   = $this->conteggi();
        $token      = $this->token("/{$origine}s/view/{$id}");

        $this->rompi('INSERT INTO', "ip_{$nato}_items", 2, $modo);

        $risposta = $this->invia($url, [$origine . '_id' => $id], $token);

        $this->assertAnnullato($risposta, "/{$origine}s/view/{$id}");
        $this->assertSame($conteggi, $this->conteggi());
        $this->assertSame($fotografia, $this->fotografia($origine, $id));
    }

    private function assertAnnullato(?TestResponse $risposta, string $ritorno): void
    {
        $this->assertNotNull($risposta, 'L\'errore è arrivato fino all\'utente come pagina di errore');
        $this->assertStringContainsString($ritorno, $risposta->response()->getHeaderLine('Location'));
        $this->assertNotEmpty($_SESSION['alert_error'] ?? null, 'Manca il messaggio di errore');
        $this->assertEmpty($_SESSION['alert_success'] ?? null, 'Messaggio di successo su un salvataggio fallito');
        $this->assertSame(0, $this->testDb->transDepth, 'Transazione rimasta aperta');
        $this->assertTrue($this->testDb->transStatus(), 'Lo stato fallito si trascina sulle transazioni successive');
    }

    // -----------------------------------------------------------------
    // Aiuti
    // -----------------------------------------------------------------

    /**
     * POST con il token già letto. Un'eccezione che esce dal controller torna
     * come risposta mancante, così il test arriva comunque a controllare che
     * cosa è rimasto scritto.
     *
     * @param array<string, mixed> $dati
     */
    private function invia(string $url, array $dati, string $token): ?TestResponse
    {
        try {
            return $this->withSession($this->sessione())
                ->post($url, $dati + ['csrf_test_name' => $token]);
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return null;
        } finally {
            $this->ripara();
        }
    }

    private function token(string $pagina): string
    {
        $html = (string) $this->withSession($this->sessione())->get($pagina)->response()->getBody();

        $this->assertSame(
            1,
            preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"|value="([^"]+)"[^>]*name="csrf_test_name"/', $html, $trovato),
            "Nessun token CSRF nella pagina {$pagina}"
        );

        return $trovato[1] !== '' ? $trovato[1] : $trovato[2];
    }

    /** @return array<string, mixed> */
    private function nuovaFattura(): array
    {
        return [
            'client_id'            => $this->cliente(),
            'invoice_date_created' => date('Y-m-d'),
            'invoice_group_id'     => $this->gruppo(),
        ];
    }

    /** @return array<string, mixed> */
    private function nuovoPreventivo(): array
    {
        return [
            'client_id'          => $this->cliente(),
            'quote_date_created' => date('Y-m-d'),
            'invoice_group_id'   => $this->gruppo(),
        ];
    }

    private function creaFattura(): int
    {
        return $this->crea('/invoices/ajax/create', $this->nuovaFattura(), '/invoices/form_create');
    }

    private function creaPreventivo(): int
    {
        return $this->crea('/quotes/ajax/create', $this->nuovoPreventivo(), '/quotes/form_create');
    }

    /** @param array<string, mixed> $dati */
    private function crea(string $url, array $dati, string $modulo): int
    {
        $risposta  = $this->invia($url, $dati, $this->token($modulo));
        $posizione = (string) $risposta?->response()->getHeaderLine('Location');

        $this->assertStringContainsString('/view/', $posizione, 'Creazione del documento di partenza non riuscita');

        return (int) basename((string) parse_url($posizione, PHP_URL_PATH));
    }

    /**
     * Salva due righe sul documento e ne torna gli id.
     *
     * @return list<int>
     */
    private function righeDiPartenza(string $url, string $tipo, int $id): array
    {
        $this->invia($url, [
            $tipo . '_id' => $id,
            'items'       => json_encode([$this->riga('A', '2'), $this->riga('B', '1')]),
        ], $this->token('/' . $tipo . 's/view/' . $id));

        $righe = $this->testDb
            ->query("SELECT item_id FROM ip_{$tipo}_items WHERE {$tipo}_id = {$id} ORDER BY item_id")
            ->getResultArray();

        $this->assertCount(2, $righe, 'Righe di partenza non salvate');

        return array_map(static fn (array $r): int => (int) $r['item_id'], $righe);
    }

    /** @return array<string, mixed> */
    private function riga(string $nome, string $quantita): array
    {
        return [
            'item_name'        => $nome,
            'item_quantity'    => $quantita,
            'item_price'       => '100',
            'item_tax_rate_id' => 0,
        ];
    }

    /**
     * Tutto ciò che un salvataggio può toccare: testata, righe, importi e
     * contatori delle serie.
     *
     * @return array<string, mixed>
     */
    private function fotografia(string $tipo, int $id): array
    {
        $leggi = fn (string $sql): array => $this->testDb->query($sql)->getResultArray();

        return [
            'testata' => $leggi("SELECT * FROM ip_{$tipo}s WHERE {$tipo}_id = {$id}"),
            'righe'   => $leggi("SELECT * FROM ip_{$tipo}_items WHERE {$tipo}_id = {$id} ORDER BY item_id"),
            'importi' => $leggi("SELECT * FROM ip_{$tipo}_amounts WHERE {$tipo}_id = {$id}"),
            'serie'   => $leggi('SELECT invoice_group_id, invoice_group_next_id FROM ip_invoice_groups ORDER BY invoice_group_id'),
        ];
    }

    /** @return array<string, mixed> */
    private function conteggi(): array
    {
        $conteggi = [];

        foreach ([
            'ip_invoices', 'ip_invoice_items', 'ip_invoice_item_amounts', 'ip_invoice_amounts', 'ip_invoice_tax_rates',
            'ip_quotes', 'ip_quote_items', 'ip_quote_item_amounts', 'ip_quote_amounts', 'ip_quote_tax_rates',
        ] as $tabella) {
            $conteggi[$tabella] = $this->numero('SELECT COUNT(*) FROM ' . $tabella);
        }

        $conteggi['serie'] = $this->testDb
            ->query('SELECT invoice_group_id, invoice_group_next_id FROM ip_invoice_groups ORDER BY invoice_group_id')
            ->getResultArray();

        return $conteggi;
    }

    private function pulisci(): void
    {
        foreach (['invoice' => $this->ultimaFattura, 'quote' => $this->ultimoPreventivo] as $tipo => $ultimo) {
            $righe = array_column(
                $this->testDb->table("ip_{$tipo}_items")->select('item_id')->where("{$tipo}_id >", $ultimo)->get()->getResultArray(),
                'item_id'
            );

            if ($righe !== []) {
                $this->testDb->table("ip_{$tipo}_item_amounts")->whereIn('item_id', $righe)->delete();
            }

            foreach (['items', 'amounts', 'tax_rates', 'custom'] as $figlia) {
                $this->testDb->table("ip_{$tipo}_{$figlia}")->where("{$tipo}_id >", $ultimo)->delete();
            }

            $this->testDb->table("ip_{$tipo}s")->where("{$tipo}_id >", $ultimo)->delete();
        }

        foreach ($this->serie as $serie) {
            $this->testDb->table('ip_invoice_groups')
                ->where('invoice_group_id', $serie['invoice_group_id'])
                ->update(['invoice_group_next_id' => $serie['invoice_group_next_id']]);
        }
    }

    private function cliente(): int
    {
        return $this->numero(
            'SELECT MIN(client_id) FROM ip_clients
             WHERE company_id = 1 AND COALESCE(client_default_tax_rate_id, 0) = 0'
        );
    }

    private function gruppo(): int
    {
        return $this->numero('SELECT MIN(invoice_group_id) FROM ip_invoice_groups WHERE company_id = 1');
    }

    private function numero(string $sql): int
    {
        $row = (array) $this->testDb->query($sql)->getRow();

        return (int) array_values($row)[0];
    }

    /** @return array<string, mixed> */
    private function sessione(): array
    {
        return [
            'user_id'           => $this->utente,
            'user_type'         => 1,
            'user_name'         => 'Admin',
            'active_company_id' => 1,
        ];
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
