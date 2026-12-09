<?php

namespace App\Libraries;

/**
 * Cosa può fare un utente «Consultazione» (user_type 3) nell'area amministrativa.
 *
 * Il ruolo serve a chi deve guardare — un commercialista — o lavorare su una
 * parte soltanto — un collaboratore che inserisce le spese ma non deve vedere
 * F24 e banca — senza vedere i segreti dell'installazione. La regola è nel
 * filtro d'accesso e non nelle pagine: una pagina nuova è già protetta, mentre
 * un controllo scritto in ogni controller si dimentica proprio in quello che
 * arriva dopo.
 *
 * Ogni percorso appartiene a un'**area**; per ogni area l'utente ha un livello:
 * `none` (non la vede), `read` (la consulta) o `write` (la modifica). Senza
 * una configurazione l'utente legge tutte le aree e non scrive in nessuna.
 * Quello che non appartiene a nessuna area — uscire, cambiare azienda o anno,
 * la propria sicurezza — vale per tutti.
 *
 * Le pagine che mostrano o fanno scaricare segreti (impostazioni, utenti,
 * chiave MCP, caselle di posta, backup) sono vietate in ogni caso, e le
 * pagine di configurazione si leggono ma non si scrivono mai.
 *
 * Pura: riceve metodo, percorso e livelli, così si prova senza richiesta HTTP.
 */
final class ReadOnlyPolicy
{
    public const USER_TYPE = 3;

    public const NONE  = 'none';
    public const READ  = 'read';
    public const WRITE = 'write';

    /** Aree configurabili, con il nome che compare nel modulo utenti. */
    public const AREE = [
        'documenti'   => 'Fatture, preventivi, DDT e pagamenti',
        'anagrafiche' => 'Clienti, fornitori, prodotti e magazzino',
        'spese'       => 'Spese e autofatture',
        'fisco'       => 'F24, IVA, utile e scadenze',
        'banca'       => 'Banca e riconciliazione',
        'gestione'    => 'Controllo di gestione, progetti e attività',
        'report'      => 'Report, importazioni ed esportazioni',
    ];

    /** Primo segmento del percorso → area. */
    public const PERCORSO_AREA = [
        'invoices' => 'documenti', 'quotes' => 'documenti', 'delivery_notes' => 'documenti',
        'payments' => 'documenti', 'riba' => 'documenti', 'mailer' => 'documenti',
        'stamp_duty' => 'documenti', 'reminders' => 'documenti', 'upload' => 'documenti', 'schedule' => 'documenti',
        'clients' => 'anagrafiche', 'suppliers' => 'anagrafiche', 'products' => 'anagrafiche',
        'families' => 'anagrafiche', 'units' => 'anagrafiche', 'unit_types' => 'anagrafiche',
        'stock' => 'anagrafiche',
        'expenses' => 'spese', 'self_invoices' => 'spese', 'expense_categories' => 'spese',
        'f24' => 'fisco', 'vat' => 'fisco', 'finance' => 'fisco', 'calendar' => 'fisco', 'sdi' => 'fisco',
        'reconciliation' => 'banca', 'bank_accounts' => 'banca', 'sepa' => 'banca',
        'management' => 'gestione', 'projects' => 'gestione', 'tasks' => 'gestione',
        'reports' => 'report', 'exports' => 'report', 'imports_exports' => 'report', 'import' => 'report',
    ];

    /** Pagine di configurazione: si leggono, non si scrivono mai. */
    private const CONFIGURAZIONE = [
        'tax_rates', 'invoice_groups', 'payment_methods', 'custom_fields', 'custom_values',
        'email_templates', 'fiscal_years', 'user_clients',
    ];

    /** Percorsi (prefissi) che non si aprono nemmeno in lettura. */
    private const RISERVATI = [
        'settings', 'sdi/settings', 'users', 'mcp', 'email_senders', 'companies/form',
        'system/status/backup', 'fiscal_years/form', 'custom_fields/form',
    ];

    /** Richieste POST che non scrivono: si trattano come una lettura dell'area. */
    private const POST_DI_LETTURA = [
        'email_templates/preview', 'exports/run', 'clients/ajax/name_query',
        'clients/ajax/get_latest', 'reports/sales_by_year',
    ];

    /** Scritture che non toccano i dati dell'azienda, per tutti. */
    private const SCRITTURE_CONSENTITE = ['sessions/logout', 'companies/switch', 'year_filter/set', 'security/'];

    /** @var array<string, string>|null livelli dell'utente della richiesta in corso, letti dal filtro */
    private static ?array $corrente = null;

    /** Il filtro d'accesso li legge dal database a ogni richiesta e li lascia qui per il menu. */
    public static function setCurrent(?array $livelli): void
    {
        self::$corrente = $livelli;
    }

    /** @return array<string, string>|null */
    public static function current(): ?array
    {
        return self::$corrente;
    }

    /** Livello dell'utente della richiesta in corso su un percorso (read se il percorso non ha un'area). */
    public static function levelFor(string $path): string
    {
        $area = self::area($path);

        return $area !== null ? (self::$corrente[$area] ?? self::READ) : self::READ;
    }

    /**
     * @param int|null                  $userId utente in sessione: ammette il cambio della *propria* password
     * @param array<string, string>|null $livelli area => livello; null = legge tutto, non scrive
     */
    public static function allows(string $method, string $path, ?int $userId = null, ?array $livelli = null): bool
    {
        $path = trim(strtolower($path), '/');

        // La password è dell'utente anche se l'account è limitato; quella di un
        // altro no (la pagina «users» resta riservata).
        if ($userId !== null && $path === 'users/change_password/' . $userId) {
            return true;
        }

        foreach (self::RISERVATI as $prefisso) {
            if ($path === $prefisso || str_starts_with($path, $prefisso . '/')) {
                return false;
            }
        }

        $lettura = in_array(strtoupper($method), ['GET', 'HEAD'], true) || in_array($path, self::POST_DI_LETTURA, true);

        foreach (self::SCRITTURE_CONSENTITE as $consentita) {
            // Solo «security/» vale come prefisso: le altre sono percorsi esatti,
            // perché «sessions/logout_all» non è «sessions/logout».
            if ($path === $consentita || (str_ends_with($consentita, '/') && str_starts_with($path, $consentita))) {
                return true;
            }
        }

        $area    = self::area($path);
        $livello = $area !== null ? ($livelli[$area] ?? self::READ) : self::READ;

        if ($livello === self::NONE) {
            return false;
        }

        if ($lettura) {
            return true;
        }

        return $livello === self::WRITE && $area !== null;
    }

    /** Area di un percorso, null se non ne ha (bacheca, ricerca, configurazione). */
    public static function area(string $path): ?string
    {
        $primo = explode('/', trim(strtolower($path), '/'))[0];

        if (in_array($primo, self::CONFIGURAZIONE, true)) {
            return null;
        }

        return self::PERCORSO_AREA[$primo] ?? null;
    }

    /**
     * Livelli da un JSON salvato, ripulito: solo aree e livelli noti.
     *
     * @return array<string, string>|null null se non c'è nulla di configurato
     */
    public static function parseLevels(?string $json): ?array
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        $dati = json_decode($json, true);

        if (! is_array($dati)) {
            return null;
        }

        $out = [];

        foreach ($dati as $area => $livello) {
            if (isset(self::AREE[$area]) && in_array($livello, [self::NONE, self::READ, self::WRITE], true)) {
                $out[$area] = $livello;
            }
        }

        return $out === [] ? null : $out;
    }

    /**
     * Livelli da un modulo (area => livello), ripuliti, come JSON da salvare.
     *
     * @param array<string, mixed> $post
     */
    public static function levelsToJson(array $post): ?string
    {
        $out = [];

        foreach (self::AREE as $area => $_) {
            $livello = (string) ($post[$area] ?? self::READ);
            $out[$area] = in_array($livello, [self::NONE, self::READ, self::WRITE], true) ? $livello : self::READ;
        }

        // Tutto «read» è la configurazione predefinita: non serve salvarla.
        return array_values(array_unique($out)) === [self::READ] ? null : json_encode($out);
    }

    /**
     * Quello che serve a ip-readonly.js per nascondere i comandi di scrittura
     * non consentiti: la stessa regola del filtro, in forma di dati. Il browser
     * non decide niente (il rifiuto vero è del filtro); toglie solo i pulsanti
     * che porterebbero a un messaggio di rifiuto.
     *
     * @param array<string, string>|null $livelli
     *
     * @return array{map: array<string, string>, config: list<string>, scrivibili: list<string>, sempre: list<string>}
     */
    public static function clientConfig(?array $livelli): array
    {
        $scrivibili = [];

        foreach (array_keys(self::AREE) as $area) {
            if (($livelli[$area] ?? self::READ) === self::WRITE) {
                $scrivibili[] = $area;
            }
        }

        return [
            'map'        => self::PERCORSO_AREA,
            'config'     => self::CONFIGURAZIONE,
            'scrivibili' => $scrivibili,
            'sempre'     => array_merge(self::SCRITTURE_CONSENTITE, self::POST_DI_LETTURA),
        ];
    }

    /** Messaggio da mostrare quando la richiesta è rifiutata. */
    public static function message(string $method): string
    {
        return in_array(strtoupper($method), ['GET', 'HEAD'], true)
            ? trans('readonly_page_denied', '', 'Questa pagina non è disponibile con il tuo account.')
            : trans('readonly_write_denied', '', 'Con il tuo account non puoi modificare i dati di questa sezione.');
    }
}
