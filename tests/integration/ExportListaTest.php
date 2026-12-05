<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Preventivi e pagamenti si esportano con gli stessi filtri della lista.
 *
 * Il file deve contenere le righe che si vedono a schermo: stato e preferiti
 * per i preventivi, metodo di pagamento per gli incassi. Un'esportazione con
 * una query propria direbbe una cosa diversa dalla pagina da cui è partita,
 * ed è il difetto che questi casi sorvegliano — non la presenza del bottone.
 *
 * Le righe di prova stanno in un anno che nessun dato reale usa.
 *
 * @internal
 */
final class ExportListaTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private const ANNO = 2199;

    // $testDb e non $db: CIUnitTestCase dichiara già $db senza tipo.
    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $cliente = 0;

    private int $metodoA = 0;

    private int $metodoB = 0;

    /** @var list<int> */
    private array $preventivi = [];

    /** @var list<int> */
    private array $pagamenti = [];

    /** @var list<int> Fatture create solo per dare un documento agli incassi. */
    private array $fatture = [];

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
            $this->testDb->query('SELECT 1 FROM ip_quotes LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $this->testDb->table('ip_clients')->insert(['client_name' => 'Cliente Prova']);
        $this->cliente = (int) $this->testDb->insertID();

        // Due metodi distinti: l'esportazione filtrata per metodo deve
        // contenere una riga sola.
        $this->metodoA = $this->creaMetodo('Metodo A');
        $this->metodoB = $this->creaMetodo('Metodo B');

        // Un preventivo per stato: bozza e inviato.
        $bozza   = $this->creaPreventivo('PREV-BOZZA', 1);
        $inviato = $this->creaPreventivo('PREV-INVIATO', 2);

        $this->preventivi = [$bozza, $inviato];

        $this->pagamenti = [
            $this->creaPagamento($this->metodoA, 90.00),
            $this->creaPagamento($this->metodoB, 130.00),
        ];
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            if ($this->pagamenti !== []) {
                $this->testDb->table('ip_payments')->whereIn('payment_id', $this->pagamenti)->delete();
            }

            if ($this->fatture !== []) {
                $this->testDb->table('ip_invoices')->whereIn('invoice_id', $this->fatture)->delete();
            }

            if ($this->preventivi !== []) {
                $this->testDb->table('ip_quote_amounts')->whereIn('quote_id', $this->preventivi)->delete();
                $this->testDb->table('ip_quotes')->whereIn('quote_id', $this->preventivi)->delete();
            }

            foreach ([$this->metodoA, $this->metodoB] as $metodo) {
                if ($metodo > 0) {
                    $this->testDb->table('ip_payment_methods')->where('payment_method_id', $metodo)->delete();
                }
            }

            if ($this->cliente > 0) {
                $this->testDb->table('ip_clients')->where('client_id', $this->cliente)->delete();
            }

            $this->testDb->close();
        }

        config('Database')->tests = $this->originalTests;

        $this->restoreConnections();

        parent::tearDown();
    }

    private function creaMetodo(string $nome): int
    {
        $this->testDb->table('ip_payment_methods')->insert(['payment_method_name' => $nome]);

        return (int) $this->testDb->insertID();
    }

    private function creaPreventivo(string $numero, int $stato): int
    {
        $this->testDb->table('ip_quotes')->insert([
            'user_id'              => 1,
            'client_id'            => $this->cliente,
            'invoice_group_id'     => 1,
            'quote_status_id'      => $stato,
            'quote_date_created'   => self::ANNO . '-04-01',
            'quote_date_expires'   => self::ANNO . '-05-01',
            'quote_number'         => $numero,
            'quote_url_key'        => md5($numero),
            'company_id'           => 1,
        ]);

        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_quote_amounts')->insert([
            'quote_id'    => $id,
            'quote_total' => 100.00,
        ]);

        return $id;
    }

    private function creaPagamento(int $metodo, float $importo): int
    {
        // Un pagamento appartiene a una fattura: la lista e l'esportazione
        // entrano in join con ip_invoices e ip_clients, quindi serve un
        // documento vero.
        $this->testDb->table('ip_invoices')->insert([
            'user_id'              => 1,
            'client_id'            => $this->cliente,
            'invoice_group_id'     => 1,
            'invoice_status_id'    => 2,
            'invoice_date_created' => self::ANNO . '-04-02',
            'invoice_date_due'     => self::ANNO . '-05-02',
            'invoice_number'       => 'FATT-' . $metodo,
            'invoice_url_key'      => md5('FATT-' . $metodo),
            'company_id'           => 1,
        ]);

        $invoiceId = (int) $this->testDb->insertID();
        $this->fatture[] = $invoiceId;

        $this->testDb->table('ip_payments')->insert([
            'invoice_id'        => $invoiceId,
            'payment_method_id' => $metodo,
            'payment_date'      => self::ANNO . '-04-10',
            'payment_amount'    => $importo,
        ]);

        return (int) $this->testDb->insertID();
    }

    public function testIPreventiviEsconoConLoStatoDellaLista(): void
    {
        $body = $this->scarica('/exports/quotes?status=draft&year=' . self::ANNO);

        $this->assertStringContainsString('PREV-BOZZA', $body, 'Il preventivo in bozza deve esserci');
        $this->assertStringNotContainsString(
            'PREV-INVIATO',
            $body,
            'Con la lista filtrata sulle bozze il file non deve contenere gli inviati'
        );
    }

    public function testIPagamentiEsconoConIlMetodoDellaLista(): void
    {
        $body = $this->scarica('/exports/payments?method=' . $this->metodoA . '&year=' . self::ANNO);

        // Nel foglio gli importi sono numeri veri, quindi col punto decimale.
        $this->assertStringContainsString('90.00', $body, 'L\'incasso del metodo scelto deve esserci');
        $this->assertStringNotContainsString(
            '130.00',
            $body,
            'Gli incassi di un altro metodo non appartengono a questa esportazione'
        );
    }

    public function testLeListeOffronoIlBottoneConIFiltriAccesi(): void
    {
        $preventivi = $this->apri('/quotes/status/sent?year=' . self::ANNO);

        $this->assertStringContainsString('Preventivi in XLS', $preventivi, 'Manca il bottone nella lista preventivi');
        $this->assertStringContainsString(
            'exports/quotes?status=sent',
            $preventivi,
            'Il bottone deve portarsi dietro lo stato della lista'
        );

        $pagamenti = $this->apri('/payments/method/' . $this->metodoB . '?year=' . self::ANNO);

        $this->assertStringContainsString('Pagamenti in XLS', $pagamenti, 'Manca il bottone nella lista pagamenti');
        $this->assertStringContainsString(
            'exports/payments?method=' . $this->metodoB,
            $pagamenti,
            'Il bottone deve portarsi dietro il metodo della lista'
        );
    }

    private function scarica(string $url): string
    {
        $result = $this->withSession($this->sessione())->get($url);

        $this->assertSame(200, $result->response()->getStatusCode(), 'L\'esportazione deve rispondere');

        return (string) $result->response()->getBody();
    }

    private function apri(string $url): string
    {
        return html_entity_decode(
            (string) $this->withSession($this->sessione())->get($url)->response()->getBody(),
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
