<?php

use App\Models\InvoiceModel;
use App\Models\ItemAmountModel;
use App\Models\InvoiceAmountModel;
use App\Models\ItemModel;
use App\Models\SettingModel;
use CodeIgniter\Config\BaseService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Email\Email;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Generazione delle fatture ricorrenti dal cron: ogni ricorrente nasce per
 * intero (fattura, numero, righe, importi, prossima data) o non lascia
 * niente, e il guasto di una non ferma le successive.
 *
 * Come in SalvataggioAtomicoTest le scritture sono vere, senza una
 * transazione esterna che maschererebbe il rollback: tearDown() toglie ciò che
 * è nato durante il test e rimette a posto contatori, impostazioni e
 * ricorrenti già presenti nella copia.
 *
 * @internal
 */
final class RicorrentiAtomicheTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private const CHIAVE = 'chiave-di-prova-ricorrenti';

    private const MITTENTE = 'ricorrenti@example.test';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $ultimaFattura = 0;

    private int $ultimoCliente = 0;

    private int $ultimoMittente = 0;

    /** @var list<array<string, mixed>> */
    private array $serie = [];

    /** @var list<array<string, mixed>> */
    private array $ricorrentiPresenti = [];

    /** @var array<string, string|null> */
    private array $impostazioni = [];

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

        $_SESSION['active_company_id'] = 1;

        $this->ultimaFattura  = $this->numero('SELECT MAX(invoice_id) FROM ip_invoices');
        $this->ultimoCliente  = $this->numero('SELECT MAX(client_id) FROM ip_clients');
        $this->ultimoMittente = $this->numero('SELECT MAX(sender_id) FROM ip_email_senders');
        $this->serie          = $this->testDb
            ->query('SELECT invoice_group_id, invoice_group_next_id FROM ip_invoice_groups')
            ->getResultArray();

        // Le ricorrenti già scadute della copia si mettono da parte: il cron
        // genererebbe anche quelle, e i conteggi non sarebbero più del test.
        $this->ricorrentiPresenti = $this->testDb
            ->query('SELECT invoice_recurring_id, recur_next_date FROM ip_invoices_recurring WHERE recur_next_date IS NOT NULL')
            ->getResultArray();
        $this->testDb->table('ip_invoices_recurring')->where('invoice_recurring_id >', 0)->update(['recur_next_date' => null]);

        $this->imposta('cron_key', self::CHIAVE);
        $this->imposta('automatic_email_on_recur', '0');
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
     * Eccezione PHP o query rifiutata, che dentro una transazione non lancia
     * niente (vedi SalvataggioAtomicoTest).
     *
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function guasti(): iterable
    {
        foreach (['eccezione', 'query'] as $modo) {
            // La seconda scrittura di InvoiceModel::create().
            yield "importi, {$modo}" => [$modo, 'INSERT INTO', 'ip_invoice_amounts', 1];
            // La data è già avanzata, le righe non ci sono ancora.
            yield "prossima data, {$modo}" => [$modo, 'UPDATE', 'ip_invoices_recurring', 1];
            // La copia si ferma a metà: una riga è già scritta.
            yield "seconda riga, {$modo}" => [$modo, 'INSERT INTO', 'ip_invoice_items', 2];
        }
    }

    #[DataProvider('guasti')]
    public function testRicorrenteFallitaNonLasciaNienteELeAltreProseguono(string $modo, string $verbo, string $tabella, int $occorrenza): void
    {
        $guasta = $this->creaRicorrente();
        $sana   = $this->creaRicorrente();
        $oggi   = date('Y-m-d');
        $serie  = $this->progressivo();
        $ultima = $this->numero('SELECT MAX(invoice_id) FROM ip_invoices');

        $this->rompi($verbo, $tabella, $occorrenza, $modo);

        $esito = $this->eseguiCron();

        $this->assertNotNull($esito, 'L\'errore ha interrotto il cron');
        $this->assertStringContainsString('Fatture ricorrenti generate: 1', $esito);
        $this->assertStringContainsString('non riuscite: 1', $esito);
        // cron-runner.sh usa curl -f: senza un codice di errore il giro
        // risultava riuscito anche con una ricorrente persa.
        $this->assertSame(500, $this->ultimoStato);
        $this->assertSame(0, $this->testDb->transDepth, 'Transazione rimasta aperta');
        $this->assertTrue($this->testDb->transStatus(), 'Lo stato fallito si trascina sulle transazioni successive');

        // Riletto da una connessione nuova: solo ciò che è stato confermato.
        $this->riconnetti();

        // Della fallita non resta niente: periodo da rifare, numero non speso.
        $this->assertSame($oggi, $this->prossimaData($guasta));
        $this->assertSame($serie + 1, $this->progressivo());

        $nate = $this->nate($ultima);

        $this->assertCount(1, $nate);
        $this->assertCompleta($nate[0]);
        $this->assertGreaterThan($oggi, $this->prossimaData($sana));
        $this->assertSame(0, $this->numero(
            'SELECT COUNT(*) FROM ip_invoice_items WHERE invoice_id > ' . $ultima . ' AND invoice_id <> ' . $nate[0]
        ), 'Righe orfane della ricorrente fallita');
    }

    /** Il giro dopo riprende la ricorrente fallita, senza saltare il periodo. */
    public function testUnaRigaEsclusaNonPassaNellaFatturaGenerata(): void
    {
        $id     = $this->creaRicorrente();
        $ultima = $this->numero('SELECT MAX(invoice_id) FROM ip_invoices');

        // «B» resta nel modello ma non va nelle fatture generate.
        $this->testDb->table('ip_invoice_items')->where('invoice_id', $id)->where('item_name', 'B')->update(['item_skip_recurring' => 1]);

        $esito = $this->eseguiCron();

        $this->assertStringContainsString('Fatture ricorrenti generate: 1', (string) $esito);

        $nate = $this->nate($ultima);

        $this->assertCount(1, $nate);
        $this->assertSame(1, $this->numero('SELECT COUNT(*) FROM ip_invoice_items WHERE invoice_id = ' . $nate[0]));
        $this->assertSame(100, $this->numero('SELECT invoice_total FROM ip_invoice_amounts WHERE invoice_id = ' . $nate[0]));
        // Il modello non perde la riga.
        $this->assertSame(2, $this->numero('SELECT COUNT(*) FROM ip_invoice_items WHERE invoice_id = ' . $id));
    }

    public function testIlGiroSuccessivoGeneraLaRicorrenteFallita(): void
    {
        $id     = $this->creaRicorrente();
        $serie  = $this->progressivo();
        $ultima = $this->numero('SELECT MAX(invoice_id) FROM ip_invoices');

        $this->rompi('INSERT INTO', 'ip_invoice_items', 2, 'eccezione');
        $this->eseguiCron();

        $esito = $this->eseguiCron();

        $this->assertStringContainsString('Fatture ricorrenti generate: 1', (string) $esito);
        $this->assertStringNotContainsString('non riuscite', (string) $esito);

        $this->riconnetti();

        $nate = $this->nate($ultima);

        $this->assertCount(1, $nate);
        $this->assertCompleta($nate[0]);
        $this->assertSame($serie + 1, $this->progressivo());
        $this->assertGreaterThan(date('Y-m-d'), $this->prossimaData($id));
    }

    /**
     * L'email non si può richiamare indietro: parte solo per le fatture già
     * confermate, e quella che non parte non ferma le successive.
     */
    #[DataProvider('invii')]
    public function testEmailSoloDopoIlCommit(bool $primoInvioFallisce): void
    {
        $this->imposta('automatic_email_on_recur', '1');
        $this->mittenteDiProva();

        $this->creaRicorrente();
        $this->creaRicorrente();
        $this->creaRicorrente();

        $ultima = $this->numero('SELECT MAX(invoice_id) FROM ip_invoices');
        $invii  = $this->intercettaEmail($primoInvioFallisce);

        // La seconda ricorrente si rompe sulla sua seconda riga.
        $this->rompi('INSERT INTO', 'ip_invoice_items', 4, 'eccezione');

        $esito = $this->eseguiCron();

        $this->assertStringContainsString('Fatture ricorrenti generate: 2', (string) $esito);
        $this->assertSame([0, 0], $invii->profondita, 'Un invio è partito a transazione aperta, o ne manca uno');

        $this->riconnetti();

        $this->assertCount(2, $this->nate($ultima));
    }

    /** @return iterable<string, array{bool}> */
    public static function invii(): iterable
    {
        yield 'invii riusciti' => [false];
        yield 'primo invio in errore' => [true];
    }

    // -----------------------------------------------------------------
    // Guasto ed email
    // -----------------------------------------------------------------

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
     * Sostituisce il servizio email: niente parte davvero, e di ogni invio si
     * annota se c'era una transazione aperta.
     */
    private function intercettaEmail(bool $primoFallisce): object
    {
        $registro = new class () {
            /** @var list<int> */
            public array $profondita = [];
        };

        $db      = $this->testDb;
        $factory = static fn (): Email => new class (config('Email'), $db, $registro, $primoFallisce) extends Email {
            public function __construct($config, private BaseConnection $db, private object $registro, private bool $primoFallisce)
            {
                parent::__construct($config);
            }

            public function send($autoClear = true)
            {
                $this->registro->profondita[] = $this->db->transDepth;

                if ($this->primoFallisce && count($this->registro->profondita) === 1) {
                    throw new \RuntimeException('Invio forzato in errore dal test');
                }

                return true;
            }
        };

        (new ReflectionClass(BaseService::class))->getProperty('factories')->setValue(null, ['email' => $factory]);

        return $registro;
    }

    // -----------------------------------------------------------------
    // Aiuti
    // -----------------------------------------------------------------

    /** Un giro del cron dalla sua rotta; null se un errore arriva fino in fondo. */
    /** Codice HTTP dell'ultimo giro: 500 se una ricorrente non è nata. */
    private int $ultimoStato = 0;

    private function eseguiCron(): ?string
    {
        try {
            $risposta          = $this->get('cron/recur/' . self::CHIAVE)->response();
            $this->ultimoStato = $risposta->getStatusCode();

            return (string) $risposta->getBody();
        } catch (\Throwable $e) {
            return null;
        } finally {
            $this->ripara();
        }
    }

    /** Fattura modello con due righe da 100 e una ricorrenza mensile che scade oggi. */
    private function creaRicorrente(): int
    {
        $this->testDb->table('ip_clients')->insert([
            'client_name'          => 'Cliente di prova',
            'client_email'         => 'cliente@example.test',
            'client_date_created'  => date('Y-m-d H:i:s'),
            'client_date_modified' => date('Y-m-d H:i:s'),
            'company_id'           => 1,
        ]);

        $id = (new InvoiceModel())->create([
            'company_id'       => 1,
            'client_id'        => (int) $this->testDb->insertID(),
            'invoice_group_id' => $this->gruppo(),
        ], false);

        foreach (['A', 'B'] as $ordine => $nome) {
            $riga = (int) (new ItemModel())->insert([
                'invoice_id'       => $id,
                'item_name'        => $nome,
                'item_quantity'    => 1,
                'item_price'       => 100,
                'item_tax_rate_id' => 0,
                'item_order'       => $ordine + 1,
            ], true);
            (new ItemAmountModel())->calculate($riga);
        }

        (new InvoiceAmountModel())->calculate($id);

        $this->testDb->table('ip_invoices_recurring')->insert([
            'invoice_id'       => $id,
            'recur_start_date' => date('Y-m-d'),
            'recur_next_date'  => date('Y-m-d'),
            'recur_frequency'  => '1M',
        ]);

        return $id;
    }

    /**
     * Fatture generate dal cron, in ordine di nascita.
     *
     * @return list<int>
     */
    private function nate(int $dopo): array
    {
        return array_map(
            static fn (array $r): int => (int) $r['invoice_id'],
            $this->testDb->query('SELECT invoice_id FROM ip_invoices WHERE invoice_id > ' . $dopo . ' ORDER BY invoice_id')->getResultArray()
        );
    }

    private function assertCompleta(int $id): void
    {
        $this->assertSame(2, $this->numero('SELECT COUNT(*) FROM ip_invoice_items WHERE invoice_id = ' . $id));
        $this->assertSame(200, $this->numero('SELECT invoice_total FROM ip_invoice_amounts WHERE invoice_id = ' . $id));
    }

    private function prossimaData(int $id): string
    {
        $row = $this->testDb->query('SELECT recur_next_date FROM ip_invoices_recurring WHERE invoice_id = ' . $id)->getRow();

        return (string) $row->recur_next_date;
    }

    private function progressivo(): int
    {
        return $this->numero('SELECT invoice_group_next_id FROM ip_invoice_groups WHERE invoice_group_id = ' . $this->gruppo());
    }

    private function gruppo(): int
    {
        return $this->numero('SELECT MIN(invoice_group_id) FROM ip_invoice_groups WHERE company_id = 1');
    }

    private function mittenteDiProva(): void
    {
        $this->testDb->table('ip_email_senders')->insert([
            'sender_name'  => 'Prova ricorrenti',
            'sender_email' => self::MITTENTE,
            'company_id'   => 1,
        ]);

        $this->imposta('company_1_company_system_sender_id', (string) $this->testDb->insertID());
    }

    /** Scrive un'impostazione ricordando com'era, per rimetterla a posto. */
    private function imposta(string $chiave, string $valore): void
    {
        if (! array_key_exists($chiave, $this->impostazioni)) {
            $riga = $this->testDb->table('ip_settings')->where('setting_key', $chiave)->get()->getRowArray();

            $this->impostazioni[$chiave] = $riga['setting_value'] ?? null;
        }

        $this->scriviImpostazione($chiave, $valore);
    }

    private function scriviImpostazione(string $chiave, ?string $valore): void
    {
        $this->testDb->table('ip_settings')->where('setting_key', $chiave)->delete();

        if ($valore !== null) {
            $this->testDb->table('ip_settings')->insert(['setting_key' => $chiave, 'setting_value' => $valore]);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);
    }

    private function pulisci(): void
    {
        $righe = array_column(
            $this->testDb->table('ip_invoice_items')->select('item_id')->where('invoice_id >', $this->ultimaFattura)->get()->getResultArray(),
            'item_id'
        );

        if ($righe !== []) {
            $this->testDb->table('ip_invoice_item_amounts')->whereIn('item_id', $righe)->delete();
        }

        foreach (['ip_invoices_recurring', 'ip_invoice_items', 'ip_invoice_amounts', 'ip_invoice_tax_rates', 'ip_invoice_custom', 'ip_invoices'] as $tabella) {
            $this->testDb->table($tabella)->where('invoice_id >', $this->ultimaFattura)->delete();
        }

        $this->testDb->table('ip_clients')->where('client_id >', $this->ultimoCliente)->delete();
        $this->testDb->table('ip_email_senders')->where('sender_id >', $this->ultimoMittente)->delete();

        foreach ($this->ricorrentiPresenti as $ricorrente) {
            $this->testDb->table('ip_invoices_recurring')
                ->where('invoice_recurring_id', $ricorrente['invoice_recurring_id'])
                ->update(['recur_next_date' => $ricorrente['recur_next_date']]);
        }

        foreach ($this->serie as $serie) {
            $this->testDb->table('ip_invoice_groups')
                ->where('invoice_group_id', $serie['invoice_group_id'])
                ->update(['invoice_group_next_id' => $serie['invoice_group_next_id']]);
        }

        foreach ($this->impostazioni as $chiave => $valore) {
            $this->scriviImpostazione($chiave, $valore);
        }
    }

    private function numero(string $sql): int
    {
        $row = (array) $this->testDb->query($sql)->getRow();

        return (int) array_values($row)[0];
    }

    private function riconnetti(): void
    {
        $this->resetConnections();
        $this->testDb = \Config\Database::connect();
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
