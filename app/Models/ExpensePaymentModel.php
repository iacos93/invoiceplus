<?php

namespace App\Models;

/**
 * Pagamenti datati delle spese, tenuti allineati a expense_paid da
 * ExpenseModel. Nessun perimetro proprio: l'azienda è quella della spesa.
 */
class ExpensePaymentModel extends IpBaseModel
{
    protected $table            = 'ip_expense_payments';
    protected $primaryKey       = 'expense_payment_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = ['expense_id', 'payment_date', 'payment_amount'];

    /**
     * Porta la somma dei pagamenti registrati a $paid. Un aumento diventa un
     * pagamento alla data indicata; una diminuzione annulla dai più recenti,
     * così uno storno non finisce in un periodo diverso da quello che corregge.
     */
    public function align(int $expenseId, float $paid, string $date): void
    {
        $rows  = $this->db->table($this->table)->where('expense_id', $expenseId)
            ->orderBy('payment_date', 'DESC')->orderBy('expense_payment_id', 'DESC')
            ->get()->getResultArray();
        $delta = (int) round($paid * 100) - array_sum(array_map(
            static fn(array $r): int => (int) round((float) $r['payment_amount'] * 100),
            $rows
        ));

        if ($delta === 0) {
            return;
        }

        // Azzerato del tutto: non resta nessuna data da ricordare.
        if ((int) round($paid * 100) === 0) {
            $this->db->table($this->table)->where('expense_id', $expenseId)->delete();

            return;
        }

        // Stesso verso del pagato (le note di credito ricevute sono negative):
        // è un pagamento nuovo. Verso opposto: è uno storno.
        if (($delta > 0) === ($paid > 0)) {
            $this->db->table($this->table)->insert([
                'expense_id'     => $expenseId,
                'payment_date'   => $date,
                'payment_amount' => number_format($delta / 100, 2, '.', ''),
            ]);

            return;
        }

        $left = -$delta;

        foreach ($rows as $row) {
            if ($left === 0) {
                break;
            }

            $amount = (int) round((float) $row['payment_amount'] * 100);
            $take   = abs($amount) <= abs($left) ? $amount : $left;
            $left  -= $take;
            $table  = $this->db->table($this->table)->where('expense_payment_id', $row['expense_payment_id']);

            if ($take === $amount) {
                $table->delete();
            } else {
                $table->update(['payment_amount' => number_format(($amount - $take) / 100, 2, '.', '')]);
            }
        }
    }
}
