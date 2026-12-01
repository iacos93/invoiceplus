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
