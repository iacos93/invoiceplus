<?php

namespace App\Models;

/**
 * BankAccountModel — conti di saldo (coordinate di pagamento).
 *
 * Sostituisce l'unico IBAN che stava nel profilo utente: i conti sono
 * un'anagrafica, se ne può indicare uno predefinito e sceglierne uno diverso
 * sulla singola fattura.
 */
class BankAccountModel extends IpBaseModel
{
    protected $table            = 'ip_bank_accounts';
    protected $primaryKey       = 'bank_account_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'bank_account_name',
        'bank_account_holder',
        'bank_account_bank',
        'bank_account_iban',
        'bank_account_bic',
        'bank_account_sia_code',
        // Punto di partenza del saldo: quello che si legge dall'estratto conto
        // il giorno in cui si comincia a tenere la prima nota, e da quando vale.
        'bank_account_opening_balance',
        'bank_account_opening_date',
        'bank_account_note',
        'bank_account_is_default',
        'company_id',
    ];

    // dbArrayFromPost() tiene solo i campi presenti qui: un campo senza regola
    // verrebbe scartato in silenzio al salvataggio, anche se compilato nel form.
    protected $validationRules = [
        'bank_account_name'       => 'required|max_length[100]',
        'bank_account_holder'     => 'permit_empty|max_length[150]',
        'bank_account_bank'       => 'permit_empty|max_length[150]',
        // L'IBAN salvato viene copiato tale e quale nel nodo <IBAN> della
        // fattura elettronica: se e' errato lo scarto arriva dallo SdI giorni
        // dopo, a fattura gia' numerata. Meglio accorgersene qui.
        'bank_account_iban'       => 'permit_empty|valid_iban',
        'bank_account_bic'        => 'permit_empty|alpha_numeric|min_length[8]|max_length[11]',
        // Il SIA e' di lunghezza fissa: cinque caratteri assegnati dalla banca.
        // Uno piu' corto passa dritto nel tracciato e sposta i campi a destra.
        // La regola e' in FiscalRules perche' lo standard CBI esclude la lettera
        // O (si confonderebbe con lo zero) e alpha_numeric la lasciava passare.
        'bank_account_sia_code'   => 'permit_empty|valid_sia_code',
        // Il segno fa parte del dato: un conto in rosso si apre in negativo.
        'bank_account_opening_balance' => 'permit_empty|decimal',
        'bank_account_opening_date'    => 'permit_empty|valid_date[Y-m-d]',
        'bank_account_note'       => 'permit_empty',
        'bank_account_is_default' => 'permit_empty',
    ];

    protected $validationMessages = [
        'bank_account_name' => [
            'required'   => 'Il nome del conto è obbligatorio',
            'max_length' => 'Il nome non può superare i 100 caratteri',
        ],
        'bank_account_bic' => [
            'alpha_numeric' => 'Il BIC contiene solo lettere e cifre',
            'min_length'    => 'Il BIC è di 8 o 11 caratteri',
            'max_length'    => 'Il BIC è di 8 o 11 caratteri',
        ],
        'bank_account_opening_balance' => [
            'decimal' => 'Il saldo di apertura non è un numero',
        ],
        'bank_account_opening_date' => [
            'valid_date' => 'La data del saldo di apertura non è valida',
        ],
        // Nessun messaggio qui: valid_sia_code() descrive da sé che cosa non va
        // (cinque caratteri alfanumerici, senza la O), e un testo generico al
        // suo posto nasconderebbe proprio il caso da correggere.
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /**
     * Il saldo arriva dal form nel formato locale (1.234,56) e come data
     * italiana: qui torna nei due formati che il database e i calcoli si
     * aspettano. Una data vuota resta vuota: «da quando vale il saldo» è
     * facoltativo, e inventare oggi come data di apertura falserebbe la
     * lettura di un conto vecchio.
     */
    public function dbArrayFromPost(array $post): array
    {
        $dbArray = parent::dbArrayFromPost($post);

        if (array_key_exists('bank_account_opening_balance', $dbArray)) {
            $importo = $dbArray['bank_account_opening_balance'];
            $dbArray['bank_account_opening_balance'] = ($importo === null || trim((string) $importo) === '')
                ? null
                : standardize_amount($importo);
        }

        if (! empty($dbArray['bank_account_opening_date'])) {
            $dbArray['bank_account_opening_date'] = date_to_mysql($dbArray['bank_account_opening_date']);
        } else {
            $dbArray['bank_account_opening_date'] = null;
        }

        return $dbArray;
    }

    /**
     * Il conto dell'azienda attiva il cui IBAN contiene ABI e CAB dati, o
     * null se non ce n'è uno o ce n'è più d'uno. ABI (5 cifre) e CAB (5)
     * sono nelle posizioni 6-10 e 11-15 dell'IBAN italiano: la quietanza
     * F24 li stampa a fianco della data del versamento, e da lì si risale
     * al conto di addebito senza indovinare quando due conti condividono
     * la stessa filiale.
     */
    public function idByAbiCab(string $abi, string $cab): ?int
    {
        if (!preg_match('/^\d{5}$/', $abi) || !preg_match('/^\d{5}$/', $cab)) {
            return null;
        }

        $matches = [];

        foreach ($this->select('bank_account_id, bank_account_iban')
            ->where('bank_account_iban IS NOT NULL', null, false)
            ->where('bank_account_iban !=', '')
            ->scopeToCompany()
            ->findAll() as $account) {
            $iban = strtoupper(str_replace(' ', '', (string) $account['bank_account_iban']));

            if (substr($iban, 5, 5) === $abi && substr($iban, 10, 5) === $cab) {
                $matches[] = (int) $account['bank_account_id'];
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    public function getAllOrdered(?int $perPage = null, int $page = 1): array
    {
        $this->scopeToCompany()
             ->orderBy('bank_account_is_default', 'DESC')
             ->orderBy('bank_account_name', 'ASC');

        return $this->listFetch($perPage, $page);
    }

    /**
     * Conti utilizzabili per generare flussi RiBa: devono avere sia IBAN
     * dell'azienda creditrice sia codice SIA assegnato dalla banca.
     * Il perimetro aziendale è lo stesso di getAllOrdered().
     *
     * @return list<array<string, mixed>>
     */
    public function getRibaEligibleOrdered(): array
    {
        return $this->scopeToCompany()
                    ->where('bank_account_iban IS NOT NULL', null, false)
                    ->where('bank_account_iban !=', '')
                    ->where('bank_account_sia_code IS NOT NULL', null, false)
                    ->where('bank_account_sia_code !=', '')
                    ->orderBy('bank_account_is_default', 'DESC')
                    ->orderBy('bank_account_name', 'ASC')
                    ->findAll();
    }

    /** Recupera un conto RiBa idoneo nel perimetro dell'azienda attiva. */
    public function findRibaEligibleScoped(int $id): ?array
    {
        return $this->scopeToCompany()
                    ->where('bank_account_id', $id)
                    ->where('bank_account_iban IS NOT NULL', null, false)
                    ->where('bank_account_iban !=', '')
                    ->where('bank_account_sia_code IS NOT NULL', null, false)
                    ->where('bank_account_sia_code !=', '')
                    ->first();
    }

    /**
     * Conto predefinito dell'azienda attiva, o il suo primo conto se nessuno è
     * marcato tale.
     *
     * Il filtro azienda non c'era, mentre getAllOrdered() ce l'aveva: il conto
     * "predefinito" veniva quindi scelto fra quelli di tutte le aziende. Poiché
     * forInvoice() ripiega qui quando la fattura non indica un conto, e l'IBAN
     * che ne esce finisce nel nodo di pagamento dell'XML, una fattura della
     * seconda azienda poteva riportare le coordinate bancarie della prima.
     */
    public function getDefault(): ?array
    {
        $account = $this->scopeToCompany()
                        ->where('bank_account_is_default', true)
                        ->first();

        return $account ?: $this->scopeToCompany()
                                ->orderBy('bank_account_name', 'ASC')
                                ->first();
    }

    /**
     * Conto da riportare sul documento: quello indicato sulla fattura, con
     * ripiego sul predefinito.
     */
    public function forInvoice(?int $bankAccountId): ?array
    {
        if ($bankAccountId) {
            // findScoped(): il conto deve appartenere all'azienda attiva, altrimenti
            // un bank_account_id di un'altra azienda (da POST non validato o via
            // MCP) farebbe finire l'IBAN altrui nel PDF e nel nodo DatiPagamento.
            $account = $this->findScoped($bankAccountId);

            if ($account) {
                return $account;
            }
        }

        return $this->getDefault();
    }

    /**
     * Normalizza i campi bancari del POST prima di validare e salvare.
     *
     * L'IBAN si copia dall'home banking con gli spazi ogni quattro caratteri e
     * a volte in minuscolo. Il tracciato FatturaPA vuole invece la stringa
     * continua in maiuscolo: uno spazio nel nodo <IBAN> fa scartare il file, e
     * lo stesso vale per il flusso RiBa, che finora si difendeva ripulendo il
     * valore a ogni lettura (RibaFlow::cleanIban). Pulire una volta sola al
     * salvataggio evita che ogni consumatore debba ricordarsene.
     */
    public static function normalizePost(array $post): array
    {
        foreach (['bank_account_iban', 'bank_account_bic', 'bank_account_sia_code'] as $field) {
            if (isset($post[$field])) {
                $post[$field] = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $post[$field]));
            }
        }

        return $post;
    }

    /**
     * IBAN nella forma continua accettata dal tracciato: maiuscolo, senza
     * spazi né punteggiatura. Serve anche in lettura perché l'IBAN di ripiego
     * (quello del profilo utente) non passa da questo model e può contenere
     * ancora gli spazi con cui è stato incollato.
     */
    public static function cleanIban(?string $iban): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $iban));
    }

    /** IBAN a gruppi di quattro, come è stampato sull'estratto conto. */
    public static function formatIban(?string $iban): string
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', (string) $iban));

        return $iban === '' ? '' : trim(chunk_split($iban, 4, ' '));
    }

    /**
     * Conto dell'azienda attiva, o null se l'id è di un'altra azienda.
     *
     * find() non filtra per azienda: con l'id nell'URL si aprivano in modifica
     * — e si cancellavano — i conti di un altro soggetto giuridico. Il perimetro
     * azienda è una regola di correttezza, non un filtro di comodo.
     */
    public function findScoped(int $id): ?array
    {
        return $this->scopeToCompany()
                    ->where('bank_account_id', $id)
                    ->first();
    }

    /**
     * Righe che puntano a ciascun conto, per tabella. Un conto cancellato
     * lascerebbe fatture, spese e movimenti con un riferimento morto: la
     * fattura ripiegherebbe in silenzio sul conto predefinito, cioè su un IBAN
     * diverso da quello con cui era stata emessa.
     *
     * Una query aggregata per tabella (non una per conto) così l'elenco resta
     * a costo fisso al crescere dei conti.
     *
     * Con $accountIds si aggregano solo quei conti: l'elenco paginato ne
     * mostra pochi, e senza filtro ogni pagina faceva quattro scansioni
     * complete di tabella (le stesse che la cancellazione rifà per un solo
     * conto). Il filtro lascia lavorare gli indici su bank_account_id.
     *
     * @param list<int>|null $accountIds
     *
     * @return array<int, array<string, int>>
     */
    public function usageCounts(?array $accountIds = null): array
    {
        if ($accountIds !== null) {
            $accountIds = array_values(array_unique(array_map('intval', $accountIds)));

            if ($accountIds === []) {
                return [];
            }
        }

        $usage  = [];
        $tables = [
            'ip_invoices'          => 'invoices',
            'ip_expenses'          => 'expenses',
            'ip_bank_transactions' => 'transactions',
            'ip_f24'               => 'f24',
        ];

        foreach ($tables as $table => $key) {
            if (!$this->db->tableExists($table)) {
                continue;
            }

            $builder = $this->db->table($table)
                                ->select('bank_account_id, COUNT(*) AS total')
                                ->where('bank_account_id >', 0);

            if ($accountIds !== null) {
                $builder->whereIn('bank_account_id', $accountIds);
            }

            $rows = $builder->groupBy('bank_account_id')->get()->getResultArray();

            foreach ($rows as $row) {
                $usage[(int) $row['bank_account_id']][$key] = (int) $row['total'];
            }
        }

        return $usage;
    }

    /** Totale dei riferimenti al conto: zero significa cancellabile. */
    public function usageFor(int $id): int
    {
        return array_sum($this->usageCounts([$id])[$id] ?? []);
    }

    /**
     * Saldo corrente di ogni conto dell'azienda attiva.
     *
     * saldo = saldo iniziale + incassi - spese. Le due fonti sono quelle che
     * spostano davvero i soldi: l'incasso di una fattura (`ip_payments`) e la
     * spesa (`ip_expenses`).
     *
     * I movimenti di estratto conto NON entrano nella somma: sono la
     * fotografia della stessa banca, non soldi in più. L'incasso di una
     * fattura compare di norma anche lì, e sommarlo due volte gonfierebbe il
     * saldo del doppio; servono alla riconciliazione, non al totale.
     *
     * Per gli incassi il perimetro azienda arriva dalla fattura, perché
     * ip_payments non ha company_id. Le righe con company_id nullo (archivio
     * precedente al multi-azienda) restano visibili come nel resto dell'app:
     * escluderle farebbe sparire dal saldo soldi che ci sono.
     *
     * Con $accountIds si calcolano solo quei conti: la lista è paginata, e
     * senza filtro si rileggeva l'intera tabella già caricata dal controller.
     *
     * @param list<int>|null $accountIds
     *
     * @return array<int, array{opening: float, date: ?string, in: float, out: float, balance: float, declared: bool}>
     */
    public function balances(?array $accountIds = null): array
    {
        if ($accountIds !== null) {
            $accountIds = array_values(array_unique(array_map('intval', $accountIds)));

            if ($accountIds === []) {
                return [];
            }
        }

        $companyId = (int) active_company_id();
        $saldo     = [];

        $accounts = $this->scopeToCompany()->orderBy('bank_account_id', 'ASC');

        if ($accountIds !== null) {
            $accounts->whereIn('bank_account_id', $accountIds);
        }

        foreach ($accounts->findAll() as $account) {
            $id = (int) $account['bank_account_id'];

            $saldo[$id] = [
                'opening'  => (float) ($account['bank_account_opening_balance'] ?? 0),
                'date'     => $account['bank_account_opening_date'] ?? null,
                'in'       => 0.0,
                'out'      => 0.0,
                'balance'  => 0.0,
                'declared' => ($account['bank_account_opening_balance'] ?? null) !== null,
            ];
        }

        if ($saldo === []) {
            return [];
        }

        $perimetro = fn ($builder, string $alias) => $this->perimetro($builder, $alias, $companyId);

        // Incassi: le note di credito rimborsate sono già negative, quindi la
        // somma le toglie senza doverle distinguere.
        //
        // Il join sul conto serve a una cosa sola: i movimenti precedenti alla
        // data di apertura restano fuori dal totale. Sono già dentro il saldo
        // iniziale — è quello che si legge dall'estratto conto quel giorno — e
        // sommarli di nuovo li conterebbe due volte. Un conto senza data li
        // conta tutti, che è il comportamento di prima.
        $incassiQuery = $this->db->table('ip_payments p')
                                 ->select('p.bank_account_id AS conto, SUM(p.payment_amount) AS totale')
                                 ->join('ip_invoices i', 'i.invoice_id = p.invoice_id', 'inner')
                                 ->join('ip_bank_accounts a', 'a.bank_account_id = p.bank_account_id', 'inner')
                                 ->where('p.bank_account_id >', 0);

        if ($accountIds !== null) {
            $incassiQuery->whereIn('p.bank_account_id', $accountIds);
        }

        $incassi = $perimetro(
            $incassiQuery
                     ->groupStart()
                     ->where('a.bank_account_opening_date', null)
                     ->orWhere('p.payment_date >=', 'a.bank_account_opening_date', false)
                     ->groupEnd()
                     ->groupBy('p.bank_account_id'),
            'i'
        )->get()->getResultArray();

        foreach ($incassi as $riga) {
            $id = (int) $riga['conto'];

            if (isset($saldo[$id])) {
                $saldo[$id]['in'] = (float) $riga['totale'];
            }
        }

        // Spese: contano i pagamenti effettivi (lordi, alla data in cui sono
        // avvenuti), come gli incassi. Prima si sommava l'importo senza IVA di
        // ogni spesa col conto, pagata o no.
        $speseQuery = $this->db->table('ip_expense_payments ep')
                               ->select('e.bank_account_id AS conto, SUM(ep.payment_amount) AS totale')
                               ->join('ip_expenses e', 'e.expense_id = ep.expense_id', 'inner')
                               ->join('ip_bank_accounts a', 'a.bank_account_id = e.bank_account_id', 'inner')
                               ->where('e.bank_account_id >', 0);

        if ($accountIds !== null) {
            $speseQuery->whereIn('e.bank_account_id', $accountIds);
        }

        $spese = $perimetro(
            $speseQuery
                     ->groupStart()
                     ->where('a.bank_account_opening_date', null)
                     ->orWhere('ep.payment_date >=', 'a.bank_account_opening_date', false)
                     ->groupEnd()
                     ->groupBy('e.bank_account_id'),
            'e'
        )->get()->getResultArray();

        foreach ($spese as $riga) {
            $id = (int) $riga['conto'];

            if (isset($saldo[$id])) {
                $saldo[$id]['out'] = (float) $riga['totale'];
            }
        }

        // Movimenti dell'estratto conto non ancora diventati un documento:
        // contano nel saldo come gli incassi e le spese, e smettono di
        // contare quando vengono abbinati (allora c'è il pagamento).
        foreach ($this->undocumentedMovements($accountIds, $companyId) as $m) {
            $id = (int) $m['bank_account_id'];

            if (!isset($saldo[$id]) || !$this->afterOpening($m['transaction_date'], $saldo[$id]['date'])) {
                continue;
            }

            $importo = (float) $m['transaction_amount'];
            $saldo[$id][$importo >= 0 ? 'in' : 'out'] += abs($importo);
        }

        foreach ($saldo as $id => $conto) {
            $saldo[$id]['balance'] = $conto['opening'] + $conto['in'] - $conto['out'];
        }

        return $saldo;
    }

    /**
     * Movimenti importati che non hanno (ancora) un documento: quelli da
     * abbinare e quelli chiusi con un'etichetta (commissioni, F24, stipendi).
     * Un movimento abbinato a una fattura o a una spesa non c'è: il suo
     * effetto sul conto è già nel pagamento o nella spesa.
     *
     * @param list<int>|null $accountIds
     *
     * @return list<array<string, mixed>>
     */
    private function undocumentedMovements(?array $accountIds, int $companyId): array
    {
        $builder = $this->db->table('ip_bank_transactions t')
            ->select('t.bank_account_id, t.transaction_date, t.transaction_amount, t.transaction_description, t.transaction_label, a.bank_account_name AS account_name')
            ->join('ip_bank_accounts a', 'a.bank_account_id = t.bank_account_id', 'inner')
            ->where('t.bank_account_id >', 0)
            ->groupStart()
                ->where('t.is_reconciled', false)
                ->orGroupStart()
                    ->where('t.is_reconciled', true)
                    ->where('t.invoice_id', null)
                    ->where('t.expense_id', null)
                    ->where('t.transaction_label IS NOT NULL', null, false)
                ->groupEnd()
            ->groupEnd();

        if ($accountIds !== null) {
            $builder->whereIn('t.bank_account_id', $accountIds);
        }

        return $this->perimetro($builder, 't', $companyId)
                    ->orderBy('t.transaction_date', 'ASC')->orderBy('t.transaction_id', 'ASC')
                    ->get()->getResultArray();
    }

    /** I movimenti precedenti alla data di apertura sono già nel saldo iniziale. */
    private function afterOpening(?string $date, ?string $opening): bool
    {
        return $opening === null || $opening === '' || substr((string) $date, 0, 10) >= substr($opening, 0, 10);
    }

    /**
     * Perimetro azienda dei saldi e della prima nota: le righe senza azienda
     * (archivio precedente al multi-azienda) restano visibili, come spiegato
     * in balances(). Per questo non scope_builder_to_company(), che le
     * escluderebbe e farebbe divergere la prima nota dal saldo del conto.
     *
     * @template T of \CodeIgniter\Database\BaseBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    private function perimetro($builder, string $alias, int $companyId)
    {
        if ($companyId > 0) {
            $builder->groupStart()
                    ->where($alias . '.company_id', $companyId)
                    ->orWhere($alias . '.company_id', null)
                    ->groupEnd();
        }

        return $builder;
    }

    /**
     * Righe della prima nota: gli incassi, le spese e i movimenti dell'estratto
     * senza documento che balances() somma, una per una, con il segno (positivo
     * entra). Senza $accountIds si leggono tutti i conti dell'azienda attiva:
     * è la vista «Tutti i conti». Ogni riga porta il conto, così la stessa
     * lettura serve alla lista di un conto e a quella di tutti.
     *
     * Il periodo lo applica PrimaNota::build(), che deve vedere anche le righe
     * precedenti per il saldo di partenza.
     *
     * @param list<int>|null $accountIds
     *
     * @return list<array{date: string, amount: float, description: string, kind: string, url: string, account_id: int, account_name: string}>
     */
    public function ledgerEntries(?array $accountIds = null): array
    {
        $companyId = (int) active_company_id();

        $incassiQuery = $this->db->table('ip_payments p')
            ->select('p.payment_id, p.payment_date, p.payment_amount, p.payment_note, i.invoice_id, i.invoice_number, c.client_name, p.bank_account_id AS account_id, a.bank_account_name AS account_name')
            ->join('ip_invoices i', 'i.invoice_id = p.invoice_id', 'inner')
            ->join('ip_clients c', 'c.client_id = i.client_id', 'left')
            ->join('ip_bank_accounts a', 'a.bank_account_id = p.bank_account_id', 'inner');

        if ($accountIds !== null) {
            $incassiQuery->whereIn('p.bank_account_id', $accountIds);
        }

        $incassi = $this->perimetro($incassiQuery, 'i', $companyId)
            ->orderBy('p.payment_date', 'ASC')->orderBy('p.payment_id', 'ASC')->get()->getResultArray();

        $speseQuery = $this->db->table('ip_expense_payments ep')
            // Più pagamenti della stessa spesa nello stesso giorno sono una
            // riga sola: un arrotondamento da 0,01 € compariva come movimento
            // a sé. Il conto entra nel GROUP BY perché lo si legge nella riga:
            // MariaDB con ONLY_FULL_GROUP_BY e PostgreSQL lo chiedono.
            ->select('e.expense_id, ep.payment_date AS expense_date, SUM(ep.payment_amount) AS expense_amount, MIN(ep.expense_payment_id) AS first_payment, e.expense_number, e.supplier_name, e.expense_note, e.bank_account_id AS account_id, a.bank_account_name AS account_name')
            ->join('ip_expenses e', 'e.expense_id = ep.expense_id', 'inner')
            ->join('ip_bank_accounts a', 'a.bank_account_id = e.bank_account_id', 'inner')
            ->groupBy('e.expense_id, ep.payment_date, e.expense_number, e.supplier_name, e.expense_note, e.bank_account_id, a.bank_account_name');

        if ($accountIds !== null) {
            $speseQuery->whereIn('e.bank_account_id', $accountIds);
        }

        $spese = $this->perimetro($speseQuery, 'e', $companyId)
            ->orderBy('ep.payment_date', 'ASC')->orderBy('first_payment', 'ASC')->get()->getResultArray();

        $righe = [];

        foreach ($incassi as $p) {
            $numero  = trim((string) ($p['invoice_number'] ?? ''));
            $righe[] = [
                'date'        => substr((string) $p['payment_date'], 0, 10),
                'amount'      => (float) $p['payment_amount'],
                'description' => trim('Incasso fattura ' . ($numero !== '' ? $numero : '#' . $p['invoice_id'])
                                 . (empty($p['client_name']) ? '' : ' · ' . $p['client_name'])),
                'kind'        => 'payment',
                'url'         => 'invoices/view/' . (int) $p['invoice_id'],
                'account_id'   => (int) $p['account_id'],
                'account_name' => (string) ($p['account_name'] ?? ''),
            ];
        }

        foreach ($spese as $e) {
            $chi     = trim((string) ($e['supplier_name'] ?? ''));
            $numero  = trim((string) ($e['expense_number'] ?? ''));
            $nota    = trim((string) ($e['expense_note'] ?? ''));
            $righe[] = [
                'date'        => substr((string) $e['expense_date'], 0, 10),
                'amount'      => -(float) $e['expense_amount'],
                'description' => 'Spesa' . ($numero !== '' ? ' ' . $numero : '')
                                 . ($chi !== '' ? ' · ' . $chi : ($nota !== '' ? ' · ' . mb_strimwidth($nota, 0, 60, '…') : '')),
                'kind'        => 'expense',
                'url'         => 'expenses/form/' . (int) $e['expense_id'],
                'account_id'   => (int) $e['account_id'],
                'account_name' => (string) ($e['account_name'] ?? ''),
            ];
        }

        foreach ($this->undocumentedMovements($accountIds, $companyId) as $m) {
            // Il periodo e la data di apertura li applica PrimaNota::build().
            $righe[] = [
                'date'        => substr((string) $m['transaction_date'], 0, 10),
                'amount'      => (float) $m['transaction_amount'],
                'description' => trim((string) $m['transaction_description']) . (
                    $m['transaction_label'] !== null && $m['transaction_label'] !== ''
                        ? ' · ' . $m['transaction_label']
                        : ' · da abbinare'
                ),
                'kind'        => 'movement',
                'url'         => 'reconciliation',
                'account_id'   => (int) $m['bank_account_id'],
                'account_name' => (string) ($m['account_name'] ?? ''),
            ];
        }

        return $righe;
    }

    /**
     * Il predefinito è uno solo: impostandone uno gli altri decadono, altrimenti
     * "quale conto finisce in fattura" dipenderebbe dall'ordine di lettura.
     */
    public function saveAccount(?int $id, array $dbArray): int
    {
        $savedId = (int) $this->saveRecord($id, $dbArray);

        // Con un salvataggio rifiutato (0) il conto non esiste e azzerare il
        // predefinito di tutti gli altri lascerebbe nessun conto predefinito.
        if ($savedId !== 0 && !empty($dbArray['bank_account_is_default'])) {
            $this->companyBuilder()
                 ->where('bank_account_id !=', $savedId)
                 ->update(['bank_account_is_default' => false]);
        }

        return $savedId;
    }
}
