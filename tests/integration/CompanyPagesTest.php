<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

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
