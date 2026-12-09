<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Models\StockMovementModel;
use App\Models\SupplierProductLinkModel;
use App\Services\PurchaseStockLoader;
use App\Services\StockReceiving;
use App\Services\StockService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Magazzino: giacenze dei prodotti che hanno almeno un movimento.
 */
class Stock extends BaseController
{
    public function index()
    {
        // Aperta la pagina, lo stato «sotto scorta» si allinea subito ai
        // movimenti appena fatti: il conteggio in menu non aspetta il cron.
        // L'email resta al cron, che avvisa una volta per discesa.
        (new \App\Services\StockAlert())->refresh();

        $model     = new StockMovementModel();
        $movements = $model->byProduct();
        $products  = (new ProductModel())->scopeToCompany()->orderBy('product_name', 'ASC')->findAll();
        $sales     = $model->sales(array_keys($movements));
        $rows      = [];

        foreach ($products as $product) {
            $id = (int) $product['product_id'];

            if (!isset($movements[$id])) {
                continue;
            }

            $level = StockService::level($movements[$id], $sales[$id] ?? []);
            $min   = $product['product_min_stock'] ?? null;

            $rows[] = $product + [
                'level' => $level,
                'value' => max(0, $level) * (float) ($product['purchase_price'] ?? 0),
                'low'   => $level < 0 || ($min !== null && $level <= (float) $min),
            ];
        }

        $pending = (new \App\Models\ExpenseModel())->scopeToCompany()
            ->select('expense_id, expense_date, expense_number, supplier_name, expense_stock_pending')
            ->where('expense_stock_pending >', 0)
            ->orderBy('expense_date', 'DESC')
            ->findAll(20);

        // Il taglio «Sotto scorta» è un filtro della testata, come negli altri
        // elenchi: le righe sono già in memoria, quindi si tagliano qui.
        $stato = \App\Libraries\ListScope::scelta((array) service('request')->getGet(), 'stato', ['low']);

        if ($stato === 'low') {
            $rows = array_values(array_filter($rows, static fn(array $row): bool => (bool) $row['low']));
        }

        return view('stock/index', ['rows' => $rows, 'products' => $products, 'pending' => $pending, 'stato' => $stato]);
    }

    public function view(int $productId)
    {
        $product = $this->product($productId);
        $model   = new StockMovementModel();
        $rows    = $model->byProduct($productId)[$productId] ?? [];
        $sales   = $model->sales([$productId])[$productId] ?? [];
        $first   = $rows[0]['date'] ?? null;

        return view('stock/view', [
            'product'   => $product,
            'movements' => $rows,
            'sales'     => $first === null ? [] : array_values(array_filter($sales, static fn(array $s): bool => $s['date'] >= $first)),
            'level'     => StockService::level($rows, $sales),
        ]);
    }

    public function save()
    {
        $this->requirePost();
        $request   = service('request');
        $productId = (int) $request->getPost('product_id');
        $this->product($productId);

        $type     = (string) $request->getPost('movement_type');
        $raw      = trim((string) $request->getPost('quantity'));
        $date     = (string) date_to_mysql((string) $request->getPost('movement_date'));
        $types    = [StockService::LOAD, StockService::UNLOAD, StockService::INVENTORY];

        if (!in_array($type, $types, true) || $raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !active_company_id()) {
            session()->setFlashdata('alert_error', trans('stock_bad_movement', '', 'Indica prodotto, tipo, data e quantità.'));

            return redirect()->to('/stock');
        }

        $model    = new StockMovementModel();
        $quantity = StockService::signedQuantity(
            $type,
            (float) standardize_amount($raw),
            $model->byProduct($productId)[$productId] ?? [],
            $model->sales([$productId])[$productId] ?? [],
            $date
        );

        $model->insert([
            'company_id'    => active_company_id(),
            'product_id'    => $productId,
            'movement_date' => $date,
            'movement_type' => $type,
            'quantity'      => number_format($quantity, 4, '.', ''),
            'movement_note' => mb_substr(trim((string) $request->getPost('movement_note')), 0, 190) ?: null,
        ]);

        session()->setFlashdata('alert_success', trans('stock_saved', '', 'Movimento registrato.'));

        return redirect()->to('/stock/view/' . $productId);
    }

    /**
     * Carico dagli acquisti: le righe della fattura ricevuta (se c'è l'XML)
     * con il prodotto già ricordato per quel fornitore, o da scegliere, o da
     * creare. Ogni abbinamento si ricorda: la prossima fattura dello stesso
     * fornitore si carica da sola all'arrivo.
     */
    public function receive(int $expenseId)
    {
        $expense = (new \App\Models\ExpenseModel())->findScoped($expenseId);

        if (!$expense) {
            throw PageNotFoundException::forPageNotFound();
        }

        $loader = new PurchaseStockLoader();
        $xml    = (new \App\Libraries\FatturaXmlStore())->get($expenseId);
        $lines  = $xml === null ? [] : ((new \App\Libraries\FatturaXml())->parseIssued($xml)['lines'] ?? []);
        $plan   = StockReceiving::plan($lines, (new SupplierProductLinkModel())->forSupplier((int) ($expense['supplier_id'] ?? 0)), $loader->loadedLines($expenseId));

        if (service('request')->getMethod() === 'POST') {
            return $this->saveReceive($expense, $lines, $plan, $loader);
        }

        return view('stock/receive', [
            'expense'  => $expense,
            'products' => (new ProductModel())->scopeToCompany()->orderBy('product_name', 'ASC')->findAll(),
            'loaded'   => (new StockMovementModel())->scopeToCompany()->where('expense_id', $expenseId)->countAllResults(),
            'lines'    => $lines,
            'plan'     => $plan,
            'credit'   => PurchaseStockLoader::isCreditNote($expense),
        ]);
    }

    /**
     * Una riga lasciata su «Non caricare» si ricorda come tale: le righe di
     * servizi e trasporti smettono così di comparire fra quelle da caricare.
     *
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, mixed>> $plan
     */
    private function saveReceive(array $expense, array $lines, array $plan, PurchaseStockLoader $loader)
    {
        $request   = service('request');
        $expenseId = (int) $expense['expense_id'];
        $input     = [
            'choices'    => (array) $request->getPost('product_id'),
            'quantities' => (array) $request->getPost('quantity'),
            'factors'    => (array) $request->getPost('factor'),
        ];
        $date = (string) date_to_mysql((string) $request->getPost('movement_date'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = substr((string) $expense['expense_date'], 0, 10);
        }

        $count = ['saved' => 0, 'created' => 0, 'ignored' => 0];
        $ok    = $this->saveInTransaction(function () use ($expense, $lines, $plan, $input, $date, $loader, &$count): void {
            $this->applyReceive($expense, $lines, $plan, $input, $date, $loader, $count);
            $loader->refreshPending($expense, $lines);
        });

        if (!$ok) {
            session()->setFlashdata('alert_error', $this->saveFailedMessage());

            return redirect()->to('/stock/receive/' . $expenseId);
        }

        if ($count['saved'] === 0 && $count['ignored'] === 0) {
            session()->setFlashdata('alert_error', trans('stock_receive_nothing', '', 'Abbina almeno una riga a un prodotto e indica la quantità.'));

            return redirect()->to('/stock/receive/' . $expenseId);
        }

        $msg = PurchaseStockLoader::isCreditNote($expense)
            ? sprintf(trans('stock_returned', '', 'Righe scaricate per reso al fornitore: %d.'), $count['saved'])
            : sprintf(trans('stock_received', '', 'Righe caricate: %d.'), $count['saved']);
        if ($count['created'] > 0) {
            $msg .= ' ' . sprintf(trans('stock_products_created', '', 'Prodotti nuovi in catalogo: %d.'), $count['created']);
        }
        if ($count['ignored'] > 0) {
            $msg .= ' ' . sprintf(trans('stock_lines_ignored', '', 'Righe segnate «Non caricare», non più proposte: %d.'), $count['ignored']);
        }
        session()->setFlashdata('alert_success', $msg);

        return redirect()->to($count['saved'] > 0 ? '/stock' : '/expenses');
    }

    /**
     * @param array<string, list<mixed>>  $input   choices, quantities, factors per indice di riga
     * @param array<string, int>          $count
     */
    private function applyReceive(array $expense, array $lines, array $plan, array $input, string $date, PurchaseStockLoader $loader, array &$count): void
    {
        $products = new ProductModel();
        $known    = array_flip(array_map('intval', $products->scopeToCompany()->findColumn('product_id') ?? []));

        foreach ($input['choices'] as $i => $choice) {
            $i      = (int) $i;
            $row    = $plan[$i] ?? null;
            $raw    = trim((string) ($input['quantities'][$i] ?? ''));
            $qty    = $raw === '' ? 0.0 : (float) standardize_amount($raw);
            $rawF   = trim((string) ($input['factors'][$i] ?? ''));
            $factor = $rawF === '' ? 1.0 : (float) standardize_amount($rawF);
            $factor = $factor > 0 ? $factor : 1.0;

            if ($row !== null && in_array($row['status'], [StockReceiving::STATUS_LOADED, StockReceiving::STATUS_SKIP], true)) {
                continue;
            }

            if ($choice === '') {
                if ($row !== null && $row['status'] !== StockReceiving::STATUS_IGNORED) {
                    $loader->remember($expense, $row['key'], 0);
                    $count['ignored']++;
                }
                continue;
            }

            if ($qty <= 0) {
                continue;
            }

            // Un reso riguarda merce già a catalogo: niente prodotti nuovi da
            // una nota di credito.
            if ($choice === 'new' && isset($lines[$i]) && !PurchaseStockLoader::isCreditNote($expense)) {
                $productId = (int) $products->saveRecord(null, StockReceiving::productFromLine($lines[$i], (string) $expense['supplier_name'], $factor));
                $this->requireRowSaved($productId, $products, $i + 1);
                $count['created']++;
            } elseif (isset($known[(int) $choice])) {
                $productId = (int) $choice;
            } else {
                continue;
            }

            $loader->insertLoad($expense, $productId, round($qty * $factor, 4), $date, $row !== null ? $i : null);
            if ($row !== null) {
                $loader->remember($expense, $row['key'], $productId, $factor);
            }
            $count['saved']++;
        }
    }

    /**
     * «Non caricare» su tutta la fattura senza aprirla: le righe ancora da
     * abbinare si ricordano come ignorate (per fornitore, come dalla pagina di
     * carico) e la fattura esce dall'elenco. Le righe già abbinate o caricate
     * restano com'erano.
     */
    public function dismiss(int $expenseId)
    {
        $this->requirePost();
        $expense = (new \App\Models\ExpenseModel())->findScoped($expenseId);

        if (!$expense) {
            throw PageNotFoundException::forPageNotFound();
        }

        $loader = new PurchaseStockLoader();
        $xml    = (new \App\Libraries\FatturaXmlStore())->get($expenseId);
        $lines  = $xml === null ? [] : ((new \App\Libraries\FatturaXml())->parseIssued($xml)['lines'] ?? []);
        $plan   = StockReceiving::plan($lines, (new SupplierProductLinkModel())->forSupplier((int) ($expense['supplier_id'] ?? 0)), $loader->loadedLines($expenseId));
        $count  = 0;

        $ok = $this->saveInTransaction(function () use ($expense, $plan, $lines, $loader, &$count): void {
            foreach ($plan as $row) {
                if ($row['status'] === StockReceiving::STATUS_UNKNOWN) {
                    $loader->remember($expense, $row['key'], 0);
                    $count++;
                }
            }
            $loader->refreshPending($expense, $lines);

            // Senza fornitore l'abbinamento non si può ricordare e il
            // conteggio tornerebbe uguale: si azzera direttamente.
            if ((int) ($expense['supplier_id'] ?? 0) === 0
                && !(new \App\Models\ExpenseModel())->skipValidation(true)->update((int) $expense['expense_id'], ['expense_stock_pending' => null])) {
                throw new \RuntimeException('righe da caricare non annotate');
            }
        });

        session()->setFlashdata(
            $ok ? 'alert_success' : 'alert_error',
            $ok ? sprintf(trans('stock_dismissed', '', 'Righe segnate «Non caricare», non più proposte: %d.'), $count) : $this->saveFailedMessage()
        );

        return redirect()->to('/stock');
    }

    public function minimum(int $productId)
    {
        $this->requirePost();
        $this->product($productId);
        $raw = trim((string) service('request')->getPost('product_min_stock'));

        (new ProductModel())->update($productId, [
            'product_min_stock' => $raw === '' ? null : number_format((float) standardize_amount($raw), 4, '.', ''),
        ]);

        session()->setFlashdata('alert_success', trans('stock_min_saved', '', 'Scorta minima salvata.'));

        return redirect()->to('/stock/view/' . $productId);
    }

    public function delete(int $movementId)
    {
        $this->requirePost();
        $model = new StockMovementModel();
        $row   = $model->findScoped($movementId);

        if (!$row) {
            throw PageNotFoundException::forPageNotFound();
        }

        $model->delete($movementId);
        session()->setFlashdata('alert_success', trans('stock_deleted', '', 'Movimento eliminato.'));

        return redirect()->to('/stock/view/' . (int) $row['product_id']);
    }

    private function product(int $id): array
    {
        $product = (new ProductModel())->findScoped($id);

        if (!$product) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $product;
    }

    private function requirePost(): void
    {
        if (service('request')->getMethod() !== 'POST') {
            throw PageNotFoundException::forPageNotFound();
        }
    }
}
