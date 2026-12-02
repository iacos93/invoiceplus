<?php

use App\Models\ClientModel;
use App\Models\ExpenseModel;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use App\Models\ProductModel;
use App\Models\QuoteModel;
use App\Models\SupplierModel;
use App\Models\TaskModel;
use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Ogni colonna ordinabile di ogni lista paginata produce SQL valido su
 * entrambi i database e righe nell'ordine richiesto.
 *
 * Le espressioni di ordinamento sono scritte a mano per ogni model (LPAD,
 * EXTRACT, alias di sottoquery): un errore di sintassi in una sola colonna
 * si vedrebbe solo cliccando quell'intestazione. Qui si chiamano tutte, nei
 * due versi, sulla copia del database; dove la riga porta il valore
 * ordinato si controlla anche che la sequenza sia monotona. Il controllo
 * vale per qualunque dato, quindi non dipende da cosa c'è nella copia.
 *
 * Se la copia non c'è, il test si salta.
 *
 * @internal
 */
final class OrdinamentoListeTest extends CIUnitTestCase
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

    /**
     * lista => [chiavi ammesse, campo numerico da controllare per chiave]
     *
     * @return array<string, array{0: string, 1: list<string>, 2: array<string, string>}>
     */
    public static function liste(): array
    {
        return [
            'fatture'    => ['fatture', ['number', 'date', 'due', 'client', 'status', 'total', 'balance'], ['total' => 'invoice_total', 'balance' => 'invoice_balance']],
            'preventivi' => ['preventivi', ['number', 'date', 'expires', 'client', 'status', 'total'], ['total' => 'quote_total']],
            'pagamenti'  => ['pagamenti', ['date', 'invoice', 'client', 'amount', 'method'], ['amount' => 'payment_amount']],
            'spese'      => ['spese', ['date', 'number', 'supplier', 'category', 'net', 'tax', 'total'], ['net' => 'expense_amount', 'tax' => 'expense_tax', 'total' => 'expense_total']],
            'clienti'    => ['clienti', ['name', 'email', 'phone', 'balance'], ['balance' => 'client_invoice_balance']],
            'fornitori'  => ['fornitori', ['name', 'email', 'expenses', 'total', 'balance'], ['expenses' => 'expense_count', 'total' => 'expense_total', 'balance' => 'expense_balance']],
            'prodotti'   => ['prodotti', ['family', 'sku', 'name', 'price', 'unit', 'tax'], ['price' => 'product_price', 'tax' => 'tax_rate_percent']],
            'attivita'   => ['attivita', ['status', 'name', 'finish', 'project', 'price'], ['price' => 'task_price']],
        ];
    }

    /**
     * @param list<string>          $chiavi
     * @param array<string, string> $numerici
     */
    #[DataProvider('liste')]
    public function testOgniColonnaOrdinaNeiDueVersi(string $lista, array $chiavi, array $numerici): void
    {
        foreach ($chiavi as $chiave) {
            foreach (['asc', 'desc'] as $verso) {
                $righe = $this->leggi($lista, $chiave, $verso);

                $this->assertIsArray($righe, "$lista: $chiave $verso");

                if (isset($numerici[$chiave])) {
                    $valori = array_map(static fn (array $r): float => (float) ($r[$numerici[$chiave]] ?? 0), $righe);
                    $attesi = $valori;
                    $verso === 'asc' ? sort($attesi) : rsort($attesi);

                    $this->assertSame($attesi, $valori, "$lista: $chiave $verso non è in ordine");
                }
            }
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function leggi(string $lista, string $chiave, string $verso): array
    {
        return match ($lista) {
            'fatture'    => (new InvoiceModel())->getAllWithStatus('all', 0, 0, '', 50, 1, '', $chiave, $verso),
            'preventivi' => (new QuoteModel())->getAllWithStatus('all', 0, 0, '', 50, 1, $chiave, $verso),
            'pagamenti'  => (new PaymentModel())->getPage(50, 1, $chiave, $verso),
            'spese'      => (new ExpenseModel())->getPage(0, 0, '', '', 50, 1, $chiave, $verso),
            'clienti'    => (new ClientModel())->withTotalBalance()->getAllOrdered(50, 1, $chiave, $verso),
            'fornitori'  => (new SupplierModel())->getPage('all', 50, 1, $chiave, $verso),
            'prodotti'   => (new ProductModel())->getAllWithJoins(50, 1, $chiave, $verso),
            'attivita'   => (new TaskModel())->getAllWithProject('all', 50, 1, $chiave, $verso),
        };
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Chiuse prima di dimenticarle: su MariaDB le connessioni aperte
        // esaurirebbero max_connections negli ultimi test della suite.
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
