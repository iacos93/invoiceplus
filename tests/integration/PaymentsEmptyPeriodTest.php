<?php

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Quando il periodo scelto non ha incassi la lista è vuota, e deve dirlo.
 *
 * Prima restava solo «Nessun record trovato»: chi aveva scelto il mese sbagliato
 * non sapeva che la causa era il filtro e doveva tornare al menu della testa
 * per scoprirlo. Ora la riga vuota nomina il periodo e offre un collegamento
 * che riporta la lista a tutti gli anni e tutti i mesi, tenendo metodo e
 * ordinamento.
 *
 * Gira sulla copia del database e non scrive nulla; se la copia non c'è, si
 * salta.
 *
 * @internal
 */
final class PaymentsEmptyPeriodTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    // $testDb e non $db: CIUnitTestCase dichiara già $db senza tipo.
    private ?BaseConnection $testDb = null;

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
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT count(*) AS n FROM ip_payments');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        unset($_SESSION['selected_years'], $_COOKIE['ip_selected_year'], $_COOKIE['ip_selected_years']);
        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $this->testDb->close();
        }

        $config                    = config('Database');
        $config->tests             = $this->originalTests;

        $this->resetConnections();

        parent::tearDown();
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Le connessioni si chiudono prima di dimenticarle: lasciate aperte
        // restano vive fino alla fine della suite e, con un test in più,
        // esauriscono max_connections e gli ultimi test si saltano.
        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }

    /**
     * @param array<string, mixed> $sessione
     */
    private function apri(string $url, array $sessione = []): string
    {
        return (string) $this->withSession($sessione + $this->sessione())
            ->get($url)
            ->response()
            ->getBody();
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

    public function testUnPeriodoSenzaIncassiDiceQualeEEOffreLaViaDUscita(): void
    {
        // 1999: nessun incasso nella copia, e un anno che la sidebar non
        // conosce — la lista non deve svuotarsi in silenzio.
        $html = html_entity_decode($this->apri('/payments?year=1999'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString('empty-row', $html, 'La lista dovrebbe essere vuota per quel periodo');
        $this->assertStringContainsString('Nessun incasso in 1999', $html, 'La riga vuota non dice quale periodo è vuoto');
        $this->assertStringContainsString('Togli il periodo', $html, 'Manca il collegamento che riporta a tutti gli anni');
        $this->assertStringContainsString(
            'href="' . site_url('payments') . '"',
            $html,
            'Il collegamento deve puntare alla lista senza periodo'
        );
    }

    public function testLaViaDUscitaTieneMetodoEOrdinamento(): void
    {
        $html = html_entity_decode(
            $this->apri('/payments/method/2?year=1999&sort=amount&dir=asc'),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $this->assertStringContainsString(
            'href="' . site_url('payments/method/2') . '?sort=amount&dir=asc"',
            $html,
            'Togliendo il periodo si perderebbero metodo o ordinamento'
        );
    }

    public function testSenzaPeriodoLaRigaVuotaRestaQuellaDiSempre(): void
    {
        // Un anno senza incassi ma con metodo inesistente non serve: qui il
        // punto è l'assenza di periodo, quindi si usa un filtro che svuota la
        // lista senza toccare anno e mesi.
        $html = html_entity_decode($this->apri('/payments/method/9999'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString('empty-row', $html);
        $this->assertStringNotContainsString('Togli il periodo', $html, 'Senza periodo non c\'è niente da togliere');
    }
}
