<?php

namespace App\Models;

/**
 * ProductModel
 *
 * Porting CI4 del modulo products (CI3: Mdl_Products).
 * Include normalizzazione importi (product_price, purchase_price) secondo
 * i separatori configurati in ip_settings (decimal_point,
 * thousands_separator) e conversione delle foreign key vuote a NULL,
 * come nel db_array() originale.
 */
class ProductModel extends IpBaseModel
{
    protected $table            = 'ip_products';

    /** Le modifiche finiscono nel registro (App\Services\AuditLog). */
    protected bool $audited = true;

    protected $primaryKey       = 'product_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'family_id',
        'product_sku',
        'product_name',
        'product_description',
        'product_price',
        'purchase_price',
        'provider_name',
        'tax_rate_id',
        'unit_id',
        // Necessario perché withCompany() (in IpBaseModel::saveRecord) non
        // venga scartato da insert(): senza, i prodotti nascevano con
        // company_id NULL e comparivano nel listino di tutte le aziende. Dal
        // form non arriva: dbArrayFromPost() filtra su validationRulesLegacy().
        'company_id',
        // Si imposta dal magazzino, non dal form prodotto.
        'product_min_stock',
        'product_low_since',
    ];

    protected $validationRules = [
        'product_sku'         => 'permit_empty',
        'product_name'        => 'required',
        'product_description' => 'permit_empty',
        'product_price'       => 'required|valid_amount',
        'purchase_price'      => 'permit_empty|valid_amount',
        'provider_name'       => 'permit_empty',
        'family_id'           => 'permit_empty|numeric',
        'unit_id'             => 'permit_empty|numeric',
        'tax_rate_id'         => 'permit_empty|numeric',
    ];

    protected $validationMessages = [
        'product_name' => [
            'required' => 'Il nome del prodotto e\' obbligatorio',
        ],
        'product_price' => [
            'required' => 'Il prezzo e\' obbligatorio',
        ],
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /**
     * Lista con join su families/units/tax_rates (equivalente a
     * default_join() + default_order_by() in CI3), per mostrare i nomi
     * anziche' i soli id nella tabella prodotti.
     *
     * La lista è paginata: il catalogo cresce con i dati utente e il resto
     * dell'app legge una pagina alla volta.
     *
     * $filters sono i tagli scelti nella testata della lista (family, unit,
     * tax); il valore 'none' seleziona le righe senza quel riferimento, che in
     * un catalogo importato sono una parte vera del catalogo e non un errore.
     *
     * @param array<string, string> $filters
     */
    public function getAllWithJoins(?int $perPage = null, int $page = 1, string $sort = '', string $dir = 'asc', array $filters = []): array
    {
        $this->scopeToCompany();
        $this->applyCatalogFilters($filters);

        $this->select('ip_products.*, ip_families.family_name, ip_units.unit_name, ip_tax_rates.tax_rate_percent')
            ->join('ip_families', 'ip_families.family_id = ip_products.family_id', 'left')
            ->join('ip_units', 'ip_units.unit_id = ip_products.unit_id', 'left')
            ->join('ip_tax_rates', 'ip_tax_rates.tax_rate_id = ip_products.tax_rate_id', 'left');

        // Senza colonna: famiglia, poi nome, in crescente come sempre.
        if ($sort === '') {
            $this->orderBy('ip_families.family_name', 'ASC')
                 ->orderBy('ip_products.product_name', 'ASC');
        } else {
            \App\Libraries\ListSort::applica($this, [
                'family' => ['ip_families.family_name'],
                'sku'    => ['ip_products.product_sku'],
                'name'   => ['ip_products.product_name'],
                'price'  => ['ip_products.product_price'],
                'unit'   => ['ip_units.unit_name'],
                'tax'    => ['ip_tax_rates.tax_rate_percent'],
            ], $sort, $dir, ['ip_products.product_name']);

            $this->orderBy('ip_products.product_id', \App\Libraries\ListSort::sql($dir), false);
        }

        return $this->listFetch($perPage, $page, 'ip_products');
    }

    /**
     * Applica i tre tagli della testata alla query del catalogo. Un valore
     * vuoto o non riconosciuto non filtra: il parametro arriva dall'indirizzo
     * e un link alterato non deve svuotare la lista.
     *
     * @param array<string, string> $filters
     */
    private function applyCatalogFilters(array $filters): void
    {
        $colonne = ['family' => 'family_id', 'unit' => 'unit_id', 'tax' => 'tax_rate_id'];

        foreach ($colonne as $chiave => $colonna) {
            $valore = (string) ($filters[$chiave] ?? '');

            if ($valore === 'none') {
                $this->where('ip_products.' . $colonna, null);

                continue;
            }

            if (ctype_digit($valore) && (int) $valore > 0) {
                $this->where('ip_products.' . $colonna, (int) $valore);
            }
        }
    }

    /**
     * Prodotti che corrispondono alle parole chiave, con famiglia, unità e
     * aliquota come la lista del catalogo.
     *
     * Il taglio sta nella query: l'agente che cerca «cavo» non deve ricevere
     * il catalogo intero per poi scartarlo dall'altra parte del filo.
     *
     * @param list<string> $keywords
     *
     * @return list<array<string, mixed>>
     */
    public function filterByKeywords(array $keywords, ?int $limit = null): array
    {
        $this->select('ip_products.*, ip_families.family_name, ip_units.unit_name, ip_tax_rates.tax_rate_percent')
            ->join('ip_families', 'ip_families.family_id = ip_products.family_id', 'left')
            ->join('ip_units', 'ip_units.unit_id = ip_products.unit_id', 'left')
            ->join('ip_tax_rates', 'ip_tax_rates.tax_rate_id = ip_products.tax_rate_id', 'left');

        foreach ($keywords as $keyword) {
            if ($keyword === '') {
                continue;
            }

            $this->likeExpression(
                "CONCAT_WS('^', LOWER(ip_products.product_name),
                    LOWER(COALESCE(ip_products.product_sku, '')), LOWER(COALESCE(ip_products.product_description, '')),
                    LOWER(COALESCE(ip_products.provider_name, '')))",
                strtolower($keyword)
            );
        }

        $this->scopeToCompany();

        if ($limit !== null && $limit > 0) {
            $this->limit($limit);
        }

        return $this->orderBy('ip_products.product_name', 'ASC')->findAll();
    }

    /**
     * Legge un separatore da ip_settings (equivalente a
     * $CI->mdl_settings->setting() usato in standardize_amount() CI3).
     */
    private function getSetting(string $key): ?string
    {
        $row = $this->db->table('ip_settings')
            ->select('setting_value')
            ->where('setting_key', $key)
            ->get()
            ->getRow();

        return $row->setting_value ?? null;
    }

    /**
     * Normalizza un importo secondo i separatori di sistema
     * (equivalente a standardize_amount() in CI3).
     */
    public function standardizeAmount(string $amount): string
    {
        $thousandsSeparator = $this->getSetting('thousands_separator');
        $decimalPoint       = $this->getSetting('decimal_point');

        if ($thousandsSeparator !== null && $thousandsSeparator !== '') {
            $amount = str_replace($thousandsSeparator, '', $amount);
        }
        if ($decimalPoint !== null && $decimalPoint !== '' && $decimalPoint !== '.') {
            $amount = str_replace($decimalPoint, '.', $amount);
        }

        return $amount;
    }

    /**
     * Importo dal POST: NULL se il campo è vuoto, altrimenti il valore
     * normalizzato secondo i separatori di sistema. Lo zero resta zero, che è
     * il motivo per cui non si usa empty().
     */
    private function amountFromPost(mixed $valore): ?string
    {
        if (! is_scalar($valore) || trim((string) $valore) === '') {
            return null;
        }

        return $this->standardizeAmount((string) $valore);
    }

    /**
     * Costruisce l'array da salvare su DB a partire dal POST,
     * con la stessa normalizzazione del db_array() originale CI3:
     * importi standardizzati, foreign key vuote convertite a NULL.
     */
    public function dbArrayFromPost(array $post): array
    {
        $dbArray = parent::dbArrayFromPost($post);

        // L'azienda la decide withCompany() in creazione, mai il form.
        unset($dbArray['company_id']);

        // Vuoto è «prezzo non impostato» e va a NULL; zero no. Con empty()
        // anche '0' risultava vuoto, quindi un prodotto in omaggio partiva
        // come NULL e la validazione lo rifiutava con «Il prezzo e'
        // obbligatorio»: 0,00 è un prezzo come gli altri.
        $dbArray['product_price']  = $this->amountFromPost($dbArray['product_price'] ?? null);
        $dbArray['purchase_price'] = $this->amountFromPost($dbArray['purchase_price'] ?? null);

        $dbArray['family_id']   = empty($dbArray['family_id'] ?? null) ? null : $dbArray['family_id'];
        $dbArray['unit_id']     = empty($dbArray['unit_id'] ?? null) ? null : $dbArray['unit_id'];
        $dbArray['tax_rate_id'] = empty($dbArray['tax_rate_id'] ?? null) ? null : $dbArray['tax_rate_id'];

        return $dbArray;
    }

    /**
     * Catalogo dell'azienda attiva per il selettore delle righe di fattura e
     * preventivo: solo i campi che servono a compilare la riga.
     *
     * @return list<array<string, mixed>>
     */
    public function forItemPicker(): array
    {
        return $this->scopeToCompany()
            ->select('product_id, product_sku, product_name, product_description, product_price, tax_rate_id, unit_id')
            ->orderBy('product_name', 'ASC')
            ->findAll();
    }
}
