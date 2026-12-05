<?php

use App\Models\InvoiceModel;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Filtro per stato della trasmissione allo SdI nella lista fatture.
 *
 * Lo stato SdI era visibile solo riga per riga: per sapere cosa non è ancora
 * partito bisognava scorrere l'anno e aprire le fatture. Il filtro risponde a
 * tre domande distinte — mai trasmessa, inviata e ancora senza esito, scartata
 * — e la parte che non si vede a occhio è «ultima trasmissione»: una fattura
 * scartata e poi rinviata con esito positivo non deve restare nella coda degli
 * scarti. Per questo i casi si costruiscono qui, compresa la risanata.
 *
 * Le righe di prova stanno in un anno che nessun dato reale usa, così i
 * conteggi sono esatti e non dipendono da cosa contiene la copia del database.
 *
 * @internal
 */
final class SdiFilterTest extends CIUnitTestCase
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
        // connessione: senza azzerarla il test legge i valori del test che
        // l'ha preceduto.
        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $this->preparaFatture();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->fatture !== []) {
            $ids = array_values($this->fatture);
            $this->testDb->table('ip_sdi_transmissions')->whereIn('invoice_id', $ids)->delete();
            $this->testDb->table('ip_invoices')->whereIn('invoice_id', $ids)->delete();
        }

        if ($this->testDb !== null) {
            $this->testDb->close();
        }

        config('Database')->tests = $this->originalTests;

        $this->restoreConnections();

        parent::tearDown();
    }

    /**
     * Cinque fatture, una per caso: mai inviata, bozza, scartata, scartata e
     * poi rinviata, inviata in attesa di esito.
     */
    private function preparaFatture(): void
    {
        // 2 = inviata: una fattura che può partire davvero (la bozza no).
        $this->fatture['da_inviare'] = $this->creaFattura(2, '01', 'SDIF-1');
        $this->fatture['bozza']      = $this->creaFattura(1, '02', 'SDIF-2');
        $this->fatture['scartata']   = $this->creaFattura(2, '03', 'SDIF-3');
        $this->fatture['risanata']   = $this->creaFattura(2, '04', 'SDIF-4');
        $this->fatture['in_attesa']  = $this->creaFattura(2, '05', 'SDIF-5');

        $this->trasmetti($this->fatture['scartata'], 'NS');
        // La risanata: lo scarto resta nel log, l'ultima trasmissione è quella
        // buona. Conta l'ultima, non "esiste uno scarto".
        $this->trasmetti($this->fatture['risanata'], 'NS');
        $this->trasmetti($this->fatture['risanata'], 'RC');
        $this->trasmetti($this->fatture['in_attesa'], 'pending');
    }

    private function creaFattura(int $stato, string $giorno, string $numero): int
    {
        $this->testDb->table('ip_invoices')->insert([
            'user_id'             => 1,
            'client_id'           => 1,
            'invoice_group_id'    => 1,
            'invoice_status_id'   => $stato,
            'invoice_date_created' => self::ANNO . '-03-' . $giorno,
            'invoice_date_due'    => self::ANNO . '-04-' . $giorno,
            'invoice_number'      => $numero,
            'invoice_url_key'     => md5($numero),
            'company_id'          => 1,
        ]);

        return (int) $this->testDb->insertID();
    }

    private function trasmetti(int $invoiceId, ?string $esito): void
    {
        $this->testDb->table('ip_sdi_transmissions')->insert([
            'invoice_id' => $invoiceId,
            'filename'   => 'IT01234567890_' . $invoiceId . '_' . ($esito ?? 'X') . '.xml',
            'channel'    => 'manual',
            'esito'      => $esito,
            'sent_at'    => self::ANNO . '-03-10 10:00:00',
        ]);
    }

    /**
     * @return list<int>
     */
    private function elenco(string $sdi): array
    {
        $righe = (new InvoiceModel())->getAllWithStatus('all', self::ANNO, 0, '', 0, 1, '', 'number', 'asc', $sdi);

        return array_map('intval', array_column($righe, 'invoice_id'));
    }

    public function testDaInviareSonoLeFattureMaiPartiteSenzaLeBozze(): void
    {
        $this->assertSame(
            [$this->fatture['da_inviare']],
            $this->elenco('none'),
            'La coda «da inviare» deve contenere solo le fatture senza trasmissione, senza le bozze'
        );
    }

    public function testScartateGuardaSoloLUltimaTrasmissione(): void
    {
        $this->assertSame(
            [$this->fatture['scartata']],
            $this->elenco('ns'),
            'Una fattura scartata e poi rinviata non deve restare fra gli scarti'
        );
    }

    public function testInAttesaSonoLeTrasmissioniSenzaEsito(): void
    {
        $this->assertSame([$this->fatture['in_attesa']], $this->elenco('pending'));
    }

    public function testSenzaFiltroSiVedonoTutte(): void
    {
        $this->assertSame(
            array_values($this->fatture),
            $this->elenco(''),
            'Il filtro spento deve lasciare la lista com\'era'
        );
    }

    public function testITotaliDelPeriodoSeguonoIlFiltro(): void
    {
        $totali = (new InvoiceModel())->getPeriodTotals('all', self::ANNO, 0, '', '', 'ns');

        $this->assertSame(1, $totali['count'], 'Il totale in testa alla lista deve contare le righe filtrate');
    }

    public function testLaListaSiFiltraDallIndirizzo(): void
    {
        $html = html_entity_decode(
            (string) $this->withSession($this->sessione())
                ->get('/invoices/status/all?year=' . self::ANNO . '&sdi=ns')
                ->response()
                ->getBody(),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $this->assertStringContainsString('SDIF-3', $html, 'La fattura scartata deve comparire');
        $this->assertStringNotContainsString('SDIF-1', $html, 'Una fattura mai trasmessa non è uno scarto');
        $this->assertStringNotContainsString('SDIF-5', $html, 'Una fattura in attesa di esito non è uno scarto');
        $this->assertStringContainsString('sdi=ns', $html, 'I link dei filtri devono conservare lo stato SdI scelto');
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
