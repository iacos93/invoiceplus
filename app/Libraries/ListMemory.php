<?php

namespace App\Libraries;

/**
 * Memoria dell'ultimo indirizzo di ogni lista (pagina, righe per pagina,
 * filtri, ordinamento), per tornarci dopo un'azione.
 *
 * Le azioni sulle righe di una lista (Elimina, «Non caricare», il carico di
 * una fattura in magazzino, i comandi in blocco) finiscono con un redirect
 * all'indirizzo nudo della lista: chi stava lavorando a pagina 3, o su un
 * filtro, ripartiva da pagina 1 e doveva ritrovare il punto. Invece di
 * cambiare ogni redirect di ogni controller, ListMemoryFilter ricorda la query
 * di ogni lista vista e la rimette sul redirect che torna a quella lista.
 *
 * Solo i redirect di una richiesta che modifica (POST): un link del menu verso
 * la lista la riapre dall'inizio, come chi lo preme si aspetta. Una pagina
 * oltre l'ultima (si è eliminata l'unica riga dell'ultima pagina) non è un
 * problema: il pager di CodeIgniter la riporta all'ultima esistente.
 *
 * Le funzioni di calcolo sono pure, così si provano senza richiesta né
 * sessione.
 */
final class ListMemory
{
    /** Chiave di sessione. */
    public const SESSION_KEY = 'ip_list_memory';

    /** Liste ricordate al massimo: le più vecchie escono per prime. */
    public const MAX = 30;

    private static bool $lista = false;

    /**
     * La richiesta in corso disegna una lista paginata (chiamata da
     * list_page(), che ogni lista paginata usa per leggere la pagina).
     */
    public static function segna(): void
    {
        self::$lista = true;
    }

    public static function segnata(): bool
    {
        return self::$lista;
    }

    /** Per i test, e fra una richiesta e l'altra nello stesso processo. */
    public static function azzera(): void
    {
        self::$lista = false;
    }

    /**
     * Ricorda la query di una lista. Una query vuota cancella il ricordo: chi
     * torna alla lista nuda (tolti filtri e pagina) non deve vedersi rimettere
     * quelli vecchi al prossimo ritorno.
     *
     * @param array<string, string> $memoria
     *
     * @return array<string, string>
     */
    public static function ricorda(array $memoria, string $path, string $query): array
    {
        $path = self::normalizza($path);
        unset($memoria[$path]);

        if ($query !== '') {
            $memoria[$path] = $query;
        }

        return array_slice($memoria, -self::MAX, null, true);
    }

    /**
     * L'indirizzo a cui mandare il redirect: quello ricevuto, con la query
     * ricordata della lista se il redirect torna alla lista nuda.
     *
     * @param array<string, string> $memoria
     * @param string                $base    Percorso del sito (baseURL), es. '/' o '/app/'
     */
    public static function destinazione(array $memoria, string $location, string $base = '/'): string
    {
        $parti = parse_url($location);

        if ($parti === false || isset($parti['query']) || !isset($parti['path'])) {
            return $location;
        }

        $path = self::relativo($parti['path'], $base);

        if ($path === null || !isset($memoria[$path])) {
            return $location;
        }

        $frammento = isset($parti['fragment']) ? '#' . $parti['fragment'] : '';
        $senza     = $frammento === '' ? $location : substr($location, 0, -strlen($frammento));

        return $senza . '?' . $memoria[$path] . $frammento;
    }

    /**
     * Percorso della route, senza la cartella del sito né index.php: la
     * chiave con cui la lista si ricorda.
     */
    public static function relativo(string $path, string $base = '/'): ?string
    {
        $base = '/' . trim($base, '/');
        $base = $base === '/' ? '' : $base;

        if ($base !== '' && !str_starts_with($path, $base . '/') && $path !== $base) {
            return null;
        }

        $path = substr($path, strlen($base));
        $path = preg_replace('#^/index\.php(?=/|$)#', '', $path) ?? $path;

        return self::normalizza($path);
    }

    private static function normalizza(string $path): string
    {
        return trim($path, '/');
    }
}
