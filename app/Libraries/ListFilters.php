<?php

namespace App\Libraries;

/**
 * I filtri accesi di una lista, detti in parole nella riga vuota.
 *
 * Un elenco vuoto ha almeno tre cause — periodo, stato, preferiti — e la
 * riga vuota diceva solo «Nessuna fattura presente»: chi aveva sbagliato un
 * mese o lasciato acceso «Preferiti» non sapeva perché non vedeva niente, e
 * doveva tornare ai menu della testata per scoprirlo.
 *
 * Logica sola, nessun markup e nessun accesso al database: le etichette sono
 * già tradotte da chi chiama (i gruppi di layout/list_filters), il periodo lo
 * compone PeriodFilter::etichetta(). Così si prova senza HTTP.
 */
final class ListFilters
{
    /**
     * Le etichette dei filtri accesi, il periodo in testa.
     *
     * Un ingresso solo per le tre liste: prima ognuna chiamava due metodi e
     * impilava un array_merge, un array_filter e un array_values per unire le
     * stesse due fonti. L'anno del contesto serve a non raccontare come scelta
     * quello che l'app fa da sé (vedi periodo()).
     *
     * @param list<array<string, mixed>> $gruppi
     * @param array<int|string>          $mesi
     *
     * @return list<string>
     */
    public static function etichette(array $gruppi, int $anno, array $mesi, int $annoContesto): array
    {
        $etichette = self::daGruppi($gruppi);
        $periodo   = self::periodo($anno, $mesi, $annoContesto);

        if ($periodo !== '') {
            array_unshift($etichette, $periodo);
        }

        return $etichette;
    }

    /**
     * Un gruppo di filtro a scelte singole per la testata di una lista: un
     * menu con il valore scelto sul pulsante e una voce per valore.
     *
     * La prima voce è sempre «Tutte», cioè nessun filtro: la stessa forma che
     * il componente compatto disegna per fatture e preventivi. Ogni voce è un
     * indirizzo, quindi una lista filtrata si copia e si conserva; l'ordine
     * scelto viaggia con i link (ListSort::conOrdine) e le altre scelte
     * restano, così i filtri si combinano invece di scambiarsi.
     *
     * @param array<string, string> $scelte valore del parametro => etichetta;
     *                                       'none' vuol dire righe senza il
     *                                       riferimento, se la lista lo offre
     *
     * @return array{label: string, buttons: list<array{url: string, label: string, active: bool}>}
     */
    public static function gruppo(string $label, string $parametro, array $scelte, string $corrente, string $baseUrl, string $tutte = 'Tutte'): array
    {
        $voci    = ['' => $tutte] + $scelte;
        $buttons = [];

        foreach ($voci as $valore => $testo) {
            $buttons[] = [
                'url'    => self::indirizzo($baseUrl, $parametro, (string) $valore),
                'label'  => $testo,
                'active' => $corrente === (string) $valore,
            ];
        }

        return ['label' => $label, 'buttons' => $buttons];
    }

    /**
     * L'indirizzo della lista con un filtro portato a un altro valore: gli
     * altri filtri restano com'erano e la pagina si perde (un filtro diverso
     * non ha le stesse righe per pagina).
     */
    private static function indirizzo(string $baseUrl, string $parametro, string $valore): string
    {
        $filtri = (array) service('request')->getGet();

        foreach (array_keys($filtri) as $chiave) {
            $chiave = (string) $chiave;

            // La pagina si perde (un filtro diverso non ha le stesse righe) e
            // l'ordine lo riaccoda conOrdine(): lasciarlo qui lo scriverebbe
            // due volte nello stesso indirizzo.
            if ($chiave === $parametro
                || in_array($chiave, ['page', 'sort', 'dir', 'ordine'], true)
                || str_starts_with($chiave, 'page_')) {
                unset($filtri[$chiave]);
            }
        }

        if ($valore !== '') {
            $filtri[$parametro] = $valore;
        }

        return ListSort::conOrdine($baseUrl . ($filtri === [] ? '' : '?' . http_build_query($filtri)));
    }

    /**
     * I gruppi di layout/list_filters in forma «Gruppo: valore».
     *
     * La prima voce di ogni gruppo è sempre il «Tutte» che equivale a nessun
     * filtro: si guarda da lì in poi, come fa già il conteggio del pulsante
     * «Filtra» sul telefono. Un gruppo marcato filter => false è un
     * commutatore (schede Clienti/Fornitori): una delle due è sempre scelta e
     * non è un filtro acceso, quindi non va nominato.
     *
     * @param list<array<string, mixed>> $gruppi
     *
     * @return list<string>
     */
    private static function daGruppi(array $gruppi): array
    {
        $etichette = [];

        foreach ($gruppi as $gruppo) {
            if (($gruppo['filter'] ?? true) === false) {
                continue;
            }

            $nome = trim((string) ($gruppo['label'] ?? ''));

            foreach (array_slice((array) ($gruppo['buttons'] ?? []), 1) as $voce) {
                if (empty($voce['active'])) {
                    continue;
                }

                $valore = (string) ($voce['label'] ?? '');
                $etichette[] = $nome !== '' ? $nome . ': ' . $valore : $valore;

                break;
            }
        }

        return $etichette;
    }

    /**
     * Il periodo, quando restringe davvero la lista e qualcuno l'ha chiesto.
     *
     * Anno e mesi arrivano da due posti diversi, e la riga vuota deve sapere
     * quale dei due conta come scelta. I mesi stanno nella barra della lista:
     * chi li sceglie ha filtrato qui, e il periodo si nomina intero («dic
     * 2026»), anno compreso.
     *
     * L'anno invece arriva quasi sempre dal selettore globale della topbar:
     * è il contesto in cui si sta navigando, non una scelta fatta in questa
     * lista. Nominarlo faceva sembrare filtrato un elenco vuoto perché non
     * c'è niente da mostrare — e capita subito su un archivio nuovo, perché
     * available_years() contiene sempre l'anno in corso, quindi una scelta
     * «2026» resta valida anche senza documenti. Lo si nomina solo quando
     * diverge dal contesto: lì è la lista ad averlo scelto.
     *
     * @param array<int|string> $mesi
     */
    private static function periodo(int $anno, array $mesi, int $annoContesto): string
    {
        if ($mesi !== []) {
            return PeriodFilter::etichetta($anno, $mesi);
        }

        return $anno > 0 && $anno !== $annoContesto
            ? PeriodFilter::etichetta($anno, [])
            : '';
    }
}
