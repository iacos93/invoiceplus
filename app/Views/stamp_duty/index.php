<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$this->setVar('pageTitle', trans('stamp_duty', '', 'Bollo virtuale'));
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('stamp_duty?year=' . ($year - 1)) . '">'
    . '<i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i> ' . ($year - 1) . '</a>'
    . '<a class="btn btn-sm btn-secondary" href="' . site_url('stamp_duty?year=' . ($year + 1)) . '">'
    . ($year + 1) . ' <i class="fa fa-solid fa-chevron-right" aria-hidden="true"></i></a>';
$total = array_sum(array_column($quarters, 'amount'));
?>
<?= $this->include('layout/headerbar', ['title' => trans('stamp_duty', '', 'Bollo virtuale') . ' · ' . $year, 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <div class="alert alert-info small">
        <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
        <?= trans('stamp_duty_help', '', 'Calcolato sulle fatture emesse nel trimestre, bozze escluse. Fa fede il conteggio in «Fatture e Corrispettivi» dell\'Agenzia delle Entrate, basato sulle date di consegna allo SdI.') ?>
    </div>
        <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="card-header-icon"><i class="fa fa-solid fa-building-columns" aria-hidden="true"></i></span>
                <span class="ip-table-card-label"><?= trans('stamp_duty', '', 'Bollo') ?></span>
            </div>
            <span class="ip-table-card-label"><?= trans('total', '', 'Totale') ?>: <?= format_currency($total) ?></span>
        </div>
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse">
                <thead>
                <tr>
                    <th scope="col"><?= trans('quarter', '', 'Trimestre') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('invoices', '', 'Fatture') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('tax_code_f24', '', 'Codice tributo') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('due_date', '', 'Scadenza') ?></th>
                    <th scope="col" class="text-end text-nowrap"><?= trans('amount', '', 'Importo') ?></th>
                    <th scope="col">F24</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($quarters as $row): ?>
                    <tr>
                        <td data-label="<?= esc(trans('quarter', '', 'Trimestre'), 'attr') ?>">
                            <?= esc(sprintf(trans('quarter_n', '', '%d° trimestre'), $row['quarter'])) ?>
                            <?php if ($row['deferrable'] && $row['f24'] === null): ?>
                                <p class="ip-number-help"><?= trans('stamp_deferrable', '', 'Fino a 5.000 € può essere versato con il trimestre successivo.') ?></p>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?= esc(trans('invoices', '', 'Fatture'), 'attr') ?>" class="text-end text-nowrap"><?= (int) $row['count'] ?></td>
                        <td data-label="<?= esc(trans('tax_code_f24', '', 'Codice tributo'), 'attr') ?>" class="text-end text-nowrap"><span class="ip-num"><?= esc($row['tax_code']) ?></span></td>
                        <td data-label="<?= esc(trans('due_date', '', 'Scadenza'), 'attr') ?>" class="text-end text-nowrap"><?= esc(date_from_mysql($row['deadline'])) ?></td>
                        <td data-label="<?= esc(trans('amount', '', 'Importo'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['amount']) ?></td>
                        <td data-label="F24">
                            <?php if ($row['f24'] !== null): ?>
                                <a href="<?= site_url('f24/form/' . (int) $row['f24']['f24_id']) ?>">
                                    <?= empty($row['f24']['f24_paid_date']) ? trans('f24_registered', '', 'Delega registrata') : trans('paid', '', 'Pagato') ?>
                                </a>
                            <?php elseif ($row['amount'] > 0): ?>
                                <a class="btn btn-sm btn-secondary"
                                   href="<?= site_url('f24/form') ?>?amount=<?= number_format($row['amount'], 2, '.', '') ?>&amp;period=<?= rawurlencode($row['period']) ?>&amp;due=<?= esc($row['deadline'], 'url') ?>">
                                    <i class="fa fa-solid fa-building-columns" aria-hidden="true"></i> <?= trans('register_f24', '', 'Registra F24') ?>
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
