<?php

use App\Models\InvoiceModel;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Filtri «scadenze vicine» e «pagate in parte» nella lista fatture.
 *
 * Servono a trovare gli incassi da inseguire: chi scade nei prossimi giorni
 * con qualcosa ancora da incassare, e chi ha ricevuto un acconto. Il punto che
 * non si vede a occhio è il perimetro — una fattura saldata scade comunque,
 * una bozza non è ancora emessa, e chi è già in ritardo resta dentro: un
 * arretrato è l'incasso più urgente di tutti, non uno che scade domani.
 * Per questo i casi si costruiscono qui, uno per riga, invece di contare su
 * quello che c'è nella copia del database.
 *
 * Le date di scadenza sono relative a oggi: il filtro lavora su una finestra
 * mobile, quindi valori fissi scadrebbero da soli dopo qualche settimana.
 *
 * @internal
 */
final class InvoicesDueFiltersTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    /** Anno delle righe di prova: fuori da qualunque archivio reale. */
    private const ANNO = 2199;

    // $testDb e non $db: CIUnitTestCase dichiara già $db senza tipo.
    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var array<string, int> */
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
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        // La cache delle impostazioni è statica e sopravvive al cambio di
        // connessione: senza azzerarla il test legge i valori di quello prima.
        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $this->preparaFatture();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->fatture !== []) {
            $ids = array_values($this->fatture);

            $this->testDb->table('ip_invoice_amounts')->whereIn('invoice_id', $ids)->delete();
            $this->testDb->table('ip_invoices')->whereIn('invoice_id', $ids)->delete();
            $this->testDb->close();
        }

        config('Database')->tests = $this->originalTests;

        $this->restoreConnections();

        parent::tearDown();
    }

    /**
     * Sette fatture, una per caso: in scadenza fra tre giorni, fra dieci,
     * lontana, saldata ma in scadenza, bozza in scadenza, acconto in scadenza,
     * acconto scaduto da dieci giorni — quello che deve continuare a comparire
     * fra le scadenze vicine pur essendo già in ritardo.
     */
    private function preparaFatture(): void
    {
        // L'emissione sta nell'anno di prova (il periodo della lista la usa),
        // la scadenza è relativa a oggi: la finestra del filtro è mobile.
        $creazione = self::ANNO . '-01-15';

        $this->fatture['sette']   = $this->creaFattura('DUE-1', 2, $creazione, '+3 days', 0.0, 122.0);
        $this->fatture['dieci']   = $this->creaFattura('DUE-2', 2, $creazione, '+10 days', 0.0, 122.0);
        $this->fatture['lontana'] = $this->creaFattura('DUE-3', 2, $creazione, '+40 days', 0.0, 122.0);
        $this->fatture['saldata'] = $this->creaFattura('DUE-4', 4, $creazione, '+3 days', 122.0, 0.0);
        $this->fatture['bozza']   = $this->creaFattura('DUE-5', 1, $creazione, '+3 days', 0.0, 122.0);
        $this->fatture['acconto'] = $this->creaFattura('DUE-6', 2, $creazione, '+10 days', 50.0, 72.0);
        $this->fatture['scaduto'] = $this->creaFattura('DUE-7', 2, $creazione, '-10 days', 50.0, 72.0);
    }

    private function creaFattura(string $numero, int $stato, string $creazione, string $scadenza, float $pagato, float $residuo): int
    {
        $this->testDb->table('ip_invoices')->insert([
            'user_id'              => 1,
            'client_id'            => 1,
            'invoice_group_id'     => 1,
            'invoice_status_id'    => $stato,
            'invoice_date_created' => $creazione,
            'invoice_date_due'     => date('Y-m-d', strtotime($scadenza)),
            'invoice_number'       => $numero,
            'invoice_url_key'      => md5($numero),
            'company_id'           => 1,
        ]);

        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_amounts')->insert([
            'invoice_id'            => $id,
            'invoice_item_subtotal' => $pagato + $residuo,
            'invoice_total'         => $pagato + $residuo,
            'invoice_paid'          => $pagato,
            'invoice_balance'       => $residuo,
        ]);

        return $id;
    }

    /**
     * @return list<int>
     */
    private function elenco(string $due = '', string $paid = ''): array
    {
        $righe = (new InvoiceModel())->getAllWithStatus('all', self::ANNO, 0, '', 0, 1, '', 'number', 'asc', '', $due, $paid);

        return array_map('intval', array_column($righe, 'invoice_id'));
    }

    public function testWithinSevenDaysKeepsTheNearestAndTheOverdue(): void
    {
        $this->assertSame(
            [$this->fatture['sette'], $this->fatture['scaduto']],
            $this->elenco('7'),
            'Entro sette giorni: la scadenza vicina e l\'arretrato, niente fatture saldate, niente bozze, niente scadenze più lontane'
        );
    }

    public function testWithinThirtyDaysAddsNextMonthAndKeepsTheOverdue(): void
    {
        $this->assertSame(
            [$this->fatture['sette'], $this->fatture['dieci'], $this->fatture['acconto'], $this->fatture['scaduto']],
            $this->elenco('30'),
            'Un arretrato da dieci giorni è dentro, chi scade fra quaranta giorni non è ancora vicino'
        );
    }

    public function testPartiallyPaidAreTheOnesWithAnOpenBalanceAfterAPayment(): void
    {
        $this->assertSame(
            [$this->fatture['acconto'], $this->fatture['scaduto']],
            $this->elenco('', 'partial'),
            'Un acconto vale anche su una fattura già scaduta: il residuo c\'è comunque'
        );
    }

    public function testTheTwoFiltersCombine(): void
    {
        $this->assertSame(
            [$this->fatture['acconto'], $this->fatture['scaduto']],
            $this->elenco('30', 'partial'),
            'Acconto e scadenza vicina sono tagli diversi dello stesso elenco'
        );
    }

    public function testPeriodTotalsFollowTheFilters(): void
    {
        $model = new InvoiceModel();

        $entro30 = $model->getPeriodTotals('all', self::ANNO, 0, '', '', '', '30', '');

        $this->assertSame(4, $entro30['count'], 'Il totale in testa alla lista deve contare le righe che si vedono');
        $this->assertSame(388.0, round((float) $entro30['balance'], 2), 'Il «da incassare» è il residuo delle sole righe filtrate, arretrato compreso');

        $acconti = $model->getPeriodTotals('all', self::ANNO, 0, '', '', '', '', 'partial');

        $this->assertSame(2, $acconti['count']);
        $this->assertSame(144.0, round((float) $acconti['balance'], 2));
    }

    public function testMonthlyTotalsFollowTheFilters(): void
    {
        $mesi = (new InvoiceModel())->getMonthlyTotals('all', self::ANNO, '', '', '', '30', '');

        $residuo = 0.0;
        $numero  = 0;

        foreach ($mesi as $mese) {
            $residuo += (float) $mese['balance'];
            $numero  += (float) $mese['total'];
        }

        $this->assertSame(388.0, round($residuo, 2), 'La barra dei mesi deve sommare le stesse righe della lista');
        $this->assertSame(488.0, round($numero, 2), 'L\'acconto pesa col suo totale, non col residuo');
    }

    public function testGroupActionsSeeTheSameFilteredRows(): void
    {
        // idsForList non ordina: è un insieme, non una pagina.
        $this->assertEqualsCanonicalizing(
            [$this->fatture['sette'], $this->fatture['dieci'], $this->fatture['acconto'], $this->fatture['scaduto']],
            (new InvoiceModel())->idsForList('all', self::ANNO, 0, '', '', '', '30', ''),
            'Un\'azione «su tutte» deve toccare le stesse righe che il filtro lascia vedere'
        );
    }

    public function testTheListFiltersFromTheAddress(): void
    {
        $html = html_entity_decode(
            (string) $this->withSession($this->sessione())
                ->get('/invoices/status/all?year=' . self::ANNO . '&due=7')
                ->response()
                ->getBody(),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $this->assertStringContainsString('DUE-1', $html, 'La fattura in scadenza fra tre giorni deve comparire');
        $this->assertStringContainsString('DUE-7', $html, 'Anche l\'arretrato da dieci giorni è un incasso da inseguire');
        $this->assertStringNotContainsString('DUE-2</a>', $html, 'Una scadenza fra dieci giorni non è entro sette');
        $this->assertStringNotContainsString('DUE-4</a>', $html, 'Una fattura saldata non è un incasso da inseguire');
        $this->assertStringContainsString('due=7', $html, 'I link degli altri filtri devono conservare la scadenza scelta');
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
