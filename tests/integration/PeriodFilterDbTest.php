<?php

use App\Models\ExpenseModel;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use App\Models\QuoteModel;
use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il filtro del periodo è uno solo per tutte le liste e deve contare le stesse
 * righe che contava ciascuna lista per conto suo.
 *
 * Fatture, preventivi e spese avevano tre copie private del filtro mesi: sono
 * state sostituite da App\Libraries\PeriodFilter, che con l'anno noto traduce i
 * mesi in intervalli di date invece che in EXTRACT(MONTH ...). Un intervallo
 * sbagliato di un giorno non si vedrebbe a occhio — la riga del 31 resta fuori
 * o entra in due mesi — quindi qui ogni conteggio del modello si confronta con
 * quello di una query a intervallo scritta a mano, e la selezione di più mesi
 * con la somma dei singoli.
 *
 * Gira sulla copia del database e non scrive nulla; se la copia non c'è, si
 * salta.
 *
 * @internal
 */
final class PeriodFilterDbTest extends CIUnitTestCase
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
            \Config\Database::connect()->query('SELECT 1 FROM ip_invoices LIMIT 1');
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
     * Anno e mese di una riga qualsiasi della tabella, per provare su dati
     * veri senza scriverne.
     *
     * @return array{0: int, 1: int}
     */
    private function unPeriodoConRighe(string $table, string $column): array
    {
        $row = \Config\Database::connect()
            ->query("SELECT {$column} AS d FROM {$table} WHERE {$column} IS NOT NULL LIMIT 1")
            ->getRowArray();

        if ($row === null) {
            $this->markTestSkipped('Nessuna riga in ' . $table);
        }

        $data = (string) $row['d'];

        return [(int) substr($data, 0, 4), (int) substr($data, 5, 2)];
    }

    /**
     * Righe che appartengono a quel mese secondo il calendario, lette con
     * `EXTRACT` — cioè il criterio con cui le liste filtravano prima di
     * PeriodFilter, che qui fa da verità indipendente dall'intervallo di date.
     * Con più mesi si contano i mesi scelti, non quelli in mezzo.
     */
    private function righeAttese(string $table, string $column, ?string $joinInvoice, int $anno, array $mesi): int
    {
        $db = \Config\Database::connect();

        $where = 'EXTRACT(YEAR FROM ' . $column . ') = ? AND EXTRACT(MONTH FROM ' . $column . ') IN ('
            . implode(', ', array_map('intval', $mesi)) . ')';
        $bind  = [$anno];

        $sql = $joinInvoice === null
            ? "SELECT COUNT(*) AS n FROM {$table} WHERE {$where}"
            : "SELECT COUNT(*) AS n FROM {$table} JOIN {$joinInvoice} ON {$joinInvoice}.invoice_id = {$table}.invoice_id "
                . "WHERE {$where} AND ({$joinInvoice}.company_id = ? OR {$joinInvoice}.company_id IS NULL)";

        if ($joinInvoice !== null) {
            $bind[] = 1;
        }

        $row = $db->query($sql, $bind)->getRowArray();

        return (int) ($row['n'] ?? 0);
    }

    /**
     * Il confine del mese cade una volta sola: il 31 del mese prima fuori,
     * il 1° e l'ultimo giorno del mese dentro, il 1° del mese dopo fuori.
     *
     * È il difetto che un intervallo sbagliato produce, e sui dati della copia
     * non si vede: lì non è detto che ci sia una riga il 31 o il 1°. Qui le
     * righe di confine ci sono per costruzione, su una tabella temporanea.
     */
    public function testIlConfineDelMeseEChiusoAUnaSolaParte(): void
    {
        $db = \Config\Database::connect();
        $db->query('CREATE TEMPORARY TABLE ip_period_probe (d DATE)');
        $db->query("INSERT INTO ip_period_probe (d) VALUES ('2025-12-31'), ('2026-10-31'), ('2026-11-01'), ('2026-11-30'), ('2026-12-01'), ('2027-01-01')");

        $giorni = static function (int $anno, array $mesi) use ($db): array {
            $builder = $db->table('ip_period_probe');
            \App\Libraries\PeriodFilter::applica($builder, 'd', $anno, $mesi);

            return array_column($builder->orderBy('d', 'ASC')->get()->getResultArray(), 'd');
        };

        $this->assertSame(['2026-11-01', '2026-11-30'], $giorni(2026, [11]));
        $this->assertSame(['2026-11-01', '2026-11-30', '2026-12-01'], $giorni(2026, [11, 12]));
        $this->assertSame(
            ['2026-10-31', '2026-11-01', '2026-11-30', '2026-12-01'],
            $giorni(2026, []),
            'Con «tutto l\'anno» l\'anno è quello della riga, senza sconfinare'
        );
        // Senza anno il mese attraversa gli anni: novembre e dicembre, dovunque.
        $this->assertSame(
            ['2025-12-31', '2026-11-01', '2026-11-30', '2026-12-01'],
            $giorni(0, [11, 12])
        );
    }

    public function testLeFattureContanoGliStessiGiorniDelModello(): void
    {
        [$anno, $mese] = $this->unPeriodoConRighe('ip_invoices', 'invoice_date_created');

        $modello = count((new InvoiceModel())->getAllWithStatus('all', $anno, [$mese]));
        $atteso  = $this->righeAttese('ip_invoices', 'invoice_date_created', null, $anno, [$mese]);

        $this->assertSame($atteso, $modello, 'Il filtro del mese sulle fatture non coincide con l\'intervallo di date');

        // Totali e lista devono vedere lo stesso periodo.
        $this->assertSame($atteso, (int) (new InvoiceModel())->getPeriodTotals('all', $anno, [$mese])['count']);
    }

    public function testIPreventiviContanoGliStessiGiorniDelModello(): void
    {
        [$anno, $mese] = $this->unPeriodoConRighe('ip_quotes', 'quote_date_created');

        $this->assertSame(
            $this->righeAttese('ip_quotes', 'quote_date_created', null, $anno, [$mese]),
            count((new QuoteModel())->getAllWithStatus('all', $anno, [$mese]))
        );
    }

    public function testLeSpeseContanoGliStessiGiorniDelModello(): void
    {
        [$anno, $mese] = $this->unPeriodoConRighe('ip_expenses', 'expense_date');

        $this->assertSame(
            $this->righeAttese('ip_expenses', 'expense_date', null, $anno, [$mese]),
            count((new ExpenseModel())->getAll($anno, [$mese]))
        );
    }

    public function testPiuMesiSonoLaSommaDeiSingoli(): void
    {
        // Mesi non contigui: se il filtro allargasse l'intervallo a tutti i
        // mesi in mezzo, questo conteggio sarebbe più grande della somma.
        [$anno, $mese] = $this->unPeriodoConRighe('ip_invoices', 'invoice_date_created');
        $altro         = $mese === 12 ? 1 : $mese + 1;
        $altroAnno     = $anno + ($mese === 12 ? 1 : 0);

        $insieme = count((new InvoiceModel())->getAllWithStatus('all', $anno, [$mese, $altro]));

        $this->assertSame(
            count((new InvoiceModel())->getAllWithStatus('all', $anno, [$mese]))
            + count((new InvoiceModel())->getAllWithStatus('all', $altroAnno, [$altro])),
            $insieme,
            'La selezione multipla deve contenere solo i mesi scelti'
        );
    }

    public function testIPagamentiRestanoAllineatiAlLoroPeriodo(): void
    {
        [$anno, $mese] = $this->unPeriodoConRighe('ip_payments', 'payment_date');

        $this->assertSame(
            $this->righeAttese('ip_payments', 'payment_date', 'ip_invoices', $anno, [$mese]),
            count((new PaymentModel())->getPage(1000, 1, '', 'desc', 0, $anno, [$mese])),
            'Il filtro condiviso non conta gli stessi incassi del proprio intervallo'
        );
    }
}
