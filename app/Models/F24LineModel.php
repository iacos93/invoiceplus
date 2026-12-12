<?php

namespace App\Models;

use App\Services\F24Lines;

/**
 * Righe dei tributi delle deleghe F24. Nessun perimetro proprio: l'azienda è
 * quella della delega, quindi ogni lettura che attraversa più deleghe passa
 * dal join con ip_f24 e dal suo company_id.
 */
class F24LineModel extends IpBaseModel
{
    protected $table            = 'ip_f24_lines';
    protected $primaryKey       = 'f24_line_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = ['f24_id', 'f24_line_code', 'f24_line_year', 'f24_line_debit', 'f24_line_credit', 'f24_line_section', 'f24_line_details', 'f24_line_order'];

    /**
     * Righe di una delega, nell'ordine del modulo. La delega è già stata
     * cercata nel perimetro da chi chiama (findScoped()).
     *
     * @return list<array<string, mixed>>
     */
    public function forF24(int $f24Id): array
    {
        return $this->db->table($this->table)
            ->where('f24_id', $f24Id)
            ->orderBy('f24_line_order', 'ASC')
            ->orderBy('f24_line_id', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Sostituisce le righe di una delega. Va chiamato dentro la transazione
     * che salva la delega: righe e totale stanno insieme o non stanno.
     * Torna false se il database rifiuta una scrittura, perché dentro una
     * transazione un INSERT respinto non lancia eccezioni.
     *
     * @param list<array<string, mixed>> $lines
     */
    public function replaceFor(int $f24Id, array $lines): bool
    {
        if ($this->db->table($this->table)->where('f24_id', $f24Id)->delete() === false) {
            return false;
        }

        foreach ($lines as $line) {
            $row = array_intersect_key($line, array_flip($this->allowedFields));
            $row['f24_id'] = $f24Id;

            if (!$this->db->table($this->table)->insert($row)) {
                return false;
            }
        }

        return true;
    }

    /** Toglie le righe di una delega che si sta eliminando. */
    public function deleteFor(int $f24Id): bool
    {
        return $this->db->table($this->table)->where('f24_id', $f24Id)->delete() !== false;
    }

    /**
     * Totali a debito e a credito delle righe di più deleghe, in una query.
     *
     * Per l'elenco F24: una lettura per delega sarebbe una chiamata a riga
     * per una tabella che si apre apposta per confrontare i versamenti.
     * Il perimetro è quello della delega (il join la porta dentro), come
     * per il credito IVA qui sotto.
     *
     * @param list<int> $ids
     *
     * @return array<int, array{debit: float, credit: float}>
     */
    public function totalsByF24(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $builder = $this->db->table($this->table)
            ->select('ip_f24_lines.f24_id, COALESCE(SUM(ip_f24_lines.f24_line_debit), 0) AS debit_total, COALESCE(SUM(ip_f24_lines.f24_line_credit), 0) AS credit_total', false)
            ->join('ip_f24', 'ip_f24.f24_id = ip_f24_lines.f24_id')
            ->whereIn('ip_f24_lines.f24_id', $ids)
            ->groupBy('ip_f24_lines.f24_id');

        $totals = [];

        foreach (scope_builder_to_company($builder, 'ip_f24')->get()->getResultArray() as $row) {
            $totals[(int) $row['f24_id']] = [
                'debit'  => round((float) $row['debit_total'], 2),
                'credit' => round((float) $row['credit_total'], 2),
            ];
        }

        return $totals;
    }

    /**
     * Credito IVA annuale di $creditYear compensato in F24 (codice 6099,
     * colonna a credito) nelle deleghe dell'azienda attiva con scadenza
     * nell'anno $dueYear. È la parte del credito che non resta alla
     * liquidazione: VatReport la toglie dal credito riportato.
     *
     * Con $excludeF24Id la delega indicata resta fuori dal totale: nel modulo
     * la stessa delega si sta modificando, e i suoi 6099 salvati vanno
     * confrontati col credito, non contati come «già compensato altrove».
     */
    public function vatCreditCompensated(int $creditYear, int $dueYear, ?int $excludeF24Id = null): float
    {
        $builder = $this->db->table($this->table)
            ->selectSum('ip_f24_lines.f24_line_credit', 'total')
            ->join('ip_f24', 'ip_f24.f24_id = ip_f24_lines.f24_id')
            ->where('ip_f24_lines.f24_line_code', F24Lines::VAT_ANNUAL_CREDIT)
            ->where('ip_f24_lines.f24_line_year', $creditYear)
            ->where('ip_f24.f24_due_date >=', $dueYear . '-01-01')
            ->where('ip_f24.f24_due_date <=', $dueYear . '-12-31');

        if ($excludeF24Id !== null) {
            $builder->where('ip_f24.f24_id !=', $excludeF24Id);
        }

        $row = scope_builder_to_company($builder, 'ip_f24')->get()->getRowArray();

        return round((float) ($row['total'] ?? 0), 2);
    }
}
