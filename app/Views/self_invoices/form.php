<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
use App\Models\SelfInvoiceModel;

$expenseId = (int) $expense['expense_id'];
$sent      = !empty($existing['sent_date']);
$title     = trans('self_invoice', '', 'Autofattura') . ($existing ? ' ' . SelfInvoiceModel::number($existing) : '');
$this->setVar('pageTitle', $title);

$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('expenses/form/' . $expenseId) . '">'
    . '<i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i> ' . trans('expense', '', 'Spesa') . '</a>';

if ($existing) {
    $actions .= '<a class="btn btn-sm btn-secondary" data-no-pjax href="' . site_url('self_invoices/xml/' . $expenseId) . '">'
        . '<i class="fa fa-regular fa-file-code" aria-hidden="true"></i> ' . trans('it_download_xml', '', 'XML FatturaPA') . '</a>';
}

if (!$sent) {
    $actions .= '<button type="submit" form="self_invoice_form" class="btn btn-sm btn-success"><i class="fa fa-solid fa-check" aria-hidden="true"></i> ' . trans('save', '', 'Salva') . '</button>';
}

$types = [
    'TD16' => trans('self_invoice_td16', '', 'TD16 — Integrazione per inversione contabile interna'),
    'TD17' => trans('self_invoice_td17', '', 'TD17 — Servizi dall\'estero'),
    'TD18' => trans('self_invoice_td18', '', 'TD18 — Beni intracomunitari'),
    'TD19' => trans('self_invoice_td19', '', 'TD19 — Beni ex art. 17 c.2 DPR 633/72'),
];

// $full per i campi che non stanno in mezza riga: la descrizione è testo, non
// un dato breve, e in fondo alla griglia riempie la riga che altrimenti
// resterebbe mezza vuota accanto alla natura.
$field = static function (string $name, string $label, string $value, array $errors, bool $sent, string $extra = '', bool $full = false): void {
    ?>
    <div class="ip-doc-field<?= $full ? ' ip-doc-field--full' : '' ?>">
        <label class="ip-doc-label" for="<?= $name ?>"><?= esc($label) ?></label>
        <input type="text" name="<?= $name ?>" id="<?= $name ?>" class="form-control <?= $extra ?>" value="<?= esc($value) ?>" <?= $sent ? 'disabled' : '' ?>>
        <?php if (!empty($errors[$name])): ?><span class="ip-field-error"><?= esc($errors[$name]) ?></span><?php endif; ?>
    </div>
    <?php
};
$date = static fn(?string $value): string => preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $value) ? date_from_mysql(substr((string) $value, 0, 10)) : (string) $value;
?>
<?= $this->include('layout/headerbar', ['title' => $title, 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <div class="alert alert-info small">
        <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
        <?= trans('self_invoice_help', '', 'Invia l\'autofattura col canale SdI configurato, oppure scarica l\'XML, trasmettilo dal portale «Fatture e Corrispettivi» o dall\'intermediario e segnalo come inviato. Per gli acquisti dall\'estero la data è quella di ricezione (o l\'ultimo giorno del mese) e l\'invio va fatto entro il 15 del mese successivo.') ?>
    </div>

    <?php if ((float) $expense['expense_tax'] != 0.0): ?>
        <div class="alert alert-warning small">
            <i class="fa fa-solid fa-exclamation-triangle" aria-hidden="true"></i>
            <?= trans('self_invoice_has_vat', '', 'Questa spesa ha già l\'IVA in fattura: l\'autofattura serve per gli acquisti ricevuti senza imposta. Nei registri IVA sostituirebbe i dati della spesa.') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= site_url('self_invoices/form/' . $expenseId) ?>" id="self_invoice_form">
        <?= csrf_field() ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid">
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="doc_type"><?= trans('document_type', '', 'Tipo documento') ?></label>
                        <select name="doc_type" id="doc_type" class="form-control simple-select" <?= $sent ? 'disabled' : '' ?>>
                            <?php foreach ($types as $code => $label): ?>
                                <option value="<?= $code ?>" <?= $values['doc_type'] === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php
                    $field('doc_date', trans('date', '', 'Data'), $date($values['doc_date']), $errors, $sent, 'datepicker');
                    $field('original_number', trans('self_invoice_original_number', '', 'Numero fattura del fornitore'), (string) $values['original_number'], $errors, $sent);
                    $field('original_date', trans('self_invoice_original_date', '', 'Data fattura del fornitore'), $date($values['original_date']), $errors, $sent, 'datepicker');
                    $field('supplier_name', trans('supplier', '', 'Fornitore'), (string) $values['supplier_name'], $errors, $sent);
                    $field('supplier_vat', trans('vat_id', '', 'Partita IVA'), (string) $values['supplier_vat'], $errors, $sent);
                    $field('supplier_country', trans('self_invoice_country', '', 'Paese (sigla)'), (string) $values['supplier_country'], $errors, $sent);
                    $field('supplier_address', trans('street_address', '', 'Indirizzo'), (string) $values['supplier_address'], $errors, $sent);
                    $field('supplier_city', trans('city', '', 'Città'), (string) $values['supplier_city'], $errors, $sent);
                    $field('supplier_zip', trans('zip_code', '', 'CAP'), (string) $values['supplier_zip'], $errors, $sent);
                    $field('supplier_state', trans('self_invoice_state', '', 'Provincia (solo Italia)'), (string) $values['supplier_state'], $errors, $sent);
                    $field('taxable', trans('taxable', '', 'Imponibile'), is_numeric($values['taxable']) ? format_amount((float) $values['taxable']) : (string) $values['taxable'], $errors, $sent);
                    $field('tax_rate', trans('vat_rate', '', 'Aliquota'), (string) (float) $values['tax_rate'], $errors, $sent);
                    $field('natura', trans('self_invoice_natura', '', 'Natura (solo con aliquota 0)'), (string) ($values['natura'] ?? ''), $errors, $sent);
                    $field('description', trans('description', '', 'Descrizione'), (string) $values['description'], $errors, $sent, full: true);
                    ?>
                </div>
            </div>
        </section>
    </form>

    <?php if ($existing): ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('self_invoice_status', '', 'Invio') ?></h2></div>
            <div class="ip-doc-section__body">
                <p><?= $sent
                    ? esc(sprintf(trans('self_invoice_sent_on', '', 'Inviata il %s'), date_from_mysql($existing['sent_date'])))
                    : trans('self_invoice_not_sent', '', 'Non ancora segnata come inviata.') ?>
                    · <?= trans('vat', '', 'IVA') ?> <?= format_currency($existing['tax']) ?></p>
                <?php if ($transmission): ?>
                    <p class="ip-number-help">
                        <?= esc(\App\Libraries\Sdi\SdiSender::esitoLabel($transmission['esito'])) ?>
                        · <?= esc($transmission['filename']) ?>
                        <?= empty($transmission['messaggio']) ? '' : esc('· ' . $transmission['messaggio']) ?>
                    </p>
                    <form method="POST" action="<?= site_url('self_invoices/esito/' . $expenseId) ?>">
                        <?= csrf_field() ?>
                        <div class="ip-doc-grid">
                            <div class="ip-doc-field">
                                <label class="ip-doc-label" for="esito"><?= trans('self_invoice_outcome', '', 'Registra un esito') ?></label>
                                <select name="esito" id="esito" class="form-control simple-select">
                                    <?php foreach (\App\Libraries\Sdi\SdiSender::ESITI as $code => $label): ?>
                                        <?php if ($code !== 'IMP'): ?>
                                            <option value="<?= esc($code) ?>" <?= $transmission['esito'] === $code ? 'selected' : '' ?>><?= esc($code . ' — ' . $label) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="ip-doc-field ip-doc-field--check">
                                <button type="submit" class="btn btn-sm btn-secondary"><?= trans('save', '', 'Salva') ?></button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
                <div class="ip-form-actions">
                    <?php if (!$sent): ?>
                        <form method="POST" action="<?= site_url('self_invoices/delete/' . $expenseId) ?>" class="ip-form-actions__start">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-secondary"><i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if (!$sent && $channel !== 'manual'): ?>
                        <form method="POST" action="<?= site_url('self_invoices/send/' . $expenseId) ?>">
                            <?= csrf_field() ?>
                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="confirm"
                                    data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                    data-confirm-body="<?= esc(trans('self_invoice_send_warning', '', 'Inviare l\'autofattura allo SdI?'), 'attr') ?>"
                                    data-confirm-ok="<?= esc(trans('self_invoice_send', '', 'Invia allo SdI'), 'attr') ?>">
                                <i class="fa fa-solid fa-envelope" aria-hidden="true"></i> <?= trans('self_invoice_send', '', 'Invia allo SdI') ?></button>
                        </form>
                    <?php endif; ?>
                    <form method="POST" action="<?= site_url('self_invoices/sent/' . $expenseId) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-secondary"><i class="fa fa-solid fa-check" aria-hidden="true"></i>
                            <?= $sent ? trans('self_invoice_unmark', '', 'Annulla «inviata»') : trans('self_invoice_mark_sent', '', 'Segna come inviata') ?></button>
                    </form>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
