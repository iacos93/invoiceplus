<?php

use App\Models\SettingModel;
use App\Services\DashboardOverview;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * La Panoramica era un metodo da duecentosettanta righe dentro il controller:
 * i suoi numeri si potevano vedere solo aprendo la pagina, e una query che
 * cambiava risultato passava inosservata finché non la si guardava a occhio.
 *
 * Qui il calcolo si interroga direttamente sulla copia del database e si
 * controllano le relazioni fra i numeri (il totale è la somma degli stati non
 * in bozza, il donut somma i valori positivi, il massimo del grafico non è mai
 * zero, i delta non esistono per "tutti gli anni"). Se la copia non c'è, il
 * test si salta.
 *
 * @internal
 */
final class DashboardOverviewTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');

        $this->originalTests = $config->tests;
        $config->tests = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile');
        }

        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testITotaliSonoLaSommaDegliStatiSenzaBozze(): void
    {
        $dati = (new DashboardOverview())->overview((int) date('Y'));

        $atteso = 0.0;
        $conteggio = 0;
        foreach ($dati['invoice_status_totals'] as $riga) {
            if ((int) ($riga['invoice_status_id'] ?? 0) === 1) {
                continue;
            }
            $atteso += (float) ($riga['sum_total'] ?? 0);
            $conteggio += (int) ($riga['num_total'] ?? 0);
        }

        $this->assertSame(round($atteso, 2), round((float) $dati['invoice_total'], 2));
        $this->assertSame($conteggio, (int) $dati['invoice_count']);

        $donut = array_sum(array_column($dati['donut_data'], 'value'));
        $this->assertSame(round($donut, 2), round((float) $dati['donut_total'], 2));
    }

    public function testLeSerieHannoSeiMesiEIlMassimoNonEZero(): void
    {
        $dati = (new DashboardOverview())->overview(0);

        $this->assertCount(6, $dati['chart_series']);
        $this->assertCount(6, $dati['quote_series']);
        $this->assertCount(6, $dati['expense_series']);
        $this->assertCount(6, $dati['profit_series']);
        // La card IVA segue la liquidazione: stesso saldo, stesso anno.
        $this->assertContains(count($dati['iva_series']), [4, 12]);
        $posizione = (new \App\Libraries\VatReport())->position((int) $dati['iva_year']);
        $this->assertEqualsWithDelta($posizione['net'], $dati['iva_total'], 0.001);
        $this->assertGreaterThanOrEqual(1.0, (float) $dati['chart_max']);

        // "Tutti gli anni" non ha un anno precedente: niente delta.
        $this->assertNull($dati['invoice_delta']);
        $this->assertNull($dati['profit_delta']);

        // Il tasso di incasso è una percentuale (il model moltiplica per 100):
        // un tasso fuori da 0-100 significa che i saldi non tornano.
        $this->assertGreaterThanOrEqual(0.0, (float) $dati['collection_rate']);
        $this->assertLessThanOrEqual(100.0, (float) $dati['collection_rate']);
    }

    public function testLUtileEDifferenzaFraRicaviNettiECostiNetti(): void
    {
        $dati = (new DashboardOverview())->overview(0);

        $this->assertSame(
            round((float) $dati['invoice_net'] - (float) $dati['expenses_net'], 2),
            round((float) $dati['profit_total'], 2)
        );
    }

    public function testLaCardIvaNascostaNonCalcolaLeLiquidazioni(): void
    {
        // Azienda forfettaria nuova (id alto, così non è già nella cache di
        // active_company()): la card IVA non compare, e non si pagano le due
        // liquidazioni — l'anno e quello prima — che la vista scarterebbe.
        $companyId = 990001;

        $this->testDb->transBegin();
        $this->testDb->table('ip_companies')->insert([
            'company_id'   => $companyId,
            'company_name' => 'Forfettaria di prova',
            'company_form' => 'forfettario',
        ]);

        try {
            $_SESSION['active_company_id'] = $companyId;

            $dati = (new DashboardOverview())->overview((int) date('Y'));

            $this->assertTrue($dati['iva_hidden']);
            // Nessuna liquidazione calcolata: la serie della sparkline sarebbe
            // di 12 (o 4) periodi anche senza movimenti.
            $this->assertSame([], $dati['iva_series']);
            $this->assertSame(0.0, $dati['iva_total']);
            $this->assertSame(0.0, $dati['iva_payable_tax']);
            $this->assertSame(0.0, $dati['iva_split_tax']);
            $this->assertNull($dati['iva_delta']);
            // Il resto della Panoramica resta quello di sempre.
            $this->assertCount(6, $dati['chart_series']);
            $this->assertIsArray($dati['donut_data']);
        } finally {
            $_SESSION['active_company_id'] = 1;
            $this->testDb->transRollback();
        }
    }

    public function testLaFinestraIvaNonCompareNelPannelloPerUnaForfettaria(): void
    {
        // Stesso caso del test sopra, ma sulla pagina vera: con la card
        // nascosta il pannello «Personalizza finestre» non deve offrire una
        // finestra che non mostra niente.
        $companyId = 990002;

        $this->testDb->transBegin();
        $this->testDb->table('ip_companies')->insert([
            'company_id'   => $companyId,
            'company_name' => 'Forfettaria di prova',
            'company_form' => 'forfettario',
        ]);

        $utente = (int) ($this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow()->user_id ?? 1);

        try {
            $corpo = (string) $this->withSession([
                'user_id'           => $utente,
                'user_type'         => 1,
                'user_name'         => 'Admin',
                'active_company_id' => $companyId,
            ])->get('dashboard')->response()->getBody();

            $this->assertStringNotContainsString('<input type="checkbox" value="iva"', $corpo);
            // Le altre finestre restano, pannello compreso.
            $this->assertStringContainsString('<input type="checkbox" value="ricavi"', $corpo);
            $this->assertStringContainsString('ip-windows-panel', $corpo);
        } finally {
            $this->testDb->transRollback();
        }
    }

    public function testLImportoDellaCardIvaApreLaLiquidazione(): void
    {
        $utente = (int) ($this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow()->user_id ?? 1);

        $corpo = (string) $this->withSession([
            'user_id'           => $utente,
            'user_type'         => 1,
            'user_name'         => 'Admin',
            'active_company_id' => 1,
        ])->get('dashboard')->response()->getBody();

        // La cifra grande della card IVA è un link come nelle altre finestre
        // KPI: prima era un <div>, quindi il clic non faceva nulla.
        $this->assertMatchesRegularExpression(
            '~<a class="card-value[^"]*"\s+href="[^"]*/vat\?year=\d+"~',
            $corpo
        );
    }

    /**
     * Svuota la cache statica delle connessioni: senza, quella già aperta
     * verrebbe riusata al posto della copia.
     */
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
