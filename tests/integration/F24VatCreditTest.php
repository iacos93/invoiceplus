<?php

use App\Models\F24LineModel;
use App\Models\SettingModel;
use App\Services\F24VatCredit;
use App\Services\VatService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Controllo del credito IVA 6099 nel modulo F24: quanto credito resta per
 * l'anno della delega, quanto ne hanno già preso le altre e quanto ne porta
 * questa. La delega in modifica resta fuori dal totale delle altre, altrimenti
 * il suo 6099 verrebbe contato due volte.
 *
 * Gli anni sono lontani (2040-2042) per non incontrare documenti veri della
 * copia; ogni prova gira in una transazione chiusa con rollback.
 *
 * @internal
 */
final class F24VatCreditTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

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
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $this->resetSettingsCache();

        $_SESSION['active_company_id'] = 1;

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
        $this->resetSettingsCache();

        parent::tearDown();
    }

    public function testIlControlloSommaLeAltreDelegheESeparaQuesta(): void
    {
        $this->impostazioni(['vat_credit_2040_c1' => '1500']);

        $questa = $this->delega(1, '2041-06-16', [['6099', 2040, 0, 300]]);
        $this->delega(1, '2041-06-16', [['6099', 2040, 0, 999]]);

        $righe = (new F24LineModel())->forF24($questa);
        $r     = F24VatCredit::forDelega($questa, '2041-06-16', $righe);

        $this->assertSame(2041, $r['year']);
        $this->assertSame(2040, $r['credit_year']);
        $this->assertSame(1500.0, $r['available']);
        // I 300 € della delega che si sta modificando non sono «altrove».
        $this->assertSame(999.0, $r['other']);
        $this->assertSame(300.0, $r['here']);
        $this->assertSame(0.0, $r['over']);
        $this->assertFalse($r['manual']);

        // Una delega nuova non esclude nessuno: le altre due sommano 1.299,
        // e con 600 € suoi supera di 399 € i 1.500 disponibili.
        $r = F24VatCredit::forDelega(null, '2041-06-16', [
            ['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_credit' => '600,00'],
        ]);

        $this->assertSame(1299.0, $r['other']);
        $this->assertSame(600.0, $r['here']);
        $this->assertSame(399.0, $r['over']);
    }

    public function testContanoSoloLaStessaAziendaLoStessoAnnoELoStessoCredito(): void
    {
        $this->impostazioni(['vat_credit_2040_c1' => '1500']);

        // Un'altra scadenza, un'altra azienda e un altro anno di credito non
        // entrano nel conto: la liquidazione li tratta come compensazioni
        // diverse, e sommarli direbbe un credito consumato che non c'è.
        $this->delega(1, '2042-03-16', [['6099', 2040, 0, 70]]);
        $this->delega(2, '2041-06-16', [['6099', 2040, 0, 500]]);
        $questa = $this->delega(1, '2041-06-16', [
            ['6099', 2040, 0, 100],
            ['6099', 2041, 0, 400],
        ]);

        $r = F24VatCredit::forDelega($questa, '2041-06-16', (new F24LineModel())->forF24($questa));

        $this->assertSame(0.0, $r['other']);
        $this->assertSame(100.0, $r['here']);
    }

    public function testUnaCifraScrittaAManoNonRicontaLeAltreDeleghe(): void
    {
        // Chi scrive il credito in Liquidazione IVA ha già tolto quello che
        // intendeva compensare: si confronta solo l'aggiunta di questa delega.
        $this->impostazioni(['vat_credit_2041_c1' => '1000']);

        $questa = $this->delega(1, '2041-06-16', [['6099', 2040, 0, 300]]);
        $this->delega(1, '2041-06-16', [['6099', 2040, 0, 999]]);

        $r = F24VatCredit::forDelega($questa, '2041-06-16', (new F24LineModel())->forF24($questa));

        $this->assertTrue($r['manual']);
        $this->assertSame(1000.0, $r['available']);
        $this->assertSame(0.0, $r['over']);

        // 1.200 € in una delega sola superano comunque i 1.000 scritti.
        $r = F24VatCredit::forDelega(null, '2041-06-16', [
            ['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_credit' => '1.200,00'],
        ]);

        $this->assertSame(1200.0, $r['here']);
        $this->assertSame(200.0, $r['over']);
    }

    public function testIlCreditoUsatoFuoriDallaLiquidazioneSiToglie(): void
    {
        $this->impostazioni([
            'vat_credit_2040_c1'      => '1500',
            'vat_credit_used_2041_c1' => '400',
        ]);

        $r = F24VatCredit::forDelega(null, '2041-06-16', []);

        $this->assertSame(1100.0, $r['available']);
    }

    public function testLImportoScrittoAllItalianaValeComeQuelloDelDatabase(): void
    {
        $this->impostazioni(['vat_credit_2040_c1' => '5000']);

        $r = F24VatCredit::forDelega(null, '2041-06-16', [
            ['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_credit' => '1.234,56'],
        ]);

        $this->assertSame(1234.56, $r['here']);
        $this->assertSame(0.0, $r['over']);
    }

    /**
     * @param list<array{0: string, 1: int, 2: float, 3: float}> $lines
     */
    private function delega(int $company, string $dueDate, array $lines = []): int
    {
        $this->testDb->table('ip_f24')->insert([
            'company_id' => $company, 'f24_due_date' => $dueDate, 'f24_amount' => 0, 'f24_period' => 'Prova credito',
        ]);

        $id  = (int) $this->testDb->insertID();
        $rows = [];

        foreach ($lines as $i => [$code, $year, $debit, $credit]) {
            $rows[] = [
                'f24_line_code'   => $code,
                'f24_line_year'   => $year,
                'f24_line_debit'  => $debit,
                'f24_line_credit' => $credit,
                'f24_line_order'  => $i + 1,
            ];
        }

        if ($rows !== []) {
            $this->assertTrue((new F24LineModel())->replaceFor($id, $rows));
        }

        return $id;
    }

    /** @param array<string, string> $extra */
    private function impostazioni(array $extra): void
    {
        (new SettingModel())->setSettings($extra + [
            'vat_periodicity_c1' => VatService::MONTHLY,
            'vat_cash_c1'        => '0',
            'vat_credit_2039_c1' => '0',
        ]);
        $this->resetSettingsCache();
    }

    private function resetSettingsCache(): void
    {
        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);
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
