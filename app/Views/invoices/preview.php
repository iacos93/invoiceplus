<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
/**
 * Anteprima fattura: il documento come verrà scaricato o inviato, dentro un
 * iframe che carica lo stesso template del PDF. La modifica sta su una pagina
 * separata (/invoices/edit) — una fattura si prepara e si rilegge molte volte
 * prima di spedirla, quindi la vista principale mostra il risultato, non i
 * campi.
 */
$status_label_class = [
    'draft'   => 'text-bg-secondary',
    'sent'    => 'text-bg-info',
    'viewed'  => 'text-bg-warning',
    'paid'    => 'text-bg-success',
    'overdue' => 'text-bg-danger',
];

$invoice_status_class = $statuses[$invoice['invoice_status_id']]['class'] ?? 'draft';
$is_draft             = (int) $invoice['invoice_status_id'] === 1;
$is_credit            = !empty($invoice['creditinvoice_parent_id']);
$invoice_id           = (int) $invoice['invoice_id'];

$this->setVar('pageTitle', trans('invoice', '', 'Fattura') . ' ' . invoice_number_label((array) $invoice));

$is_draft_number = db_bool($invoice['invoice_number_is_draft'] ?? false);

$title = trans('invoice', '', 'Fattura') . ' ' . esc(invoice_number_label((array) $invoice))
    . ' <span class="badge ip-status ' . ($status_label_class[$invoice_status_class] ?? 'text-bg-secondary') . '">'
    . esc($statuses[$invoice['invoice_status_id']]['label'] ?? trans('draft'))
    . '</span>';

// Il numero provvisorio somiglia a uno definitivo: senza un segno esplicito si
// rischia di citarlo al cliente come se fosse quello vero.
if ($is_draft_number) {
    $title .= ' <span class="badge ip-status text-bg-warning">'
        . esc(trans('provisional_number', '', 'Numero provvisorio'))
        . '</span>';
}

// Esito della trasmissione allo SdI, se presente (rc, ns, pending...).
if (!empty($sdi_transmission)) {
    // Stessa forma degli altri timbri di stato (ip-status): senza, il badge
    // dell'esito restava a 10px contro gli 11px di Pagato e Bloccata.
    // L'esito IMP ("Trasmessa da altro gestionale") è una frase lunga: senza
    // a capo esce dal titolo quando la riga è stretta. Ha una classe a parte
    // che le consente di andare a capo.
    $sdiBadgeClass = $sdi_transmission['esito'] === 'IMP' ? ' ip-sdi-badge--imported' : '';
    $title .= ' <span class="badge ip-status ip-sdi-badge' . $sdiBadgeClass . ' text-bg-' . \App\Libraries\Sdi\SdiSender::esitoClass($sdi_transmission['esito']) . '">'
        . esc(\App\Libraries\Sdi\SdiSender::esitoLabel($sdi_transmission['esito']))
        . '</span>';
}

// Fattura in sola lettura (trasmessa allo SdI, importata, o bloccata dalle
// impostazioni): niente "Modifica". Dove lo SdI non la considera chiusa
// (importata, scartata, scaricata a mano) compare "Sblocca"; per una gia'
// consegnata la correzione e' una nota di credito.
$invoiceModelLock = new \App\Models\InvoiceModel();
$locked           = $invoiceModelLock->isLocked((array) $invoice);

if ($locked) {
    // Il blocco è uno stato, non un'azione: era un bottone disattivato accanto
    // a «Sblocca», cioè un comando che sembrava rotto. Ora sta nel titolo con
    // gli altri timbri e nei comandi resta solo quello che si può davvero fare.
    $title .= ' <span class="badge ip-status text-bg-secondary" title="'
        . esc(trans('invoice_locked', '', 'La fattura è bloccata e non si può modificare. Se è stata trasmessa allo SdI, per correggerla emetti una nota di credito.'), 'attr') . '">'
        . '<i class="fa fa-solid fa-lock" aria-hidden="true"></i> '
        . esc(trans('invoice_locked_badge', '', 'Bloccata')) . '</span>';

    $editAction = '';

    if ($invoiceModelLock->canUnlock((int) $invoice_id)) {
        $editAction .= '<form method="post" action="' . site_url('invoices/unlock/' . $invoice_id) . '" class="d-inline">'
            . csrf_field()
            . '<button type="submit" class="btn btn-sm btn-secondary tip" data-bs-toggle="confirm"'
            . ' title="' . esc(trans('invoice_unlock', '', 'Sblocca'), 'attr') . '"'
            . ' aria-label="' . esc(trans('invoice_unlock', '', 'Sblocca'), 'attr') . '"'
            . ' data-confirm-title="' . esc(trans('confirm', '', 'Conferma'), 'attr') . '"'
            . ' data-confirm-body="' . esc(trans('invoice_unlock_confirm', '', 'Sbloccare la fattura per modificarla? Se risulta già trasmessa, la modifica non cambia ciò che lo SdI ha ricevuto.'), 'attr') . '"'
            . ' data-confirm-ok="' . esc(trans('invoice_unlock', '', 'Sblocca'), 'attr') . '">'
            . '<i class="fa fa-solid fa-lock-open" aria-hidden="true"></i> <span class="ip-doc-actions__label">' . esc(trans('invoice_unlock', '', 'Sblocca')) . '</span></button></form>';
    }
} else {
    $editAction = '<a class="btn btn-sm btn-primary" href="' . site_url('invoices/edit/' . $invoice_id) . '"'
        . ' data-bs-toggle="tooltip" title="' . esc(trans('edit', '', 'Modifica'), 'attr') . '"'
        . ' aria-label="' . esc(trans('edit', '', 'Modifica'), 'attr') . '">'
        . '<i class="fa fa-solid fa-pencil" aria-hidden="true"></i> <span class="ip-doc-actions__label">' . trans('edit', '', 'Modifica') . '</span></a>';
}

// Barra del documento. Prima erano otto bottoni secondari identici sulla
// stessa riga (PDF, invio, i tre comandi XML, DDT, invia a SdI, copia,
// elimina): a 1440 px andavano a capo su due righe e nessuno diceva da dove
// cominciare. Ora restano visibili il totale del documento, lo stato di blocco
// e le due azioni che si usano davvero (il PDF e l'invio al cliente); il resto
// vive nel menu «Altro», lo stesso schema della modifica del preventivo.
$actions = '<div class="ip-doc-actions">'
    . '<div class="headerbar-total">'
    . '<span class="headerbar-total__label">' . trans('total', '', 'Totale') . '</span>'
    . '<span class="headerbar-total__amount">' . format_currency($invoice['invoice_total'] ?? 0) . '</span>'
    . '</div>'
    . $editAction;

// Con la fattura bloccata «Modifica» sparisce: l'azione principale diventa
// scaricare il documento, quindi è quella a portare il colore pieno.
$actions .= '<a class="btn btn-sm ' . ($locked ? 'btn-primary' : 'btn-secondary') . '" href="' . site_url('invoices/generate_pdf/' . $invoice_id) . '"'
    . ' data-bs-toggle="tooltip" title="' . esc(trans('download_pdf', '', 'Scarica PDF'), 'attr') . '"'
    . ' aria-label="' . esc(trans('download_pdf', '', 'Scarica PDF'), 'attr') . '">'
    . '<i class="fa fa-regular fa-file-pdf" aria-hidden="true"></i> <span class="ip-doc-actions__label">' . trans('download_pdf', '', 'Scarica PDF') . '</span></a>';

// Invio per email: apre la schermata del Mailer con l'anteprima del messaggio,
// il template e il PDF allegabile. La stessa pagina mostra come configurare
// un mittente se non ce n'e' ancora uno.
$actions .= '<a class="btn btn-sm btn-secondary" href="' . site_url('mailer/invoice/' . $invoice_id) . '"'
    . ' data-bs-toggle="tooltip" title="' . esc(trans('email_invoice', '', 'Invia fattura'), 'attr') . '"'
    . ' aria-label="' . esc(trans('email_invoice', '', 'Invia fattura'), 'attr') . '">'
    . '<i class="fa fa-solid fa-envelope" aria-hidden="true"></i> <span class="ip-doc-actions__label">' . trans('email_invoice', '', 'Invia fattura') . '</span></a>';

// Voci del menu «Altro», nell'ordine in cui servono: prima il seguito del
// documento (marcare inviata, sollecitare), poi gli strumenti fiscali (i tre
// comandi XML), poi le azioni che creano un altro documento e infine quelle
// distruttive, separata da un filetto.
$more = '';

// Il PDF non marca piu' la fattura come inviata: quando l'impostazione lo
// prevedeva, il passaggio di stato era una conseguenza nascosta dello scarico
// (e un export la applicava a tutte). Ora e' un clic esplicito.
if ((int) get_setting('mark_invoices_sent_pdf', 0) === 1 && $is_draft) {
    $more .= '<li><form action="' . site_url('invoices/mark_sent/' . $invoice_id) . '" method="POST" class="d-inline">'
        . csrf_field()
        . '<button type="submit" class="dropdown-button">'
        . '<i class="fa fa-solid fa-paper-plane fa-margin" aria-hidden="true"></i> '
        . esc(trans('mark_as_sent', '', 'Segna come inviata')) . '</button></form></li>';
}

// Sollecito manuale: solo su una fattura scaduta, e apre la schermata di
// invio gia' impostata come sollecito (Mailer::invoice). Non c'e' un invio
// automatico dei solleciti, per scelta.
if (\App\Controllers\Mailer::isOverdue($invoice)) {
    $more .= '<li><a href="' . site_url('mailer/invoice/' . $invoice_id) . '">'
        . '<i class="fa fa-solid fa-envelope fa-margin" aria-hidden="true"></i> ' . trans('send_reminder', '', 'Sollecita') . '</a></li>';
}

// Anche per le note di credito: escono come TD04 con importi positivi e
// riferimento alla fattura d'origine (Invoices::generateXml), quindi il
// tracciato e' valido e va mostrato e scaricato come per le fatture.
$more .= '<li><a href="' . site_url('invoices/preview_xml/' . $invoice_id) . '">'
    . '<i class="fa fa-solid fa-eye fa-margin" aria-hidden="true"></i> ' . trans('xml_preview', '', 'Anteprima XML') . '</a></li>'
    . '<li><a href="' . site_url('invoices/generate_xml/' . $invoice_id) . '">'
    . '<i class="fa fa-regular fa-file-code fa-margin" aria-hidden="true"></i> ' . trans('it_download_xml', '', 'Scarica XML') . '</a></li>'
    . '<li><a href="' . site_url('invoices/validate_xml/' . $invoice_id) . '">'
    . '<i class="fa fa-regular fa-check-square fa-margin" aria-hidden="true"></i> ' . trans('validate_xml', '', 'Verifica XML') . '</a></li>'
    . '<li><hr class="dropdown-divider"></li>';

$more .= '<li><a href="' . site_url('delivery_notes/from/invoice/' . $invoice_id) . '">'
    . '<i class="fa fa-solid fa-truck fa-margin" aria-hidden="true"></i> ' . trans('create_delivery_note', '', 'Crea DDT') . '</a></li>';

$more .= '<li><form action="' . site_url('invoices/send_sdi/' . $invoice_id) . '" method="POST">' . csrf_field()
    . '<button type="button" class="dropdown-button" data-bs-toggle="confirm"'
    . ' data-confirm-title="' . esc(trans('send_to_sdi', '', 'Invia a SdI'), 'attr') . '"'
    . ' data-confirm-body="' . esc(trans('send_to_sdi_confirm', '', 'Inviare la fattura allo SdI (Sistema di Interscambio) tramite il canale configurato?'), 'attr') . '"'
    . ' data-confirm-ok="' . esc(trans('send_to_sdi', '', 'Invia a SdI'), 'attr') . '">'
    . '<i class="fa fa-regular fa-paper-plane fa-margin" aria-hidden="true"></i> ' . trans('send_to_sdi', '', 'Invia a SdI') . '</button></form></li>';

$more .= '<li><form action="' . site_url('invoices/ajax/create_credit') . '" method="POST">' . csrf_field()
    . '<input type="hidden" name="invoice_id" value="' . $invoice_id . '">'
    . '<button type="submit" class="dropdown-button"><i class="fa fa-solid fa-plus fa-margin" aria-hidden="true"></i> '
    . trans('create_credit_invoice', '', 'Nota di credito') . '</button></form></li>'
    . '<li><form action="' . site_url('invoices/ajax/copy_invoice') . '" method="POST">' . csrf_field()
    . '<input type="hidden" name="invoice_id" value="' . $invoice_id . '">'
    . '<button type="submit" class="dropdown-button"><i class="fa fa-solid fa-copy fa-margin" aria-hidden="true"></i> '
    . trans('copy_invoice', '', 'Copia') . '</button></form></li>';

if ($is_draft) {
    $more .= '<li><hr class="dropdown-divider"></li>'
        . '<li><form action="' . site_url('invoices/delete/' . $invoice_id) . '" method="POST">' . csrf_field()
        . '<button type="button" class="dropdown-button" data-bs-toggle="confirm"'
        . ' data-confirm-title="' . esc(trans('confirm', '', 'Conferma'), 'attr') . '"'
        . ' data-confirm-body="' . esc(trans('delete_invoice_warning', '', 'Eliminare la fattura?'), 'attr') . '"'
        . ' data-confirm-ok="' . esc(trans('delete', '', 'Elimina'), 'attr') . '" data-confirm-danger="1">'
        . '<i class="fa fa-solid fa-trash-can fa-margin" aria-hidden="true"></i> ' . trans('delete', '', 'Elimina') . '</button></form></li>';
}

$actions .= '<div class="dropdown">'
    . '<button type="button" class="btn btn-sm btn-secondary dropdown-toggle ip-more-toggle tip" data-bs-toggle="dropdown" aria-expanded="false"'
    . ' title="' . esc(trans('more_actions', '', 'Altre azioni'), 'attr') . '"'
    . ' aria-label="' . esc(trans('more_actions', '', 'Altre azioni'), 'attr') . '">'
    . '<i class="fa fa-solid fa-ellipsis-h d-md-none" aria-hidden="true"></i><span class="d-none d-md-inline">' . esc(trans('more_actions', '', 'Altre azioni')) . '</span>'
    . '</button>'
    . '<ul class="dropdown-menu dropdown-menu-end">' . $more . '</ul>'
    . '</div>';

$actions .= '</div>';
?>

<?= $this->include('layout/headerbar', ['title' => $title, 'actions' => $actions]) ?>

<div id="content">

    <?php if ($is_draft_number): ?>
        <div class="alert alert-warning small">
            <i class="fa fa-regular fa-clock" aria-hidden="true"></i>&nbsp;
            <?= trans('provisional_number_notice', '', 'Questa fattura ha un numero provvisorio dalla serie bozze. Il numero definitivo viene assegnato quando la fattura esce dallo stato di bozza.') ?>
        </div>
    <?php endif; ?>

    <?php if ($is_credit): ?>
        <div class="alert alert-warning small">
            <i class="fa fa-solid fa-minus" aria-hidden="true"></i>&nbsp;
            <?= trans('credit_invoice_for_invoice', '', 'Nota di credito per la fattura') ?>
            <a href="<?= site_url('invoices/view/' . (int) $invoice['creditinvoice_parent_id']) ?>">
                #<?= (int) $invoice['creditinvoice_parent_id'] ?>
            </a>
        </div>
    <?php endif; ?>

    <div class="ip-preview">

        <div class="ip-preview__sheet">
            <iframe id="document_sheet" class="ip-preview__frame"
                    src="<?= site_url('invoices/preview_sheet/' . $invoice_id) ?>"
                    title="<?= esc(trans('invoice', '', 'Fattura'), 'attr') ?>"
                    loading="lazy"></iframe>
        </div>

        <aside class="ip-preview__side">

            <div class="card mb-3">
                <div class="card-header"><h2 class="ip-card-heading"><?= trans('summary', '', 'Riepilogo') ?></h2></div>
                <div class="card-body">
                    <dl class="ip-preview__totals">
                        <dt><?= trans('client', '', 'Cliente') ?></dt>
                        <dd>
                            <a href="<?= site_url('clients/view/' . (int) $invoice['client_id']) ?>">
                                <?= esc(format_client($invoice)) ?>
                            </a>
                        </dd>
                        <dt><?= trans('date', '', 'Data') ?></dt>
                        <dd><?= esc(date_from_mysql($invoice['invoice_date_created'])) ?></dd>
                        <dt><?= trans('due_date', '', 'Scadenza') ?></dt>
                        <dd><?= esc(date_from_mysql($invoice['invoice_date_due'])) ?></dd>
                    </dl>

                    <hr>

                    <dl class="ip-preview__totals">
                        <dt><?= trans('subtotal', '', 'Imponibile') ?></dt>
                        <dd><?= format_currency($invoice['invoice_item_subtotal'] ?? 0) ?></dd>
                        <?php // Sconto di documento e cassa agiscono sull'imponibile, prima dell'IVA. ?>
                        <?php if ((float) ($invoice['invoice_discount_total'] ?? 0) != 0): ?>
                            <dt><?= trans('invoice_discount', '', 'Sconto sul documento') ?></dt>
                            <dd>− <?= format_currency($invoice['invoice_discount_total']) ?></dd>
                        <?php endif; ?>
                        <?php if ((float) ($invoice['invoice_fund_amount'] ?? 0) != 0): ?>
                            <dt><?= trans('fund_contribution', '', 'Contributo cassa') ?> <?= esc($invoice['invoice_fund_type'] ?? '') ?></dt>
                            <dd><?= format_currency($invoice['invoice_fund_amount']) ?></dd>
                        <?php endif; ?>
                        <dt><?= trans('tax', '', 'IVA') ?></dt>
                        <dd><?= format_currency(($invoice['invoice_item_tax_total'] ?? 0) + ($invoice['invoice_tax_total'] ?? 0)) ?></dd>
                        <dt class="is-total"><?= trans('total', '', 'Totale') ?></dt>
                        <dd class="is-total"><?= format_currency($invoice['invoice_total'] ?? 0) ?></dd>
                        <?php if (strtoupper((string) ($invoice['invoice_vat_exigibility'] ?? '')) === 'S'): ?>
                            <?php // Split payment: il saldo parte dal netto, l'IVA la versa la PA all'Erario. ?>
                            <dt><?= trans('split_payment_vat', '', 'IVA in scissione (versata dalla PA)') ?></dt>
                            <dd>− <?= format_currency(($invoice['invoice_item_tax_total'] ?? 0) + ($invoice['invoice_tax_total'] ?? 0)) ?></dd>
                        <?php endif; ?>
                        <?php if ((float) ($invoice['invoice_withholding_amount'] ?? 0) != 0): ?>
                            <dt><?= trans('withholding_tax', '', 'Ritenuta d\'acconto') ?></dt>
                            <dd>− <?= format_currency($invoice['invoice_withholding_amount']) ?></dd>
                        <?php endif; ?>
                        <dt><?= trans('paid', '', 'Pagato') ?></dt>
                        <dd><?= format_currency($invoice['invoice_paid'] ?? 0) ?></dd>
                        <dt class="is-total"><?= trans('balance', '', 'Saldo') ?></dt>
                        <dd class="is-total"><?= format_currency($invoice['invoice_balance'] ?? 0) ?></dd>
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2 class="ip-card-heading"><?= trans('payments', '', 'Pagamenti') ?></h2>
                    <a class="btn btn-sm btn-secondary float-end"
                       href="<?= site_url('payments/form?invoice_id=' . (int) $invoice_id) ?>">
                        <i class="fa fa-solid fa-plus" aria-hidden="true"></i> <?= trans('enter_payment', '', 'Aggiungi') ?>
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($payments)): ?>
                        <p class="ip-preview__empty"><?= trans('no_payments_recorded') ?></p>
                    <?php else: ?>
                        <ul class="ip-preview__payments">
                            <?php foreach ($payments as $payment): ?>
                                <li>
                                    <span class="ip-preview__payment-date"><?= esc(date_from_mysql($payment['payment_date'])) ?></span>
                                    <span class="ip-preview__payment-method"><?= esc($payment['payment_method_name'] ?? '') ?></span>
                                    <span class="ip-preview__payment-amount"><?= format_currency($payment['payment_amount']) ?></span>
                                    <?php /* Si toglie da qui e si torna alla fattura:
                                             prima serviva passare dall'elenco Pagamenti.
                                             Se il pagamento veniva da un movimento
                                             bancario, quello torna da abbinare. */ ?>
                                    <form action="<?= site_url('payments/delete/' . (int) $payment['payment_id']) ?>" method="POST" class="ip-preview__payment-remove">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="back_invoice" value="<?= (int) $invoice_id ?>">
                                        <button type="button" class="btn btn-sm btn-link ip-recon-undo tip" data-bs-toggle="confirm"
                                                data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                                data-confirm-body="<?= esc('Eliminare questo pagamento? Il saldo della fattura si ricalcola e un eventuale movimento bancario abbinato torna da abbinare.', 'attr') ?>"
                                                data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1"
                                                title="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>">
                                            <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i><span class="visually-hidden"><?= trans('delete', '', 'Elimina') ?></span>
                                        </button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($sdi_transmission)): ?>
                <div class="card mt-3">
                    <div class="card-header">
                        <h2 class="ip-card-heading"><?= trans('sdi_transmission', '', 'Sistema di Interscambio (SdI)') ?></h2>
                    </div>
                    <div class="card-body">
                        <dl class="ip-preview__totals">
                            <dt><?= trans('sdi_channel', '', 'Canale') ?></dt>
                            <dd><?= esc(\App\Libraries\Sdi\SdiSender::channelLabel($sdi_transmission['channel'])) ?></dd>
                            <dt><?= trans('sdi_file', '', 'File') ?></dt>
                            <dd class="font-monospace small"><?= esc($sdi_transmission['filename']) ?></dd>
                            <dt><?= trans('sdi_sent_at', '', 'Inviata il') ?></dt>
                            <dd><?= esc($sdi_transmission['sent_at'] ? datetime_from_mysql($sdi_transmission['sent_at']) : '—') ?></dd>
                            <dt><?= trans('sdi_esito', '', 'Esito') ?></dt>
                            <?php $ip_esito_label = \App\Libraries\Sdi\SdiSender::esitoLabel($sdi_transmission['esito']); ?>
                            <?php /* Un esito lungo («Trasmessa da altro gestionale»)
                                     nella colonna del valore andava a capo dentro il
                                     timbro e lo allargava a tutta la colonna: va su
                                     una riga sua, sotto l'etichetta. */ ?>
                            <dd<?= mb_strlen((string) $ip_esito_label) > 14 ? ' class="is-badge-row"' : '' ?>>
                                <span class="badge ip-status text-bg-<?= esc(\App\Libraries\Sdi\SdiSender::esitoClass($sdi_transmission['esito'])) ?>">
                                    <?= esc($ip_esito_label) ?>
                                </span>
                            </dd>
                            <?php if (!empty($sdi_transmission['messaggio'])): ?>
                                <dt><?= trans('sdi_message', '', 'Nota') ?></dt>
                                <dd><small><?= esc($sdi_transmission['messaggio']) ?></small></dd>
                            <?php endif; ?>
                        </dl>

                        <?php if ($sdi_transmission['esito'] === null || $sdi_transmission['esito'] === 'pending'): ?>
                            <hr>
                            <form action="<?= site_url('invoices/set_sdi_esito/' . $invoice_id) ?>"
                                  method="POST" class="ip-sdi-esito-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="transmission_id" value="<?= (int) $sdi_transmission['sdi_transmission_id'] ?>">
                                <div class="ip-doc-field">
                                    <label for="sdi_esito" class="ip-doc-label">
                                        <?= trans('sdi_esito_manual', '', 'Esito ricevuto dallo SdI (assente il polling automatico)') ?>
                                    </label>
                                    <select name="esito" id="sdi_esito" class="form-control form-control-sm simple-select">
                                        <?php foreach (\App\Libraries\Sdi\SdiSender::ESITI as $code => $label): ?>
                                            <option value="<?= esc($code) ?>"><?= esc($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="ip-doc-field">
                                    <input type="text" name="sdi_note" class="form-control form-control-sm"
                                           placeholder="<?= esc(trans('sdi_message', '', 'Nota'), 'attr') ?>" maxlength="255">
                                </div>
                                <button type="submit" class="btn btn-sm btn-secondary w-100">
                                    <?= trans('sdi_save_esito', '', 'Salva esito') ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card mt-3" id="ip-email-tracks">
                <div class="card-header">
                    <h2 class="ip-card-heading"><?= trans('email_tracking_emails_sent', '', 'Email inviate') ?></h2>
                </div>
                <div class="card-body">
                    <?php if (empty($email_tracks)): ?>
                        <p class="ip-preview__empty"><?= trans('email_tracking_none', '', 'Nessuna email inviata dal gestionale.') ?></p>
                    <?php else: ?>
                        <ul class="ip-preview__payments ip-preview__payments--tracks">
                            <?php foreach ($email_tracks as $track): ?>
                                <?php
                                $opened = !empty($track['track_opened_at']);
                                $label  = $opened
                                    ? sprintf(trans('email_tracking_opened_on', '', 'Aperta il %s'), datetime_from_mysql($track['track_opened_at']))
                                    : trans('email_tracking_not_opened', '', 'Non aperta');

                                if ($opened && (int) ($track['track_open_count'] ?? 0) > 1) {
                                    $label .= ' · ' . sprintf(trans('email_tracking_opens', '', '%s aperture'), (int) $track['track_open_count']);
                                }
                                ?>
                                <li>
                                    <span class="ip-preview__payment-date"><?= esc(datetime_from_mysql($track['track_sent_at'])) ?></span>
                                    <span class="ip-preview__payment-method ip-preview__track-recipient"><?= esc($track['track_recipient'] ?? '') ?></span>
                                    <span class="ip-preview__payment-amount">
                                        <?php if ($opened): ?>
                                            <span class="badge ip-status text-bg-success"><?= esc($label) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted"><?= esc($label) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <p class="text-muted small mt-2 mb-0">
                            <?= trans('email_tracking_help', '', 'Il conteggio è indicativo: molti programmi di posta bloccano le immagini e non caricano il pixel.') ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

        </aside>
    </div>
</div>

<?php /* Adattamento del foglio al riquadro: una copia sola per le tre
         anteprime (fattura, preventivo, DDT), in layout/preview_sheet. */ ?>
<script><?= $this->include('layout/preview_sheet') ?></script>

<?= $this->endSection() ?>
