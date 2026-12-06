<?php

use App\Models\SettingModel;
use CodeIgniter\Config\Services;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * L'anteprima di un modello email si apre quante volte serve.
 *
 * Il pulsante «Anteprima» manda il form in una scheda nuova, mentre la pagina
 * del form resta aperta con il suo token CSRF. Il token ruota a ogni POST:
 * dopo la prima anteprima il secondo clic veniva respinto, e il rimando del
 * filtro CSRF finiva su /email_templates/preview in GET — un indirizzo che
 * risponde solo in POST — cioè su un 404 senza spiegazione. Qui si guarda il
 * flusso vero, filtri compresi, con lo stesso token usato due volte.
 *
 * @internal
 */
final class EmailPreviewTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $utente = 1;

    private string $aziendaNome = '';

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
            $this->testDb->query('SELECT 1 FROM ip_settings LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        // Il servizio CSRF vive quanto il processo di test e, in un test
        // precedente, può essersi costruito su un'altra istanza di
        // Config\Security: la regola dell'anteprima si applica alla
        // configurazione corrente e senza questa pulizia non la vedrebbe.
        Services::resetSingle('security');

        $_SESSION['active_company_id'] = 1;

        $row          = $this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow();
        $this->utente = (int) ($row->user_id ?? 1);

        // L'intestazione dell'anteprima è quella dell'azienda attiva, non un
        // nome fisso: si legge la riga vera, come fa la pagina.
        $azienda            = $this->testDb->query('SELECT company_name FROM ip_companies WHERE company_id = 1')->getRow();
        $this->aziendaNome  = (string) ($azienda->company_name ?? '');
    }

    protected function tearDown(): void
    {
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testDueAnteprimeDiSeguitoConLoStessoToken(): void
    {
        $token = $this->tokenCsrf();
        $dati  = [
            'email_template_title'   => 'Fattura',
            'email_template_subject' => 'Fattura {{invoice_number}}',
            'email_template_body'    => "Gentile {{client_name}},\n\ncorpo della prova",
            'btn_preview'            => '1',
        ];

        $prima = $this->invia($dati + ['csrf_test_name' => $token]);
        $prima->assertStatus(200);
        $this->assertStringContainsString('ip-mail-preview__frame', (string) $prima->response()->getBody());
        // Il corpo sta nel srcdoc con l'escape per gli attributi: si rilegge
        // decodificato, come lo vede chi apre la scheda.
        $contenuto = $this->contenuto($prima);
        $this->assertStringContainsString('Gentile Mario', $contenuto);
        // L'anteprima usa lo stesso guscio grafico dell'invio.
        $this->assertStringContainsString('ip-mail-body', $contenuto);
        $this->assertNotSame('', $this->aziendaNome, 'Azienda 1 assente nella copia del database');
        $this->assertStringContainsString($this->aziendaNome, $contenuto);

        // La scheda del form è rimasta aperta con lo stesso token: è il caso
        // di chi corregge il testo e riapre l'anteprima.
        $seconda = $this->invia($dati + ['csrf_test_name' => $token]);
        $seconda->assertStatus(200);
        $this->assertStringContainsString('ip-mail-preview__frame', (string) $seconda->response()->getBody());
    }

    private function contenuto(TestResponse $risposta): string
    {
        return html_entity_decode((string) $risposta->response()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @param array<string, mixed> $dati */
    private function invia(array $dati): TestResponse
    {
        return $this->withSession($this->sessione())->post('/email_templates/preview', $dati);
    }

    /**
     * Token CSRF dalla pagina da cui parte il pulsante, come nel browser:
     * la POST dell'anteprima non deve farlo ruotare.
     */
    private function tokenCsrf(): string
    {
        $html = (string) $this->withSession($this->sessione())
            ->get('/email_templates')
            ->response()
            ->getBody();

        $this->assertMatchesRegularExpression('/name="_csrf" content="([0-9a-f]+)"/', $html, 'Nessun token CSRF nella pagina');

        preg_match('/name="_csrf" content="([0-9a-f]+)"/', $html, $trovato);

        return $trovato[1];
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

        // Le connessioni si chiudono prima di dimenticarle: lasciate aperte
        // restano vive fino alla fine della suite, e su MariaDB, con un test
        // in piu', esauriscono max_connections e gli ultimi test si saltano.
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
