<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php $this->setVar('pageTitle', trans('payments')); ?>
<?php
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('payments/form') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('enter_payment') . '</a>';

// Un solo gruppo: il metodo di pagamento. È l'unico taglio che una lista di
// incassi ha davvero (un pagamento non ha uno stato da cambiare: o c'è o non
// c'è), e sta nella testata come lo stato delle altre liste. La prima voce è il
// «Tutti» che equivale a nessun filtro, così si torna all'elenco completo senza
// dover ricordare che un filtro si spegne ricliccandolo.
$methodId = (int) ($payment_method_id ?? 0);
// Colonna e verso correnti vanno anche nei link del metodo: senza, aver
// ordinato per importo e poi scelto «Bonifico» riportava l'elenco all'ordine
// per data (vedi ListSort::conOrdine).
$ordine = ['sort' => (string) ($sort ?? ''), 'dir' => (string) ($dir ?? '')];

$methodButtons = [[
    'url'    => \App\Libraries\ListSort::conOrdine(site_url('payments'), $ordine),
    'label'  => trans('all', '', 'Tutti'),
    'active' => $methodId === 0,
]];

foreach ($payment_methods ?? [] as $method) {
    $id = (int) ($method['payment_method_id'] ?? 0);

    $methodButtons[] = [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('payments/method/' . $id), $ordine),
        'label'  => (string) ($method['payment_method_name'] ?? ''),
        'active' => $methodId === $id,
    ];
}

$filterGroups = [
    [
        'label'   => trans('payment_method', '', 'Metodo'),
        'buttons' => $methodButtons,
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
               cioè quanto è entrato, con il numero dei pagamenti come contesto.
               Il totale segue il filtro del metodo, non la pagina corrente. */
            $paymentsCount = isset($pager) ? (int) $pager->getTotal('ip_payments') : count($payments);
            ?>
            <div class="ip-table-card-title ip-payments-summary">
                <span class="ip-table-card-label"><?= esc(trans('payments_total_received', '', 'Incassato')) ?>
                    <strong class="amount"><?= format_currency($payments_total ?? 0) ?></strong></span>
                <span class="ip-table-card-count"><?= esc(sprintf(trans('payments_count', '', '%d pagamenti'), $paymentsCount)) ?></span>
            </div>
            <?php
            /* Metodo di pagamento come menu nella testata, come i filtri delle
               altre liste: il valore scelto si legge sul pulsante e la casella
               «Cerca» della card non c'è più — era la seconda ricerca della
               pagina, dopo quella globale in topbar, che i pagamenti li trova
               già. Sul telefono il menu sta chiuso dietro «Filtra». */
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
                <tr class="empty-row">
                    <td colspan="7">
                        <i class="fa fa-solid fa-money-bill-1 empty-icon" aria-hidden="true"></i>
                        <?= trans('no_records') ?>
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    </div>
    <?= $this->include('layout/pager_footer', ['group' => 'ip_payments']) ?>
    </div>
</div>

<?= $this->endSection() ?>