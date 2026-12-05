<?php

namespace App\Models;

/**
 * Versamenti a previdenza complementare, per azienda e per anno.
 *
 * È un importo dell'anno, non della scheda: prima viveva su
 * ip_companies e l'anno dopo il prospetto lo deduceva ancora, abbassando la
 * stima di un anno su cui quel versamento non aveva niente a che vedere.
 *
 * Una riga per azienda e anno; l'assenza di riga e l'importo NULL vogliono
 * dire la stessa cosa — non compilato — ma si conserva solo l'assenza, così
 * la tabella non si riempie di righe vuote a ogni anno che si apre.
 */
class CompanyPrevidenzaModel extends IpBaseModel
{
    protected $table            = 'ip_company_previdenza';
    protected $primaryKey       = 'company_previdenza_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'company_id', 'previdenza_year', 'previdenza_amount', 'previdenza_date_modified',
    ];

    protected $validationRules = [
        'previdenza_year'   => 'required|is_natural|greater_than[1999]|less_than[2100]',
        // Vuoto = non compilato; il tetto di legge non è un vincolo di
        // validazione, il prospetto avvisa chi versa di più.
        'previdenza_amount' => 'permit_empty|decimal|greater_than_equal_to[0]',
    ];

    protected $validationMessages = [
        'previdenza_year'   => ['required' => 'Manca l\'anno del versamento'],
        'previdenza_amount' => [
            'decimal'               => 'Il versato deve essere un importo in euro',
            'greater_than_equal_to' => 'Il versato non può essere negativo',
        ],
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /**
     * Importo versato per l'anno, o null se non compilato.
     *
     * L'azienda è quella attiva per impostazione predefinita, ma il parametro
     * esiste perché la scheda si apre anche su un'azienda diversa da quella su
     * cui si sta lavorando — e in quel caso il valore da mostrare è il suo.
     */
    public function amountFor(int $year, ?int $companyId = null): ?float
    {
        $companyId ??= active_company_id();

        if (! $companyId) {
            return null;
        }

        $row = $this->where('company_id', (int) $companyId)
                    ->where('previdenza_year', $year)
                    ->first();

        if ($row === null || $row['previdenza_amount'] === null) {
            return null;
        }

        return (float) $row['previdenza_amount'];
    }

    /**
     * Scrive il versato dell'anno: importo null cancella la riga.
     *
     * Torna false se l'importo non è valido o se la scrittura non è andata:
     * il chiamante deve poter dirlo, perché un versato che non si salva e una
     * schermata che dice «Azienda aggiornata» sono la combinazione peggiore.
     */
    public function saveAmount(int $companyId, int $year, ?float $amount): bool
    {
        if (! $this->validate([
            'previdenza_year'   => $year,
            'previdenza_amount' => $amount,
        ])) {
            return false;
        }

        $row = $this->where('company_id', $companyId)
                    ->where('previdenza_year', $year)
                    ->first();

        if ($amount === null) {
            $ok = $row === null || (bool) $this->delete($row['company_previdenza_id']);
        } elseif ($row !== null) {
            $ok = (bool) $this->update($row['company_previdenza_id'], [
                'previdenza_amount'        => $amount,
                'previdenza_date_modified' => date('Y-m-d H:i:s'),
            ]);
        } else {
            $ok = (bool) $this->insert([
                'company_id'               => $companyId,
                'previdenza_year'          => $year,
                'previdenza_amount'        => $amount,
                'previdenza_date_modified' => date('Y-m-d H:i:s'),
            ]);
        }

        if ($ok) {
            $this->forgetReport($companyId, $year);
        }

        return $ok;
    }

    /**
     * La stima dell'anno in cache è stata calcolata senza (o con un altro)
     * versato: va buttata, compreso l'anno che si sta scrivendo, che
     * invalidate_finance_cache() da sola non conosce.
     */
    private function forgetReport(int $companyId, int $year): void
    {
        cache()->delete("finance_{$companyId}_{$year}");

        if (function_exists('invalidate_finance_cache')) {
            invalidate_finance_cache();
        }
    }
}
