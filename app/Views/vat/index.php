<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
use App\Services\VatService;

$this->setVar('pageTitle', trans('vat_settlement', '', 'Liquidazione IVA'));
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('vat/register/sales?year=' . $year) . '">'
    . '<i class="fa fa-regular fa-file-text" aria-hidden="true"></i> ' . trans('vat_register_sales', '', 'Registro vendite') . '</a>'
    . '<a class="btn btn-sm btn-secondary" href="' . site_url('vat/register/purchases?year=' . $year) . '">'
    . '<i class="fa fa-regular fa-file-text" aria-hidden="true"></i> ' . trans('vat_register_purchases', '', 'Registro acquisti') . '</a>';
$monthNames = \App\Services\FinanceService::monthNames(service('request')->getLocale());
?>
<?= $this->include('layout/headerbar', ['title' => trans('vat_settlement', '', 'Liquidazione IVA') . ' · ' . $year, 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <?php if ($forfettario): ?>
        <div class="alert alert-warning small">
            <i class="fa fa-solid fa-exclamation-triangle" aria-hidden="true"></i>
            <?= trans('vat_flat_notice', '', 'L\'azienda attiva è in regime forfettario: non addebita IVA e non fa liquidazioni.') ?>
        </div>
    <?php endif; ?>

    <div class="alert alert-info small">
        <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
        <?= trans('vat_help', '', 'Riepilogo gestionale: vendite per data di emissione, acquisti per data del documento. Non calcola acconto di dicembre, pro rata e IVA per cassa.') ?>
    </div>

    <div class="card"><div class="card-body">
        <form method="POST" action="<?= site_url('vat/save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="year" value="<?= (int) $year ?>">
            <div class="ip-doc-grid">
                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="periodicity"><?= trans('vat_periodicity', '', 'Periodicità') ?></label>
                    <select name="periodicity" id="periodicity" class="form-control simple-select" data-minimum-results-for-search="Infinity">
                        <option value="<?= VatService::MONTHLY ?>" <?= $periodicity === VatService::MONTHLY ? 'selected' : '' ?>><?= trans('monthly', '', 'Mensile') ?></option>
                        <option value="<?= VatService::QUARTERLY ?>" <?= $periodicity === VatService::QUARTERLY ? 'selected' : '' ?>><?= trans('quarterly', '', 'Trimestrale') ?></option>
                    </select>
                </div>
                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="opening_credit"><?= esc(sprintf(trans('vat_opening_credit', '', 'Credito IVA dal %d'), $year - 1)) ?></label>
                    <div class="ip-field-row ip-inline-field">
                        <input type="text" inputmode="decimal" name="opening_credit" id="opening_credit" class="form-control" value="<?= esc(format_amount($opening)) ?>">
                        <button type="submit" class="btn btn-success"><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('save', '', 'Salva') ?></button>
                    </div>
                </div>
            </div>
        </form>
    </div></div>
        <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="card-header-icon"><i class="fa fa-solid fa-percent" aria-hidden="true"></i></span>
                <span class="ip-table-card-label"><?= trans('vat_settlement', '', 'Liquidazione IVA') ?></span>
            </div>
        </div>
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse">
                <thead>
                <tr>
                    <th scope="col"><?= trans('period', '', 'Periodo') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('vat_debit', '', 'IVA a debito') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('vat_deductible', '', 'IVA detraibile') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('vat_carried', '', 'Riporti') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('vat_payable', '', 'Da versare') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('vat_credit_left', '', 'A credito') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('due_date', '', 'Scadenza') ?></th>
                    <th scope="col">F24</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($periods as $row): ?>
                    <?php
                    $name = $periodicity === VatService::QUARTERLY
                        ? sprintf(trans('quarter_n', '', '%d° trimestre'), $row['index'])
                        : $monthNames[$row['index']] ?? $row['label'];
                    $carried = $row['previous_debt'] - $row['previous_credit'];
                    ?>
                    <tr>
                        <td data-label="<?= esc(trans('period', '', 'Periodo'), 'attr') ?>"><a href="<?= site_url('vat/register/sales?year=' . $year . '&period=' . $row['index']) ?>"><?= esc(ucfirst((string) $name)) ?></a></td>
                        <td data-label="<?= esc(trans('vat_debit', '', 'IVA a debito'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['debit']) ?></td>
                        <td data-label="<?= esc(trans('vat_deductible', '', 'IVA detraibile'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['credit']) ?></td>
                        <td data-label="<?= esc(trans('vat_carried', '', 'Riporti'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($carried) ?></td>
                        <td data-label="<?= esc(trans('vat_payable', '', 'Da versare'), 'attr') ?>" class="text-end text-nowrap">
                            <?= format_currency($row['payable']) ?>
                            <?php if ($row['interest'] > 0): ?>
                                <p class="ip-number-help"><?= esc(sprintf(trans('vat_interest_included', '', 'interessi 1%%: %s'), format_currency($row['interest']))) ?></p>
                            <?php elseif ($row['debt_carried'] > 0): ?>
                                <p class="ip-number-help"><?= trans('vat_below_minimum', '', 'sotto il minimo: si riporta') ?></p>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?= esc(trans('vat_credit_left', '', 'A credito'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['credit_carried']) ?></td>
                        <td data-label="<?= esc(trans('due_date', '', 'Scadenza'), 'attr') ?>" class="text-end text-nowrap"><?= esc(date_from_mysql($row['deadline'])) ?></td>
                        <td data-label="F24">
                            <?php if (isset($f24[$row['label']])): ?>
                                <a href="<?= site_url('f24/form/' . (int) $f24[$row['label']]['f24_id']) ?>">
                                    <?= empty($f24[$row['label']]['f24_paid_date']) ? trans('f24_registered', '', 'Delega registrata') : trans('paid', '', 'Pagato') ?>
                                </a>
                            <?php elseif ($row['payable'] > 0 && !$forfettario): ?>
                                <a class="btn btn-sm btn-secondary" title="<?= esc(trans('tax_code_f24', '', 'Codice tributo') . ' ' . $row['tax_code'], 'attr') ?>"
                                   href="<?= site_url('f24/form') ?>?amount=<?= number_format($row['payable'], 2, '.', '') ?>&amp;period=<?= rawurlencode($row['label']) ?>&amp;due=<?= esc($row['deadline'], 'url') ?>">
                                    <?= esc($row['tax_code']) ?> <i class="fa fa-solid fa-building-columns" aria-hidden="true"></i>
                                </a>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
</div>
<?= $this->endSection() ?>
