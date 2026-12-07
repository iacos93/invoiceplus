<?php

namespace App\Libraries;

/**
 * Cosa può fare un utente «Sola lettura» (user_type 3) nell'area amministrativa.
 *
 * Il ruolo serve a chi deve consultare — un commercialista, un collaboratore
 * che controlla gli incassi — senza poter cambiare nulla né vedere i segreti
 * dell'installazione. La regola è nel filtro d'accesso e non nelle pagine: una
 * pagina nuova è già protetta, mentre un controllo scritto in ogni controller
 * si dimentica proprio in quello che arriva dopo.
 *
 * Due difese, entrambe a lista chiusa:
 *  - ogni richiesta che non sia GET/HEAD è rifiutata, salvo poche eccezioni
 *    che non scrivono dati dell'azienda (uscire, cambiare azienda o anno,
 *    l'anteprima di un modello, le esportazioni e la propria sicurezza);
 *  - le pagine che mostrano o permettono di scaricare segreti — impostazioni,
 *    utenti, chiavi MCP, caselle di posta, copie di sicurezza — sono vietate
 *    anche in lettura.
 *
 * Pura: riceve metodo e percorso, così si prova senza richiesta HTTP.
 */
final class ReadOnlyPolicy
{
    public const USER_TYPE = 3;

    /** Percorsi (prefissi) che non si aprono nemmeno in lettura. */
    private const RISERVATI = [
        'settings', 'sdi/settings', 'users', 'mcp', 'email_senders', 'companies/form',
        'system/status/backup', 'fiscal_years/form', 'custom_fields/form',
    ];

    /** Scritture che non toccano i dati dell'azienda. */
    private const SCRITTURE_CONSENTITE = [
        'sessions/logout', 'companies/switch', 'year_filter/set', 'email_templates/preview',
        'exports/run', 'clients/ajax/name_query', 'clients/ajax/get_latest', 'reports/sales_by_year',
        'security/',
    ];

    /**
     * @param int|null $userId utente in sessione: ammette il cambio della *propria* password
     */
    public static function allows(string $method, string $path, ?int $userId = null): bool
    {
        $path = trim(strtolower($path), '/');

        // La password è dell'utente anche se l'account è di sola lettura; quella
        // di un altro no (la pagina «users» resta riservata).
        if ($userId !== null && $path === 'users/change_password/' . $userId) {
            return true;
        }

        foreach (self::RISERVATI as $prefisso) {
            if ($path === $prefisso || str_starts_with($path, $prefisso . '/')) {
                return false;
            }
        }

        if (in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return true;
        }

        foreach (self::SCRITTURE_CONSENTITE as $consentita) {
            // Solo «security/» vale come prefisso: le altre sono percorsi esatti,
            // perché «sessions/logout_all» non è «sessions/logout».
            if ($path === $consentita || (str_ends_with($consentita, '/') && str_starts_with($path, $consentita))) {
                return true;
            }
        }

        return false;
    }

    /** Messaggio da mostrare quando la richiesta è rifiutata. */
    public static function message(string $method): string
    {
        return in_array(strtoupper($method), ['GET', 'HEAD'], true)
            ? trans('readonly_page_denied', '', 'Questa pagina non è disponibile con un account di sola consultazione.')
            : trans('readonly_write_denied', '', 'Con un account di sola consultazione non puoi modificare i dati.');
    }
}
