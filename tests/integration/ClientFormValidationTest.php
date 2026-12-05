<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * I controlli fiscali valgono anche sul form cliente.
 *
 * Partiva IVA, codice fiscale e codice destinatario finiscono così come sono
 * nell'XML di ogni fattura: sul cliente la regola era ferma a `permit_empty`,
 * e il codice destinatario a `max_length[7]`, quindi «UF5C7» passava e la
 * fattura tornava indietro dallo SdI quando era già numerata.
 *
 * Qui si guarda quello che vede chi compila: il form si riapre con l'errore
 * accanto al campo, il cliente non nasce, e con dati validi il salvataggio
 * riesce. Ogni test gira in una transazione chiusa con rollback.
 *
 * @internal
 */
final class ClientFormValidationTest extends CIUnitTestCase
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
            $this->testDb->query('SELECT 1 FROM ip_clients LIMIT 1');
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

        $this->restoreConnections();

        parent::tearDown();
    }

    /**
     * Undici cifre con la cifra di controllo sbagliata: è il caso che prima
     * passava e tornava indietro come scarto dello SdI.
     */
    public function testPartitaIvaConCifraDiControlloSbagliataNonSalva(): void
    {
        $prima = $this->conta();

        $risposta = $this->inviaConToken('/clients/form', $this->dati(['client_vat_id' => 'IT11111111111']));

        $this->assertSame(200, $risposta->response()->getStatusCode(), 'Partita IVA non valida: il form deve riaprirsi');

        $html = (string) $risposta->response()->getBody();

        $this->assertStringContainsString('name="client_vat_id"', $html, 'Partita IVA non valida: attesa la pagina del form');
        $this->assertStringContainsString('La partita IVA non supera il controllo di validità', $html, 'Partita IVA non valida: manca il messaggio accanto al campo');
        $this->assertStringContainsString('value="IT11111111111"', $html, 'Partita IVA non valida: il valore rifiutato resta visibile per correggerlo');
        $this->assertStringNotContainsString('Cliente creato correttamente', $html, 'Partita IVA non valida: non deve annunciare il salvataggio');

        $this->assertSame($prima, $this->conta(), 'Partita IVA non valida: nessun cliente deve nascere in anagrafica');
    }

    /** Cinque caratteri: la vecchia max_length[7] li lasciava passare. */
    public function testCodiceDestinatarioFuoriMisuraNonSalva(): void
    {
        $prima = $this->conta();

        $risposta = $this->inviaConToken('/clients/form', $this->dati(['client_sdi_code' => 'UF5C7']));

        $this->assertSame(200, $risposta->response()->getStatusCode());

        $html = (string) $risposta->response()->getBody();

        $this->assertStringContainsString('Il codice destinatario è di sei o sette caratteri', $html, 'Codice destinatario: manca il messaggio accanto al campo');
        $this->assertSame($prima, $this->conta(), 'Codice destinatario fuori misura: nessun cliente deve nascere');
    }

    /** Codice fiscale di 16 caratteri con la lettera di controllo sbagliata. */
    public function testCodiceFiscaleConLetteraDiControlloSbagliataNonSalva(): void
    {
        $prima = $this->conta();

        $risposta = $this->inviaConToken('/clients/form', $this->dati(['client_tax_code' => 'RSSMRA80A01F205A']));

        $this->assertSame(200, $risposta->response()->getStatusCode());

        $html = (string) $risposta->response()->getBody();

        $this->assertStringContainsString('Il codice fiscale non supera il controllo di validità', $html);
        $this->assertSame($prima, $this->conta(), 'Codice fiscale non valido: nessun cliente deve nascere');
    }

    /** Con dati validi il cliente nasce: la regola controlla, non blocca tutto. */
    public function testDatiFiscaliValidiSalvanoIlCliente(): void
    {
        $risposta = $this->inviaConToken('/clients/form', $this->dati([
            'client_vat_id'   => 'IT01234567897',
            'client_tax_code' => 'RSSMRA80A01F205X',
            'client_sdi_code' => 'ABC1234',
        ]));

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Dati validi: atteso il salvataggio con redirect');

        $cliente = $this->testDb->query(
            'SELECT client_id FROM ip_clients WHERE client_name = ? ORDER BY client_id DESC LIMIT 1',
            ['Cliente Collaudo Fiscale']
        )->getRowArray();

        $this->assertNotNull($cliente, 'Dati validi: il cliente non è stato creato');
        $this->assertStringEndsWith('/clients/view/' . (int) $cliente['client_id'], (string) $risposta->response()->getHeaderLine('Location'));
    }

    /** @return array<string, string> */
    private function dati(array $sovrascritture = []): array
    {
        return $sovrascritture + [
            'client_name'     => 'Cliente Collaudo Fiscale',
            'client_type'     => 'company',
            'client_country'  => 'IT',
            'client_vat_id'   => '01234567897',
            'client_tax_code' => '01234567897',
            'client_active'   => '1',
        ];
    }

    private function conta(): int
    {
        return (int) $this->testDb->query('SELECT COUNT(*) AS n FROM ip_clients')->getRow()->n;
    }

    /**
     * POST con un token CSRF vero, preso dalla pagina del form come farebbe
     * il browser: il flusso passa dai filtri reali.
     */
    private function inviaConToken(string $url, array $dati, string $paginaModulo = '/clients/form'): TestResponse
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
