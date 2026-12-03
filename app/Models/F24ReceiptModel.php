<?php

namespace App\Models;

/**
 * Quietanze conservate in attesa di essere abbinate a una delega.
 *
 * Non sono deleghe: sono file con i dati che il parser ha letto, tenuti perché
 * l'abbinamento automatico non ha potuto decidere (più deleghe con lo stesso
 * importo, dati incompleti, delega presa nel frattempo). Da qui si abbinano
 * con un clic, senza ricaricare il PDF.
 */
class F24ReceiptModel extends IpBaseModel
{
    protected $table            = 'ip_f24_receipts';
    protected $primaryKey       = 'receipt_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = [
        'company_id', 'receipt_amount', 'receipt_date', 'receipt_protocol',
        'receipt_file', 'receipt_original', 'receipt_lines', 'receipt_reason', 'receipt_created',
    ];

    /**
     * Le quietanze in attesa dell'azienda attiva, dalla più recente.
     *
     * @return list<array<string, mixed>>
     */
    public function pending(): array
    {
        return $this->scopeToCompany()
            ->orderBy('receipt_date', 'DESC')
            ->orderBy('receipt_id', 'DESC')
            ->findAll();
    }

    /**
     * Salva la quietanza in attesa. Torna 0 se il database la rifiuta, così
     * chi chiama può togliere il file appena scritto invece di lasciarlo
     * orfano in writable/.
     *
     * @param array<string, mixed> $row
     */
    public function store(array $row): int
    {
        return (int) $this->saveRecord(null, $row);
    }

    /**
     * La stessa quietanza è già in attesa? Si confronta il protocollo quando
     * c'è, altrimenti importo e data di versamento: reimportare lo stesso PDF
     * non deve duplicare la riga nell'elenco.
     *
     * L'importo si confronta con la tolleranza sotto il centesimo, come fa
     * F24Model::receiptExistsFor().
     */
    public function pendingExistsFor(?string $protocol, ?float $amount, ?string $date): bool
    {
        if ($protocol !== null && $protocol !== '') {
            $this->where('receipt_protocol', $protocol);
        } elseif ($amount !== null && $date !== null) {
            $this->where('receipt_date', $date)
                ->where('receipt_amount >=', round($amount - 0.004, 3))
                ->where('receipt_amount <=', round($amount + 0.004, 3));
        } else {
            return false;
        }

        return $this->scopeToCompany()->countAllResults() > 0;
    }
}
