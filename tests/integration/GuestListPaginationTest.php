<?php

use App\Controllers\Guest;
use App\Controllers\GuestInvoices;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use App\Models\QuoteModel;
use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Gli elenchi del portale cliente arrivano una pagina alla volta.
 *
 * Fatture, preventivi e incassi si caricavano interi: un cliente con qualche
 * anno di documenti aveva una pagina lunghissima da scorrere sul telefono, e
 * il costo cresceva con lo storico. Qui si fissa il patto: una pagina non
 * supera la dimensione chiesta, il totale accanto al titolo resta quello
 * dell'intero elenco e la seconda pagina non ripete la prima.
 *
 * I dati nascono nel test e spariscono col rollback: dipendere da quello che
 * c'è nella copia significherebbe saltare in CI, dove la copia parte dalle
 * sole migrazioni.
 *
 * @internal
 */
final class GuestListPaginationTest extends CIUnitTestCase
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

    public function testLeFattureDelPortaleArrivanoUnaPaginaAllaVolta(): void
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $cliente = $this->cliente($db, 'Portale Pagine Fatture');
            $this->fatture($db, $cliente, 'PAG-FATT', 3);

            $model = new InvoiceModel();
            $prima = $model->getForGuestClients([$cliente], 'open', 2, 1);

            $this->assertCount(2, $prima);
            $this->assertSame(3, $model->pager->getTotal('ip_invoices'), 'Il numero accanto al titolo è quello dell\'intero elenco');

            $seconda = (new InvoiceModel())->getForGuestClients([$cliente], 'open', 2, 2);

            $this->assertCount(1, $seconda);
            $this->assertSame(
                [],
                array_intersect(array_column($prima, 'invoice_id'), array_column($seconda, 'invoice_id')),
                'La seconda pagina non deve ripetere la prima'
            );

            // Senza dimensione richiesta resta l'elenco intero: è il percorso
            // di chi chiama il modello senza paginare.
            $this->assertCount(3, (new InvoiceModel())->getForGuestClients([$cliente], 'open'));
        } finally {
            $db->transRollback();
        }
    }

    public function testIPreventiviDelPortaleArrivanoUnaPaginaAllaVolta(): void
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $cliente = $this->cliente($db, 'Portale Pagine Preventivi');
            $this->preventivi($db, $cliente, 'PAG-PREV', 3);

            $model = new QuoteModel();
            $prima = $model->getForGuestClients([$cliente], 'open', 2, 1);

            $this->assertCount(2, $prima);
            $this->assertSame(3, $model->pager->getTotal('ip_quotes'));

            $seconda = (new QuoteModel())->getForGuestClients([$cliente], 'open', 2, 2);

            $this->assertCount(1, $seconda);
            $this->assertSame(
                [],
                array_intersect(array_column($prima, 'quote_id'), array_column($seconda, 'quote_id'))
            );
        } finally {
            $db->transRollback();
        }
    }

    public function testIPagamentiDelPortaleArrivanoUnaPaginaAllaVolta(): void
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $cliente = $this->cliente($db, 'Portale Pagine Pagamenti');
            $fattura = $this->fatture($db, $cliente, 'PAG-INC', 1)[0];

            $db->table('ip_payment_methods')->insert(['payment_method_name' => 'Metodo Portale Pagine']);
            $metodo = (int) $db->insertID();

            foreach ([1, 2, 3] as $giorno) {
                $db->table('ip_payments')->insert([
                    'invoice_id'        => $fattura,
                    'payment_method_id' => $metodo,
                    'payment_date'      => '2026-02-0' . $giorno,
                    'payment_amount'    => 10,
                ]);
            }

            $model = new PaymentModel();
            $prima = $model->getForGuestClients([$cliente], 2, 1);

            $this->assertCount(2, $prima);
            $this->assertSame(3, $model->pager->getTotal('ip_payments'));

            $seconda = (new PaymentModel())->getForGuestClients([$cliente], 2, 2);

            $this->assertCount(1, $seconda);
            $this->assertSame(
                [],
                array_intersect(array_column($prima, 'payment_id'), array_column($seconda, 'payment_id'))
            );

            // Ordine dell'elenco invariato: paginare non cambia quale incasso
            // si vede per primo (prima il più recente).
            $this->assertSame('2026-02-03', $prima[0]['payment_date']);
        } finally {
            $db->transRollback();
        }
    }

    /**
     * La pagina del portale mostra il footer con il selettore delle righe e,
     * accanto al titolo, il totale dell'elenco: senza, il cliente vedrebbe
     * quindici righe su un archivio più grande e nessun modo di passare oltre.
     *
     * Sedici fatture, una più della misura minima: con una lista che sta in una
     * pagina sola il selettore non avrebbe alternative e il footer non compare
     * (ListPagination::perTotale()).
     */
    public function testLaPaginaDelPortaleMostraIlPager(): void
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $cliente = $this->cliente($db, 'Portale Pagine Vista');
            $this->fatture($db, $cliente, 'PAG-VISTA', 16);

            // La misura minima dipende dalle Impostazioni: il test la fissa a
            // 15 invece di fidarsi di quella che la copia locale si trova.
            $db->table('ip_settings')->where('setting_key', 'default_list_limit')->delete();
            $db->table('ip_settings')->insert(['setting_key' => 'default_list_limit', 'setting_value' => '15']);
            SettingModel::resetCache();

            // Le assegnazioni pregresse vanno tolte: la fixture del CI lega
            // l'utente 1 anche ad altri clienti, e le loro fatture entrerebbero
            // nel totale accanto al titolo. Il portale deve mostrare solo i
            // documenti del cliente di questo test.
            $db->table('ip_user_clients')->where('user_id', 1)->delete();
            $db->table('ip_user_clients')->insert(['user_id' => 1, 'client_id' => $cliente]);
            session()->set(['user_id' => 1, 'user_type' => 2]);

            $controller = new GuestInvoices();
            $controller->initController(service('request'), service('response'), service('logger'));

            $html = $controller->status('open');

            $this->assertIsString($html);
            $this->assertStringContainsString('ip-per-page-select', $html, 'Manca il selettore delle righe per pagina');
            $this->assertMatchesRegularExpression(
                '/<span class="badge text-bg-secondary">16<\/span>/',
                $html,
                'Accanto al titolo deve comparire il totale dell\'elenco, non le righe della pagina'
            );
        } finally {
            $db->transRollback();
            SettingModel::resetCache();
            session()->remove(['user_id', 'user_type']);
        }
    }

    /**
     * I link del pager portano con sé le righe per pagina.
     *
     * La pagina si legge dall'indirizzo: se il numero di righe non viaggia con
     * il link, chi ha scelto 25 righe e passa alla seconda pagina si ritrova il
     * valore delle Impostazioni, e la pagina che legge non è quella che aveva
     * davanti. Il numero scritto nei link è quello che la lista usa davvero,
     * non il per_page grezzo della richiesta: chiesto a mano fuori misura, la
     * lista ripiega su 15 righe e i link devono dire 15, altrimenti mandano a
     * una pagina che non esiste.
     */
    public function testILinkDelPagerPortanoLeRighePerPagina(): void
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $cliente = $this->cliente($db, 'Portale Pager Righe');
            $this->fatture($db, $cliente, 'PAG-RIG', 17);

            $db->table('ip_user_clients')->where('user_id', 1)->delete();
            $db->table('ip_user_clients')->insert(['user_id' => 1, 'client_id' => $cliente]);

            session()->set(['user_id' => 1, 'user_type' => 2]);
            $_GET = ['per_page' => '99999'];

            $controller = new GuestInvoices();
            $controller->initController(service('request'), service('response'), service('logger'));
            $html = (string) $controller->status('open');

            $this->assertSame(15, substr_count($html, 'PAG-RIG-'), 'La lista ripiega sul valore delle Impostazioni');

            preg_match_all('/class="page-link" href="([^"]+)"/', $html, $link);
            $this->assertNotEmpty($link[1], 'Con diciassette righe il pager deve esserci');

            foreach ($link[1] as $url) {
                $this->assertStringContainsString('per_page=15', $url, 'Il link porta un numero di righe diverso da quello della lista');
            }
        } finally {
            $_GET = [];
            $db->transRollback();
        }
    }

    /**
     * I filtri di stato del portale portano con sé le righe per pagina.
     *
     * «Aperte», «Pagate» e «Scadute» sono link, non moduli: senza il parametro
     * cambiarli riportava la lista alle righe delle Impostazioni. Il numero
     * scritto è quello che la lista usa, non il per_page grezzo della
     * richiesta: chiesto a mano fuori misura, la lista ripiega su 15 righe e i
     * link devono dire 15.
     */
    public function testIFiltriDiStatoPortanoLeRighePerPagina(): void
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $cliente = $this->cliente($db, 'Portale Filtri Righe');
            $this->fatture($db, $cliente, 'PAG-FIL', 3);

            $db->table('ip_user_clients')->where('user_id', 1)->delete();
            $db->table('ip_user_clients')->insert(['user_id' => 1, 'client_id' => $cliente]);
            session()->set(['user_id' => 1, 'user_type' => 2]);

            $controller = new GuestInvoices();
            $controller->initController(service('request'), service('response'), service('logger'));

            service('request')->setGlobal('get', ['per_page' => '25']);
            $html = (string) $controller->status('open');

            foreach (['open', 'paid', 'overdue'] as $stato) {
                $this->assertStringContainsString(
                    'guest/invoices/status/' . $stato . '?per_page=25',
                    $html,
                    'Il filtro «' . $stato . '» non porta le righe per pagina scelte'
                );
            }

            service('request')->setGlobal('get', ['per_page' => '99999']);
            $html = (string) $controller->status('open');

            $this->assertStringContainsString(
                'guest/invoices/status/open?per_page=15',
                $html,
                'Il filtro deve portare il valore validato, non quello grezzo della richiesta'
            );
        } finally {
            service('request')->setGlobal('get', []);
            session()->remove(['user_id', 'user_type']);
            $db->transRollback();
        }
    }

    /**
     * I pulsanti della bacheca portano le righe per pagina.
     *
     * Puntano agli elenchi di stato e agli incassi come i filtri: senza il
     * parametro, dopo aver scelto 25 righe nel footer bastava passare dalla
     * bacheca per tornare al valore delle Impostazioni.
     */
    public function testIPulsantiDellaBachecaPortanoLeRighePerPagina(): void
    {
        session()->set(['user_id' => 1, 'user_type' => 2]);
        service('request')->setGlobal('get', ['per_page' => '25']);

        try {
            $controller = new Guest();
            $controller->initController(service('request'), service('response'), service('logger'));

            $html = (string) $controller->index();

            $attesi = [
                'guest/invoices/status/open?per_page=25'    => 'Vedi fatture (aperte)',
                'guest/invoices/status/overdue?per_page=25' => 'Vedi fatture (scadute)',
                'guest/quotes/status/open?per_page=25'      => 'Vedi preventivi',
                'guest/payments?per_page=25'                => 'Vedi pagamenti',
            ];

            foreach ($attesi as $url => $pulsante) {
                $this->assertStringContainsString(
                    $url,
                    $html,
                    'Il pulsante «' . $pulsante . '» non porta le righe per pagina scelte'
                );
            }
        } finally {
            service('request')->setGlobal('get', []);
            session()->remove(['user_id', 'user_type']);
        }
    }

    private function cliente(\CodeIgniter\Database\BaseConnection $db, string $nome): int
    {
        $db->table('ip_clients')->insert(['client_name' => $nome, 'company_id' => 1]);

        return (int) $db->insertID();
    }

    /**
     * Fatture emesse (stato 2) per il cliente indicato.
     *
     * @return list<int> id creati, dalla più vecchia alla più recente
     */
    private function fatture(\CodeIgniter\Database\BaseConnection $db, int $cliente, string $prefisso, int $quante): array
    {
        $ids = [];

        for ($i = 1; $i <= $quante; $i++) {
            $db->table('ip_invoices')->insert([
                'user_id'              => 1,
                'client_id'            => $cliente,
                'invoice_group_id'     => 1,
                'invoice_status_id'    => 2,
                'invoice_date_created' => sprintf('2026-01-%02d', $i),
                'invoice_date_due'     => sprintf('2026-02-%02d', $i),
                'invoice_number'       => $prefisso . '-' . $i,
                'invoice_url_key'      => md5($prefisso . $i . $cliente),
                'company_id'           => 1,
            ]);
            $ids[] = (int) $db->insertID();
        }

        return $ids;
    }

    private function preventivi(\CodeIgniter\Database\BaseConnection $db, int $cliente, string $prefisso, int $quanti): void
    {
        for ($i = 1; $i <= $quanti; $i++) {
            $db->table('ip_quotes')->insert([
                'user_id'              => 1,
                'client_id'            => $cliente,
                'invoice_group_id'     => 1,
                'quote_status_id'      => 2,
                'quote_date_created'   => '2026-01-0' . $i,
                'quote_date_expires'   => '2026-02-0' . $i,
                'quote_number'         => $prefisso . '-' . $i,
                'quote_url_key'        => md5($prefisso . $i . $cliente),
                'company_id'           => 1,
            ]);
        }
    }

    /**
     * Svuota la cache statica delle connessioni: senza, quella già aperta
     * verrebbe riusata al posto della copia.
     */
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
