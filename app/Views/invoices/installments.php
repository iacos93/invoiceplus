<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$id    = (int) $invoice['invoice_id'];
$title = trans('installments', '', 'Rate') . ' · ' . trans('invoice', '', 'Fattura') . ' ' . ($invoice['invoice_number'] ?: '#' . $id);
$this->setVar('pageTitle', $title);
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('invoices/edit/' . $id) . '">'
    . '<i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i> ' . trans('invoice', '', 'Fattura') . '</a>';

if (!$locked && $rows !== []) {
    $actions .= '<button type="submit" form="installments_form" class="btn btn-sm btn-success"><i class="fa fa-solid fa-check" aria-hidden="true"></i> ' . trans('save', '', 'Salva') . '</button>';
}
?>
<?= $this->include('layout/headerbar', ['title' => $title, 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <div class="alert alert-info small">
        <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
        <?= esc(sprintf(trans('installments_help', '', 'Da rateizzare: %s. Se il totale della fattura cambia, le rate si ridistribuiscono in proporzione; la scadenza della fattura segue la prima rata non incassata.'), format_currency($due))) ?>
    </div>

    <?php if (!$locked): ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('installments_plan', '', 'Piano delle rate') ?></h2></div>
            <div class="ip-doc-section__body">
            <form method="POST" action="<?= site_url('invoices/installments/' . $id) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate">
                <div class="ip-doc-grid">
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="count"><?= trans('installments_count', '', 'Numero di rate') ?></label>
                        <input type="number" name="count" id="count" class="form-control" min="1" max="60" value="<?= count($rows) ?: 3 ?>">
                    </div>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="first_date"><?= trans('installments_first', '', 'Prima scadenza') ?></label>
                        <input type="text" name="first_date" id="first_date" class="form-control datepicker"
                               value="<?= esc(date_from_mysql($rows[0]['date'] ?? $invoice['invoice_date_due'])) ?>">
                    </div>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="every"><?= trans('installments_every', '', 'Ogni (mesi)') ?></label>
                        <input type="number" name="every" id="every" class="form-control" min="1" max="12" value="1">
                    </div>
                    <div class="ip-doc-field ip-doc-field--check">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" name="end_of_month" id="end_of_month" value="1">
                            <label class="form-check-label" for="end_of_month"><?= trans('installments_end_of_month', '', 'Fine mese') ?></label>
                        </div>
                    </div>
                </div>
            <div class="ip-form-actions">
                    <?php if ($rows !== []): ?>
                        <button type="submit" form="installments_remove" class="btn btn-sm btn-secondary ip-form-actions__start"><i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('installments_remove', '', 'Elimina le rate') ?></button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-solid fa-plus" aria-hidden="true"></i> <?= trans('installments_generate', '', 'Genera le rate') ?></button>
                </div>
            </form>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($rows !== []): ?>
        <form method="POST" action="<?= site_url('invoices/installments/' . $id) ?>" id="installments_form">
            <?= csrf_field() ?>
            <div class="card ip-table-card">
                <div class="table-responsive">
                    <table class="table ip-table-card-collapse">
                        <thead><tr>
                            <th scope="col"><?= trans('installment', '', 'Rata') ?></th>
                            <th scope="col"><?= trans('due_date', '', 'Scadenza') ?></th>
                            <th scope="col"><?= trans('amount', '', 'Importo') ?></th>
                            <th scope="col" class="text-end"><?= trans('balance', '', 'Da incassare') ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($rows as $i => $row): ?>
                            <tr>
                                <td data-label="<?= esc(trans('installment', '', 'Rata'), 'attr') ?>"><?= $i + 1 ?></td>
                                <td data-label="<?= esc(trans('due_date', '', 'Scadenza'), 'attr') ?>">
                                    <input type="text" name="date[]" class="form-control datepicker" <?= $locked ? 'disabled' : '' ?>
                                           aria-label="<?= esc(trans('due_date', '', 'Scadenza') . ' ' . ($i + 1), 'attr') ?>" value="<?= esc(date_from_mysql($row['date'])) ?>">
                                </td>
                                <td data-label="<?= esc(trans('amount', '', 'Importo'), 'attr') ?>">
                                    <input type="text" inputmode="decimal" name="amount[]" class="form-control" <?= $locked ? 'disabled' : '' ?>
                                           aria-label="<?= esc(trans('amount', '', 'Importo') . ' ' . ($i + 1), 'attr') ?>" value="<?= esc(format_amount($row['amount'])) ?>">
                                </td>
                                <td data-label="<?= esc(trans('balance', '', 'Da incassare'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['open']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </form>

        <?php if (!$locked): ?>
            <form method="POST" action="<?= site_url('invoices/installments/' . $id) ?>" id="installments_remove">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove">
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
