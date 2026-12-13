<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * La ricerca globale della topbar trova anche le famiglie prodotto, i metodi
 * di pagamento e la scheda fornitore.
 *
 * Sono le due liste di configurazione senza un filtro proprio (le famiglie
 * arrivano a centinaia di voci con le categorie MePA): tolta la casella
 * «Cerca» dalla card, se la ricerca in alto non le coprisse non resterebbe
 * nessun modo di trovare una voce. Il fornitore invece la casella ce l'ha,
 * ma dalla topbar ci si aspetta di arrivare alla sua scheda, non solo a una
 * spesa che lo cita come testo libero. La prova passa dalla pagina vera,
 * quindi controlla anche il percorso e il raggruppamento dei risultati.
 *
 * Gira sulla copia del database e scrive in una transazione che annulla alla
 * fine; senza la copia si salta, come gli altri test d'integrazione.
 *
 * @internal
 */
final class GlobalSearchConfigTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $utente = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $config                    = config('Database');
        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_families LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();
            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(\App\Models\SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $row          = $this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow();
        $this->utente = (int) ($row->user_id ?? 1);
    }

    protected function tearDown(): void
    {
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testLaRicercaTrovaFamiglieMetodiDiPagamentoEFornitori(): void
    {
        $this->testDb->transBegin();

        try {
            $this->testDb->table('ip_families')->insert(['family_name' => 'Ricerca prova famiglia']);
            $famiglia = (int) $this->testDb->insertID();

            $this->testDb->table('ip_payment_methods')->insert([
                'payment_method_name'     => 'Ricerca prova metodo',
                'payment_method_sdi_code' => 'MP05',
            ]);
            $metodo = (int) $this->testDb->insertID();

            // company_id esplicito: la ricerca globale è ristretta
            // all'azienda attiva, come già per i clienti.
            $this->testDb->table('ip_suppliers')->insert([
                'supplier_name'    => 'Ricerca prova fornitore',
                'supplier_vat_id'  => '01234567890',
                'supplier_email'   => 'fornitore.ricerca@example.test',
                'company_id'       => 1,
            ]);
            $fornitore = (int) $this->testDb->insertID();

            $risposta = $this->withSession([
                'user_id'           => $this->utente,
                'user_type'         => 1,
                'user_name'         => 'Admin',
                'active_company_id' => 1,
            ])->get('/search/global?q=' . urlencode('Ricerca prova'));

            $this->assertSame(200, $risposta->response()->getStatusCode());

            $dati = json_decode((string) $risposta->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);

            // Le etichette dei gruppi seguono la lingua dell'utente: si
            // guardano tutti gli indirizzi, così la prova vale in italiano e
            // in inglese.
            $tutteLeUrl = [];
            foreach ($dati['groups'] ?? [] as $voce) {
                $tutteLeUrl = array_merge($tutteLeUrl, array_column($voce['items'], 'url'));
            }

            $this->assertContains(
                site_url('families/form/' . $famiglia),
                $tutteLeUrl,
                'La ricerca globale non trova la famiglia: senza la casella in card non c\'è un altro modo'
            );
            $this->assertContains(
                site_url('payment_methods/form/' . $metodo),
                $tutteLeUrl,
                'La ricerca globale non trova il metodo di pagamento'
            );
            $this->assertContains(
                site_url('suppliers/view/' . $fornitore),
                $tutteLeUrl,
                'La ricerca globale non trova la scheda fornitore'
            );

            // Il codice SdI porta al metodo anche se il nome non si ricorda.
            $perCodice = $this->withSession([
                'user_id'           => $this->utente,
                'user_type'         => 1,
                'user_name'         => 'Admin',
                'active_company_id' => 1,
            ])->get('/search/global?q=MP05');

            $datiCodice = json_decode((string) $perCodice->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $urlCodice  = [];

            foreach ($datiCodice['groups'] ?? [] as $voce) {
                $urlCodice = array_merge($urlCodice, array_column($voce['items'], 'url'));
            }

            $this->assertContains(
                site_url('payment_methods/form/' . $metodo),
                $urlCodice,
                'La modalità SdI non porta al metodo di pagamento'
            );
        } finally {
            $this->testDb->transRollback();
        }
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
