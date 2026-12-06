<?php

namespace App\Libraries;

/**
 * Righe per pagina delle liste: quali misure proporre e quando.
 *
 * Il selettore nel piè di card serve a spezzare un elenco, quindi compare solo
 * dove c'è qualcosa da spezzare: con dodici righe e una misura minima di
 * quindici «righe per pagina» non sposterebbe niente, e il piè di card
 * resterebbe lì per una scelta che non esiste. Allo stesso modo le misure
 * proposte si fermano alla prima che contiene tutta la lista — quella che la
 * mostra in una pagina sola — perché «100» accanto a venti righe è la stessa
 * pagina di «25» con un numero più grande scritto sopra.
 *
 * La scala è la stessa per tutte le liste e il valore delle Impostazioni ne fa
 * sempre parte, anche quando è fuori scala: la misura in uso deve comparire
 * nella tendina, altrimenti sembra che la lista stia usando un altro numero.
 */
final class ListPagination
{
    /** Misura minima, la stessa delle Impostazioni quando non ne è scelta una. */
    public const DEFAULT_PER_PAGE = 15;

    /** Le misure proposte, dalla più stretta. */
    private const SCALE = [15, 25, 50, 100];

    /**
     * Le misure ammesse, compreso il valore configurato.
     *
     * È anche la whitelist di list_per_page_from(): il per_page che arriva da
     * un indirizzo costruito a mano non deve poter chiedere milioni di righe.
     *
     * @return list<int>
     */
    public static function scala(int $configurato = self::DEFAULT_PER_PAGE): array
    {
        $valori = array_merge(
            [$configurato > 0 ? $configurato : self::DEFAULT_PER_PAGE],
            self::SCALE,
        );

        $valori = array_values(array_unique($valori));
        sort($valori, SORT_NUMERIC);

        return $valori;
    }

    /**
     * Le misure da proporre per un elenco di $totale righe, con $corrente
     * quella in uso.
     *
     * Vuoto quando non c'è niente da scegliere: la lista sta tutta nella
     * misura minima, quindi il piè di card che contiene il selettore non va
     * disegnato (senza di lui il pager, a pagina singola, non stampa nulla).
     *
     * @return list<int>
     */
    public static function perTotale(
        int $totale,
        int $configurato = self::DEFAULT_PER_PAGE,
        ?int $corrente = null,
    ): array {
        $scala  = self::scala($configurato);
        $minima = $scala[0];

        // Anche la misura più stretta le contiene tutte: una pagina sola, e la
        // scelta non sposterebbe una riga.
        if ($totale <= $minima) {
            return [];
        }

        $opzioni = [];

        foreach ($scala as $valore) {
            $opzioni[] = $valore;

            // La prima misura che contiene tutta la lista è «tutto in una
            // pagina»: le successive non si vedrebbero.
            if ($valore >= $totale) {
                break;
            }
        }

        // La misura in uso resta fra le scelte anche quando la lista è più
        // corta di lei: la tendina deve mostrare il numero che si sta
        // leggendo, non un altro.
        if ($corrente !== null && $corrente > 0 && ! in_array($corrente, $opzioni, true)) {
            $opzioni[] = $corrente;
            sort($opzioni, SORT_NUMERIC);
        }

        return $opzioni;
    }
}
