<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
use App\Services\VatService;

$title = $side === 'sales'
    ? trans('vat_register_sales', '', 'Registro vendite')
    : trans('vat_register_purchases', '', 'Registro acquisti');
$this->setVar('pageTitle', $title);
$base    = 'vat/register/' . $side . '?year=' . $year;
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('vat?year=' . $year) . '">'
    . '<i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i> ' . trans('vat_settlement', '', 'Liquidazione IVA') . '</a>'
    . '<a class="btn btn-sm btn-secondary" data-no-pjax href="' . site_url($base . '&period=' . $index . '&format=csv') . '">'
    . '<i class="fa fa-solid fa-download" aria-hidden="true"></i> ' . trans('export_csv', '', 'CSV') . '</a>';
$monthNames = \App\Services\FinanceService::monthNames(service('request')->getLocale());
$taxable    = array_sum(array_column($rows, 'taxable'));
$tax        = array_sum(array_column($rows, 'tax'));
?>
<?= $this->include('layout/headerbar', ['title' => $title . ' · ' . $year, 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <nav class="index-options ip-vat-periods" aria-label="<?= esc(trans('period', '', 'Periodo'), 'attr') ?>">
        <a class="btn btn-sm <?= $index === 0 ? 'btn-primary' : 'btn-secondary' ?>" href="<?= site_url($base) ?>"><?= trans('all_year', '', 'Tutto l\'anno') ?></a>
        <?php foreach ($periods as $period): ?>
            <a class="btn btn-sm <?= $index === $period['index'] ? 'btn-primary' : 'btn-secondary' ?>" href="<?= site_url($base . '&period=' . $period['index']) ?>">
                <?= esc($periodicity === VatService::QUARTERLY ? 'T' . $period['index'] : mb_substr(ucfirst((string) ($monthNames[$period['index']] ?? $period['index'])), 0, 3)) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($rows === []): ?>
        <div class="empty-state card">
            <div class="card-body empty-body">
                <i class="fa fa-solid fa-check-circle empty-state-icon" aria-hidden="true"></i>
                <p class="empty-state-text"><?= trans('vat_register_empty', '', 'Nessun documento nel periodo.') ?></p>
            </div>
        </div>
    <?php else: ?>
        <div class="card ip-table-card">
            <div class="card-header ip-table-card-header">
                <div class="ip-table-card-title">
                    <span class="card-header-icon"><i class="fa fa-solid fa-percent" aria-hidden="true"></i></span>
                    <span class="ip-table-card-label"><?= esc($title) ?></span>
                </div>
                <span class="ip-table-card-label">
                    <?= trans('taxable', '', 'Imponibile') ?> <?= format_currency($taxable) ?>
                    · <?= trans('vat', '', 'IVA') ?> <?= format_currency($tax) ?>
                    <?php if ($side === 'purchases'): ?>
                        · <?= trans('vat_deductible', '', 'IVA detraibile') ?> <?= format_currency(array_sum(array_column($rows, 'deductible'))) ?>
                    <?php endif; ?>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse">
                    <thead>
                    <tr>
                        <th scope="col"><?= trans('date', '', 'Data') ?></th>
                        <th scope="col"><?= trans('number', '', 'Numero') ?></th>
                        <th scope="col"><?= $side === 'sales' ? trans('client', '', 'Cliente') : trans('supplier', '', 'Fornitore') ?></th>
                        <?php if ($side === 'sales'): ?>
                            <th scope="col" class="text-end"><?= trans('vat_rate', '', 'Aliquota') ?></th>
                        <?php endif; ?>
                        <th scope="col" class="text-end"><?= trans('taxable', '', 'Imponibile') ?></th>
                        <th scope="col" class="text-end"><?= trans('vat', '', 'IVA') ?></th>
                        <?php if ($side === 'purchases'): ?>
                            <th scope="col" class="text-end"><?= trans('vat_deductible', '', 'IVA detraibile') ?></th>
                        <?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="<?= esc(trans('date', '', 'Data'), 'attr') ?>" class="text-nowrap"><?= esc(date_from_mysql($row['date'])) ?></td>
                            <td data-label="<?= esc(trans('number', '', 'Numero'), 'attr') ?>">
                                <a href="<?= site_url((!empty($row['self']) ? 'self_invoices/form/' : ($side === 'sales' ? 'invoices/view/' : 'expenses/form/')) . $row['id']) ?>"><?= esc($row['number'] ?: '#' . $row['id']) ?></a>
                            </td>
                            <td data-label="<?= esc($side === 'sales' ? trans('client', '', 'Cliente') : trans('supplier', '', 'Fornitore'), 'attr') ?>"><?= esc($row['party']) ?></td>
                            <?php if ($side === 'sales'): ?>
                                <td data-label="<?= esc(trans('vat_rate', '', 'Aliquota'), 'attr') ?>" class="text-end">
                                    <?= $row['rate'] === null ? '—' : esc(format_amount($row['rate']) . '%') ?>
                                    <?= $row['natura'] ? esc($row['natura']) : '' ?>
                                    <?php if ($row['regime'] !== 'ordinaria'): ?>
                                        <p class="ip-number-help"><?= $row['regime'] === 'split' ? trans('split_payment', '', 'Scissione dei pagamenti') : trans('vat_deferred', '', 'Esigibilità differita') ?></p>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td data-label="<?= esc(trans('taxable', '', 'Imponibile'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['taxable']) ?></td>
                            <td data-label="<?= esc(trans('vat', '', 'IVA'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['tax']) ?></td>
                            <?php if ($side === 'purchases'): ?>
                                <td data-label="<?= esc(trans('vat_deductible', '', 'IVA detraibile'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['deductible']) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
