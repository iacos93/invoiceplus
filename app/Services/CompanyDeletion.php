<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Quando un'azienda si può eliminare, e l'eliminazione stessa.
 *
 * Verso ip_companies non c'è chiave esterna: eliminare solo la riga lascerebbe
 * clienti, documenti e serie con un company_id che non esiste più, fuori da
 * ogni perimetro. Per questo un'azienda con dati si disattiva, non si elimina.
 *
 * Fanno eccezione le quattro serie di numerazione che Companies::seedCompany()
 * crea insieme all'azienda: contarle come "dati" rendeva ineliminabile anche
 * un'azienda appena creata per sbaglio e mai usata, perché nessuna azienda
 * nasce senza serie. Se nessun documento le usa e nessun'altra azienda le ha
 * come predefinite, sono dotazione dell'azienda e se ne vanno con lei.
 */
final class CompanyDeletion
{
    /** Documenti che portano il riferimento a una serie. */
    private const DOCUMENTI_CON_SERIE = ['ip_invoices', 'ip_quotes', 'ip_delivery_notes'];

    /** Colonne di ip_companies che indicano una serie predefinita. */
    private const COLONNE_SERIE = ['default_invoice_group', 'draft_invoice_group', 'default_quote_group', 'draft_quote_group'];

    /** Nomi leggibili delle tabelle, per dire all'utente che cosa blocca. */
    private const ETICHETTE = [
        'ip_bank_accounts'     => 'conti bancari',
        'ip_bank_transactions' => 'movimenti bancari',
        'ip_clients'           => 'clienti',
        'ip_costing_accounts'  => 'voci di controllo di gestione',
        'ip_costing_budgets'   => 'budget',
        'ip_delivery_notes'    => 'DDT',
        'ip_email_senders'     => 'mittenti email',
        'ip_expenses'          => 'spese',
        'ip_f24'               => 'F24',
        'ip_imports'           => 'importazioni',
        'ip_invoice_groups'    => 'serie di numerazione usate',
        'ip_invoices'          => 'fatture',
        'ip_products'          => 'prodotti',
        'ip_quotes'            => 'preventivi',
        'ip_suppliers'         => 'fornitori',
        'ip_fiscal_brackets'   => 'scaglioni fiscali',
        'ip_fiscal_years'      => 'parametri fiscali',
    ];

    public function __construct(private ?BaseConnection $db = null)
    {
    }

    /**
     * Righe che impediscono l'eliminazione, tabella per tabella.
     *
     * @return array{tables: array<string, int>, total: int}
     */
    public function blockers(int $companyId): array
    {
        $db     = $this->db();
        $linked = (new CompanyOrphanReport())->countForCompany($companyId, $db);

        if (isset($linked['tables']['ip_invoice_groups']) && $this->unusedGroups($companyId) !== null) {
            $linked['total'] -= $linked['tables']['ip_invoice_groups'];
            unset($linked['tables']['ip_invoice_groups']);
        }

        return $linked;
    }

    /** Le righe bloccanti in parole: "clienti: 3, fatture: 12". */
    public function describe(array $tables): string
    {
        $parti = [];

        foreach ($tables as $table => $righe) {
            $parti[] = (self::ETICHETTE[$table] ?? $table) . ': ' . $righe;
        }

        return implode(', ', $parti);
    }

    /**
     * Elimina l'azienda con le sue serie inutilizzate, tutto o niente.
     *
     * Il chiamante deve aver già verificato blockers(): qui si ricontrolla
     * solo che le serie siano ancora libere, dentro la transazione.
     */
    public function delete(int $companyId): bool
    {
        $db = $this->db();
        $db->transBegin();

        try {
            $serie = $this->unusedGroups($companyId);

            if ($serie === null) {
                $db->transRollback();

                return false;
            }

            if ($serie !== []) {
                $db->table('ip_invoice_groups')->whereIn('invoice_group_id', $serie)->delete();
            }

            $db->table('ip_companies')->where('company_id', $companyId)->delete();

            if ($db->transStatus() === false) {
                $db->transRollback();

                return false;
            }

            $db->transCommit();

            return true;
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Eliminazione azienda {company} annullata: {msg}', ['company' => $companyId, 'msg' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Id delle serie dell'azienda se nessuno le usa, null se almeno una è in uso.
     *
     * "In uso" vale anche per documenti di un'altra azienda e per un'altra
     * azienda che la indica come predefinita: riferimenti incrociati che non
     * dovrebbero esistere, ma che cancellando la serie diventerebbero rotti.
     *
     * @return list<int>|null
     */
    private function unusedGroups(int $companyId): ?array
    {
        $db = $this->db();

        if (! $db->tableExists('ip_invoice_groups')) {
            return [];
        }

        $serie = array_map('intval', array_column(
            $db->table('ip_invoice_groups')->select('invoice_group_id')->where('company_id', $companyId)->get()->getResultArray(),
            'invoice_group_id'
        ));

        if ($serie === []) {
            return [];
        }

        foreach (self::DOCUMENTI_CON_SERIE as $table) {
            if ($db->tableExists($table) && $db->table($table)->whereIn('invoice_group_id', $serie)->countAllResults() > 0) {
                return null;
            }
        }

        foreach (self::COLONNE_SERIE as $colonna) {
            if (! $db->fieldExists($colonna, 'ip_companies')) {
                continue;
            }

            $altre = $db->table('ip_companies')
                ->where('company_id !=', $companyId)
                ->whereIn($colonna, $serie)
                ->countAllResults();

            if ($altre > 0) {
                return null;
            }
        }

        return $serie;
    }

    private function db(): BaseConnection
    {
        return $this->db ??= db_connect();
    }
}
