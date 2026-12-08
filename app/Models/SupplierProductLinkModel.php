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

    protected $allowedFields = ['company_id', 'supplier_id', 'line_key', 'product_id'];

    /**
     * Collegamenti del fornitore verso prodotti ancora esistenti
     * nell'azienda attiva: un prodotto eliminato non deve ricevere carichi.
     *
     * @return array<string, int> line_key => product_id
     */
    public function forSupplier(int $supplierId): array
    {
        if ($supplierId <= 0) {
            return [];
        }

        $builder = $this->db->table($this->table . ' l')
            ->select('l.line_key, l.product_id')
            ->join('ip_products p', 'p.product_id = l.product_id')
            ->where('l.supplier_id', $supplierId);
        scope_builder_to_company($builder, 'l');

        $out = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $out[(string) $row['line_key']] = (int) $row['product_id'];
        }

        return $out;
    }

    /** Ricorda (o corregge) il prodotto di una riga; false se la scrittura è rifiutata. */
    public function remember(int $companyId, int $supplierId, string $key, int $productId): bool
    {
        $row = $this->where('company_id', $companyId)->where('supplier_id', $supplierId)->where('line_key', $key)->first();

        if ($row) {
            return (int) $row['product_id'] === $productId
                || $this->update((int) $row['link_id'], ['product_id' => $productId]);
        }

        return (bool) $this->insert([
            'company_id' => $companyId, 'supplier_id' => $supplierId, 'line_key' => $key, 'product_id' => $productId,
        ]);
    }
}
