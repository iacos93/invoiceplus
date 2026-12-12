<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * Le due pagine delle aziende: l'elenco a schede e la scheda di modifica.
 *
 * Il difetto che queste prove tengono chiuso non si vedeva negli screenshot
 * del desktop: i due campi della fattura elettronica erano annidati dentro il
 * gruppo delle forme aziendali, che è un radiogroup — quindi per uno screen
 * reader erano «opzioni» di quella scelta, e la griglia delle tre forme li
 * impilava come se fossero una quarta colonna.
 *
 * @internal
 */
final class CompanyPagesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $utente = 1;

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
            $this->testDb->query('SELECT 1 FROM ip_companies LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $row          = $this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow();
        $this->utente = (int) ($row->user_id ?? 1);

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        if ($this->testDb !== null) {
            $this->testDb->close();
            $this->testDb = null;
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    /**
     * I campi che finiscono nell'XML stanno nel corpo della sezione «Regime e
     * imposte», non dentro il gruppo delle forme aziendali: il radiogroup
     * tiene solo le tre scelte, altrimenti le legge come opzioni.
     */
    public function testCampiDellaFatturaElettronicaFuoriDalGruppoDelleForme(): void
    {
        $xpath = $this->xpath($this->pagina('/companies/form'));

        $this->assertSame(
            1,
            $xpath->query('//*[@id="ip-company-form"]')->length,
            'La scheda azienda deve avere il gruppo delle forme'
        );

        foreach (['company_regime_fiscale', 'company_carta_docente_code'] as $campo) {
            $this->assertSame(
                1,
                $xpath->query('//*[@id="' . $campo . '"]')->length,
                "Il campo {$campo} deve essere presente una volta sola"
            );
            $this->assertSame(
                0,
                $xpath->query('//*[@id="ip-company-form"]//*[@id="' . $campo . '"]')->length,
                "Il campo {$campo} non deve stare dentro il radiogroup delle forme aziendali"
            );
        }

        // Le tre forme restano le sole opzioni del gruppo.
        $this->assertSame(
            3,
            $xpath->query('//*[@id="ip-company-form"]//input[@name="company_form"]')->length,
            'Il gruppo delle forme contiene solo le tre scelte'
        );
    }

    /**
     * Il regime fiscale segue la forma: RF19 è l'unico codice del forfettario,
     * che non può stare in un regime speciale IVA; l'ordinario e le società
     * hanno RF01 e i regimi speciali. RF02, RF16 e RF21 non esistono per
     * nessuna delle forme previste. Un codice rimasto da una forma precedente
     * non deve nemmeno risultare selezionato: uscirebbe nel file e lo SdI lo
     * scarterebbe.
     */
    public function testIlRegimeFiscaleSegueLaForma(): void
    {
        $this->testDb->table('ip_companies')->where('company_id', 1)
            ->update(['company_form' => 'societa_capitali', 'company_regime_fiscale' => null]);

        $xpath = $this->xpath($this->pagina('/companies/form/1'));

        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="auto"][@selected]')->length,
            'Senza una scelta il regime è automatico'
        );
        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF19"][@hidden]')->length,
            'La società di capitali non può scegliere il forfettario'
        );
        $this->assertSame(
            0,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF01"][@hidden]')->length,
            'L\'ordinario resta per la società di capitali'
        );
        $this->assertSame(
            0,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF13"][@hidden]')->length,
            'Un regime speciale IVA resta per la società di capitali'
        );

        // I tre codici che nessuna forma ammette non sono nemmeno opzioni.
        foreach (['RF02', 'RF16', 'RF21'] as $codice) {
            $this->assertSame(
                0,
                $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="' . $codice . '"]')->length,
                "Il codice {$codice} non deve comparire nell'elenco"
            );
        }

        $auto = $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="auto"]')->item(0);
        $this->assertNotNull($auto);
        $this->assertStringContainsString('RF01', (string) $auto->textContent, 'L\'automatico della società è RF01');
        $this->assertStringNotContainsString('RF19', (string) $auto->textContent, 'L\'automatico non nomina il forfettario');

        $this->testDb->table('ip_companies')->where('company_id', 1)
            ->update(['company_form' => 'forfettario', 'company_regime_fiscale' => 'RF19']);

        $xpath = $this->xpath($this->pagina('/companies/form/1'));

        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF19"][@selected]')->length,
            'Nel forfettario RF19 resta selezionato'
        );
        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF01"][@hidden]')->length,
            'Il forfettario non può dichiarare l\'ordinario'
        );
        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF13"][@hidden]')->length,
            'Il forfettario non può stare in un regime speciale IVA'
        );

        $auto = $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="auto"]')->item(0);
        $this->assertNotNull($auto);
        $this->assertStringContainsString('RF19', (string) $auto->textContent, 'L\'automatico del forfettario è RF19');
        $this->assertStringNotContainsString('RF01', (string) $auto->textContent, 'L\'automatico non nomina l\'ordinario');

        // Un RF19 rimasto su una società non si presenta come scelto.
        $this->testDb->table('ip_companies')->where('company_id', 1)
            ->update(['company_form' => 'societa_capitali', 'company_regime_fiscale' => 'RF19']);

        $xpath = $this->xpath($this->pagina('/companies/form/1'));

        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="auto"][@selected]')->length,
            'Un regime che non vale per la forma torna a mostrarsi automatico'
        );
        $this->assertSame(
            0,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF19"][@selected]')->length,
            'RF19 non deve risultare scelto su una società di capitali'
        );

        // Lo stesso vale per un regime speciale rimasto sul forfettario.
        $this->testDb->table('ip_companies')->where('company_id', 1)
            ->update(['company_form' => 'forfettario', 'company_regime_fiscale' => 'RF13']);

        $xpath = $this->xpath($this->pagina('/companies/form/1'));

        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="auto"][@selected]')->length,
            'Un regime speciale rimasto sul forfettario torna automatico'
        );
        $this->assertSame(
            0,
            $xpath->query('//*[@id="company_regime_fiscale"]/option[@value="RF13"][@selected]')->length,
            'RF13 non deve risultare scelto sul forfettario'
        );
    }

    /**
     * L'elenco è fatto di schede, una per azienda, con le azioni nel piè della
     * scheda: nella tabella precedente la colonna «Opzioni» spariva sotto i
     * 768px, e dal telefono non si poteva più cambiare azienda né modificarla.
     */
    public function testElencoAziendeAUnaSchedaPerAzienda(): void
    {
        $html = $this->pagina('/companies');

        $totale = (int) $this->testDb->query('SELECT COUNT(*) AS n FROM ip_companies')->getRow()->n;

        $this->assertGreaterThan(0, $totale, 'La copia di prova deve avere almeno un\'azienda');

        $xpath = $this->xpath($html);

        $this->assertSame(
            $totale,
            $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " ip-company ")]')->length,
            'Una scheda per ogni azienda'
        );

        // Le azioni non stanno più in una colonna che il telefono nasconde.
        $this->assertSame(
            0,
            $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ip-hide-on-mobile ")]')->length,
            'Nessuna azione nascosta sul telefono'
        );

        $questo = $xpath->query('//article[contains(@class, "ip-company")][1]//*[contains(@class, "ip-company__actions")]')->item(0);
        $this->assertNotNull($questo, 'Ogni scheda chiude con le sue azioni');
    }

    /**
     * Lo schema INPS non ha un default che sembri una scelta, e l'aiuto parla
     * dello schema selezionato: quello unico descriveva il contributo fisso
     * degli artigiani anche con la gestione separata scelta, dove non esiste.
     */
    public function testSchemaInpsSenzaSceltaConAiutoContestuale(): void
    {
        $this->testDb->table('ip_companies')->where('company_id', 1)
            ->update(['company_inps_scheme' => null]);

        $xpath = $this->xpath($this->pagina('/companies/form/1'));

        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_inps_scheme"]/option[@value=""]/@selected')->length,
            'Senza una scelta salvata vince l\'opzione vuota, non la gestione separata'
        );
        $this->assertSame(
            0,
            $xpath->query('//*[@id="company_inps_scheme"]/option[@selected][@value!=""]')->length,
            'Nessuno schema deve risultare scelto quando non lo è'
        );

        // I due aiuti esistono, uno per schema, e senza scelta nessuno dei due
        // si vede: a dire cosa succede intanto è l'opzione vuota.
        foreach (['separata', 'artigiani'] as $schema) {
            $this->assertSame(
                1,
                $xpath->query('//p[contains(@class, "ip-inps-help")][@data-scheme="' . $schema . '"]')->length,
                "Manca l'aiuto dello schema {$schema}"
            );
            $this->assertSame(
                1,
                $xpath->query('//p[contains(@class, "ip-inps-help")][@data-scheme="' . $schema . '"][@hidden]')->length,
                "L'aiuto di {$schema} non deve comparire senza una scelta"
            );
        }

        $this->testDb->table('ip_companies')->where('company_id', 1)
            ->update(['company_inps_scheme' => 'artigiani']);

        $xpath = $this->xpath($this->pagina('/companies/form/1'));

        $this->assertSame(
            1,
            $xpath->query('//*[@id="company_inps_scheme"]/option[@value="artigiani"]/@selected')->length,
            'La scelta salvata resta selezionata'
        );
        $this->assertSame(
            0,
            $xpath->query('//p[@data-scheme="artigiani"][@hidden]')->length,
            'Con artigiani si vede l\'aiuto degli artigiani'
        );
        $this->assertSame(
            1,
            $xpath->query('//p[@data-scheme="separata"][@hidden]')->length,
            'Con artigiani la gestione separata non si descrive più'
        );
    }

    /**
     * Il salvataggio non tiene un regime che non vale per la forma: la pagina
     * vecchia, o una richiesta diretta, non devono poter lasciare RF19 su una
     * società di capitali, che poi uscirebbe nel file.
     */
    public function testUnRegimeCheNonValePerLaFormaNonSiSalva(): void
    {
        $risposta = $this->inviaConToken('/companies/form/1', [
            'company_name'           => 'Collaudo Regime',
            'company_form'           => 'societa_capitali',
            'company_regime_fiscale' => 'RF19',
            'company_is_active'      => '1',
        ], '/companies/form/1');

        $risposta->assertRedirectTo('/companies');

        $riga = $this->testDb->table('ip_companies')->where('company_id', 1)->get()->getRow();

        $this->assertSame('', (string) $riga->company_regime_fiscale, 'RF19 non vale per una società di capitali');

        // Il salvataggio è riuscito, ma la correzione va detta.
        $this->assertStringContainsString(
            'Il regime RF19 non vale per la forma scelta',
            (string) session()->getFlashdata('alert_warning')
        );
    }

    private function inviaConToken(string $url, array $dati, string $paginaModulo): TestResponse
    {
        $pagina = $this->withSession($this->sessione())->get($paginaModulo);
        $html   = (string) $pagina->response()->getBody();

        $token = null;

        foreach ([
            '/name="csrf_test_name"[^>]*value="([^"]+)"/',
            '/value="([^"]+)"[^>]*name="csrf_test_name"/',
        ] as $schema) {
            if (preg_match($schema, $html, $trovato)) {
                $token = $trovato[1];
                break;
            }
        }

        $this->assertNotNull($token, "Nessun token CSRF nella pagina {$paginaModulo}");

        return $this->withSession($this->sessione())
            ->post($url, $dati + ['csrf_test_name' => $token]);
    }

    private function pagina(string $url): string
    {
        $response = $this->withSession($this->sessione())->get($url);

        $this->assertSame(200, $response->response()->getStatusCode(), $url);

        return (string) $response->response()->getBody();
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();

        $precedente = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($precedente);

        return new DOMXPath($dom);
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
