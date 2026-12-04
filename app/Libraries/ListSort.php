<?php

namespace App\Libraries;

/**
 * Ordinamento delle liste per colonna, condiviso da tutte le pagine elenco.
 *
 * Ogni pagina dichiara le colonne che ammette e la sua query per ciascuna:
 * la chiave che arriva dal browser è solo un nome, mai un pezzo di SQL. Una
 * chiave sconosciuta o un verso diverso da asc/desc torna al default della
 * pagina, così un link alterato non produce un errore né un ordine strano.
 *
 * L'intestazione (th()) è un link che conserva i filtri, cambia verso ad ogni
 * clic sulla stessa colonna e torna alla prima pagina: la paginazione legge il
 * suo parametro dal gruppo della pagina e lo si toglie dal link.
 */
final class ListSort
{
    /** Parametri di paginazione da lasciar cadere quando cambia l'ordine. */
    private const PAGE_PARAMS = ['page', 'page_ip_invoices', 'page_ip_quotes', 'page_ip_payments', 'page_ip_expenses',
        'page_ip_clients', 'page_ip_suppliers', 'page_ip_products', 'page_ip_tasks'];

    /**
     * @param list<string> $ammesse chiavi di colonna ammesse dalla pagina
     *
     * @return array{sort: string, dir: string} chiave valida (o '') e verso asc|desc
     */
    public static function leggi(array $ammesse): array
    {
        [$sort, $dir] = self::ordineCorrente(null);

        $chiave = in_array($sort, $ammesse, true) ? $sort : '';

        return [
            'sort' => $chiave,
            // Senza colonna il verso non si applica: il default è quello della pagina.
            'dir'  => $chiave !== '' && $dir === 'asc' ? 'asc' : 'desc',
        ];
    }

    /**
     * L'indirizzo di un filtro, con l'ordinamento scelto ancora addosso.
     *
     * Ordinamento e filtro sono due scelte indipendenti sulla stessa lista, ma
     * i link dei gruppi portavano solo il filtro: dopo aver ordinato per
     * importo, scegliere «Bonifico» riportava l'elenco all'ordine per data, e
     * sembrava che l'ordinamento non avesse mai funzionato. Qui colonna e verso
     * si riaccodano all'indirizzo con ? o &, secondo quello che porta già.
     * Nessun ordinamento (colonna vuota: l'elenco segue il predefinito della
     * pagina) non aggiunge niente, altrimenti ogni link dei filtri avrebbe un
     * ?sort= vuoto da leggere.
     *
     * @param array{sort?: string, dir?: string}|null $ordine ordinamento già letto dalla pagina
     */
    public static function conOrdine(string $url, ?array $ordine = null): string
    {
        $query = self::ordineQuery($ordine);

        if ($query === '') {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . $query;
    }

    /**
     * La stessa cosa in forma di query string, per chi la deve comporre da sé:
     * lo script della barra dei mesi ricostruisce l'indirizzo nel browser e non
     * può chiamare conOrdine().
     *
     * @param array{sort?: string, dir?: string}|null $ordine ordinamento già letto dalla pagina
     */
    public static function ordineQuery(?array $ordine = null): string
    {
        [$sort, $dir] = self::ordineCorrente($ordine);

        // La chiave torna nel browser dentro un indirizzo: passano i soli nomi
        // di colonna che le pagine dichiarano, mai un pezzo di query altrui.
        if (! preg_match('/^[a-z][a-z_]{0,31}$/', $sort)) {
            return '';
        }

        return 'sort=' . $sort . '&dir=' . $dir;
    }

    /**
     * Colonna e verso correnti, dai parametri o dal selettore da telefono, che
     * manda colonna e verso in un solo valore («total:desc»): una select non
     * può impostare due parametri. Un verso che non è asc è quello predefinito,
     * che è discendente.
     *
     * @param array{sort?: string, dir?: string}|null $ordine ordinamento già letto; null = si legge dalla richiesta
     *
     * @return array{0: string, 1: string}
     */
    private static function ordineCorrente(?array $ordine): array
    {
        if ($ordine !== null) {
            $sort = (string) ($ordine['sort'] ?? '');
            $dir  = strtolower((string) ($ordine['dir'] ?? ''));
        } else {
            $request = service('request');
            $sort    = (string) ($request->getGet('sort') ?? '');
            $dir     = strtolower((string) ($request->getGet('dir') ?? ''));
            $compatto = (string) ($request->getGet('ordine') ?? '');

            if ($compatto !== '') {
                [$sort, $dir] = array_pad(explode(':', $compatto, 2), 2, '');
                $dir          = strtolower((string) $dir);
            }
        }

        return [$sort, $dir === 'asc' ? 'asc' : 'desc'];
    }

    /** Il verso in forma SQL, per le clausole ORDER BY. */
    public static function sql(string $dir): string
    {
        return strtolower($dir) === 'asc' ? 'ASC' : 'DESC';
    }

    /**
     * Applica l'ordinamento a una query del model. La mappa associa a ogni
     * chiave ammessa le espressioni SQL della colonna (costanti scritte nel
     * model, mai input dell'utente); una chiave assente usa $predefinito.
     * Il verso vale per tutte le espressioni. Chi chiama aggiunge l'id come
     * ultimo criterio, così l'ordine tra righe uguali è stabile.
     *
     * @param array<string, list<string>> $mappa
     * @param list<string>                $predefinito
     */
    public static function applica(object $query, array $mappa, string $sort, string $dir, array $predefinito): object
    {
        $espressioni = $mappa[$sort] ?? $predefinito;
        $verso       = self::sql($dir);

        foreach ($espressioni as $espressione) {
            $query->orderBy($espressione, $verso, false);
        }

        return $query;
    }

    /**
     * Ordina in memoria le liste che il controller carica per intero (senza
     * paginazione). $campi associa ogni chiave al campo della riga; 'numero'
     * confronta anche le parti numeriche (9 prima di 10).
     *
     * @param list<array<string, mixed>> $righe
     * @param array<string, array{0: string, 1?: string}> $campi
     *
     * @return list<array<string, mixed>>
     */
    public static function ordinaRighe(array $righe, array $campi, string $sort, string $dir): array
    {
        if (! isset($campi[$sort])) {
            return $righe;
        }

        [$campo, $modo] = [$campi[$sort][0], $campi[$sort][1] ?? 'valore'];
        $segno          = $dir === 'asc' ? 1 : -1;

        usort($righe, static function (array $a, array $b) use ($campo, $modo, $segno): int {
            $x = (string) ($a[$campo] ?? '');
            $y = (string) ($b[$campo] ?? '');

            $confronto = $modo === 'numero' ? strnatcasecmp($x, $y) : ($x <=> $y);

            return $confronto * $segno;
        });

        return $righe;
    }

    /**
     * Query string per il link di una colonna: i filtri restano, il verso si
     * alterna, la pagina si perde.
     *
     * @param array<string, mixed> $filtri parametri GET correnti
     */
    public static function href(string $baseUrl, array $filtri, string $key, string $sort, string $dir): string
    {
        // Anche «ordine» del selettore da telefono: se restasse nel link
        // avrebbe la precedenza sulla colonna appena cliccata.
        foreach (array_merge(self::PAGE_PARAMS, ['ordine']) as $param) {
            unset($filtri[$param]);
        }

        $filtri['sort'] = $key;
        $filtri['dir']  = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';

        return $baseUrl . '?' . http_build_query($filtri);
    }

    /**
     * Selettore «Ordina per» per i telefoni: sotto i 576 px la tabella diventa
     * a schede e le intestazioni spariscono, quindi l'ordinamento passa da
     * qui. Un'opzione per colonna e verso; il cambio invia il modulo GET, che
     * conserva i filtri della pagina come campi nascosti.
     *
     * @param array<string, string> $colonne chiave => etichetta, nell'ordine delle intestazioni
     */
    public static function select(array $colonne, string $sort, string $dir, string $baseUrl): string
    {
        $filtri = (array) service('request')->getGet();
        foreach (array_merge(self::PAGE_PARAMS, ['sort', 'dir', 'ordine']) as $param) {
            unset($filtri[$param]);
        }

        $nascosti = '';
        foreach ($filtri as $nome => $valore) {
            foreach ((array) $valore as $v) {
                $campo     = is_array($valore) ? $nome . '[]' : $nome;
                $nascosti .= '<input type="hidden" name="' . esc((string) $campo, 'attr') . '" value="' . esc((string) $v, 'attr') . '">';
            }
        }

        $attuale = $sort !== '' ? $sort . ':' . $dir : '';
        $opzioni = '<option value=""' . ($attuale === '' ? ' selected' : '') . '>'
            . esc(trans('sort_default', '', 'Predefinito')) . '</option>';

        foreach ($colonne as $key => $label) {
            foreach (['asc' => trans('sort_ascending', '', 'crescente'), 'desc' => trans('sort_descending', '', 'decrescente')] as $verso => $nomeVerso) {
                $valore   = $key . ':' . $verso;
                $opzioni .= '<option value="' . esc($valore, 'attr') . '"' . ($valore === $attuale ? ' selected' : '') . '>'
                    . esc($label . ' — ' . $nomeVerso) . '</option>';
            }
        }

        return '<form class="ip-sort-select" method="get" action="' . esc($baseUrl, 'attr') . '">'
            . $nascosti
            . '<label for="ip-sort-select">' . esc(trans('sort_by', '', 'Ordina per')) . '</label>'
            . '<select id="ip-sort-select" name="ordine" class="form-control form-control-sm simple-select"'
            . ' data-minimum-results-for-search="Infinity"'
            . ' onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">'
            . $opzioni . '</select>'
            . '<noscript><button type="submit" class="btn btn-secondary">' . esc(trans('sort_apply', '', 'Ordina')) . '</button></noscript>'
            . '</form>';
    }

    /**
     * Intestazione ordinabile. Il link porta la classe ip-sort-link; la freccia
     * ha aria-hidden perché lo stato è già in aria-sort.
     */
    public static function th(string $key, string $label, string $sort, string $dir, string $baseUrl, string $classe = ''): string
    {
        $attiva  = $sort === $key;
        $aria    = $attiva ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
        // Ogni colonna ordinabile mostra un triangolo, tenue se non comanda.
        // È disegnato in CSS e non con un carattere: ▾ e ▼ avevano misure
        // diverse nel font e il triangolo a riposo sembrava un puntino.
        $stato = $attiva ? ($dir === 'asc' ? 'ip-sort-asc' : 'ip-sort-desc') : 'ip-sort-idle';

        $filtri = (array) service('request')->getGet();
        $href   = self::href($baseUrl, $filtri, $key, $sort, $dir);

        return '<th' . ($classe !== '' ? ' class="' . esc($classe, 'attr') . '"' : '')
            . ' scope="col" aria-sort="' . $aria . '">'
            . '<a class="ip-sort-link" href="' . esc($href, 'attr') . '">' . esc($label)
            . '<span class="ip-sort-mark ' . $stato . '" aria-hidden="true"></span>'
            . '</a></th>';
    }
}
