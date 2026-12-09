<?php

namespace App\Models;

/**
 * PaymentMethodModel
 *
 * Porting CI4 del modulo payment_methods (CI3: Mdl_Payment_Methods).
 *
 * La tabella non ha company_id: il metodo di pagamento ("Bonifico",
 * "Contanti") e' un vocabolario condiviso, mentre il conto di saldo — l'IBAN
 * vero e proprio — e' per azienda e sta in BankAccountModel.
 */
class PaymentMethodModel extends IpBaseModel
{
    protected $table            = 'ip_payment_methods';
    protected $primaryKey       = 'payment_method_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'payment_method_name',
        'payment_method_requires_bank_account',
        // Conto su cui questo metodo porta i soldi (bonifico -> conto corrente,
        // contanti -> cassa). Vuoto: vale il conto predefinito dell'azienda.
        'payment_method_bank_account_id',
        'payment_method_sdi_code',
    ];

    protected $validationRules = [
        // is_unique con il terzo parametro esclude la riga in modifica: senza,
        // salvare un metodo senza rinominarlo fallirebbe contro se stesso.
        // Il controllo stava nel controller e girava solo in creazione, quindi
        // rinominando un metodo si ottenevano due "Bonifico" indistinguibili
        // nella select della fattura.
        'payment_method_name'                   => 'required|max_length[35]|is_unique[ip_payment_methods.payment_method_name,payment_method_id,{payment_method_id}]',
        'payment_method_requires_bank_account'  => 'permit_empty',
        'payment_method_bank_account_id'        => 'permit_empty|is_natural',
        'payment_method_sdi_code'               => 'permit_empty|regex_match[/^MP(0[1-9]|1[0-9]|2[0-3])$/]',
        // Non e' un campo del form: CI4 pretende una regola per ogni campo
        // usato come segnaposto {…}, e is_unique qui sopra ne usa uno per
        // escludere la riga in modifica. Resta fuori da validationRulesLegacy(),
        // altrimenti finirebbe fra i campi scritti su database.
        'payment_method_id'                     => 'permit_empty|is_natural',
    ];

    protected $validationMessages = [
        'payment_method_name' => [
            'required'   => 'Il nome del metodo di pagamento e\' obbligatorio',
            'max_length' => 'Il nome non puo\' superare i 35 caratteri',
            'is_unique'  => 'Esiste gia\' un metodo di pagamento con questo nome',
        ],
        'payment_method_sdi_code' => [
            'regex_match' => 'Il codice deve essere una modalita\' da MP01 a MP23',
        ],
    ];

    /**
     * Modalita' di pagamento della fattura elettronica (tabella
     * ModalitaPagamento dell'Agenzia delle Entrate). Sono l'elenco chiuso
     * ammesso dallo SdI: un codice fuori da qui fa scartare il file.
     */
    public const SDI_CODES = [
        'MP01' => 'Contanti',
        'MP02' => 'Assegno',
        'MP03' => 'Assegno circolare',
        'MP04' => 'Contanti presso Tesoreria',
        'MP05' => 'Bonifico',
        'MP06' => 'Vaglia cambiario',
        'MP07' => 'Bollettino bancario',
        'MP08' => 'Carta di pagamento',
        'MP09' => 'RID',
        'MP10' => 'RID utenze',
        'MP11' => 'RID veloce',
        'MP12' => 'RIBA',
        'MP13' => 'MAV',
        'MP14' => 'Quietanza erario',
        'MP15' => 'Giroconto su conti di contabilita\' speciale',
        'MP16' => 'Domiciliazione bancaria',
        'MP17' => 'Domiciliazione postale',
        'MP18' => 'Bollettino di c/c postale',
        'MP19' => 'SEPA Direct Debit',
        'MP20' => 'SEPA Direct Debit CORE',
        'MP21' => 'SEPA Direct Debit B2B',
        'MP22' => 'Trattenuta su somme gia\' riscosse',
        'MP23' => 'PagoPA',
    ];

    /**
     * Elenco standard dei metodi di pagamento, uno per ogni modalità SdI.
     *
     * Sta accanto a SDI_CODES perché è la sua stessa tabella di riferimento:
     * il seeding di una nuova azienda e la migrazione che completa le
     * installazioni esistenti leggono questa lista, così non possono
     * divergere. I nomi restano entro i 35 caratteri accettati dal form e
     * riprendono le modalità del tracciato, con qualche abbreviazione dove
     * il nome ufficiale sarebbe troppo lungo (MP15, MP22).
     *
     * @return list<array{name: string, sdi_code: string, requires_bank_account: bool}>
     */
    public static function standardMethods(): array
    {
        return [
            ['name' => 'Contanti', 'sdi_code' => 'MP01', 'requires_bank_account' => false],
            ['name' => 'Assegno', 'sdi_code' => 'MP02', 'requires_bank_account' => false],
            ['name' => 'Assegno circolare', 'sdi_code' => 'MP03', 'requires_bank_account' => false],
            ['name' => 'Contanti presso Tesoreria', 'sdi_code' => 'MP04', 'requires_bank_account' => false],
            ['name' => 'Bonifico', 'sdi_code' => 'MP05', 'requires_bank_account' => true],
            ['name' => 'Vaglia cambiario', 'sdi_code' => 'MP06', 'requires_bank_account' => false],
            ['name' => 'Bollettino bancario', 'sdi_code' => 'MP07', 'requires_bank_account' => false],
            ['name' => 'Carta di pagamento', 'sdi_code' => 'MP08', 'requires_bank_account' => false],
            ['name' => 'RID', 'sdi_code' => 'MP09', 'requires_bank_account' => true],
            ['name' => 'RID utenze', 'sdi_code' => 'MP10', 'requires_bank_account' => true],
            ['name' => 'RID veloce', 'sdi_code' => 'MP11', 'requires_bank_account' => true],
            ['name' => 'RIBA', 'sdi_code' => 'MP12', 'requires_bank_account' => true],
            ['name' => 'MAV', 'sdi_code' => 'MP13', 'requires_bank_account' => false],
            ['name' => 'Quietanza erario', 'sdi_code' => 'MP14', 'requires_bank_account' => false],
            ['name' => 'Giroconto conti speciali', 'sdi_code' => 'MP15', 'requires_bank_account' => true],
            ['name' => 'Domiciliazione bancaria', 'sdi_code' => 'MP16', 'requires_bank_account' => true],
            ['name' => 'Domiciliazione postale', 'sdi_code' => 'MP17', 'requires_bank_account' => false],
            ['name' => 'Bollettino c/c postale', 'sdi_code' => 'MP18', 'requires_bank_account' => false],
            ['name' => 'SEPA Direct Debit', 'sdi_code' => 'MP19', 'requires_bank_account' => true],
            ['name' => 'SEPA Direct Debit CORE', 'sdi_code' => 'MP20', 'requires_bank_account' => true],
            ['name' => 'SEPA Direct Debit B2B', 'sdi_code' => 'MP21', 'requires_bank_account' => true],
            ['name' => 'Trattenuta somme riscosse', 'sdi_code' => 'MP22', 'requires_bank_account' => false],
            ['name' => 'PagoPA', 'sdi_code' => 'MP23', 'requires_bank_account' => false],
        ];
    }

    /**
     * Campi scrivibili dal form (li filtra dbArrayFromPost).
     *
     * La chiave primaria e' esclusa: e' nel POST solo per il segnaposto di
     * is_unique, e lasciarla passare significherebbe scrivere payment_method_id
     * fra i valori dell'insert.
     */
    public function validationRulesLegacy(): array
    {
        $rules = $this->validationRules;
        unset($rules['payment_method_id']);

        return $rules;
    }

    /**
     * In modifica il segnaposto {payment_method_id} va rimesso nella riga.
     *
     * Il controller lo mette nel POST perché la regola is_unique possa
     * escludere la riga che si sta salvando, ma dbArrayFromPost() lo toglie
     * (non è un campo da scrivere): il modello validava quindi con il
     * segnaposto vuoto, confrontava il metodo con se stesso e rifiutava
     * l'aggiornamento. Nessuno se ne accorgeva — il form diceva «aggiornato» e
     * la riga restava com'era — finché saveRecord() non ha cominciato a
     * tornare 0. Non è in allowedFields: serve alla validazione e viene
     * scartato prima della scrittura.
     */
    public function saveRecord(?int $id, array $dbArray)
    {
        if ($id) {
            $dbArray['payment_method_id'] = $id;
        }

        return parent::saveRecord($id, $dbArray);
    }

    /**
     * Elenco ordinato per nome, ristretto al conto scelto nella testata:
     * 'own' = il metodo indica un conto suo, 'default' = usa il predefinito
     * dell'azienda. È la differenza che si vede sulle coordinate stampate in
     * fattura, quindi vale la pena leggerla in un colpo.
     *
     * @param array<string, string> $filters
     */
    public function getAllOrdered(?int $perPage = null, int $page = 1, array $filters = []): array
    {
        $conto = (string) ($filters['conto'] ?? '');

        if ($conto === 'own') {
            $this->where('payment_method_bank_account_id >', 0);
        } elseif ($conto === 'default') {
            // Zero e NULL sono lo stesso caso: nessun conto indicato (le righe
            // vecchie hanno zero, quelle nuove NULL).
            $this->groupStart()
                 ->where('payment_method_bank_account_id', null)
                 ->orWhere('payment_method_bank_account_id', 0)
                 ->groupEnd();
        }

        $this->orderBy('payment_method_name', 'ASC');

        return $this->listFetch($perPage, $page);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $builder = $this->where('payment_method_name', $name);

        if ($exceptId) {
            $builder->where('payment_method_id !=', $exceptId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * Codice ModalitaPagamento da scrivere nell'XML per questo metodo.
     *
     * Il ripiego su .env serve alle installazioni configurate prima che il
     * codice diventasse un campo dell'anagrafica: li' il valore sta in
     * IT_METODO_PAGAMENTO_ID_<id>_CODICE e continua a funzionare finche' non
     * si compila il campo, che ha la precedenza.
     */
    public static function sdiCodeFor(array $method): ?string
    {
        if (!empty($method['payment_method_sdi_code'])) {
            return $method['payment_method_sdi_code'];
        }

        $legacy = env('IT_METODO_PAGAMENTO_ID_' . (int) ($method['payment_method_id'] ?? 0) . '_CODICE');

        return $legacy ?: null;
    }

    /** Descrizione leggibile del codice ("MP05 · Bonifico"). */
    public static function sdiCodeLabel(?string $code): string
    {
        if (!$code) {
            return '';
        }

        return isset(self::SDI_CODES[$code]) ? $code . ' · ' . self::SDI_CODES[$code] : $code;
    }

    /**
     * Descrizione da mostrare sotto il codice, o null quando ripete il nome.
     *
     * La migrazione crea un metodo per ogni modalità con il nome della
     * modalità: «MP05» seguito da «Bonifico» accanto a «Bonifico» nella
     * colonna del nome non aggiunge niente. La descrizione resta invece
     * quando il nome è diverso («Carta di credito» → MP08 «Carta di
     * pagamento»), perché lì dice a quale modalità ministeriale il metodo
     * corrisponde.
     */
    public static function sdiLabelWhenDifferent(array $method, ?string $code): ?string
    {
        if ($code === null || ! isset(self::SDI_CODES[$code])) {
            return null;
        }

        $label = self::SDI_CODES[$code];
        $name  = mb_strtolower(trim((string) ($method['payment_method_name'] ?? '')));

        return $name === mb_strtolower($label) ? null : $label;
    }

    /**
     * Conto che questo metodo stampa accanto alle coordinate.
     *
     * Il metodo può indicare un conto suo; senza, vale il predefinito
     * dell'azienda — lo stesso ripiego che BankAccountModel::forInvoice()
     * applica alla singola fattura. «inherited» dice quale dei due è, così
     * l'elenco può scrivere «Conto predefinito» invece di far credere che
     * ogni riga ne abbia uno scelto.
     *
     * Riceve i conti dell'azienda attiva invece di interrogare il database:
     * la pagina li carica già, e un id che punta a un'altra azienda non deve
     * trovare un nome che poi sul documento non comparirebbe.
     *
     * @param list<array<string, mixed>> $accounts
     * @param array<string, mixed>|null  $default
     *
     * @return array{account: array<string, mixed>, inherited: bool}|null
     */
    public static function accountOnDocument(array $method, array $accounts, ?array $default): ?array
    {
        $id = (int) ($method['payment_method_bank_account_id'] ?? 0);

        if ($id > 0) {
            foreach ($accounts as $account) {
                if ((int) ($account['bank_account_id'] ?? 0) === $id) {
                    return ['account' => $account, 'inherited' => false];
                }
            }
        }

        return $default === null ? null : ['account' => $default, 'inherited' => true];
    }

    /**
     * Id dei metodi che si incassano a ricevuta bancaria.
     *
     * Il riconoscimento passa dal codice SdI (MP12 = RIBA) e non dal nome: il
     * nome e' testo libero — "RiBa", "Ricevuta bancaria", "Ri.Ba." — mentre il
     * codice e' l'elenco chiuso dell'Agenzia delle Entrate, quindi e' l'unico
     * dato su cui un confronto ha senso.
     */
    public function ribaMethodIds(): array
    {
        $rows = $this->select('payment_method_id')
                     ->where('payment_method_sdi_code', 'MP12')
                     ->findAll();

        return array_map(static fn ($row) => (int) $row['payment_method_id'], $rows);
    }

    /**
     * Quante fatture e quanti pagamenti usano ciascun metodo.
     *
     * Due query aggregate invece di un conteggio per riga: l'elenco mostra il
     * dato su ogni metodo e con una query per riga la pagina cresceva a ogni
     * metodo aggiunto. Il risultato e' [id => ['invoices' => n, 'payments' => n]].
     *
     * Con $methodIds si aggregano solo quei metodi: l'elenco è paginato e
     * altrimenti ogni pagina contava anche i metodi non visualizzati.
     *
     * @param list<int>|null $methodIds
     */
    public function usageCounts(?array $methodIds = null): array
    {
        if ($methodIds !== null) {
            $methodIds = array_values(array_unique(array_map('intval', $methodIds)));

            if ($methodIds === []) {
                return [];
            }
        }

        $usage = [];

        $invoicesQuery = $this->db->table('ip_invoices')
                             ->select('payment_method, COUNT(*) AS total')
                             ->where('payment_method >', 0);

        $paymentsQuery = $this->db->table('ip_payments')
                             ->select('payment_method_id, COUNT(*) AS total')
                             ->where('payment_method_id >', 0);

        if ($methodIds !== null) {
            $invoicesQuery->whereIn('payment_method', $methodIds);
            $paymentsQuery->whereIn('payment_method_id', $methodIds);
        }

        foreach ($invoicesQuery->groupBy('payment_method')->get()->getResultArray() as $row) {
            $usage[(int) $row['payment_method']]['invoices'] = (int) $row['total'];
        }

        foreach ($paymentsQuery->groupBy('payment_method_id')->get()->getResultArray() as $row) {
            $usage[(int) $row['payment_method_id']]['payments'] = (int) $row['total'];
        }

        return $usage;
    }

    /**
     * Quante righe puntano al metodo. Serve prima di cancellare: fatture e
     * pagamenti conservano solo l'id, quindi il metodo eliminato lascia una
     * cella vuota nello storico e nel report incassi per metodo.
     */
    public function usageFor(int $id): int
    {
        $usage = $this->usageCounts([$id])[$id] ?? [];

        return (int) ($usage['invoices'] ?? 0) + (int) ($usage['payments'] ?? 0);
    }
}
