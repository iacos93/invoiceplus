<?php

use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * La riga vuota di una lista dice quali filtri sono accesi.
 *
 * Prima diceva solo «Nessuna fattura presente»: chi aveva scelto il mese
 * sbagliato o lasciato acceso «Preferiti» credeva che l'archivio fosse vuoto.
 * Le pagine vere servono a fissare il patto completo: il periodo e lo stato
 * compaiono in parole, e il pulsante che azzera tutto esiste solo quando i
 * filtri sono più d'uno — con un filtro solo il ritorno è già il menu che
 * l'ha acceso, e un secondo comando sarebbe la duplicazione da evitare.
 *
 * Le liste sono vuote perché si guarda un anno che nessun dato usa.
 *
 * @internal
 */
final class EmptyFiltersTest extends CIUnitTestCase
{
    use FeatureTestTrait;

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

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        config('Database')->tests = $this->originalTests;

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testConDueFiltriLaRigaVuotaLiNominaEOffreUnSoloAzzera(): void
    {
        $html = $this->apri('/invoices/status/all?year=2199&fav=1');

        $this->assertStringContainsString('empty-row', $html, 'La lista dovrebbe essere vuota in quell\'anno');
        $this->assertStringContainsString('Filtri attivi:', $html, 'La riga vuota non dice che c\'è un filtro');
        $this->assertStringContainsString('2199', $html, 'Il periodo scelto non è nominato');
        $this->assertStringContainsString(
            trans('favourites', '', 'Preferite') . ': ' . trans('yes', '', 'Sì'),
            $html,
            'Il filtro preferiti non è nominato'
        );
        $this->assertStringContainsString('Azzera i filtri', $html, 'Con due filtri accesi serve il ritorno unico');
        $this->assertSame(
            1,
            substr_count($html, 'Azzera i filtri'),
            'Il pulsante che azzera i filtri deve essere uno solo'
        );
        $this->assertStringContainsString(
            site_url('invoices/status/all') . '?year=0',
            $html,
            'Il ritorno deve togliere anche l\'anno, altrimenti ricade su quello della topbar'
        );
    }

    public function testConUnFiltroSoloNonCompareIlPulsante(): void
    {
        $html = $this->apri('/invoices/status/all?year=2199');

        $this->assertStringContainsString('Filtri attivi:', $html);
        $this->assertStringContainsString('2199', $html);
        $this->assertStringNotContainsString(
            'Azzera i filtri',
            $html,
            'Con un filtro solo il ritorno è già il menu che lo ha acceso'
        );
    }

    public function testAnchePreventiviESpeseLoDicono(): void
    {
        $preventivi = $this->apri('/quotes/status/draft?year=2199');

        $this->assertStringContainsString('Filtri attivi:', $preventivi);
        $this->assertStringContainsString('Stato: ', $preventivi, 'Lo stato scelto non è nominato');
        $this->assertStringContainsString('Azzera i filtri', $preventivi);
        $this->assertStringContainsString(site_url('quotes/status/all') . '?year=0', $preventivi);

        $spese = $this->apri('/expenses?year=2199&paid=open');

        $this->assertStringContainsString('Filtri attivi:', $spese);
        $this->assertStringContainsString('Azzera i filtri', $spese);
        $this->assertStringContainsString(site_url('expenses') . '?year=0', $spese);
        $this->assertStringContainsString(
            'Importa XML',
            $spese,
            'Le due chiamate all\'azione della lista spese restano'
        );
    }

    public function testLAnnoDelSelettoreGlobaleNonSembraUnFiltroScelto(): void
    {
        // L'anno scelto in sidebar è il contesto di navigazione: la riga vuota
        // nomina il filtro che l'ha svuotata (i preferiti) e non anche l'anno,
        // che altrimenti sembrerebbe scelto qui e da spegnere.
        $db         = \Config\Database::connect();
        $preventivo = $this->creaPreventivo($db, 2198);

        try {
            $html = $this->apri('/quotes/status/all?fav=1', [1 => 2198]);
        } finally {
            $db->table('ip_quotes')->where('quote_id', $preventivo)->delete();
        }

        $this->assertStringContainsString('empty-row', $html, 'Nessun preventivo preferito nel 2198');
        $this->assertSame(
            trans('favourites', '', 'Preferite') . ': ' . trans('yes', '', 'Sì'),
            preg_match('/empty-filters__list">(.*?)<\/span>/s', $html, $m) === 1 ? $m[1] : '',
            'L\'anno della topbar non va nominato fra i filtri scelti'
        );
        $this->assertStringNotContainsString('Azzera i filtri', $html, 'Con un filtro solo non serve');
    }

    /**
     * Un preventivo minimo: dà al 2198 un documento, così il selettore
     * globale può tenerlo, senza riempire la lista che si vuole vuota.
     */
    private function creaPreventivo(\CodeIgniter\Database\BaseConnection $db, int $anno): int
    {
        $db->table('ip_quotes')->insert([
            'user_id'            => 1,
            'client_id'          => 1,
            'invoice_group_id'   => 1,
            'quote_status_id'    => 1,
            'quote_date_created' => $anno . '-03-01',
            'quote_date_expires' => $anno . '-04-01',
            'quote_number'       => 'PROVA-' . $anno,
            'quote_url_key'      => md5('PROVA-' . $anno),
            'company_id'         => 1,
        ]);

        return (int) $db->insertID();
    }

    /**
     * @param array<int, int> $anniScelti anno per azienda, come in sessione
     */
    private function apri(string $url, array $anniScelti = []): string
    {
        $sessione = $this->sessione();

        if ($anniScelti !== []) {
            $sessione['selected_years'] = $anniScelti;
        }

        return html_entity_decode(
            (string) $this->withSession($sessione)->get($url)->response()->getBody(),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
    }

    /**
     * @return array<string, mixed>
     */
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
