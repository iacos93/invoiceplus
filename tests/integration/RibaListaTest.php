<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * La pagina RiBa è una lista, e si presenta come le altre.
 *
 * Le fatture da presentare stavano in una sezione da documento con la tabella
 * delle righe fattura: intestazioni, righe e scheda sul telefono erano di
 * un'altra famiglia. Il test crea un metodo RiBa e una fattura aperta che lo
 * usa, apre la pagina e controlla che la fattura sia nella card delle liste,
 * con la casella che la include nel flusso e le etichette per il telefono.
 *
 * @internal
 */
final class RibaListaTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $metodo = 0;

    private int $fattura = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');

        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->restoreConnections();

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

        $this->testDb->table('ip_payment_methods')->insert([
            'payment_method_name'     => 'Ricevuta bancaria di prova',
            'payment_method_sdi_code' => 'MP12',
        ]);
        $this->metodo = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoices')->insert([
            'user_id'              => 1,
            'client_id'            => 1,
            'invoice_group_id'     => 1,
            'invoice_status_id'    => 2,
            'invoice_date_created' => '2199-03-10',
            'invoice_date_due'     => '2199-04-30',
            'invoice_number'       => 'RIBA-LISTA-1',
            'invoice_url_key'      => md5('RIBA-LISTA-1'),
            'payment_method'       => $this->metodo,
            'company_id'           => 1,
        ]);
        $this->fattura = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_amounts')->insert([
            'invoice_id'            => $this->fattura,
            'invoice_item_subtotal' => 305.0,
            'invoice_total'         => 305.0,
            'invoice_paid'          => 0.0,
            'invoice_balance'       => 305.0,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            if ($this->fattura > 0) {
                $this->testDb->table('ip_invoice_amounts')->where('invoice_id', $this->fattura)->delete();
                $this->testDb->table('ip_invoices')->where('invoice_id', $this->fattura)->delete();
            }
            if ($this->metodo > 0) {
                $this->testDb->table('ip_payment_methods')->where('payment_method_id', $this->metodo)->delete();
            }
            $this->testDb->close();
        }

        config('Database')->tests = $this->originalTests;

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testLeFattureDaPresentareSonoNellaCardDelleListe(): void
    {
        $html = (string) $this->withSession([
            'user_id'           => 1,
            'user_type'         => 1,
            'user_name'         => 'Prova',
            'user_email'        => 'prova@example.test',
            'user_company_id'   => 1,
            'active_company_id' => 1,
        ])->get('/riba')->response()->getBody();

        $this->assertStringContainsString('RIBA-LISTA-1', $html);

        $card = strpos($html, 'class="card ip-table-card"');
        $this->assertNotFalse($card, 'Le fatture devono stare nella card delle liste');
        $this->assertGreaterThan($card, strpos($html, 'RIBA-LISTA-1'));

        $this->assertStringContainsString('class="table table-hover ip-table-card-collapse"', $html);
        $this->assertStringNotContainsString('class="ip-items-table"', $html, 'Non è la tabella delle righe di un documento');

        // La casella che la include nel flusso, e le etichette che servono
        // alla scheda sul telefono.
        $this->assertMatchesRegularExpression('/name="invoice_ids\[\]" value="' . $this->fattura . '"/', $html);
        $this->assertStringContainsString('id="riba_all"', $html);
        $this->assertStringContainsString('data-label="Scadenza"', $html);
    }

    private function restoreConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
    }
}
