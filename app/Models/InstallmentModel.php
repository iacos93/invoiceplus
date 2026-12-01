<?php

namespace App\Models;

use App\Services\InstallmentService;

/**
 * Rate di una fattura. Nessun metodo controlla il perimetro azienda: chi
 * chiama deve aver già risolto la fattura con getByIdScoped().
 */
class InstallmentModel extends IpBaseModel
{
    protected $table            = 'ip_invoice_installments';
    protected $primaryKey       = 'installment_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = ['invoice_id', 'installment_date', 'installment_amount'];

    /** @return list<array{date: string, amount: float}> in ordine di scadenza */
    public function rows(int $invoiceId): array
    {
        $rows = $this->db->table($this->table)
            ->where('invoice_id', $invoiceId)
            ->orderBy('installment_date', 'ASC')
            ->orderBy('installment_id', 'ASC')
            ->get()->getResultArray();

        return array_map(static fn(array $row): array => [
            'date'   => substr((string) $row['installment_date'], 0, 10),
            'amount' => (float) $row['installment_amount'],
        ], $rows);
    }

    /**
     * Piani di più fatture in una sola query.
     *
     * @param list<int> $invoiceIds
     *
     * @return array<int, list<array{date: string, amount: float}>>
     */
    public function plans(array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $rows = $this->db->table($this->table)
            ->whereIn('invoice_id', $invoiceIds)
            ->orderBy('installment_date', 'ASC')
            ->orderBy('installment_id', 'ASC')
            ->get()->getResultArray();

        $out = [];

        foreach ($rows as $row) {
            $out[(int) $row['invoice_id']][] = [
                'date'   => substr((string) $row['installment_date'], 0, 10),
                'amount' => (float) $row['installment_amount'],
            ];
        }

        return $out;
    }

    /**
     * Parte non ancora scaduta delle fatture a rate che risultano in ritardo
     * (la loro scadenza è la prima rata aperta): va tolta dai totali dello
     * scaduto calcolati sul saldo intero.
     */
    public function notYetDue(?int $clientId = null): float
    {
        $total        = 0.0;
        // getDueSchedule() ordina per data: le rate scadute di una fattura
        // arrivano prima di quelle future.
        $overdueFirst = [];

        foreach ((new InvoiceModel())->getDueSchedule() as $row) {
            if (empty($row['installment']) || ($clientId !== null && (int) $row['client_id'] !== $clientId)) {
                continue;
            }

            // Conta solo se la fattura ha almeno una rata già scaduta: le
            // altre non sono nel totale da cui si sottrae.
            if ((int) $row['days_overdue'] <= 0) {
                $overdueFirst[(int) $row['invoice_id']] ??= false;
                if ($overdueFirst[(int) $row['invoice_id']]) {
                    $total += (float) $row['invoice_balance'];
                }
            } else {
                $overdueFirst[(int) $row['invoice_id']] = true;
            }
        }

        return round($total, 2);
    }

    /** @param list<array{date: string, amount: float}> $rows */
    public function savePlan(int $invoiceId, array $rows): void
    {
        $this->db->transStart();
        $this->db->table($this->table)->where('invoice_id', $invoiceId)->delete();

        foreach ($rows as $row) {
            $this->db->table($this->table)->insert([
                'invoice_id'         => $invoiceId,
                'installment_date'   => $row['date'],
                'installment_amount' => number_format((float) $row['amount'], 2, '.', ''),
            ]);
        }

        $this->db->transComplete();
    }

    /**
     * Riallinea le rate dopo un ricalcolo: se il dovuto è cambiato le
     * ridistribuisce, e porta la scadenza della fattura sulla prima rata
     * ancora aperta. Così scadenzario, calendario e solleciti la seguono
     * senza sapere che le rate esistono.
     */
    public function sync(int $invoiceId, float $due, float $paid): void
    {
        $rows = $this->rows($invoiceId);

        if ($rows === []) {
            return;
        }

        // Un documento azzerato o diventato uno storno non ha rate da incassare.
        if ($due <= 0) {
            return;
        }

        $scaled = InstallmentService::rescale($rows, $due);

        if ($scaled !== $rows) {
            $this->savePlan($invoiceId, $scaled);
        }

        (new InvoiceModel())->update($invoiceId, [
            'invoice_date_due' => InstallmentService::nextDue($scaled, $paid),
        ]);
    }
}
