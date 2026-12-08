<?php

namespace App\Models;

use App\Services\StockService;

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
        'company_id', 'product_id', 'movement_date', 'movement_type', 'quantity', 'movement_note', 'expense_id', 'expense_line',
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

        return $this->groupRows(
            $this->orderBy('movement_date', 'ASC')->orderBy('movement_id', 'ASC')->findAll()
        );
    }

    /**
     * Movimenti dei soli prodotti indicati, per prodotto.
     *
     * Stessa forma di byProduct(), ma senza caricare lo storico dei prodotti
     * che non servono: le liste del server MCP chiedono la giacenza di una
     * pagina di catalogo, non di tutto il magazzino.
     *
     * @param list<int> $productIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function forProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->groupRows(
            $this->scopeToCompany()
                ->whereIn('product_id', $productIds)
                ->orderBy('movement_date', 'ASC')
                ->orderBy('movement_id', 'ASC')
                ->findAll()
        );
    }

    /**
     * Giacenza dei prodotti indicati: movimenti a mano meno vendite, con la
     * stessa regola del controller (il conto parte dal primo movimento, così
     * le fatture precedenti all'apertura del magazzino non lo mandano sotto
     * zero).
     *
     * @param list<int> $productIds
     *
     * @return array<int, array{level: float, movements: int, first_date: ?string, last_date: ?string}>
     */
    public function levels(array $productIds): array
    {
        $byProduct = $this->forProducts($productIds);
        $sales     = $this->sales($productIds);
        $out       = [];

        foreach ($productIds as $id) {
            $movements = $byProduct[$id] ?? [];

            $out[$id] = [
                'level'      => StockService::level($movements, $sales[$id] ?? []),
                'movements'  => count($movements),
                'first_date' => $movements[0]['date'] ?? null,
                'last_date'  => $movements === [] ? null : $movements[count($movements) - 1]['date'],
            ];
        }

        return $out;
    }

    /**
     * Gli id dei prodotti che hanno almeno un movimento: è il perimetro del
     * magazzino, quello che mostra la pagina. Costa una riga per prodotto.
     *
     * @return list<int>
     */
    public function productIdsWithMovements(): array
    {
        $builder = $this->db->table($this->table)
            ->select('product_id')
            ->distinct();

        scope_builder_to_company($builder, $this->table);

        $rows = $builder->get()->getResultArray();

        return array_map(static fn(array $row): int => (int) $row['product_id'], $rows);
    }

    /**
     * Movimenti per la lista, dal più recente, con il nome del prodotto.
     *
     * I filtri e il limite stanno nella query: la lista di un'agente non deve
     * caricare lo storico intero per mostrarne cinquanta righe.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(int $productId = 0, string $type = '', string $from = '', string $to = '', int $limit = 100): array
    {
        $builder = $this->db->table('ip_stock_movements m')
            ->select('m.movement_id, m.product_id, m.movement_date, m.movement_type, m.quantity, m.movement_note, m.expense_id, p.product_name, p.product_sku')
            ->join('ip_products p', 'p.product_id = m.product_id', 'left')
            ->orderBy('m.movement_date', 'DESC')
            ->orderBy('m.movement_id', 'DESC');

        scope_builder_to_company($builder, 'm');

        if ($productId > 0) {
            $builder->where('m.product_id', $productId);
        }

        if ($type !== '') {
            $builder->where('m.movement_type', $type);
        }

        if ($from !== '') {
            $builder->where('m.movement_date >=', $from);
        }

        if ($to !== '') {
            $builder->where('m.movement_date <=', $to);
        }

        $rows = $builder->limit($limit)->get()->getResultArray();

        return array_map(static fn(array $row): array => array_replace($row, [
            'movement_id'   => (int) $row['movement_id'],
            'product_id'    => (int) $row['product_id'],
            'movement_date' => substr((string) $row['movement_date'], 0, 10),
            'quantity'      => (float) $row['quantity'],
            'expense_id'    => $row['expense_id'] !== null && $row['expense_id'] !== '' ? (int) $row['expense_id'] : null,
        ]), $rows);
    }

    /**
     * Raggruppa le righe per prodotto e normalizza data e quantità: la forma
     * che StockService::level() si aspetta.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function groupRows(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[(int) $row['product_id']][] = $row + [
                'date' => substr((string) $row['movement_date'], 0, 10),
            ];
        }

        return array_map(static fn(array $grouped): array => array_map(
            static fn(array $row): array => array_replace($row, ['quantity' => (float) $row['quantity']]),
            $grouped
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
