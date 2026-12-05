<?php

use App\Models\PaymentModel;
use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La lista pagamenti ha un periodo: anno e mese filtrano le righe **e** il
 * totale della testata.
 *
 * Era l'unica lista senza filtro di periodo: la testata diceva «Incassato»
 * sull'intero archivio anche a chi cercava il solo novembre, e la cifra non
 * seguiva nessuna scelta. Qui si fissa il patto sulla copia del database: le
 * righe mostrate stanno tutte nel periodo chiesto, il totale è la somma di
 * quelle righe (non dell'archivio) e metodo e periodo si sommano invece di
 * annullarsi.
 *
 * Se la copia non c'è, il test si salta.
 *
 * @internal
 */
final class PaymentsPeriodTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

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
            \Config\Database::connect()->query('SELECT 1 FROM ip_payments LIMIT 1');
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

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Le connessioni si chiudono prima di dimenticarle: lasciate aperte
        // restano vive fino alla fine della suite e, con un test in più,
        // esauriscono max_connections e gli ultimi test si saltano.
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

    /**
     * Un pagamento qualsiasi della copia: anno e mese che di sicuro hanno righe.
     */
    private function unPeriodoConIncassi(): array
    {
        $righe = (new PaymentModel())->getPage(1000, 1);

        if ($righe === []) {
            $this->markTestSkipped('Nessun pagamento nella copia del database');
        }

        $data = (string) $righe[0]['payment_date'];

        return [(int) substr($data, 0, 4), (int) substr($data, 5, 2)];
    }

    public function testLeRigheStannoTutteNelPeriodoChiesto(): void
    {
        [$anno, $mese] = $this->unPeriodoConIncassi();

        $model = new PaymentModel();
        $righe = $model->getPage(1000, 1, '', 'desc', 0, $anno, [$mese]);

        $this->assertNotSame([], $righe);

        foreach ($righe as $riga) {
            $data = (string) $riga['payment_date'];

            $this->assertSame(
                [$anno, $mese],
                [(int) substr($data, 0, 4), (int) substr($data, 5, 2)],
                'Riga fuori dal periodo: ' . $data
            );
        }

        $this->assertSame(
            count($righe),
            (int) $model->pager->getTotal('ip_payments'),
            'Il conteggio accanto al totale deve essere quello del periodo'
        );
    }

    public function testIlTotaleDellaTestataESoloQuelloDelPeriodo(): void
    {
        [$anno, $mese] = $this->unPeriodoConIncassi();

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            // La fixture del CI ha gli incassi in un solo mese: senza una riga
            // fuori dal periodo scelto il totale del mese e quello
            // dell'archivio coincidono, e la prova non distinguerebbe una
            // somma filtrata da una che ignora il periodo. La riga nasce qui e
            // sparisce con il rollback.
            $fattura = $db->table('ip_payments')
                ->select('invoice_id')
                ->orderBy('payment_id', 'DESC')
                ->limit(1)
                ->get()
                ->getRowArray();

            $fuori = (new \DateTimeImmutable(sprintf('%04d-%02d-01', $anno, $mese)))->modify('-2 months');

            $db->table('ip_payments')->insert([
                'invoice_id'        => (int) ($fattura['invoice_id'] ?? 0),
                'payment_method_id' => 0,
                'payment_date'      => $fuori->format('Y-m-d'),
                'payment_amount'    => 50.00,
                'payment_note'      => 'Collaudo fuori periodo',
            ]);

            $righe = (new PaymentModel())->getPage(1000, 1, '', 'desc', 0, $anno, [$mese]);
            $somma = 0.0;

            foreach ($righe as $riga) {
                $somma += (float) $riga['payment_amount'];
            }

            $this->assertEqualsWithDelta(
                round($somma, 2),
                (new PaymentModel())->sumAmount(0, $anno, [$mese]),
                0.001,
                'Il totale della testata non è la somma delle righe mostrate'
            );

            // Con «tutti gli anni» l'archivio contiene anche il mese aggiunto
            // qui sopra, quindi il totale del periodo è più piccolo: se il
            // filtro non arrivasse alla somma i due valori sarebbero uguali.
            $this->assertLessThan(
                (new PaymentModel())->sumAmount(),
                (new PaymentModel())->sumAmount(0, $anno, [$mese]) + 0.001,
                'Il filtro del periodo non arriva al totale'
            );
        } finally {
            $db->transRollback();
        }
    }

    public function testMetodoEPeriodoSiApplicanoInsieme(): void
    {
        [$anno, $mese] = $this->unPeriodoConIncassi();

        $righe = (new PaymentModel())->getPage(1000, 1, '', 'desc', 0, $anno, [$mese]);

        $metodo = 0;
        foreach ($righe as $riga) {
            $metodo = (int) $riga['payment_method_id'];
            if ($metodo > 0) {
                break;
            }
        }

        if ($metodo === 0) {
            $this->markTestSkipped('Nessun pagamento con metodo nel periodo scelto');
        }

        $filtrate = (new PaymentModel())->getPage(1000, 1, '', 'desc', $metodo, $anno, [$mese]);

        $this->assertNotSame([], $filtrate);

        $somma = 0.0;
        foreach ($filtrate as $riga) {
            $this->assertSame($metodo, (int) $riga['payment_method_id']);
            $this->assertSame($anno, (int) substr((string) $riga['payment_date'], 0, 4));
            $this->assertSame($mese, (int) substr((string) $riga['payment_date'], 5, 2));
            $somma += (float) $riga['payment_amount'];
        }

        $this->assertEqualsWithDelta(
            round($somma, 2),
            (new PaymentModel())->sumAmount($metodo, $anno, [$mese]),
            0.001,
            'Con metodo e periodo il totale deve sommare solo quelle righe'
        );
    }

    public function testIlMenuAnnoElencaGliAnniConIncassi(): void
    {
        [$anno] = $this->unPeriodoConIncassi();

        $anni = (new PaymentModel())->getAvailableYears();

        $this->assertContains($anno, $anni, 'L\'anno con incassi non compare nel menu');
        $this->assertSame($anni, array_values(array_unique($anni)), 'Anni ripetuti nel menu');
        $this->assertSame($anni[0], max($anni), 'Gli anni devono partire dal più recente');
    }
}
