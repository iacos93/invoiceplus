<?php

namespace App\Libraries;

/**
 * Filtro del periodo (anno e mesi) sulle colonne data delle liste.
 *
 * Fatture, preventivi e spese avevano ciascuno la sua copia di questo filtro;
 * i pagamenti non ne avevano nessuna ed erano l'unica lista senza periodo.
 * Qui sta in un posto solo, così le regole sono le stesse ovunque: un mese è un
 * intervallo di date (niente funzioni SQL nella forma più usata, che cambiano
 * nome da un motore all'altro) e la selezione multipla resta una lista di mesi,
 * non un intervallo — gennaio, marzo e luglio non sono un periodo, e un BETWEEN
 * da 1 a 7 porterebbe dentro i mesi che l'utente ha lasciato fuori.
 */
final class PeriodFilter
{
    /**
     * Anno (0 = tutti) e mesi (lista vuota = tutto l'anno) su una colonna data.
     *
     * Con l'anno noto il filtro mesi diventa un intervallo di date: `EXTRACT(
     * MONTH FROM ...)` obbliga il motore a leggere tutte le voci d'indice
     * dell'anno — misurato su 640.000 righe: 70.272 letture per un mese contro
     * 5.952 dell'intervallo equivalente, 11,8 volte tanto — e nessun motore lo
     * riscrive in un range come fa per `YEAR()`. Senza anno (vista «tutti gli
     * anni») resta il confronto sul mese: lì un intervallo non si può
     * costruire.
     *
     * Un mese solo può arrivare come numero: le firme storiche dei modelli lo
     * passano così (int|array), mentre le viste passano liste.
     *
     * @param int|list<int> $months
     */
    public static function applica(object $builder, string $column, int $year, int|array $months): object
    {
        $months = self::mesiValidi(is_array($months) ? $months : [$months]);

        if ($months === []) {
            return self::anno($builder, $column, $year);
        }

        if ($year > 0) {
            // Un intervallo per mese, in OR: con l'anno scelto ogni mese è un
            // pezzo di calendario chiuso, quindi bastano due confronti di data.
            $builder->groupStart();

            foreach ($months as $month) {
                $start = sprintf('%04d-%02d-01', $year, $month);
                $end   = date('Y-m-d', (int) strtotime($start . ' +1 month'));

                $builder->orGroupStart()
                    ->where($column . ' >=', $start)
                    ->where($column . ' <', $end)
                    ->groupEnd();
            }

            return $builder->groupEnd();
        }

        // Mesi senza anno: «novembre» di tutti gli anni. Qui non c'è un
        // intervallo di date da confrontare, quindi resta il mese estratto
        // dalla data — la stessa espressione che usavano le altre liste.
        if (count($months) === 1) {
            return $builder->where('EXTRACT(MONTH FROM ' . $column . ')', $months[0]);
        }

        return $builder->where(
            'EXTRACT(MONTH FROM ' . $column . ') IN (' . implode(', ', $months) . ')',
            null,
            false
        );
    }

    /**
     * Solo l'anno: da gennaio a dicembre, anno 0 = nessun filtro.
     */
    public static function anno(object $builder, string $column, int $year): object
    {
        if ($year <= 0) {
            return $builder;
        }

        return $builder
            ->where($column . ' >=', sprintf('%04d-01-01', $year))
            ->where($column . ' <', sprintf('%04d-01-01', $year + 1));
    }

    /**
     * Il periodo come parametri di query: `year` se c'è un anno, `month` nella
     * forma compatta di ip_month_query() (scalare, intervallo o lista).
     *
     * @param list<int> $months
     *
     * @return array<string, int|string|list<int>>
     */
    public static function query(int $year, array $months): array
    {
        $query = $year > 0 ? ['year' => $year] : [];

        foreach (ip_month_query(self::mesiValidi($months)) as $chiave => $valore) {
            $query[$chiave] = $valore;
        }

        return $query;
    }

    /**
     * L'indirizzo di una lista con il periodo scelto in coda.
     *
     * Ordinamento e periodo sono scelte indipendenti, quindi restano due passi:
     * chi chiama passa il risultato da ListSort::conOrdine().
     *
     * @param list<int> $months
     */
    public static function url(string $base, int $year, array $months): string
    {
        $query = self::query($year, $months);

        if ($query === []) {
            return $base;
        }

        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($query);
    }

    /**
     * Il periodo in parole, accanto al totale: «novembre 2026», «2026»,
     * «tutti gli anni», «novembre, tutti gli anni».
     *
     * Il totale di una lista filtrata senza dirlo si legge come il totale
     * dell'archivio: questa etichetta è l'unica cosa che lo distingue.
     *
     * @param list<int> $months
     */
    public static function etichetta(int $year, array $months): string
    {
        $months = self::mesiValidi($months);
        $anni   = $year > 0 ? (string) $year : trans('all_years', '', 'tutti gli anni');

        if ($months === []) {
            return $anni;
        }

        $nomi = array_map(
            static fn (int $month): string => mb_strtolower(month_label((int) mktime(0, 0, 0, $month, 1, 2000))),
            $months
        );

        return $year > 0 ? implode(', ', $nomi) . ' ' . $anni : implode(', ', $nomi) . ', ' . $anni;
    }

    /**
     * @param array<int|string> $months
     *
     * @return list<int>
     */
    private static function mesiValidi(array $months): array
    {
        $months = array_values(array_unique(array_filter(
            array_map('intval', $months),
            static fn (int $month): bool => $month >= 1 && $month <= 12
        )));
        sort($months);

        return $months;
    }
}
