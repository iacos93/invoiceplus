<?php

namespace App\Models;

/**
 * Riga di fornitore → prodotto del catalogo, per azienda: è la memoria che
 * rende automatico il carico dalla fattura successiva dello stesso fornitore.
 */
class SupplierProductLinkModel extends IpBaseModel
{
    protected $table            = 'ip_supplier_product_links';
    protected $primaryKey       = 'link_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = ['company_id', 'supplier_id', 'line_key', 'product_id', 'factor'];

    /**
     * Collegamenti del fornitore nell'azienda attiva. Restano fuori quelli
     * verso un prodotto eliminato (non deve ricevere carichi); restano dentro
     * le righe segnate «Non caricare» (prodotto 0).
     *
     * Passando l'azienda si legge quella e non quella in sessione: il
     * riallineamento dei conteggi gira da riga di comando, senza sessione.
     *
     * @return array<string, array{product_id: int, factor: float}>
     */
    public function forSupplier(int $supplierId, ?int $companyId = null): array
    {
        if ($supplierId <= 0) {
            return [];
        }

        $builder = $this->db->table($this->table . ' l')
            ->select('l.line_key, l.product_id, l.factor')
            ->join('ip_products p', 'p.product_id = l.product_id', 'left')
            ->where('l.supplier_id', $supplierId)
            ->groupStart()->where('p.product_id IS NOT NULL')->orWhere('l.product_id', 0)->groupEnd();

        if ($companyId === null) {
            scope_builder_to_company($builder, 'l');
        } else {
            $builder->where('l.company_id', $companyId);
        }

        $out = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $out[(string) $row['line_key']] = ['product_id' => (int) $row['product_id'], 'factor' => (float) $row['factor']];
        }

        return $out;
    }

    /**
     * Ricorda (o corregge) prodotto e fattore di una riga; prodotto 0 vuol
     * dire «Non caricare». False se la scrittura è rifiutata.
     */
    public function remember(int $companyId, int $supplierId, string $key, int $productId, float $factor = 1.0): bool
    {
        $row    = $this->where('company_id', $companyId)->where('supplier_id', $supplierId)->where('line_key', $key)->first();
        $values = ['product_id' => $productId, 'factor' => number_format($factor > 0 ? $factor : 1, 4, '.', '')];

        if ($row) {
            return ((int) $row['product_id'] === $productId && (float) $row['factor'] === (float) $values['factor'])
                || $this->update((int) $row['link_id'], $values);
        }

        return (bool) $this->insert(['company_id' => $companyId, 'supplier_id' => $supplierId, 'line_key' => $key] + $values);
    }
}
