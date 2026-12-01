<?php

namespace App\Models;

/**
 * Movimenti di magazzino inseriti a mano, per azienda.
 */
class StockMovementModel extends IpBaseModel
{
    protected $table            = 'ip_stock_movements';
    protected $primaryKey       = 'movement_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'company_id', 'product_id', 'movement_date', 'movement_type', 'quantity', 'movement_note', 'expense_id',
    ];

    /**
     * Movimenti dell'azienda attiva, per prodotto.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function byProduct(?int $productId = null): array
    {
        $this->scopeToCompany();

        if ($productId !== null) {
            $this->where('product_id', $productId);
        }

        $out = [];

        foreach ($this->orderBy('movement_date', 'ASC')->orderBy('movement_id', 'ASC')->findAll() as $row) {
            $out[(int) $row['product_id']][] = $row + [
                'date' => substr((string) $row['movement_date'], 0, 10),
            ];
        }

        return array_map(static fn(array $rows): array => array_map(
            static fn(array $row): array => array_replace($row, ['quantity' => (float) $row['quantity']]),
            $rows
        ), $out);
    }

    /**
     * Merce uscita dei prodotti indicati: le quantità fatturate (bozze
     * escluse; le note di credito sono negative e la rimettono) e quelle dei
     * DDT di vendita, omaggio o campionatura non ancora in una fattura emessa.
     *
     * @param list<int> $productIds
     *
     * @return array<int, list<array{date: string, quantity: float, invoice_id: int, delivery_note_id: int, number: string}>>
     */
    public function sales(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $builder = $this->db->table('ip_invoice_items')
            ->select('ip_invoice_items.item_product_id, ip_invoice_items.item_quantity,
                ip_invoices.invoice_id, ip_invoices.invoice_number, ip_invoices.invoice_date_created')
            ->join('ip_invoices', 'ip_invoices.invoice_id = ip_invoice_items.invoice_id')
            ->where('ip_invoices.invoice_status_id !=', 1)
            ->whereIn('ip_invoice_items.item_product_id', $productIds)
            ->orderBy('ip_invoices.invoice_date_created', 'ASC');

        $out = [];

        foreach (scope_builder_to_company($builder, 'ip_invoices')->get()->getResultArray() as $row) {
            $out[(int) $row['item_product_id']][] = [
                'date'       => substr((string) $row['invoice_date_created'], 0, 10),
                'quantity'   => (float) $row['item_quantity'],
                'invoice_id'       => (int) $row['invoice_id'],
                'delivery_note_id' => 0,
                'number'           => (string) $row['invoice_number'],
            ];
        }

        // Un DDT già fatturato esce con la fattura: contarlo anche qui
        // scaricherebbe due volte. Finché la fattura è una bozza conta il DDT.
        $notes = $this->db->table('ip_delivery_note_items')
            ->select('ip_delivery_note_items.item_product_id, ip_delivery_note_items.item_quantity,
                ip_delivery_notes.delivery_note_id, ip_delivery_notes.delivery_note_number, ip_delivery_notes.delivery_note_date')
            ->join('ip_delivery_notes', 'ip_delivery_notes.delivery_note_id = ip_delivery_note_items.delivery_note_id')
            ->join('ip_invoices', 'ip_invoices.invoice_id = ip_delivery_notes.invoice_id', 'left')
            ->groupStart()
                ->where('ip_invoices.invoice_id IS NULL', null, false)
                ->orWhere('ip_invoices.invoice_status_id', 1)
            ->groupEnd()
            ->groupStart()
                ->where('ip_delivery_notes.transport_reason IS NULL', null, false)
                ->orWhereIn('ip_delivery_notes.transport_reason', ['', 'Vendita', 'Omaggio', 'Campionatura'])
            ->groupEnd()
            ->whereIn('ip_delivery_note_items.item_product_id', $productIds);

        foreach (scope_builder_to_company($notes, 'ip_delivery_notes')->get()->getResultArray() as $row) {
            $out[(int) $row['item_product_id']][] = [
                'date'             => substr((string) $row['delivery_note_date'], 0, 10),
                'quantity'         => (float) $row['item_quantity'],
                'invoice_id'       => 0,
                'delivery_note_id' => (int) $row['delivery_note_id'],
                'number'           => (string) $row['delivery_note_number'],
            ];
        }

        return $out;
    }
}
