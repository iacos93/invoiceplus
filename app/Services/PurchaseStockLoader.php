<?php

namespace App\Services;

use App\Models\StockMovementModel;
use App\Models\SupplierProductLinkModel;

/**
 * Scrive i carichi decisi da StockReceiving: dall'importatore (in automatico,
 * solo righe già collegate) e dalla pagina «Carica a magazzino».
 */
class PurchaseStockLoader
{
    private StockMovementModel $movements;
    private SupplierProductLinkModel $links;

    public function __construct()
    {
        $this->movements = new StockMovementModel();
        $this->links     = new SupplierProductLinkModel();
    }

    /** @return list<int> indici delle righe della spesa già caricate */
    public function loadedLines(int $expenseId): array
    {
        $rows = $this->movements->scopeToCompany()
            ->select('expense_line')
            ->where('expense_id', $expenseId)
            ->where('expense_line IS NOT NULL')
            ->findAll();

        return array_map(static fn(array $r): int => (int) $r['expense_line'], $rows);
    }

    /**
     * Carica le righe già collegate a un prodotto e non ancora caricate.
     * Tutte o nessuna; torna quante.
     *
     * @param array<string, mixed>       $expense
     * @param list<array<string, mixed>> $lines
     */
    public function autoLoad(array $expense, array $lines): int
    {
        $supplierId = (int) ($expense['supplier_id'] ?? 0);
        $links      = $this->links->forSupplier($supplierId);

        if ($links === [] || $lines === []) {
            return 0;
        }

        $rows = array_values(array_filter(
            StockReceiving::plan($lines, $links, $this->loadedLines((int) $expense['expense_id'])),
            static fn(array $r): bool => $r['status'] === StockReceiving::STATUS_LINKED
        ));

        if ($rows === []) {
            return 0;
        }

        $db = db_connect();
        $db->transBegin();

        try {
            foreach ($rows as $row) {
                $this->insertLoad($expense, (int) $row['product_id'], $row['quantity'], substr((string) $expense['expense_date'], 0, 10), $row['index']);
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('carico rifiutato dal database');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return count($rows);
    }

    /** Un carico dalla spesa; lancia se la scrittura viene rifiutata. */
    public function insertLoad(array $expense, int $productId, float $quantity, string $date, ?int $line): void
    {
        $ok = $this->movements->insert([
            'company_id'    => (int) $expense['company_id'],
            'product_id'    => $productId,
            'movement_date' => $date,
            'movement_type' => StockService::LOAD,
            'quantity'      => number_format($quantity, 4, '.', ''),
            'movement_note' => mb_substr(trim($expense['supplier_name'] . ' ' . $expense['expense_number']), 0, 190),
            'expense_id'    => (int) $expense['expense_id'],
            'expense_line'  => $line,
        ]);

        if (!$ok) {
            throw new \RuntimeException('carico non salvato');
        }
    }

    public function remember(array $expense, string $key, int $productId): void
    {
        $supplierId = (int) ($expense['supplier_id'] ?? 0);

        if ($supplierId > 0 && $key !== ''
            && !$this->links->remember((int) $expense['company_id'], $supplierId, $key, $productId)) {
            throw new \RuntimeException('collegamento non salvato');
        }
    }
}
