<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * Il percorso di scrittura delle tipologie di unità, dal POST alla riga.
 *
 * UnitTypeCatalogTest prova solo le regole pure (codice dal nome, gruppi): qui
 * si passa dal controller vero e dai filtri veri, come in CrudFormsSaveTest.
 * Si tengono fermi i tre punti che le prove pure non possono vedere: la
 * creazione salva davvero, la rinomina cambia il nome ma non il codice — le
 * unità lo citano in ip_units.unit_type — e una tipologia in uso non si
 * elimina.
 *
 * Gira sulla copia del database e scrive in una transazione annullata alla
 * fine; senza la copia si salta, come gli altri test d'integrazione.
 *
 * @internal
 */
final class UnitTypeWritesTest extends CIUnitTestCase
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

        $config                    = config('Database');
        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_unit_types LIMIT 1');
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

    public function testTipologiaSiCrea(): void
    {
        $risposta = $this->inviaConToken('/unit_types/form', [
            'unit_type_name'  => 'Collaudo Tipologia',
            'unit_type_order' => '15',
        ], '/unit_types/form');

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Tipologia: la creazione deve salvare');

        $riga = $this->testDb->query(
            'SELECT unit_type_code, unit_type_order FROM ip_unit_types WHERE unit_type_name = ? LIMIT 1',
            ['Collaudo Tipologia']
        )->getRowArray();

        $this->assertNotNull($riga, 'Tipologia: riga non creata');
        $this->assertSame('collaudo-tipologia', (string) $riga['unit_type_code'], 'Tipologia: il codice non viene dal nome');
        $this->assertSame(15, (int) $riga['unit_type_order'], 'Tipologia: ordine non scritto');
    }

    /**
     * La rinomina cambia il nome e lascia il codice: se cambiasse anche quello,
     * ogni unità di quella tipologia finirebbe in «Altro».
     */
    public function testTipologiaSiRinominaSenzaCambiareIlCodice(): void
    {
        $prima = $this->testDb->query(
            'SELECT unit_type_id, unit_type_code FROM ip_unit_types ORDER BY unit_type_order, unit_type_id LIMIT 1'
        )->getRowArray();

        $this->assertNotNull($prima, 'Tipologia: nessuna tipologia di serie nella copia');

        $url = '/unit_types/form/' . (int) $prima['unit_type_id'];

        $risposta = $this->inviaConToken($url, [
            'unit_type_name'  => 'Collaudo Rinominata',
            'unit_type_order' => '12',
        ], $url);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Rinomina: la modifica deve salvare');

        $dopo = $this->testDb->query(
            'SELECT unit_type_name, unit_type_code, unit_type_order FROM ip_unit_types WHERE unit_type_id = ?',
            [(int) $prima['unit_type_id']]
        )->getRowArray();

        $this->assertSame('Collaudo Rinominata', (string) $dopo['unit_type_name'], 'Rinomina: nome non scritto');
        $this->assertSame((string) $prima['unit_type_code'], (string) $dopo['unit_type_code'], 'Rinomina: il codice è cambiato');
        $this->assertSame(12, (int) $dopo['unit_type_order'], 'Rinomina: ordine non scritto');
    }

    /**
     * Una tipologia usata da un'unità non si elimina: la pagina risponde con
     * l'avviso e la riga resta. Senza questa guardia quelle unità
     * ricomparirebbero tutte sotto «Altro».
     */
    public function testTipologiaInUsoNonSiElimina(): void
    {
        $tipo = $this->testDb->query(
            "SELECT unit_type_id, unit_type_code FROM ip_unit_types WHERE unit_type_code = 'pezzi' LIMIT 1"
        )->getRowArray();

        $this->assertNotNull($tipo, 'Tipologia: «pezzi» non è nella copia');

        $this->testDb->query(
            'INSERT INTO ip_units (unit_name, unit_name_plrl, unit_type) VALUES (?, ?, ?)',
            ['Collaudo Unità Tipo', 'Collaudo Unità Tipi', (string) $tipo['unit_type_code']]
        );

        $risposta = $this->inviaConToken(
            '/unit_types/delete/' . (int) $tipo['unit_type_id'],
            [],
            '/unit_types'
        );

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Eliminazione: deve tornare alla lista');

        $conta = (int) $this->testDb->query(
            'SELECT COUNT(*) AS n FROM ip_unit_types WHERE unit_type_id = ?',
            [(int) $tipo['unit_type_id']]
        )->getRow()->n;

        $this->assertSame(1, $conta, 'Eliminazione: la tipologia in uso è stata eliminata');

        $unita = (int) $this->testDb->query(
            'SELECT COUNT(*) AS n FROM ip_units WHERE unit_type = ?',
            [(string) $tipo['unit_type_code']]
        )->getRow()->n;

        $this->assertGreaterThan(0, $unita, 'Eliminazione: le unità della tipologia sono sparite');
    }

    /**
     * POST con un token CSRF vero, preso dalla pagina come farebbe il browser.
     *
     * @param array<string, mixed> $dati
     */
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
