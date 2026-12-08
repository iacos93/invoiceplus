<?php

namespace App\Models;

/**
 * BankTransactionLinkModel — cosa ha registrato un abbinamento: un movimento
 * può saldare più documenti, e annullarlo deve togliere esattamente quello
 * che aveva messo (il pagamento creato, l'importo aggiunto al pagato).
 *
 * Non ha company_id: l'azienda è quella del movimento, che si legge sempre
 * con findScoped() prima di arrivare qui.
 */
class BankTransactionLinkModel extends IpBaseModel
{
    protected $table            = 'ip_bank_transaction_links';
    protected $primaryKey       = 'link_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = ['transaction_id', 'link_type', 'document_id', 'link_amount', 'payment_id', 'link_settled', 'link_account_set'];

    protected $validationRules = [
        'transaction_id' => 'required|is_natural_no_zero',
        'link_type'      => 'required|in_list[invoice,expense]',
        'document_id'    => 'required|is_natural_no_zero',
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /** @return list<array<string, mixed>> */
    public function forTransaction(int $transactionId): array
    {
        return $this->where('transaction_id', $transactionId)->orderBy('link_id', 'ASC')->findAll();
    }

    /**
     * I collegamenti di più movimenti in una query, per la lista: senza, la
     * vista ne farebbe una per riga.
     *
     * @param list<int> $transactionIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function mapForTransactions(array $transactionIds): array
    {
        if ($transactionIds === []) {
            return [];
        }

        $map = [];

        foreach ($this->select('transaction_id, link_type, document_id, link_amount')
            ->whereIn('transaction_id', $transactionIds)
            ->orderBy('link_id', 'ASC')
            ->findAll() as $row) {
            $map[(int) $row['transaction_id']][] = $row;
        }

        return $map;
    }
}
