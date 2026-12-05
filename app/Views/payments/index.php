<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php $this->setVar('pageTitle', trans('payments')); ?>
<?php
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('payments/form') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('enter_payment') . '</a>';

// Tre gruppi: metodo, anno, mese. Il metodo è l'unico taglio che la lista
// aveva; anno e mese rispondono alla domanda vera di una pagina di incassi,
// «quanto è entrato a novembre». Ogni gruppo ha come prima voce il «Tutti» che
// equivale a nessun filtro, così si torna all'elenco completo senza dover
// ricordare che un filtro si spegne ricliccandolo.
$methodId = (int) ($payment_method_id ?? 0);
$year     = (int) ($year ?? 0);
$months   = array_values(array_filter(
    array_map('intval', (array) ($months ?? [])),
    static fn (int $mese): bool => $mese >= 1 && $mese <= 12
));

// Un solo compositore per gli indirizzi dei menu: metodo nel percorso, periodo
// nella query, ordinamento in coda. Ogni voce cambia una scelta e lascia
// stare le altre — scegliere «novembre» dopo aver scelto «Bonifico» non deve
// riportare la lista a tutti i metodi, né perdere l'ordine per importo.
$urlFor = static function (int $id, int $anno, array $mesi): string {
    $base = $id > 0 ? site_url('payments/method/' . $id) : site_url('payments');

    return \App\Libraries\ListSort::conOrdine(\App\Libraries\PeriodFilter::url($base, $anno, $mesi));
};

$methodButtons = [[
    'url'    => $urlFor(0, $year, $months),
    'label'  => trans('all', '', 'Tutti'),
    'active' => $methodId === 0,
]];

foreach ($payment_methods ?? [] as $method) {
    $id = (int) ($method['payment_method_id'] ?? 0);

    $methodButtons[] = [
        'url'    => $urlFor($id, $year, $months),
        'label'  => (string) ($method['payment_method_name'] ?? ''),
        'active' => $methodId === $id,
    ];
}

$yearButtons = [[
    'url'    => $urlFor($methodId, 0, $months),
    'label'  => trans('all_years', '', 'tutti gli anni'),
    'active' => $year === 0,
]];

foreach ($payment_years ?? [] as $anno) {
    $anno = (int) $anno;

    $yearButtons[] = [
        'url'    => $urlFor($methodId, $anno, $months),
        'label'  => (string) $anno,
        'active' => $year === $anno,
    ];
}

$monthButtons = [[
    'url'    => $urlFor($methodId, $year, []),
    'label'  => trans('all_months', '', 'tutti i mesi'),
    'active' => $months === [],
]];

foreach (range(1, 12) as $mese) {
    $monthButtons[] = [
        'url'    => $urlFor($methodId, $year, [$mese]),
        'label'  => month_label((int) mktime(0, 0, 0, $mese, 1, 2000)),
        'active' => in_array($mese, $months, true),
    ];
}

$filterGroups = [
    [
        'label'   => trans('payment_method', '', 'Metodo'),
        'buttons' => $methodButtons,
    ],
    [
        'label'   => trans('year', '', 'Anno'),
        'buttons' => $yearButtons,
    ],
    [
        'label'   => trans('month', '', 'Mese'),
        'buttons' => $monthButtons,
    ],
];
?>
<?= $this->include('layout/headerbar', ['title' => trans('payments'), 'actions' => $actions]) ?>

<div id="content" class="table-content">
    <?php
    /* Azioni di gruppo, come nelle fatture e nelle spese. Il modulo sta fuori
       dalla card e contiene solo la barra: avvolgere la tabella avrebbe
       annidato i moduli di riga già presenti (elimina) e, con la ricerca live,
       la barra verrebbe ridisegnata a ogni filtro perdendo la selezione. */
    ?>
    <form method="POST" action="<?= site_url('payments/bulk') ?>" id="ip-bulk-form" class="ip-bulk">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= esc(current_url(true), 'attr') ?>">

        <div class="ip-bulk-bar" id="ip-bulk-bar" hidden>
            <span class="ip-bulk-bar__count" id="ip-bulk-count"
                  data-template="<?= esc(trans('bulk_selected', '', '%s selezionati'), 'attr') ?>"></span>
            <?= $this->include('layout/bulk_total') ?>

            <?= $this->include('layout/bulk_scope', [
                'total'    => isset($pager) ? (int) $pager->getTotal('ip_payments') : count($payments),
                'visibili' => count($payments),
                'filtri'   => [
                    'year'   => (int) ($year ?? 0),
                    'month'  => $months,
                    'method' => $methodId,
                ],
            ]) ?>
            <div class="ip-bulk-bar__actions">
                <button type="submit" name="bulk_action" value="delete" class="btn btn-sm btn-secondary ip-bulk-bar__danger"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_delete_confirm_payments', '', 'Eliminare i pagamenti selezionati? Il saldo delle fatture viene ricalcolato e, se un incasso era l\'ultimo, la fattura torna "inviata". Il pagamento non si recupera.'), 'attr') ?>"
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
            <?php
            /* Niente secondo titolo «Pagamenti» con icona e pillola: la pagina
               si chiama già così. Al suo posto quello che si viene a cercare,
               cioè quanto è entrato, con il periodo e il numero dei pagamenti
               come contesto. Il totale segue metodo e periodo, non la pagina
               corrente: senza il periodo scritto accanto, «Incassato» su una
               lista filtrata si leggerebbe come il totale dell'archivio. */
            $paymentsCount = isset($pager) ? (int) $pager->getTotal('ip_payments') : count($payments);
            $periodLabel   = \App\Libraries\PeriodFilter::etichetta($year, $months);
            ?>
            <div class="ip-table-card-title ip-payments-summary">
                <span class="ip-table-card-label"><?= esc(trans('payments_total_received', '', 'Incassato')) ?>
                    <strong class="amount"><?= format_currency($payments_total ?? 0) ?></strong></span>
                <span class="ip-table-card-count"><?= esc($periodLabel . ' · ' . sprintf(trans('payments_count', '', '%d pagamenti'), $paymentsCount)) ?></span>
            </div>
            <?php
            /* Metodo, anno e mese come menu nella testata, come i filtri delle
               altre liste: il valore scelto si legge sul pulsante e la casella
               «Cerca» della card non c'è più — era la seconda ricerca della
               pagina, dopo quella globale in topbar, che i pagamenti li trova
               già. Sul telefono i tre menu stanno chiusi dietro «Filtra». */
            ?>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>
    <div id="payments-table-wrap">
    <?= \App\Libraries\ListSort::select(['date' => trans('date'), 'invoice' => trans('invoice'), 'client' => trans('client'), 'amount' => trans('amount'), 'method' => trans('payment_method')], $sort, $dir, current_url()) ?>
    <div class="table-responsive">
        <table class="table table-hover ip-table-card-collapse">
            <thead>
            <tr>
                <th class="ip-bulk-col ip-hide-on-mobile" scope="col">
                    <?php /* La casella sta dentro una <label>: da sola è 16x16,
                             sotto il minimo di 24px per un bersaglio (WCAG 2.5.8).
                             L'etichetta porta l'area cliccabile a 24x24 senza
                             ingrandire il quadratino. */ ?>
                    <label class="ip-bulk-hit">
                        <input type="checkbox" class="form-check-input" id="ip-bulk-all"
                               aria-label="<?= esc(trans('bulk_select_all_payments', '', 'Seleziona tutti i pagamenti in pagina'), 'attr') ?>">
                    </label>
                </th>
                <?= \App\Libraries\ListSort::th('date', trans('date'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('invoice', trans('invoice'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('client', trans('client'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('method', trans('payment_method'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('amount', trans('amount'), $sort, $dir, current_url(), 'amount') ?>
                <th scope="col"><?= trans('options') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($payments as $payment): ?>
                <?php $paymentStatus = payment_status_badge($payment); ?>
                <tr>
                    <td class="ip-bulk-col ip-hide-on-mobile">
                        <label class="ip-bulk-hit">
                            <input type="checkbox" class="form-check-input ip-bulk-check" form="ip-bulk-form"
                                   name="ids[]" value="<?= (int) $payment['payment_id'] ?>"
                                   data-amount="<?= esc(number_format((float) $payment['payment_amount'], 2, '.', ''), 'attr') ?>"
                                   aria-label="<?= esc(trans('bulk_select_row_payments', '', 'Seleziona il pagamento') . ' #' . (int) $payment['payment_id'], 'attr') ?>">
                        </label>
                    </td>
                    <td data-cell="due" data-label="<?= esc(trans('date')) ?>"><?= esc(date_from_mysql($payment['payment_date'])) ?></td>
                    <td data-cell="number" data-label="<?= esc(trans('invoice')) ?>">
                        <a href="<?= site_url('invoices/view/' . $payment['invoice_id']) ?>">
                            <span class="ip-num"><?= esc($payment['invoice_number']) ?></span>
                        </a>
                        <?php
                        /* Lo stato compare solo quando dice qualcosa: «Saldata»
                           su ogni riga era una colonna che non distingueva nulla.
                           Resta l'eccezione (parziale, rimborso) accanto alla
                           fattura a cui si riferisce. */
                        if ($paymentStatus['label'] !== trans('settled', '', 'Saldata')): ?>
                            <span class="badge ip-status <?= esc($paymentStatus['class'], 'attr') ?>"><?= esc($paymentStatus['label']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td data-cell="client" data-label="<?= esc(trans('client')) ?>">
                        <a href="<?= site_url('clients/view/' . $payment['client_id']) ?>">
                            <?= esc(format_client($payment)) ?>
                        </a>
                    </td>
                    <td class="ip-cell-nolabel" data-cell="balance" data-label="<?= esc(trans('payment_method')) ?>"><?= esc($payment['payment_method_name']) ?></td>
                    <td class="amount" data-cell="amount" data-label="<?= esc(trans('amount')) ?>"><?= format_currency($payment['payment_amount']) ?></td>
                    <td data-cell="menu" data-label="<?= esc(trans('options')) ?>">
                        <div class="options btn-group">
                            <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                                <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options') ?>
                            </button>
                            <ul class="dropdown-menu">
                                <li>
                                    <a href="<?= site_url('invoices/view/' . $payment['invoice_id']) ?>">
                                        <i class="fa fa-solid fa-eye fa-margin" aria-hidden="true"></i> <?= trans('view') ?>
                                    </a>
                                </li>
                                <li>
                                    <form action="<?= site_url('payments/delete/' . $payment['payment_id']) ?>" method="POST">
                                        <?= csrf_field() ?>
                                        <button type="button" class="dropdown-button"
                                                data-bs-toggle="confirm" data-confirm-title="<?= esc(trans('confirm', '', 'Conferma')) ?>" data-confirm-body="<?= esc(trans('delete_record_warning')) ?>" data-confirm-ok="<?= esc(trans('delete', '', 'Elimina')) ?>" data-confirm-danger="1">
                                            <i class="fa fa-solid fa-trash-can fa-margin" aria-hidden="true"></i> <?= trans('delete') ?>
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($payments)): ?>
                <?php
                /* Con un periodo scelto la lista vuota dice quale periodo è
                   vuoto e offre la via d'uscita: un mese sbagliato lasciava
                   solo «Nessun record trovato», e per capire che il colpevole
                   era il filtro bisognava tornare al menu. Il collegamento
                   riporta la lista a tutti gli anni e tutti i mesi, tenendo
                   metodo e ordinamento scelti. */
                $periodoScelto = $year > 0 || $months !== [];
                ?>
                <tr class="empty-row">
                    <td colspan="7">
                        <i class="fa fa-solid fa-money-bill-1 empty-icon" aria-hidden="true"></i>
                        <?php if ($periodoScelto): ?>
                            <?= esc(sprintf(trans('payments_none_in_period', '', 'Nessun incasso in %s.'), \App\Libraries\PeriodFilter::etichetta($year, $months))) ?>
                            <div class="empty-actions">
                                <a href="<?= esc($urlFor($methodId, 0, []), 'attr') ?>" class="empty-cta">
                                    <i class="fa fa-solid fa-rotate-left" aria-hidden="true"></i>
                                    <?= esc(trans('payments_clear_period', '', 'Togli il periodo')) ?>
                                </a>
                            </div>
                        <?php else: ?>
                            <?= trans('no_records') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    </div>
    <?php
    /* Esportazione coerente con la lista: metodo e periodo viaggiano
       nell'indirizzo, e il controller rilegge le righe con la stessa query
       della pagina. Con la lista vuota la barra sparisce. */
    $exportMonths = ip_month_query($months);
    $exportQuery  = '?method=' . (int) ($payment_method_id ?? 0) . '&year=' . (int) ($year ?? 0)
                  . ($exportMonths !== [] ? '&' . http_build_query($exportMonths) : '');
    ?>
    <?= $this->include('layout/list_export_bar', [
        'empty' => empty($payments),
        'links' => [
            [
                'url'   => \App\Libraries\ListSort::conOrdine(site_url('exports/payments') . $exportQuery),
                'label' => trans('export_payments_xls', '', 'Pagamenti in XLS'),
                'icon'  => 'fa-solid fa-file-excel',
            ],
        ],
    ]) ?>
    <?= $this->include('layout/pager_footer', ['group' => 'ip_payments']) ?>
    </div>
</div>

<?= $this->endSection() ?>