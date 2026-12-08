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

        return view('stock/index', ['rows' => $rows, 'products' => $products]);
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
        ]);
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, mixed>> $plan
     */
    private function saveReceive(array $expense, array $lines, array $plan, PurchaseStockLoader $loader)
    {
        $request    = service('request');
        $expenseId  = (int) $expense['expense_id'];
        $choices    = (array) $request->getPost('product_id');
        $quantities = (array) $request->getPost('quantity');
        $date       = (string) date_to_mysql((string) $request->getPost('movement_date'));
        $products   = new ProductModel();
        $known      = array_flip(array_map('intval', $products->scopeToCompany()->findColumn('product_id') ?? []));
        $saved      = 0;
        $created    = 0;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = substr((string) $expense['expense_date'], 0, 10);
        }

        $ok = $this->saveInTransaction(function () use ($expense, $lines, $plan, $choices, $quantities, $date, $products, $known, $loader, &$saved, &$created): void {
            foreach ($choices as $i => $choice) {
                $i    = (int) $i;
                $raw  = trim((string) ($quantities[$i] ?? ''));
                $qty  = $raw === '' ? 0.0 : (float) standardize_amount($raw);
                $row  = $plan[$i] ?? null;

                if ($choice === '' || $qty <= 0 || ($row !== null && $row['status'] === StockReceiving::STATUS_LOADED)) {
                    continue;
                }

                if ($choice === 'new' && isset($lines[$i])) {
                    $productId = (int) $products->saveRecord(null, StockReceiving::productFromLine($lines[$i], (string) $expense['supplier_name']));
                    $this->requireRowSaved($productId, $products, $i + 1);
                    $created++;
                } elseif (isset($known[(int) $choice])) {
                    $productId = (int) $choice;
                } else {
                    continue;
                }

                $loader->insertLoad($expense, $productId, $qty, $date, $row !== null ? $i : null);
                if ($row !== null) {
                    $loader->remember($expense, $row['key'], $productId);
                }
                $saved++;
            }
        });

        if (!$ok) {
            session()->setFlashdata('alert_error', $this->saveFailedMessage());

            return redirect()->to('/stock/receive/' . $expenseId);
        }

        if ($saved === 0) {
            session()->setFlashdata('alert_error', trans('stock_receive_nothing', '', 'Abbina almeno una riga a un prodotto e indica la quantità.'));

            return redirect()->to('/stock/receive/' . $expenseId);
        }

        $msg = sprintf(trans('stock_received', '', 'Righe caricate: %d.'), $saved);
        if ($created > 0) {
            $msg .= ' ' . sprintf(trans('stock_products_created', '', 'Prodotti nuovi in catalogo: %d.'), $created);
        }
        session()->setFlashdata('alert_success', $msg);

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
