<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Models\StockMovementModel;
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
     * Carico dagli acquisti: le righe della fattura ricevuta (se c'è l'XML) da
     * abbinare ai prodotti del catalogo.
     */
    public function receive(int $expenseId)
    {
        $expense = (new \App\Models\ExpenseModel())->findScoped($expenseId);

        if (!$expense) {
            throw PageNotFoundException::forPageNotFound();
        }

        $model    = new StockMovementModel();
        $products = (new ProductModel())->scopeToCompany()->orderBy('product_name', 'ASC')->findAll();
        $byId     = array_column($products, null, 'product_id');
        $loaded   = $model->scopeToCompany()->where('expense_id', $expenseId)->countAllResults();
        $request  = service('request');

        if ($request->getMethod() === 'POST') {
            $quantities = (array) $request->getPost('quantity');
            $date       = (string) date_to_mysql((string) $request->getPost('movement_date'));
            $saved      = 0;

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = substr((string) $expense['expense_date'], 0, 10);
            }

            foreach ((array) $request->getPost('product_id') as $i => $productId) {
                $raw = trim((string) ($quantities[$i] ?? ''));

                if (!isset($byId[(int) $productId]) || $raw === '' || (float) standardize_amount($raw) <= 0) {
                    continue;
                }

                $model->insert([
                    'company_id'    => (int) $expense['company_id'],
                    'product_id'    => (int) $productId,
                    'movement_date' => $date,
                    'movement_type' => StockService::LOAD,
                    'quantity'      => number_format((float) standardize_amount($raw), 4, '.', ''),
                    'movement_note' => mb_substr(trim($expense['supplier_name'] . ' ' . $expense['expense_number']), 0, 190),
                    'expense_id'    => $expenseId,
                ]);
                $saved++;
            }

            session()->setFlashdata(
                $saved ? 'alert_success' : 'alert_error',
                $saved ? trans('stock_saved', '', 'Movimento registrato.') : trans('stock_receive_nothing', '', 'Abbina almeno una riga a un prodotto e indica la quantità.')
            );

            return redirect()->to($saved ? '/stock' : '/stock/receive/' . $expenseId);
        }

        $xml    = (new \App\Libraries\FatturaXmlStore())->get($expenseId);
        $parsed = $xml === null ? null : (new \App\Libraries\FatturaXml())->parseIssued($xml);

        return view('stock/receive', [
            'expense'  => $expense,
            'products' => $products,
            'loaded'   => $loaded,
            'lines'    => $parsed['lines'] ?? [],
        ]);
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
