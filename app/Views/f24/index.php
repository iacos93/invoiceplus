<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$this->setVar('pageTitle', 'F24');
$actions = '<div class="ip-header-actions">'
    . '<a class="btn btn-sm btn-secondary" href="' . site_url('f24/import') . '"><i class="fa fa-solid fa-upload" aria-hidden="true"></i> ' . trans('import_f24_receipts', '', 'Importa quietanze') . '</a>'
    . '<a class="btn btn-sm btn-primary" href="' . site_url('f24/form') . '"><i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('new_f24', '', 'Nuovo F24') . '</a>'
    . '</div>';
$filterGroups = [
    \App\Libraries\ListFilters::gruppo(
        trans('status', '', 'Stato'),
        'state',
        ['open' => trans('unpaid', '', 'Da pagare'), 'paid' => trans('paid', '', 'Pagati')],
        (string) ($state ?? ''),
        site_url('f24'),
        trans('all', '', 'Tutti')
    ),
];
?>
<?= $this->include('layout/headerbar', ['title' => 'F24', 'actions' => $actions]) ?>

<div id="content" class="table-content">
    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label">F24</span>
                <span class="badge text-bg-secondary"><?= count($items) ?></span>
            </div>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>
        <?= \App\Libraries\ListSort::select(['due' => trans('due_date', '', 'Scadenza'), 'period' => trans('period', '', 'Periodo'), 'amount' => trans('amount', '', 'Importo'), 'paid' => trans('paid_on', '', 'Pagato il')], $sort, $dir, current_url()) ?>
        <div class="table-responsive">
            <table class="table table-hover ip-clickable-rows ip-table-card-collapse">
                <thead><tr>
                    <?= \App\Libraries\ListSort::th('due', trans('due_date', '', 'Scadenza'), $sort, $dir, current_url()) ?>
                    <?= \App\Libraries\ListSort::th('period', trans('period', '', 'Periodo'), $sort, $dir, current_url()) ?>
                    <th scope="col" class="text-end"><?= trans('f24_line_debit', '', 'A debito') ?></th>
                    <th scope="col" class="text-end"><?= trans('f24_line_credit', '', 'A credito') ?></th>
                    <?= \App\Libraries\ListSort::th('amount', trans('amount', '', 'Importo'), $sort, $dir, current_url(), 'amount') ?>
                    <?= \App\Libraries\ListSort::th('paid', trans('paid_on', '', 'Pagato il'), $sort, $dir, current_url()) ?>
                    <th scope="col"><?= trans('f24_documents', '', 'Documenti') ?></th>
                    <th scope="col"><?= trans('options', '', 'Opzioni') ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($items as $f): ?>
                    <tr>
                        <?php // Scheda mobile: scadenza e importo in alto, periodo
                              // sotto, stato del versamento a destra; modello e
                              // opzioni restano nella vista tabellare. ?>
                        <td data-cell="number"><?= esc(date_from_mysql($f['f24_due_date'])) ?></td>
                        <td data-cell="client"><?= esc($f['f24_period'] ?: '—') ?></td>
                        <?php /* Debito e credito sono i totali delle righe tributi
                                 della delega: senza righe non c'è niente da
                                 ripartire, e la cella resta il tratto come per
                                 i documenti assenti. Su telefono spariscono
                                 come i documenti: il dettaglio sta nella scheda. */ ?>
                        <td class="amount ip-hide-on-mobile"><?= (float) ($f['f24_debit_total'] ?? 0) > 0 ? format_currency($f['f24_debit_total']) : '<span class="text-muted">—</span>' ?></td>
                        <td class="amount ip-hide-on-mobile"><?= (float) ($f['f24_credit_total'] ?? 0) > 0 ? format_currency($f['f24_credit_total']) : '<span class="text-muted">—</span>' ?></td>
                        <td class="amount" data-cell="amount"><?= format_currency($f['f24_amount']) ?></td>
                        <td data-cell="status">
                            <?php if (!empty($f['f24_paid_date'])): ?>
                                <span class="badge ip-status text-bg-success"><?= esc(date_from_mysql($f['f24_paid_date'])) ?></span>
                            <?php else: ?>
                                <span class="badge ip-status text-bg-warning"><?= trans('unpaid', '', 'Da pagare') ?></span>
                                <?php /* «Da pagare» non dice se è tardi: i giorni di
                                         ritardo si calcolano dalla scadenza passata,
                                         e il giorno stesso della scadenza non conta. */ ?>
                                <?php $late = \App\Services\F24Overdue::daysLate((string) $f['f24_due_date'], false, (string) ($today ?? date('Y-m-d'))); ?>
                                <?php if ($late !== null): ?>
                                    <span class="badge ip-status text-bg-danger"><?= esc($late === 1 ? trans('f24_overdue_day', '', '1 giorno di ritardo') : sprintf(trans('f24_overdue_days', '', '%d giorni di ritardo'), $late)) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="ip-hide-on-mobile">
                            <?php
                            /* Scarica e «apri nel browser» sono due comandi
                               indipendenti dello stesso documento: dentro un
                               .btn-group gli angoli si univano e i due pulsanti
                               sembravano le parti di un comando solo. Stanno in
                               fila col passo dei comandi affiancati e ognuno è
                               un quadrato di sola icona. */
                            $documenti = [];
                            if (!empty($f['f24_file'])) {
                                $documenti[] = [
                                    'scarica' => 'f24/download/' . (int) $f['f24_id'],
                                    'apri'    => 'f24/view/' . (int) $f['f24_id'],
                                    'icona'   => 'fa-download',
                                    'label'   => trans('f24_file_label', '', 'Modello (PDF)'),
                                ];
                            }
                            if (!empty($f['f24_receipt_file'])) {
                                $documenti[] = [
                                    'scarica' => 'f24/receipt/' . (int) $f['f24_id'],
                                    'apri'    => 'f24/receipt/view/' . (int) $f['f24_id'],
                                    'icona'   => 'fa-receipt',
                                    'label'   => trans('f24_receipt', '', 'Quietanza'),
                                ];
                            }
                            ?>
                            <?php if ($documenti === []): ?>
                                <span class="text-muted">—</span>
                            <?php else: ?>
                                <div class="ip-doc-actions">
                                    <?php foreach ($documenti as $documento): ?>
                                        <?php $scaricaTesto = trans('f24_download_document', '', 'Scarica') . ' — ' . $documento['label']; ?>
                                        <?php $apriTesto = trans('f24_view_document', '', 'Visualizza nel browser') . ' — ' . $documento['label']; ?>
                                        <a class="btn btn-sm btn-secondary ip-doc-icon" href="<?= site_url($documento['scarica']) ?>" data-no-row-click data-no-pjax data-no-skeleton data-bs-toggle="tooltip" title="<?= esc($scaricaTesto, 'attr') ?>" aria-label="<?= esc($scaricaTesto, 'attr') ?>"><i class="fa fa-solid <?= esc($documento['icona'], 'attr') ?>" aria-hidden="true"></i></a>
                                        <a class="btn btn-sm btn-secondary ip-doc-icon" href="<?= site_url($documento['apri']) ?>" data-no-row-click target="_blank" rel="noopener" data-bs-toggle="tooltip" title="<?= esc($apriTesto, 'attr') ?>" aria-label="<?= esc($apriTesto, 'attr') ?>"><i class="fa fa-solid fa-eye" aria-hidden="true"></i></a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="ip-hide-on-mobile">
                            <div class="options btn-group">
                                <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                                    <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options', '', 'Opzioni') ?>
                                </button>
                                <ul class="dropdown-menu">
                                    <li><a href="<?= site_url('f24/form/' . (int) $f['f24_id']) ?>"><i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit', '', 'Modifica') ?></a></li>
                                    <li><form action="<?= site_url('f24/delete/' . (int) $f['f24_id']) ?>" method="POST"><?= csrf_field() ?>
                                        <button type="button" class="dropdown-button" data-bs-toggle="confirm"
                                                data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                                data-confirm-body="<?= esc(trans('delete_record_warning', '', 'Eliminare l\'F24?'), 'attr') ?>"
                                                data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1">
                                            <i class="fa fa-solid fa-trash-can fa-margin" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?></button></form></li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($items)): ?>
                    <?= $this->include('layout/empty_row', [
                        'colspan'   => 8,
                        'icon'      => 'fa-solid fa-university',
                        'message'   => trans('no_f24', '', 'Nessun F24 registrato.'),
                        'cta_url'   => site_url('f24/form'),
                        'cta_label' => trans('new_f24', '', 'Nuovo F24'),
                    ]) ?>
                <?php endif; ?>
                </tbody>
                <?php
                /* Quanto pesano le deleghe che si stanno guardando, e quanto
                   resta da versare. Il controller calcolava già i due importi
                   ma la pagina non li mostrava: l'elenco diceva riga per riga
                   e non rispondeva alla domanda per cui lo si apre. Il saldo
                   compare solo quando è diverso dal totale: con il filtro
                   "Da pagare" le due cifre coinciderebbero, con "Pagati"
                   sarebbe uno zero inutile. */
                if (!empty($items)):
                    $f24Total = (float) ($period_totals['total'] ?? 0);
                    $f24Open  = (float) ($period_totals['balance'] ?? 0);
                    // Il saldo si mostra solo se c'è davvero qualcosa da
                    // versare e non coincide già con il totale: con "Da
                    // pagare" le due righe direbbero lo stesso numero, con
                    // "Pagati" l'ultima sarebbe uno zero.
                    $showOpen = $f24Open > 0.005 && abs($f24Open - $f24Total) >= 0.005;
                ?>
                <?php
                /* Il conteggio delle scadute sta accanto al saldo, non solo sulle
                   righe: una cifra da versare senza sapere quante sono in ritardo
                   non risponde alla domanda per cui si apre la pagina. Il badge
                   va sulla riga «Da pagare» quando c'è, sennò sul totale, per non
                   ripeterlo due volte. */
                $lateCount = (int) ($period_totals['overdue']['count'] ?? 0);
                $lateBadge = static function () use ($lateCount): string {
                    if ($lateCount < 1) {
                        return '';
                    }

                    $testo = $lateCount === 1
                        ? trans('f24_overdue_one', '', '1 scaduta')
                        : sprintf(trans('f24_overdue_count', '', '%d scadute'), $lateCount);

                    // ip-status: è il timbro dell'app, con la tinta di sfondo
                    // del tema. Un .badge nudo resta trasparente e il rosso su
                    // grigio scende sotto il contrasto minimo.
                    return '<span class="badge ip-status text-bg-danger">' . esc($testo) . '</span>';
                };
                ?>
                <?php /* Il piè segue le celle: senza righe tributi in nessuna
                         delega mostrava «0,00 €» sotto una colonna di tratti,
                         come se si fosse versato e compensato zero. */ ?>
                <?php $lineTotal = static fn (float $v): string => $v > 0 ? format_currency($v) : '<span class="text-muted">—</span>'; ?>
                <tfoot class="ip-list-totals">
                    <tr class="ip-list-totals__row<?= $showOpen ? '' : ' ip-list-totals__row--grand' ?>">
                        <th colspan="2" scope="row" class="ip-list-totals__label"><?= trans('total', '', 'Totale') ?><?php if (!$showOpen): ?> <?= $lateBadge() ?><?php endif; ?></th>
                        <td class="amount ip-list-totals__value ip-hide-on-mobile" data-label="<?= esc(trans('f24_line_debit', '', 'A debito'), 'attr') ?>"><?= $lineTotal((float) ($period_totals['debit'] ?? 0)) ?></td>
                        <td class="amount ip-list-totals__value ip-hide-on-mobile" data-label="<?= esc(trans('f24_line_credit', '', 'A credito'), 'attr') ?>"><?= $lineTotal((float) ($period_totals['credit'] ?? 0)) ?></td>
                        <td class="amount ip-list-totals__value"><?= format_currency($f24Total) ?></td>
                        <td></td><td></td><td></td>
                    </tr>
                    <?php if ($showOpen): ?>
                        <tr class="ip-list-totals__row ip-list-totals__row--grand">
                            <th colspan="2" scope="row" class="ip-list-totals__label"><?= trans('unpaid', '', 'Da pagare') ?> <?= $lateBadge() ?></th>
                            <td class="amount ip-list-totals__value ip-hide-on-mobile" data-label="<?= esc(trans('f24_line_debit', '', 'A debito'), 'attr') ?>"></td>
                            <td class="amount ip-list-totals__value ip-hide-on-mobile" data-label="<?= esc(trans('f24_line_credit', '', 'A credito'), 'attr') ?>"></td>
                            <td class="amount ip-list-totals__value"><?= format_currency($f24Open) ?></td>
                            <td></td><td></td><td></td>
                        </tr>
                    <?php endif; ?>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
