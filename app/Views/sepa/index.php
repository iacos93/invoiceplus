<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$this->setVar('pageTitle', trans('sepa_transfers', '', 'Bonifici SEPA'));
$actions = '';

if ($expenses !== [] && $accounts !== []) {
    $actions = '<button type="submit" form="sepa_form" class="btn btn-sm btn-success"><i class="fa fa-solid fa-download" aria-hidden="true"></i> '
        . trans('generate_flow', '', 'Genera flusso') . '</button>';
}
?>
<?= $this->include('layout/headerbar', ['title' => trans('sepa_transfers', '', 'Bonifici SEPA'), 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <div class="alert alert-info small">
        <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
        <?= trans('sepa_help', '', 'Il file segue lo standard SEPA (pain.001): le banche adottano varianti, quindi fai verificare il primo. Generarlo non segna le spese come pagate.') ?>
    </div>

    <?php if ($accounts === []): ?>
        <div class="alert alert-warning small">
            <i class="fa fa-solid fa-exclamation-triangle" aria-hidden="true"></i>
            <?= trans('sepa_no_account', '', 'Nessun conto con un IBAN valido: completalo in Impostazioni > Conti di saldo.') ?>
        </div>
    <?php endif; ?>

    <?php if ($expenses === []): ?>
        <div class="empty-state card">
            <div class="card-body empty-body">
                <i class="fa fa-solid fa-check-circle empty-state-icon" aria-hidden="true"></i>
                <p class="empty-state-text"><?= trans('sepa_empty', '', 'Nessuna spesa da pagare.') ?></p>
            </div>
        </div>
    <?php else: ?>
        <form method="POST" action="<?= site_url('sepa/generate') ?>" id="sepa_form" data-no-pjax>
            <?= csrf_field() ?>
            <section class="ip-doc-section">
            <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('sepa_order', '', 'Disposizione') ?></h2></div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid">
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="bank_account_id"><?= trans('sepa_debit_account', '', 'Conto di addebito') ?></label>
                        <select name="bank_account_id" id="bank_account_id" class="form-control simple-select">
                            <?php foreach ($accounts as $account): ?>
                                <option value="<?= (int) $account['bank_account_id'] ?>"><?= esc($account['bank_account_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="execution_date"><?= trans('sepa_execution_date', '', 'Data di esecuzione') ?></label>
                        <input type="text" name="execution_date" id="execution_date" class="form-control datepicker" value="<?= esc(date_from_mysql(date('Y-m-d'))) ?>">
                    </div>
                </div>
            </div>
        </section>
        </form>

        <div class="card ip-table-card">
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse">
                    <thead><tr>
                        <th scope="col"><?= trans('select', '', 'Scegli') ?></th>
                        <th scope="col"><?= trans('supplier', '', 'Fornitore') ?></th>
                        <th scope="col"><?= trans('number', '', 'Numero') ?></th>
                        <th scope="col"><?= trans('date', '', 'Data') ?></th>
                        <th scope="col">IBAN</th>
                        <th scope="col" class="text-end"><?= trans('sepa_to_pay', '', 'Da pagare') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($expenses as $expense): ?>
                        <tr>
                            <td data-label="<?= esc(trans('select', '', 'Scegli'), 'attr') ?>">
                                <input type="checkbox" form="sepa_form" name="expense_ids[]" value="<?= (int) $expense['expense_id'] ?>" <?= $expense['iban_ok'] ? '' : 'disabled' ?>
                                       aria-label="<?= esc(trans('select', '', 'Scegli') . ' ' . $expense['supplier_name'] . ' ' . $expense['expense_number'], 'attr') ?>">
                            </td>
                            <td data-label="<?= esc(trans('supplier', '', 'Fornitore'), 'attr') ?>"><?= esc($expense['supplier_name']) ?></td>
                            <td data-label="<?= esc(trans('number', '', 'Numero'), 'attr') ?>">
                                <a href="<?= site_url('expenses/form/' . (int) $expense['expense_id']) ?>"><?= esc($expense['expense_number'] ?: '#' . $expense['expense_id']) ?></a>
                            </td>
                            <td data-label="<?= esc(trans('date', '', 'Data'), 'attr') ?>" class="text-nowrap"><?= esc(date_from_mysql(substr((string) $expense['expense_date'], 0, 10))) ?></td>
                            <td data-label="IBAN">
                                <?php if (!empty($expense['sepa_flow_ref'])): ?>
                                    <span class="ip-number-help"><?= esc(sprintf(trans('sepa_already', '', 'In distinta %s'), $expense['sepa_flow_ref'])) ?></span>
                                    <form method="POST" action="<?= site_url('sepa/release/' . (int) $expense['expense_id']) ?>">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-secondary"><?= trans('sepa_release', '', 'Togli dalla distinta') ?></button>
                                    </form>
                                <?php elseif ($expense['iban_ok']): ?>
                                    <span class="ip-num"><?= esc($expense['iban']) ?></span>
                                <?php elseif (!empty($expense['supplier_id'])): ?>
                                    <a href="<?= site_url('suppliers/form/' . (int) $expense['supplier_id']) ?>"><?= trans('sepa_missing_iban', '', 'IBAN mancante o errato') ?></a>
                                <?php else: ?>
                                    <span class="ip-number-help"><?= trans('sepa_no_supplier', '', 'Spesa senza fornitore in anagrafica') ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?= esc(trans('sepa_to_pay', '', 'Da pagare'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($expense['residual']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
