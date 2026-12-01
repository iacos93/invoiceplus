<?php

namespace App\Models;

/**
 * Autofatture TD16–TD19.
 */
class SelfInvoiceModel extends IpBaseModel
{
    protected $table            = 'ip_self_invoices';
    protected $primaryKey       = 'self_invoice_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'company_id', 'expense_id', 'doc_type', 'sequence_year', 'sequence_number', 'doc_date',
        'original_number', 'original_date', 'supplier_name', 'supplier_vat', 'supplier_country',
        'supplier_address', 'supplier_zip', 'supplier_city', 'supplier_state', 'description',
        'taxable', 'tax_rate', 'tax', 'natura', 'sent_date',
    ];

    protected $validationRules = [
        'doc_type'         => 'required|in_list[TD16,TD17,TD18,TD19]',
        'doc_date'         => 'required|valid_date[Y-m-d]',
        'original_number'  => 'required|max_length[20]',
        'original_date'    => 'required|valid_date[Y-m-d]',
        'supplier_name'    => 'required|max_length[80]',
        'supplier_vat'     => 'permit_empty|max_length[30]',
        'supplier_country' => 'required|exact_length[2]|alpha',
        'supplier_address' => 'required|max_length[60]',
        'supplier_zip'     => 'permit_empty|max_length[10]',
        'supplier_city'    => 'required|max_length[60]',
        'supplier_state'   => 'permit_empty|max_length[2]',
        'description'      => 'required|max_length[1000]',
        'taxable'          => 'required|numeric',
        'tax_rate'         => 'required|numeric|greater_than_equal_to[0]|less_than_equal_to[100]',
        'natura'           => 'permit_empty|max_length[4]',
    ];

    public function forExpense(int $expenseId): ?array
    {
        return $this->scopeToCompany()->where('expense_id', $expenseId)->first();
    }

    public function nextSequence(int $companyId, int $year): int
    {
        $row = $this->db->table($this->table)
            ->selectMax('sequence_number', 'last')
            ->where('company_id', $companyId)
            ->where('sequence_year', $year)
            ->get()->getRowArray();

        return (int) ($row['last'] ?? 0) + 1;
    }

    /** Segna o toglie la data di invio, senza cambiare una data già presente. */
    public function markSent(int $selfInvoiceId, bool $sent): void
    {
        $builder = $this->db->table($this->table)->where('self_invoice_id', $selfInvoiceId);

        if ($sent) {
            $builder->where('sent_date IS NULL', null, false)->update(['sent_date' => date('Y-m-d')]);

            return;
        }

        $builder->update(['sent_date' => null]);
    }

    public static function number(array $row): string
    {
        return 'AF-' . $row['sequence_number'] . '/' . $row['sequence_year'];
    }
}
