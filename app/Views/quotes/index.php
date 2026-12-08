<?php $this->setVar('pageTitle', trans('quotes')); ?>
<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
// Mappa classi Bootstrap 3 per i badge di stato (stile CI3)
$status_label_class = [
    'draft' => 'text-bg-secondary',
    'sent' => 'text-bg-info',
    'viewed' => 'text-bg-warning',
    'paid' => 'text-bg-success',
    'approved' => 'text-bg-success',
    'rejected' => 'text-bg-danger',
    'canceled' => 'text-bg-dark',
    'overdue' => 'text-bg-danger',
];

// Il periodo va propagato ai link di stato (vedi invoices/index).
// year sempre esplicito (anche 0 = "Tutti"): senza, i link di stato
// perderebbero la scelta "Tutti" fatta nella barra periodo e ricadrebbero
// sul filtro anno globale della topbar al click successivo.
$favourite   = (string) ($favourite ?? '');
$months      = is_array($months ?? null) ? $months : [];
$monthQuery  = ip_month_query($months);
$periodBase  = '?year=' . (int) ($year ?? 0)
             . ($monthQuery !== [] ? '&' . http_build_query($monthQuery) : '');
$periodQuery = $periodBase . ($favourite !== '' ? '&fav=' . $favourite : '');

// Ogni filtro produce un descrittore, non markup: la barra lo disegna una
// volta sola (layout/list_filters) e resta identica su desktop e telefono.
// Prima le stesse voci erano scritte due volte, una nell'headerbar e una nel
// sottomenu mobile, e le due copie divergevano — "Preferiti" non esisteva su
// telefono.
// Ordinamento e filtro sono due scelte indipendenti: il link del gruppo porta
// anche colonna e verso correnti (ListSort::conOrdine), altrimenti cambiando
// stato l'elenco tornava all'ordine per data.
$btn = function ($key, $label) use ($status, $periodQuery) {
    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('quotes/status/' . $key) . $periodQuery),
        'label'  => $label,
        'active' => $status === $key,
    ];
};

// Il filtro preferiti resta accanto agli stati e ne conserva la scelta: sono
// tagli diversi dello stesso elenco, non alternativi.
//
// Il gruppo porta un'etichetta visibile ("Preferiti") perché senza di essa
// erano due controlli segmentati identici affiancati, ciascuno con la propria
// voce "Tutti" attiva: non si capiva quale dei due filtri si stesse togliendo.
// La voce "Tutti" è esplicita e in testa, come nel gruppo stati: il ritorno
// all'elenco completo non deve dipendere dal ricordarsi che un filtro si
// spegne ricliccandolo.
$favBtn = function ($value, $label, $icon) use ($status, $periodBase, $favourite) {
    // Ogni voce punta a se stessa; '' ("Tutti") omette del tutto &fav.
    $query = $periodBase . ($value !== '' ? '&fav=' . $value : '');

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('quotes/status/' . $status) . $query),
        'label'  => $label,
        'icon'   => $icon,
        'active' => $favourite === $value,
    ];
};

$filterGroups = [
    [
        'label'   => trans('status', '', 'Stato'),
        'buttons' => [
            $btn('all', trans('all', '', 'Tutti')),
            $btn('draft', trans('draft', '', 'Bozza')),
            $btn('sent', trans('sent', '', 'Inviato')),
            $btn('viewed', trans('viewed', '', 'Visto')),
            $btn('approved', trans('approved', '', 'Approvato')),
            $btn('rejected', trans('rejected', '', 'Rifiutato')),
            $btn('canceled', trans('canceled', '', 'Cancellato')),
        ],
    ],
    [
        'label'   => trans('favourites', '', 'Preferiti'),
        'buttons' => [
            $favBtn('', trans('all', '', 'Tutti'), ''),
            $favBtn('1', trans('yes', '', 'Sì'), 'fa-solid fa-star'),
            $favBtn('0', trans('no', '', 'No'), 'fa-regular fa-star'),
        ],
    ],
];

// Cosa dire quando l'elenco è vuoto: le etichette dei filtri accesi e
// l'indirizzo che li spegne tutti (vedi invoices/index). L'anno deve tornare a
// zero in modo esplicito, o il controller ricadrebbe su quello della topbar.
$filtriAttivi = \App\Libraries\ListFilters::etichette($filterGroups, (int) ($year ?? 0), $months, selected_year());
$azzeraFiltri = \App\Libraries\ListSort::conOrdine(site_url('quotes/status/all') . '?year=0');

// Il conteggio dei filtri accesi e il pulsante «Filtra» del telefono stanno
// nel componente dei filtri compatti, dentro la testata della card: qui resta
// solo il comando della pagina.
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('quotes/form_create') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('create_quote') . '</a>';
?>
<?= $this->include('layout/headerbar', [
    'title'   => trans('quotes'),
    'actions' => $actions,
]) ?>

<?= $this->include('layout/period_nav', [
    'base_url'          => 'quotes/status/' . $status,
    'year'              => $year ?? 0,
    'months'            => $months,
    'totals'            => $period_totals ?? [],
    'month_totals'      => $month_totals ?? [],
    // L'anno a cui si riferiscono gli importi dei mesi (scelto, o quello in
    // corso con «Tutti gli anni»): il clic su un mese porta con sé quest'anno.
    'month_year'        => $month_year ?? 0,
    'month_total_label' => trans('quoted', '', 'Preventivato'),
    // La barra periodo ricostruisce l'URL da zero: ogni filtro che non
    // viaggia in extra_query sparisce al primo clic su un mese.
    'extra_query'       => array_filter([
        'fav' => $favourite,
    ], static fn ($v) => $v !== '' && $v !== null),
]) ?>

<div id="content" class="table-content">
    <form method="POST" action="<?= site_url('quotes/bulk') ?>" id="ip-bulk-form" class="ip-bulk">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= esc(current_url(true), 'attr') ?>">

        <div class="ip-bulk-bar" id="ip-bulk-bar" hidden>
            <span class="ip-bulk-bar__count" id="ip-bulk-count"
                  data-template="<?= esc(trans('bulk_selected', '', '%s selezionati'), 'attr') ?>"></span>
            <?= $this->include('layout/bulk_total') ?>

            <?= $this->include('layout/bulk_scope', [
                'total'    => isset($pager) ? (int) $pager->getTotal('ip_quotes') : count($quotes),
                'visibili' => count($quotes),
                'filtri'   => [
                    'status' => $status,
                    'year'   => (int) ($year ?? 0),
                    'month'  => $months,
                    'fav'    => $favourite,
                ],
            ]) ?>
            <div class="ip-bulk-bar__actions">
                <button type="submit" name="bulk_action" value="favourite_on" class="btn btn-sm btn-secondary">
                    <i class="fa fa-solid fa-star" aria-hidden="true"></i> <?= trans('bulk_favourite_on', '', 'Aggiungi ai preferiti') ?>
                </button>
                <button type="submit" name="bulk_action" value="favourite_off" class="btn btn-sm btn-secondary">
                    <i class="fa fa-regular fa-star" aria-hidden="true"></i> <?= trans('bulk_favourite_off', '', 'Togli dai preferiti') ?>
                </button>
                <button type="submit" name="bulk_action" value="mark_sent" class="btn btn-sm btn-secondary"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_mark_sent_confirm_quote', '', 'Le bozze selezionate passano a "inviato" e ricevono il numero definitivo.'), 'attr') ?>"
                        data-confirm-ok="<?= esc(trans('bulk_mark_sent', '', 'Segna come inviato'), 'attr') ?>">
                    <i class="fa fa-regular fa-paper-plane" aria-hidden="true"></i> <?= trans('bulk_mark_sent', '', 'Segna come inviato') ?>
                </button>
                <button type="submit" name="bulk_action" value="delete" class="btn btn-sm btn-secondary ip-bulk-bar__danger"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_delete_confirm_quote', '', 'Eliminare i preventivi selezionati?'), 'attr') ?>"
                        data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1">
                    <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?>
                </button>
                <button type="button" class="btn btn-sm btn-secondary" id="ip-bulk-clear">
                    <?= trans('bulk_clear', '', 'Annulla selezione') ?>
                </button>
            </div>
        </div>
    </form>

    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <h2 class="ip-table-card-label"><?= esc(trans('quotes')) ?></h2>
                <span class="badge text-bg-secondary"><?= isset($pager) ? $pager->getTotal('ip_quotes') : count($quotes) ?></span>
            </div>
            <?php
            /* Filtri nella testata della card, come nell'elenco fatture: Stato
               e Preferiti diventano due menu con il valore scelto sul
               pulsante, invece di una fascia a due righe sopra la barra dei
               mesi. La casella «Cerca» della card non c'è più: era la seconda
               ricerca della pagina, dopo quella globale in topbar, che i
               preventivi li trova già. Sul telefono i menu stanno chiusi
               dietro un «Filtra» col numero dei filtri accesi. */
            ?>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>
        <div id="quotes-table-wrap">
        <?= \App\Libraries\ListSort::select(['number' => trans('quote'), 'date' => trans('created'), 'expires' => trans('expires'), 'client' => trans('client_name'), 'status' => trans('status'), 'total' => trans('total')], $sort, $dir, current_url()) ?>
        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse">
            <thead>
            <tr>
                <th class="ip-bulk-col ip-hide-on-mobile" scope="col">
                    <label class="ip-bulk-hit">
                        <input type="checkbox" class="form-check-input" id="ip-bulk-all"
                               aria-label="<?= esc(trans('bulk_select_all', '', 'Seleziona tutti i preventivi in pagina'), 'attr') ?>">
                    </label>
                </th>
                <th class="ip-fav-col ip-hide-on-mobile" scope="col"><span class="visually-hidden"><?= trans('favourite', '', 'Preferito') ?></span></th>
                <?= \App\Libraries\ListSort::th('status', trans('status'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('number', trans('quote'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('date', trans('created'), $sort, $dir, current_url(), 'ip-col-secondary') ?>
                <?= \App\Libraries\ListSort::th('expires', trans('expires'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('client', trans('client_name'), $sort, $dir, current_url()) ?>
                <th scope="col"><?= trans('invoice', '', 'Fattura') ?></th>
                <?= \App\Libraries\ListSort::th('total', trans('total'), $sort, $dir, current_url(), 'amount') ?>
                <th scope="col"><?= trans('options') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($quotes as $quote): ?>
                <?php
                $statusInfo  = $quote_statuses[(string) $quote['quote_status_id']] ?? ['label' => '', 'class' => 'draft'];
                // Come per le fatture: Postgre restituisce "t"/"f", quindi
                // !empty("f") è true e la stella era sempre accesa.
                $isFavourite = db_bool($quote['quote_is_favourite'] ?? false);
                // Nome accessibile esplicito: il solo title non è affidabile
                // come etichetta per i lettori di schermo.
                $favAction = $isFavourite
                    ? trans('remove_favourite', '', 'Togli dai preferiti')
                    : trans('add_favourite', '', 'Aggiungi ai preferiti');
                ?>
                <tr>
                    <td class="ip-bulk-col ip-hide-on-mobile">
                        <label class="ip-bulk-hit">
                            <input type="checkbox" class="form-check-input ip-bulk-check" form="ip-bulk-form"
                                   name="ids[]" value="<?= (int) $quote['quote_id'] ?>"
                                   data-amount="<?= esc(number_format((float) $quote['quote_total'], 2, '.', ''), 'attr') ?>"
                                   aria-label="<?= esc(trans('bulk_select_row', '', 'Seleziona il preventivo') . ' ' . ($quote['quote_number'] ?: '#' . $quote['quote_id']), 'attr') ?>">
                        </label>
                    </td>
                    <td class="ip-fav-col ip-hide-on-mobile" data-label="<?= esc(trans('favourite', '', 'Preferito')) ?>">
                        <?php /* Nessuna <form> qui: il bottone invia quella della riga
                                 (ip-row-form-<id>, nella colonna delle azioni), che
                                 porta già il token e l'indirizzo di ritorno. */ ?>
                        <button type="submit" form="ip-row-form-<?= (int) $quote['quote_id'] ?>"
                                class="ip-fav-toggle <?= $isFavourite ? 'is-on' : '' ?>"
                                title="<?= esc($favAction, 'attr') ?>"
                                aria-label="<?= esc($favAction, 'attr') ?>"
                                aria-pressed="<?= $isFavourite ? 'true' : 'false' ?>">
                            <i class="fa <?= $isFavourite ? 'fa-solid fa-star' : 'fa-regular fa-star' ?>" aria-hidden="true"></i>
                        </button>
                    </td>
                    <td data-cell="status" data-label="<?= esc(trans('status')) ?>">
                        <span class="badge ip-status <?= $status_label_class[$statusInfo['class']] ?? 'text-bg-secondary' ?>">
                            <?= esc($statusInfo['label']) ?>
                        </span>
                    </td>
                    <td data-cell="number" data-label="<?= esc(trans('quote')) ?>">
                        <a href="<?= site_url('quotes/view/' . $quote['quote_id']) ?>">
                            <span class="ip-num"><?= esc($quote['quote_number'] ?: $quote['quote_id']) ?></span>
                        </a>
                        <?= email_track_note($email_map[$quote['quote_id']] ?? null) ?>
                    </td>
                    <td class="ip-hide-on-mobile ip-col-secondary" data-label="<?= esc(trans('created')) ?>"><?= esc(date_from_mysql($quote['quote_date_created'])) ?></td>
                    <td data-cell="due" data-label="<?= esc(trans('expires')) ?>"><?= esc(date_from_mysql($quote['quote_date_expires'])) ?></td>
                    <td class="ip-col-client" data-cell="client" data-label="<?= esc(trans('client_name')) ?>">
                        <a href="<?= site_url('clients/view/' . $quote['client_id']) ?>"
                           title="<?= esc(trim($quote['client_name'] . ' ' . ($quote['client_surname'] ?? '')), 'attr') ?>">
                            <?= esc(trim($quote['client_name'] . ' ' . ($quote['client_surname'] ?? ''))) ?>
                        </a>
                    </td>
                    <td class="ip-hide-on-mobile" data-label="<?= esc(trans('invoice', '', 'Fattura')) ?>">
                        <?php if (!empty($quote['invoice_id'])): ?>
                            <?php /* Preventivo già convertito: il collegamento evita di
                                    doverla cercare fra le fatture per sapere com'è finita. */ ?>
                            <a href="<?= site_url('invoices/view/' . (int) $quote['invoice_id']) ?>"
                               class="ip-quote-invoice-ref"
                               title="<?= esc(trans('view_invoice', '', 'Vai alla fattura'), 'attr') ?>">
                                <i class="fa fa-regular fa-file-text" aria-hidden="true"></i>
                                <span class="ip-num"><?= esc($quote['invoice_number'] ?: ('#' . (int) $quote['invoice_id'])) ?></span>
                            </a>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="amount" data-cell="amount" data-label="<?= esc(trans('total')) ?>"><?= format_currency($quote['quote_total']) ?></td>
                    <td class="ip-hide-on-mobile" data-label="<?= esc(trans('options')) ?>">
                        <?php /* L'unica form della riga: la usano il preferito (nella
                                 sua colonna) ed «Elimina» (qui sotto, con
                                 data-confirm-action). Senza campi visibili. */ ?>
                        <form method="POST" id="ip-row-form-<?= (int) $quote['quote_id'] ?>"
                              action="<?= site_url('quotes/toggle_favourite/' . (int) $quote['quote_id']) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="back" value="<?= esc(current_url(true), 'attr') ?>">
                        </form>
                        <div class="options btn-group">
                            <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                                <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options') ?>
                            </button>
                            <ul class="dropdown-menu">
                                <li>
                                    <a href="<?= site_url('quotes/view/' . $quote['quote_id']) ?>">
                                        <i class="fa fa-solid fa-eye fa-margin" aria-hidden="true"></i> <?= trans('view') ?>
                                    </a>
                                </li>
                                <li>
                                    <a href="<?= site_url('quotes/edit/' . $quote['quote_id']) ?>">
                                        <i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit', '', 'Modifica') ?>
                                    </a>
                                </li>
                                <li>
                                    <a href="<?= site_url('quotes/generate_pdf/' . $quote['quote_id']) ?>" target="_blank">
                                        <i class="fa fa-regular fa-file-pdf fa-margin" aria-hidden="true"></i> <?= trans('pdf') ?>
                                    </a>
                                </li>
                                <li>
                                    <a href="<?= site_url('mailer/quote/' . $quote['quote_id']) ?>">
                                        <i class="fa fa-solid fa-envelope fa-margin" aria-hidden="true"></i> <?= trans('email_quote', '', 'Invia preventivo') ?>
                                    </a>
                                </li>
                                <?php if ((int) $quote['quote_status_id'] === 1): ?>
                                <li>
                                    <?php /* La modifica di un preventivo esistente sta in
                                             quotes/edit: form_create apre un documento nuovo e
                                             non accetta un id, quindi questo link portava a
                                             un 404. */ ?>
                                    <a href="<?= site_url('quotes/edit/' . $quote['quote_id']) ?>">
                                        <i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit') ?>
                                    </a>
                                </li>
                                <?php endif; ?>
                                <li>
                                    <button type="button" class="dropdown-button"
                                            form="ip-row-form-<?= (int) $quote['quote_id'] ?>"
                                            data-confirm-action="<?= site_url('quotes/delete/' . (int) $quote['quote_id']) ?>"
                                            data-bs-toggle="confirm" data-confirm-title="<?= esc(trans('confirm', '', 'Conferma')) ?>" data-confirm-body="<?= esc(trans('delete_quote_warning')) ?>" data-confirm-ok="<?= esc(trans('delete', '', 'Elimina')) ?>" data-confirm-danger="1">
                                        <i class="fa fa-solid fa-trash-can fa-margin" aria-hidden="true"></i> <?= trans('delete') ?>
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($quotes)): ?>
                <?= $this->include('layout/empty_row', [
                    'colspan'   => 9,
                    'message'   => trans('no_quotes'),
                    'icon'      => 'fa-regular fa-file',
                    'filters'   => $filtriAttivi,
                    'clear_url' => $azzeraFiltri,
                    'actions'   => [[
                        'url'   => site_url('quotes/form_create'),
                        'label' => trans('create_quote', '', 'Nuovo preventivo'),
                        'icon'  => 'fa-solid fa-plus',
                    ]],
                ]) ?>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
        </div>
        <?php
        /* Esportazione coerente con quello che si vede: stato, preferiti e
           periodo passano nell'indirizzo, e il controller rilegge le righe con
           la stessa query della lista. Con la lista vuota la barra sparisce:
           non c'è niente da esportare. */
        // Lo stato nella lista è un segmento (quotes/status/draft): qui viaggia
        // come parametro, perché l'esportazione ha un solo indirizzo.
        $exportQuery = '?status=' . rawurlencode((string) $status) . '&year=' . (int) ($year ?? 0)
                     . ($monthQuery !== [] ? '&' . http_build_query($monthQuery) : '')
                     . ($favourite !== '' ? '&fav=' . $favourite : '');
        ?>
        <?= $this->include('layout/list_export_bar', [
            'empty' => empty($quotes),
            'links' => [
                [
                    'url'   => \App\Libraries\ListSort::conOrdine(site_url('exports/quotes') . $exportQuery),
                    'label' => trans('export_quotes_xls', '', 'Preventivi in XLS'),
                    'icon'  => 'fa-solid fa-file-excel',
                ],
            ],
        ]) ?>
        <?= $this->include('layout/pager_footer', ['group' => 'ip_quotes']) ?>
    </div>
</div>

<?= $this->endSection() ?>