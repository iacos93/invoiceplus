<?php

namespace App\Models;

/**
 * BankTransactionModel — movimenti di estratto conto e loro abbinamento a
 * fatture (incassi) e spese (pagamenti).
 */
class BankTransactionModel extends IpBaseModel
{
    protected $table            = 'ip_bank_transactions';
    protected $primaryKey       = 'transaction_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'bank_account_id', 'transaction_date', 'transaction_amount', 'transaction_description',
        'transaction_hash', 'invoice_id', 'expense_id', 'is_reconciled',
        'transaction_label', 'rule_id', 'is_auto_matched',
        'company_id',
    ];

    protected $validationRules = [
        'transaction_date'   => 'required',
        'transaction_amount' => 'required',
        'transaction_hash'   => 'required',
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /**
     * @param string $state '' tutti, 'open' da abbinare, 'done' abbinati
     */
    /**
     * Filtro di stato chiesto nell'indirizzo della lista: «open» (da
     * abbinare, anche quando il parametro manca), «done» o «all». Il filtro
     * «Tutti» aveva per indirizzo la pagina senza parametro, che è anche
     * quello di «Da abbinare»: il clic non cambiava nulla. Per questo ha un
     * valore suo, e un valore sconosciuto torna alla vista predefinita.
     */
    public static function stateFromQuery(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        return in_array($value, ['open', 'done', 'all'], true) ? $value : 'open';
    }

    public function getAll(string $state = '', int $year = 0, ?int $perPage = null, int $page = 1): array
    {
        $this->select('ip_bank_transactions.*, ip_bank_accounts.bank_account_name', false)
             ->join('ip_bank_accounts', 'ip_bank_accounts.bank_account_id = ip_bank_transactions.bank_account_id', 'left');

        $this->scopeToCompany();

        if ($state === 'open') {
            $this->where('ip_bank_transactions.is_reconciled', false);
        } elseif ($state === 'done') {
            $this->where('ip_bank_transactions.is_reconciled', true);
        }

        if ($year > 0) {
            $this->where(year_sql('ip_bank_transactions.transaction_date'), $year);
        }

        $this->orderBy('ip_bank_transactions.transaction_date', 'DESC')
             ->orderBy('ip_bank_transactions.transaction_id', 'DESC');

        return $this->listFetch($perPage, $page, 'ip_bank_transactions');
    }

    /**
     * Totali dell'intero filtro, indipendenti dalla pagina mostrata.
     *
     * @return array{count: int, open: int, sum_in: float, sum_out: float}
     */
    public function getSummary(string $state = '', int $year = 0): array
    {
        $builder = $this->db->table($this->table)
            ->select('COUNT(*) AS transaction_count, '
                . 'COALESCE(SUM(CASE WHEN transaction_amount >= 0 THEN transaction_amount ELSE 0 END), 0) AS sum_in, '
                . 'COALESCE(SUM(CASE WHEN transaction_amount < 0 THEN transaction_amount ELSE 0 END), 0) AS sum_out', false);

        scope_builder_to_company($builder, $this->table);
        $this->filterListBuilder($builder, $state, $year);
        $row = $builder->get()->getRowArray() ?? [];

        $open = 0;
        if ($state !== 'done') {
            $openBuilder = $this->db->table($this->table);
            scope_builder_to_company($openBuilder, $this->table);
            $this->filterListBuilder($openBuilder, $state, $year);
            $open = $openBuilder->where('is_reconciled', false)->countAllResults();
        }

        return [
            'count'   => (int) ($row['transaction_count'] ?? 0),
            'open'    => $open,
            'sum_in'  => (float) ($row['sum_in'] ?? 0),
            'sum_out' => (float) ($row['sum_out'] ?? 0),
        ];
    }

    /** @param object $builder */
    private function filterListBuilder($builder, string $state, int $year): void
    {
        if ($state === 'open') {
            $builder->where('is_reconciled', false);
        } elseif ($state === 'done') {
            $builder->where('is_reconciled', true);
        }

        if ($year > 0) {
            $builder->where(year_sql('transaction_date'), $year);
        }
    }

    /**
     * Elimina movimenti ancora da abbinare dell'azienda attiva: quelli
     * indicati, o tutti se $ids è null. Un movimento abbinato o classificato
     * non si tocca: ha generato pagamenti, spese o collegamenti che una
     * cancellazione lascerebbe orfani, e va prima annullato.
     *
     * @param list<int>|null $ids
     *
     * @return int movimenti eliminati
     */
    public function deleteOpen(?array $ids = null, int $year = 0): int
    {
        if ($ids !== null) {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if ($ids === []) {
                return 0;
            }
        }

        $builder = $this->db->table($this->table);
        scope_builder_to_company($builder, $this->table);
        $builder->where('is_reconciled', false)
                ->where('invoice_id', null)
                ->where('expense_id', null);
        if ($ids !== null) {
            $builder->whereIn('transaction_id', $ids);
        }
        if ($year > 0) {
            $builder->where(year_sql('transaction_date'), $year);
        }

        $builder->delete();

        return $this->db->affectedRows();
    }

    /**
     * Impronta della riga: conto + data + importo + descrizione. Reimportare
     * lo stesso estratto conto, o un file che si sovrappone al precedente, non
     * deve duplicare i movimenti.
     *
     * Il conto fa parte dell'impronta perché senza di esso lo stesso bonifico
     * presente sull'estratto di due banche diverse veniva scartato al secondo
     * import: il movimento c'è davvero su entrambi i conti e va registrato su
     * entrambi.
     *
     * La descrizione conta per le parole che contiene, non per l'ordine: gli
     * estratti della stessa banca possono scrivere la stessa causale con la
     * controparte davanti o dietro («Fornitore — Fattura 12» e «Fattura 12 —
     * Fornitore»), e con l'ordine nell'impronta il secondo file creava una
     * copia di ogni movimento. Le impronte già salvate vengono riallineate
     * dalla migrazione RecomputeBankTransactionHashes.
     */
    public function hashFor(string $date, float $amount, string $description, ?int $bankAccountId = null): string
    {
        return hash('sha256', ($bankAccountId ?? 0) . '|' . $date . '|'
            . number_format($amount, 2, '.', '') . '|' . self::descriptionKey($description));
    }

    /**
     * Le parole della causale in ordine alfabetico, senza punteggiatura.
     *
     * Una causale fatta solo di punteggiatura non ha parole: in quel caso
     * resta il testo normalizzato, altrimenti due causali diverse
     * diventerebbero la stessa impronta.
     */
    public static function descriptionKey(string $description): string
    {
        $normalized = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $description) ?? $description));

        preg_match_all('/[\p{L}\p{N}]+/u', $normalized, $matches);
        $words = $matches[0];

        if ($words === []) {
            return $normalized;
        }

        sort($words, SORT_STRING);

        return implode(' ', $words);
    }

    /**
     * Il duplicato si cerca dentro l'azienda attiva: un movimento identico di
     * un'altra società non è lo stesso movimento, e trattarlo come tale
     * significava farlo sparire dalla riconciliazione di chi lo stava
     * importando, per giunta in silenzio.
     */
    public function existsByHash(string $hash): bool
    {
        return $this->scopeToCompany()->where('transaction_hash', $hash)->countAllResults() > 0;
    }

    /**
     * Lo stesso movimento importato una volta senza conto e una con il conto
     * (o viceversa) ha due impronte diverse, perché il conto ne fa parte: il
     * secondo import creava una copia di ogni riga, con pagamenti doppi sulle
     * fatture abbinate. Qui si riconosce quel caso.
     *
     * Importando CON un conto, il movimento già presente SENZA conto è lo
     * stesso: gli si assegna il conto (e la nuova impronta) invece di
     * duplicarlo. Importando SENZA conto, basta che esista già su uno dei
     * conti dell'azienda. Lo stesso importo su un altro conto resta un
     * movimento diverso, come prima.
     *
     * @param list<int> $companyAccountIds i conti dell'azienda attiva
     *
     * @return bool true se il movimento c'era già (e quindi va saltato)
     */
    public function claimExisting(string $date, float $amount, string $description, ?int $accountId, string $newHash, array $companyAccountIds): bool
    {
        if ($accountId !== null) {
            $unassigned = $this->scopeToCompany()
                ->where('transaction_hash', $this->hashFor($date, $amount, $description, null))
                ->where('bank_account_id', null)
                ->first();

            if ($unassigned === null) {
                return false;
            }

            $this->update((int) $unassigned['transaction_id'], [
                'bank_account_id'  => $accountId,
                'transaction_hash' => $newHash,
            ]);

            return true;
        }

        $hashes = array_map(fn (int $id): string => $this->hashFor($date, $amount, $description, $id), $companyAccountIds);

        return $hashes !== []
            && $this->scopeToCompany()->whereIn('transaction_hash', $hashes)->countAllResults() > 0;
    }

    /**
     * Le causali dei movimenti già presenti con lo stesso conto, giorno e
     * importo, dal più vecchio: i candidati a essere lo stesso movimento
     * scritto da un altro estratto (vedi ReconciliationService::import()).
     *
     * Senza conto vale qualunque conto dell'azienda, come in claimExisting();
     * con il conto vale anche una riga rimasta senza conto. Le righe appena
     * scritte dallo stesso import non contano: due movimenti uguali nello
     * stesso estratto sono due movimenti.
     *
     * @param list<int> $companyAccountIds i conti dell'azienda attiva
     * @param list<int> $excludeIds        le righe inserite da questo import
     *
     * @return list<string>
     */
    public function sameDayAmount(string $date, float $amount, ?int $accountId, array $companyAccountIds, array $excludeIds): array
    {
        $query = $this->scopeToCompany()
            ->select('transaction_description')
            ->where('transaction_date', $date)
            ->where('transaction_amount', number_format($amount, 2, '.', ''))
            ->groupStart()
                ->where('bank_account_id', null);

        if ($accountId !== null) {
            $query->orWhere('bank_account_id', $accountId);
        } elseif ($companyAccountIds !== []) {
            $query->orWhereIn('bank_account_id', $companyAccountIds);
        }

        $query->groupEnd();

        if ($excludeIds !== []) {
            $query->whereNotIn('transaction_id', $excludeIds);
        }

        return array_map(
            static fn (array $row): string => (string) $row['transaction_description'],
            $query->orderBy('transaction_id', 'ASC')->findAll()
        );
    }
}
