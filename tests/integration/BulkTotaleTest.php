<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Totale delle righe selezionate nella barra delle azioni di gruppo.
 *
 * La barra diceva solo quante righe erano spuntate; la cifra si sommava a
 * mano. La somma vive nel browser, quindi quello che il server deve garantire
 * è il contratto del markup: ogni casella porta il proprio importo in
 * data-amount (le fatture anche il residuo in data-balance), e la barra porta
 * i testi e la configurazione con cui scrivere il totale. Senza una di queste
 * parti lo script non ha niente da sommare o scrive la cifra con i separatori
 * sbagliati.
 *
 * Le righe di prova stanno in un anno che nessun dato reale usa.
 *
 * @internal
 */
final class BulkTotaleTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private const ANNO = 2199;

    // $testDb e non $db: CIUnitTestCase dichiara già $db senza tipo.
    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var list<int> */
    private array $fatture = [];

    /** @var list<int> */
    private array $pagamenti = [];

    private int $cliente = 0;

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

        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        // La lista pagamenti entra in join con il cliente: senza una riga vera
        // l'incasso non comparirebbe e il test non direbbe niente sulla barra.
        $this->testDb->table('ip_clients')->insert(['client_name' => 'Cliente Prova']);
        $this->cliente = (int) $this->testDb->insertID();

        // Una fattura interamente da incassare e una pagata a metà: il residuo
        // della selezione è la somma dei saldi, non dei totali.
        $this->fatture[] = $this->creaFattura('BULK-1', 100.00, 100.00);
        $this->fatture[] = $this->creaFattura('BULK-2', 250.00, 50.00);

        $this->pagamenti[] = $this->creaPagamento($this->fatture[0], 90.00);
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            if ($this->pagamenti !== []) {
                $this->testDb->table('ip_payments')->whereIn('payment_id', $this->pagamenti)->delete();
            }

            if ($this->fatture !== []) {
                $this->testDb->table('ip_invoice_amounts')->whereIn('invoice_id', $this->fatture)->delete();
                $this->testDb->table('ip_invoices')->whereIn('invoice_id', $this->fatture)->delete();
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

    private function creaFattura(string $numero, float $totale, float $saldo): int
    {
        $this->testDb->table('ip_invoices')->insert([
            'user_id'              => 1,
            'client_id'            => $this->cliente,
            'invoice_group_id'     => 1,
            'invoice_status_id'    => 2,
            'invoice_date_created' => self::ANNO . '-05-01',
            'invoice_date_due'     => self::ANNO . '-06-01',
            'invoice_number'       => $numero,
            'invoice_url_key'      => md5($numero),
            'company_id'           => 1,
        ]);

        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_amounts')->insert([
            'invoice_id'        => $id,
            'invoice_item_subtotal' => $totale,
            'invoice_total'     => $totale,
            'invoice_paid'      => $totale - $saldo,
            'invoice_balance'   => $saldo,
        ]);

        return $id;
    }

    private function creaPagamento(int $invoiceId, float $importo): int
    {
        $this->testDb->table('ip_payments')->insert([
            'invoice_id'     => $invoiceId,
            'payment_date'   => self::ANNO . '-05-10',
            'payment_amount' => $importo,
        ]);

        return (int) $this->testDb->insertID();
    }

    public function testLeCaselleDelleFatturePortanoTotaleEResiduo(): void
    {
        $html = html_entity_decode($this->apri('/invoices/status/all?year=' . self::ANNO), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString(
            'data-amount="100.00"',
            $html,
            'La casella della prima fattura deve portare il proprio totale'
        );
        $this->assertStringContainsString(
            'data-amount="250.00"',
            $html,
            'La casella della seconda fattura deve portare il proprio totale'
        );
        $this->assertStringContainsString(
            'data-balance="50.00"',
            $html,
            'Il residuo da incassare è il saldo della fattura, non il totale'
        );
        $this->assertStringContainsString(
            'id="ip-bulk-total"',
            $html,
            'Manca lo spazio in cui lo script scrive il totale della selezione'
        );
        $this->assertStringContainsString('data-template-total="Totale %s"', $html);
        $this->assertStringContainsString('data-template-balance="da incassare %s"', $html);
    }

    public function testLaBarraPortaLaFormattazioneDellaValuta(): void
    {
        $html = html_entity_decode($this->apri('/invoices/status/all?year=' . self::ANNO), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertSame(
            1,
            // Le virgolette del JSON sono già state decodificate: si chiude alla
            // prima graffa seguita da virgoletta.
            preg_match('/data-currency="(\{.*?\})"/s', $html, $trovato),
            'La barra non porta la configurazione della valuta: lo script scriverebbe la cifra a modo suo'
        );

        $config = json_decode($trovato[1], true);

        $this->assertSame('.', $config['thousands'], 'Migliaia separate come in format_currency');
        $this->assertSame(',', $config['decimal'], 'Decimali separati come in format_currency');
        $this->assertSame(2, $config['decimals']);
        $this->assertSame(currency_symbol(), $config['symbol']);
        $this->assertSame(get_setting('currency_symbol_placement', 'afterspace'), $config['placement']);
    }

    public function testIPagamentiPortanoSoloIlTotale(): void
    {
        $html = html_entity_decode($this->apri('/payments?year=' . self::ANNO), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString('data-amount="90.00"', $html, 'La casella del pagamento deve portare il proprio importo');
        $this->assertStringNotContainsString(
            'data-balance=',
            $html,
            'Un pagamento non ha un residuo da incassare: niente seconda cifra nella barra'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function apri(string $url): string
    {
        return (string) $this->withSession($this->sessione())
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
