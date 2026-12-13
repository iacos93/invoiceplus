<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
$this->setVar('pageTitle', trans('expenses', '', 'Spese'));

$months     = is_array($months ?? null) ? $months : [];
$paid       = (string) ($paid ?? '');
$sign       = (string) ($sign ?? '');
$stock      = (string) ($stock ?? '');
// Il filtro magazzino viaggia con gli altri in ogni link di filtro.
$stockQuery = $stock !== '' ? '&stock=' . $stock : '';
$monthQuery = ip_month_query($months);
// Stessa forma della lista fatture: anno e mesi (anche multipli) in un'unica
// query, riusata dai pulsanti di filtro e dai link di esportazione.
// Base senza il filtro tipo: serve ai pulsanti che cambiano proprio quel
// filtro, mentre gli altri la usano già completa.
$filterBase = '?year=' . (int) ($year ?? 0)
            . ($monthQuery !== [] ? '&' . http_build_query($monthQuery) : '');
$periodBase = $filterBase . ($sign !== '' ? '&sign=' . $sign : '');

// Ogni filtro produce un descrittore, non markup: la barra lo disegna una
// volta sola (layout/list_filters) e resta identica su desktop e telefono.
// Colonna e verso correnti vanno anche nei link dei filtri: senza, scegliere
// uno stato riportava l'elenco all'ordine per data (ListSort::conOrdine).
$btn = function ($key, $label) use ($periodBase, $paid, $stockQuery) {
    $q = $periodBase . ($key !== '' ? '&paid=' . $key : '') . $stockQuery;

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('expenses') . $q),
        'label'  => $label,
        'active' => $paid === $key,
    ];
};

// Tipo documento: le note di credito ricevute sono spese con totale negativo,
// non uno stato. Gruppo separato perché i due filtri si combinano (una nota
// di credito può essere ancora da pagare o già chiusa).
$signBtn = function ($value, $label) use ($filterBase, $sign, $paid, $stockQuery) {
    $query = $filterBase . ($value !== '' ? '&sign=' . $value : '')
           . ($paid !== '' ? '&paid=' . $paid : '') . $stockQuery;

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('expenses') . $query),
        'label'  => $label,
        'active' => $sign === $value,
    ];
};

// Magazzino: le fatture con righe che il carico non sa abbinare. È un lavoro
// da fare, non uno stato del pagamento, e si combina con gli altri filtri.
$stockBtn = function ($value, $label) use ($periodBase, $paid, $stock) {
    $query = $periodBase . ($paid !== '' ? '&paid=' . $paid : '')
           . ($value !== '' ? '&stock=' . $value : '');

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('expenses') . $query),
        'label'  => $label,
        'active' => $stock === $value,
    ];
};

$filterGroups = [
    [
        'label'   => trans('status', '', 'Stato'),
        'buttons' => [
            $btn('', trans('all', '', 'Tutte')),
            $btn('open', trans('unpaid', '', 'Da pagare')),
            $btn('paid', trans('paid', '', 'Pagate')),
        ],
    ],
    [
        'label'   => trans('type', '', 'Tipo'),
        'buttons' => [
            $signBtn('', trans('all', '', 'Tutte')),
            $signBtn('invoice', trans('expenses', '', 'Spese')),
            $signBtn('credit', trans('credit_notes', '', 'Note di credito')),
        ],
    ],
    [
        'label'   => trans('stock', '', 'Magazzino'),
        'buttons' => [
            $stockBtn('', trans('all', '', 'Tutte')),
            $stockBtn('pending', trans('stock_pending_filter', '', 'Da caricare')),
        ],
    ],
];

// Cosa dire quando l'elenco è vuoto: le etichette dei filtri accesi e
// l'indirizzo che li spegne tutti (vedi invoices/index). L'anno deve tornare a
// zero in modo esplicito, o il controller ricadrebbe su quello della topbar.
$filtriAttivi = \App\Libraries\ListFilters::etichette($filterGroups, (int) ($year ?? 0), $months, selected_year());
$azzeraFiltri = \App\Libraries\ListSort::conOrdine(site_url('expenses') . '?year=0');

// Il conteggio dei filtri accesi e il pulsante «Filtra» del telefono stanno
// nel componente dei filtri compatti, dentro la testata della card: qui resta
// solo il comando della pagina.
// Niente "Importa XML" nella barra della lista, come in Fatture: l'import
// delle fatture ricevute ha già la sua voce sotto Spese nella sidebar. Resta
// invece la chiamata all'import nello stato vuoto, dove è l'uscita utile
// quando non c'è ancora nulla da guardare.
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('expenses/form') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('add_expense', '', 'Nuova spesa') . '</a>';
?>
<?= $this->include('layout/headerbar', [
    'title'   => trans('expenses', '', 'Spese'),
    'actions' => $actions,
]) ?>

<?= $this->include('layout/period_nav', [
    'base_url'          => 'expenses',
    'year'              => $year ?? 0,
    'months'            => $months,
    'totals'            => $period_totals ?? [],
    'month_totals'      => $month_totals ?? [],
    // L'anno a cui si riferiscono gli importi dei mesi (scelto, o quello in
    // corso con «Tutti gli anni»): il clic su un mese porta con sé quest'anno.
    'month_year'        => $month_year ?? 0,
    'month_total_label' => trans('expenses', '', 'Spese'),
    // La voce del riepilogo è il residuo ancora da pagare, non un saldo contabile.
    'balance_label'     => trans('balance_to_pay', '', 'Da pagare'),
    // La barra periodo ricostruisce l'URL da zero: ogni filtro che non
    // viaggia in extra_query sparisce al primo clic su un mese.
    'extra_query'       => array_filter([
        'sign'  => $sign,
        'paid'  => $paid,
        'stock' => $stock,
    ], static fn ($v) => $v !== '' && $v !== null),
]) ?>

<div id="content" class="table-content">
    <?php
    /* Azioni di gruppo, come nelle fatture. Il modulo contiene solo la barra e
       si chiude subito: le caselle di selezione gli appartengono tramite
       l'attributo HTML5 "form", lo stesso schema della lista fatture.
       Avvolgere la tabella avrebbe annidato i moduli di riga gia' presenti
       (elimina), e i moduli annidati non sono HTML valido.

       Le azioni sono quelle che una spesa ha davvero: segnare il pagato (o
       azzerarlo) e cancellare. Non c'e' il preferito, che le spese non hanno. */
    ?>
    <form method="POST" action="<?= site_url('expenses/bulk') ?>" id="ip-bulk-form" class="ip-bulk">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= esc(current_url(true), 'attr') ?>">

        <div class="ip-bulk-bar" id="ip-bulk-bar" hidden>
            <span class="ip-bulk-bar__count" id="ip-bulk-count"
                  data-template="<?= esc(trans('bulk_selected', '', '%s selezionate'), 'attr') ?>"></span>
            <?= $this->include('layout/bulk_total') ?>

            <?= $this->include('layout/bulk_scope', [
                'total'    => isset($pager) ? (int) $pager->getTotal('ip_expenses') : count($expenses),
                'visibili' => count($expenses),
                'filtri'   => [
                    'year'  => (int) ($year ?? 0),
                    'month' => $months,
                    'paid'  => $paid,
                    'sign'  => $sign,
                    'stock' => $stock,
                ],
            ]) ?>
            <div class="ip-bulk-bar__actions">
                <button type="submit" name="bulk_action" value="mark_paid" class="btn btn-sm btn-secondary"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_mark_paid_confirm', '', 'Le spese selezionate risultano pagate per intero: le note di credito risultano rimborsate. Il residuo va a zero, come se avessi scritto l\'importo pagato a mano.'), 'attr') ?>"
                        data-confirm-ok="<?= esc(trans('bulk_mark_paid', '', 'Segna come pagate'), 'attr') ?>">
                    <i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('bulk_mark_paid', '', 'Segna come pagate') ?>
                </button>
                <button type="submit" name="bulk_action" value="mark_unpaid" class="btn btn-sm btn-secondary"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_mark_unpaid_confirm', '', 'Le spese selezionate tornano con pagato zero: il residuo torna al totale del documento, e una nota di credito torna da rimborsare.'), 'attr') ?>"
                        data-confirm-ok="<?= esc(trans('bulk_mark_unpaid', '', 'Segna come da pagare'), 'attr') ?>">
                    <i class="fa fa-solid fa-rotate-left" aria-hidden="true"></i> <?= trans('bulk_mark_unpaid', '', 'Segna come da pagare') ?>
                </button>
                <button type="submit" name="bulk_action" value="delete" class="btn btn-sm btn-secondary ip-bulk-bar__danger"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_delete_confirm_expenses', '', 'Eliminare le spese selezionate? Insieme alle spese vengono eliminati anche gli XML archiviati.'), 'attr') ?>"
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
                <h2 class="ip-table-card-label"><?= esc(trans('expenses', '', 'Spese')) ?></h2>
                <?php /* Il totale del periodo filtrato, non le righe in pagina:
                         con la paginazione attiva il badge diceva "15" anche
                         con trecento spese. */ ?>
                <span class="badge text-bg-secondary"><?= isset($pager) ? $pager->getTotal('ip_expenses') : count($expenses) ?></span>
            </div>
            <?php
            /* Filtri nella testata della card, come nell'elenco fatture: Stato
               e Tipo diventano due menu con il valore scelto sul pulsante,
               invece di una fascia a due righe sopra la barra dei mesi. La
               casella «Cerca» della card non c'è più: era la seconda ricerca
               della pagina, dopo quella globale in topbar, che le spese le
               trova già. Sul telefono i menu stanno chiusi dietro un «Filtra»
               col numero dei filtri accesi. */
            ?>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>

        <div id="expenses-table-wrap">
        <?= \App\Libraries\ListSort::select(['date' => trans('date', '', 'Data'), 'number' => trans('number', '', 'Numero'), 'supplier' => trans('supplier', '', 'Fornitore'), 'category' => trans('category', '', 'Categoria'), 'net' => trans('subtotal', '', 'Imponibile'), 'tax' => trans('vat', '', 'IVA'), 'total' => trans('total', '', 'Totale')], $sort, $dir, current_url()) ?>
        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="expenses-list-table">
                <thead>
                <tr>
                    <th class="ip-bulk-col ip-hide-on-mobile" scope="col">
                        <?php /* La casella sta dentro una <label>: da sola e' 16x16,
                                 sotto il minimo di 24px per un bersaglio (WCAG 2.5.8).
                                 L'etichetta porta l'area cliccabile a 24x24 senza
                                 ingrandire il quadratino. */ ?>
                        <label class="ip-bulk-hit">
                            <input type="checkbox" class="form-check-input" id="ip-bulk-all"
                                   aria-label="<?= esc(trans('bulk_select_all_expenses', '', 'Seleziona tutte le spese in pagina'), 'attr') ?>">
                        </label>
                    </th>
                    <?= \App\Libraries\ListSort::th('date', trans('date', '', 'Data'), $sort, $dir, current_url()) ?>
                    <?= \App\Libraries\ListSort::th('number', trans('number', '', 'Numero'), $sort, $dir, current_url()) ?>
                    <th scope="col"><?= trans('status', '', 'Stato') ?></th>
                    <?= \App\Libraries\ListSort::th('category', trans('category', '', 'Categoria'), $sort, $dir, current_url(), 'ip-col-secondary') ?>
                    <?= \App\Libraries\ListSort::th('supplier', trans('supplier', '', 'Fornitore'), $sort, $dir, current_url()) ?>
                    <?= \App\Libraries\ListSort::th('net', trans('subtotal', '', 'Imponibile'), $sort, $dir, current_url(), 'amount ip-col-secondary') ?>
                    <?php
                    // IVA solo sugli schermi larghi (>= 1400 px): è la differenza
                    // fra Totale e Imponibile, e sotto quella larghezza la tabella
                    // usciva dal contenitore facendo scorrere tutta la pagina.
                    ?>
                    <?= \App\Libraries\ListSort::th('tax', trans('vat', '', 'IVA'), $sort, $dir, current_url(), 'amount d-none d-xxl-table-cell') ?>
                    <?= \App\Libraries\ListSort::th('total', trans('total', '', 'Totale'), $sort, $dir, current_url(), 'amount') ?>
                    <th scope="col" class="amount"><?= trans('balance_to_pay', '', 'Da pagare') ?></th>
                    <th scope="col"><?= trans('options', '', 'Opzioni') ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($expenses as $expense): ?>
                    <?php
                    $open          = (float) $expense['expense_total'] - (float) $expense['expense_paid'];
                    // Stato e residuo sono due letture dello stesso dato: la
                    // regola sta in un posto solo (helpers), così qui il badge
                    // non può divergere dal filtro Da pagare / Pagate.
                    $expenseStatus = expense_status_badge($expense);
                    ?>
                    <tr>
                        <td class="ip-bulk-col ip-hide-on-mobile">
                            <label class="ip-bulk-hit">
                                <input type="checkbox" class="form-check-input ip-bulk-check" form="ip-bulk-form"
                                       name="ids[]" value="<?= (int) $expense['expense_id'] ?>"
                                       data-amount="<?= esc(number_format((float) $expense['expense_total'], 2, '.', ''), 'attr') ?>"
                                       aria-label="<?= esc(trans('bulk_select_row_expenses', '', 'Seleziona la spesa') . ' ' . ($expense['expense_number'] ?: '#' . $expense['expense_id']), 'attr') ?>">
                            </label>
                        </td>
                        <?php
                        // data-cell: su telefono la riga diventa la stessa scheda
                        // compatta della lista fatture (numero e totale, fornitore
                        // e azioni, data e residuo) invece di otto righe
                        // etichettate per spesa. Categoria e imponibile restano
                        // solo nella vista tabellare.
                        ?>
                        <td data-cell="due" data-label="<?= esc(trans('date', '', 'Data')) ?>"><?= esc(date_from_mysql($expense['expense_date'])) ?></td>
                        <td data-cell="number" data-label="<?= esc(trans('number', '', 'Numero')) ?>">
                            <span class="ip-num"><?= esc($expense['expense_number'] ?: '—') ?></span>
                        </td>
                        <td data-cell="status" data-label="<?= esc(trans('status', '', 'Stato')) ?>">
                            <span class="badge ip-status <?= esc($expenseStatus['class'], 'attr') ?>"><?= esc($expenseStatus['label']) ?></span>
                            <?php
                            // Il magazzino è il secondo stato della spesa, accanto al
                            // pagamento: stava sotto il numero, insieme a un «XML»
                            // che quasi ogni riga ripeteva e che non diceva nulla di
                            // nuovo (l'anteprima è nel menu della riga). Righe che
                            // nessun abbinamento riconosce: senza questo segno il
                            // carico si fermerebbe in silenzio.
                            $pendingLines = (int) ($expense['expense_stock_pending'] ?? 0);
                            ?>
                            <?php if ($pendingLines > 0): ?>
                                <a class="ip-expense-stock" href="<?= site_url('stock/receive/' . (int) $expense['expense_id']) ?>"
                                   data-bs-toggle="tooltip" title="<?= esc(sprintf(trans('stock_pending_title', '', 'Righe da abbinare: %d'), $pendingLines), 'attr') ?>">
                                    <i class="fa fa-solid fa-cubes" aria-hidden="true"></i><?= esc(trans('stock_pending_filter', '', 'Da caricare')) ?>
                                </a>
                            <?php endif; ?>
                            <?php if (in_array((int) $expense['expense_id'], $self_invoice_expense_ids ?? [], true)): ?>
                                <?php /* L'IVA della spesa resta a zero perché è autoliquidata: il segno dice che sta nell'autofattura collegata, così non sembra mancante. */ ?>
                                <a class="badge text-bg-secondary" href="<?= site_url('self_invoices/form/' . (int) $expense['expense_id']) ?>"
                                   data-bs-toggle="tooltip" title="<?= esc(trans('expense_self_invoice_title', '', 'Autofattura in inversione contabile collegata: l\'IVA è a debito e a credito nei registri, non è un costo della spesa'), 'attr') ?>"><?= esc(trans('self_invoice', '', 'Autofattura')) ?></a>
                            <?php endif; ?>
                        </td>
                        <?php
                        // Categoria prima del fornitore: il fornitore prende lo
                        // spazio che avanza (nome su una riga con «…»), e dopo
                        // di lui la categoria, quasi sempre «—», restava sola
                        // in fondo a un vuoto largo mezza tabella. Così il
                        // vuoto cade prima delle cifre, allineate a destra.
                        ?>
                        <td class="ip-hide-on-mobile ip-col-secondary" data-label="<?= esc(trans('category', '', 'Categoria')) ?>"><?= esc($expense['expense_category_name'] ?? '—') ?><?php if (!empty($expense['expense_category_name']) && db_bool($expense['expense_category_auto'] ?? false)): ?>
                            <?php /* Messa dall'app (fornitore o ultima usata): resta segnata finché qualcuno non salva la spesa. */ ?>
                            <span class="badge text-bg-secondary" title="<?= esc(trans('expense_category_auto', '', 'Categoria assegnata in automatico: salva la spesa per confermarla'), 'attr') ?>">auto</span>
                        <?php endif; ?></td>
                        <td class="ip-col-client" data-cell="client" data-label="<?= esc(trans('supplier', '', 'Fornitore')) ?>">
                            <span class="ip-cell-line" title="<?= esc($expense['supplier_name'], 'attr') ?>"><?= esc($expense['supplier_name']) ?></span>
                            <?php if (!empty($expense['supplier_vat'])): ?>
                                <small class="ip-cell-line text-muted"><?= esc($expense['supplier_vat']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="amount ip-hide-on-mobile ip-col-secondary" data-label="<?= esc(trans('subtotal', '', 'Imponibile')) ?>"><?= format_currency($expense['expense_amount']) ?></td>
                        <td class="amount d-none d-xxl-table-cell" data-label="<?= esc(trans('vat', '', 'IVA')) ?>"><?= format_currency($expense['expense_tax']) ?></td>
                        <td class="amount" data-cell="amount" data-label="<?= esc(trans('total', '', 'Totale')) ?>"><?= format_currency($expense['expense_total']) ?></td>
                        <?php
                        // Il residuo si mostra con il proprio segno: su una
                        // nota di credito ricevuta è negativo (rimborso
                        // ancora da incassare) e con il vecchio "$open > 0"
                        // spariva dietro un trattino, come se fosse saldata.
                        ?>
                        <td class="amount" data-cell="balance" data-label="<?= esc(trans('balance_to_pay', '', 'Da pagare')) ?>"><?= round($open, 2) != 0.0 ? format_currency($open) : '—' ?></td>
                        <td data-cell="menu" data-label="<?= esc(trans('options', '', 'Opzioni')) ?>">
                            <div class="options btn-group">
                                <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                                    <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options', '', 'Opzioni') ?>
                                </button>
                                <ul class="dropdown-menu">
                                    <?php if (($expense['expense_source'] ?? '') === 'xml'): ?>
                                        <li><a href="<?= site_url('expenses/preview_xml/' . (int) $expense['expense_id']) ?>">
                                            <i class="fa fa-regular fa-file-code fa-margin" aria-hidden="true"></i> <?= trans('xml_preview', '', 'Anteprima fattura elettronica') ?></a></li>
                                    <?php endif; ?>
                                    <li><a href="<?= site_url('expenses/form/' . (int) $expense['expense_id']) ?>">
                                        <i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit', '', 'Modifica') ?></a></li>
                                    <li>
                                        <form action="<?= site_url('expenses/delete/' . (int) $expense['expense_id']) ?>" method="POST">
                                            <?= csrf_field() ?>
                                            <button type="button" class="dropdown-button" data-bs-toggle="confirm"
                                                    data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                                    data-confirm-body="<?= esc(trans('delete_record_warning', '', 'Eliminare la spesa?'), 'attr') ?>"
                                                    data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1">
                                                <i class="fa fa-solid fa-trash-can fa-margin" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?>
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($expenses)): ?>
                    <?= $this->include('layout/empty_row', [
                        'colspan'   => 11,
                        'message'   => trans('no_expenses', '', 'Nessuna spesa nel periodo.'),
                        'icon'      => 'fa-solid fa-shopping-cart',
                        'filters'   => $filtriAttivi,
                        'clear_url' => $azzeraFiltri,
                        // Due strade: creare la spesa a mano o importare le
                        // fatture ricevute. Il pulsante dei filtri, quando
                        // serve, viene prima di queste.
                        'actions'   => [
                            [
                                'url'   => site_url('expenses/form'),
                                'label' => trans('add_expense', '', 'Nuova spesa'),
                                'icon'  => 'fa-solid fa-plus',
                            ],
                            [
                                'url'   => site_url('expenses/import'),
                                'label' => trans('import_xml', '', 'Importa XML'),
                                'icon'  => 'fa-solid fa-upload',
                            ],
                        ],
                    ]) ?>
                <?php endif; ?>
                </tbody>

                <?php
                /* Stesso piede della lista fatture: con l'elenco vuoto non
                   stampa nulla (il partial esce quando count è 0). */
                ?>
                <?= $this->include('layout/list_totals', [
                    'totals'        => $period_totals ?? [],
                    'balance_label' => trans('balance_to_pay', '', 'Da pagare'),
                    // Selezione, data, numero, stato, categoria, fornitore.
                    'label_colspan' => 6,
                    // "Categoria" (dentro le 6) e "Imponibile" sono colonne
                    // secondarie: il piede deve sparire con loro.
                    'secondary_before' => 1,
                    'net_secondary'    => true,
                ]) ?>
            </table>
        </div>
        </div>

        <?php /* Righe per pagina, esportazione e pagine in un solo piè di
                 card, come fatture e clienti: con l'elenco vuoto il partial
                 non stampa nulla. */ ?>
        <?= $this->include('layout/pager_footer', [
            'group'  => 'ip_expenses',
            'export' => [
                [
                    // Tutti i filtri della lista, Stato e Magazzino compresi, e
                    // l'ordinamento scelto: il file deve contenere le righe che
                    // si vedono, nello stesso ordine.
                    'url'   => \App\Libraries\ListSort::conOrdine(site_url('exports/expenses') . $periodBase . ($paid !== '' ? '&paid=' . $paid : '') . $stockQuery),
                    'label' => trans('export_expenses_xls', '', 'Spese in XLS'),
                    'icon'  => 'fa-solid fa-file-excel',
                ],
            ],
        ]) ?>
    </div>
</div>

<?= $this->endSection() ?>
