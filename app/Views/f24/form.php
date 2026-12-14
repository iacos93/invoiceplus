<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
/* La testata dice quale delega si sta guardando e quanto vale: «F24» da solo
   non distingueva una delle cinque deleghe dell'anno da un'altra, e il totale
   spariva scorrendo fino ai tributi. È la stessa testata delle fatture e dei
   preventivi (numero nel titolo, totale accanto a Salva). */
$f24Title = trans('f24_title_new', '', 'Nuovo F24');

if (!empty($f24_id)) {
    $f24Due   = (string) $model->formValue('f24_due_date');
    $f24Title = $f24Due !== ''
        ? sprintf(trans('f24_title_edit', '', 'F24 del %s'), date_from_mysql($f24Due))
        : trans('f24_title_edit_undated', '', 'F24 senza scadenza');
}

$this->setVar('pageTitle', $f24Title);

$f24Amount = $model->formValue('f24_amount');
$f24Total  = $f24Amount === null || $f24Amount === '' ? '—' : format_currency((float) $f24Amount);
$f24Actions = '<div class="ip-doc-actions">'
    . '<div class="headerbar-total">'
    . '<span class="headerbar-total__label">' . trans('total', '', 'Totale') . '</span>'
    . '<span class="headerbar-total__amount" data-f24-total-mirror>' . $f24Total . '</span>'
    . '</div>'
    . header_actions()
    . '</div>';
?>
<form method="post" action="<?= site_url('f24/form/' . ($f24_id ?? '')) ?>" enctype="multipart/form-data" class="ip-doc-form">
    <?= csrf_field() ?>
    <?= $this->include('layout/headerbar', ['title' => esc($f24Title), 'actions' => $f24Actions]) ?>
    <div id="content">
        <section class="ip-doc-section" id="f24-data">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">1</span>
                <h2 class="ip-doc-section__title"><?= trans('f24_data', '', 'Dati della delega') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid ip-doc-grid--three">
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="f24_due_date"><?= trans('due_date', '', 'Scadenza') ?></label>
                        <input type="text" name="f24_due_date" id="f24_due_date" class="form-control datepicker" required
                               value="<?= esc($model->formValue('f24_due_date') ? date_from_mysql($model->formValue('f24_due_date')) : date(date_format_setting())) ?>">
                        <?php if (!empty($errors['f24_due_date'])): ?><span class="ip-field-error"><?= esc($errors['f24_due_date']) ?></span><?php endif; ?>
                    </div>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="f24_amount"><?= trans('amount', '', 'Importo') ?></label>
                        <input type="text" name="f24_amount" id="f24_amount" class="form-control amount" inputmode="decimal" required
                               value="<?= esc(format_amount($model->formValue('f24_amount'))) ?>">
                        <?php /* Perché il campo è grigio quando i tributi ci sono:
                                 l'importo lo scrive il saldo delle righe, e chi
                                 lo trova bloccato deve sapere dove si cambia. */ ?>
                        <p class="ip-field-help"><?= trans('f24_amount_help', '', 'Con dei tributi in elenco l\'importo è il saldo delle righe e si aggiorna mentre le scrivi; senza righe si compila a mano.') ?></p>
                        <?php if (!empty($errors['f24_amount'])): ?><span class="ip-field-error"><?= esc($errors['f24_amount']) ?></span><?php endif; ?>
                    </div>
                    <div class="ip-doc-field">
                        <?php /* Etichette dedicate, non le chiavi generiche: 'period',
                                 'bank_account' e 'file' significano altro altrove
                                 ("Periodo", "Conto", "File") e vincevano sul testo
                                 di riserva, quindi il campo si presentava senza
                                 dire quale file fosse né di che periodo. */ ?>
                        <label class="ip-doc-label" for="f24_period"><?= trans('f24_period_label', '', 'Periodo di riferimento') ?></label>
                        <?php /* Il tetto è quello del modello (20): senza, una frase
                                 lunga si scopriva rifiutata solo al salvataggio. */ ?>
                        <input type="text" name="f24_period" id="f24_period" class="form-control" maxlength="20"
                               placeholder="<?= esc(trans('f24_period_hint', '', 'Es. 2° trimestre 2026'), 'attr') ?>"
                               value="<?= esc(old('f24_period', $model->formValue('f24_period'))) ?>">
                        <?php if (!empty($errors['f24_period'])): ?><span class="ip-field-error"><?= esc($errors['f24_period']) ?></span><?php endif; ?>
                    </div>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="f24_paid_date"><?= trans('paid_on', '', 'Pagato il') ?></label>
                        <input type="text" name="f24_paid_date" id="f24_paid_date" class="form-control datepicker"
                               value="<?= esc($model->formValue('f24_paid_date') ? date_from_mysql($model->formValue('f24_paid_date')) : '') ?>">
                        <?php if (!empty($errors['f24_paid_date'])): ?><span class="ip-field-error"><?= esc($errors['f24_paid_date']) ?></span><?php endif; ?>
                    </div>
                    <?php if (!empty($bank_accounts)): ?>
                        <div class="ip-doc-field">
                            <label class="ip-doc-label" for="bank_account_id"><?= trans('f24_bank_account_label', '', 'Conto di addebito') ?></label>
                            <select name="bank_account_id" id="bank_account_id" class="form-control simple-select">
                                <option value=""><?= trans('none', '', 'Nessuno') ?></option>
                                <?php foreach ($bank_accounts as $a): ?>
                                    <option value="<?= (int) $a['bank_account_id'] ?>" <?= (int) $model->formValue('bank_account_id') === (int) $a['bank_account_id'] ? 'selected' : '' ?>>
                                        <?= esc($a['bank_account_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['bank_account_id'])): ?><span class="ip-field-error"><?= esc($errors['bank_account_id']) ?></span><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="f24_note"><?= trans('note', '', 'Nota') ?></label>
                        <textarea name="f24_note" id="f24_note" rows="3" class="form-control"><?= esc($model->formValue('f24_note')) ?></textarea>
                    </div>
                </div>
            </div>
        </section>

        <?php /* I due allegati in una sezione propria: sono i documenti che si
                 conservano, non dati da compilare. Nella griglia dei campi la
                 quietanza finiva da sola mezza riga sotto il modello, con una
                 cella vuota accanto. */ ?>
        <section class="ip-doc-section" id="f24-documents">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">2</span>
                <h2 class="ip-doc-section__title"><?= trans('f24_documents', '', 'Documenti') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid ip-f24-documents">
                    <?php
                    $modelLabel = trans('f24_model_label', '', 'Modello F24');
                    $receiptLabel = trans('f24_receipt', '', 'Quietanza');
                    $formats = trans('f24_document_formats', '', 'PDF, JPG o PNG. Un nuovo file sostituisce quello salvato.');
                    ?>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="f24_file"><i class="fa fa-solid fa-paperclip" aria-hidden="true"></i> <?= esc($modelLabel) ?></label>
                        <input type="file" name="f24_file" id="f24_file" class="ip-file-input"
                               accept=".pdf,.jpg,.png,application/pdf,image/jpeg,image/png">
                        <p class="ip-field-help"><?= esc($formats) ?></p>
                        <?php if (!empty($f24_id) && $model->formValue('f24_file')): ?>
                            <?= view('f24/partial_attachment', [
                                'label'       => $modelLabel,
                                'downloadUrl' => site_url('f24/download/' . (int) $f24_id),
                                'previewUrl'  => site_url('f24/view/' . (int) $f24_id),
                                'removeForm'  => 'f24-remove-model',
                                'protocol'    => '',
                            ]) ?>
                        <?php endif; ?>
                    </div>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="f24_receipt_file"><i class="fa fa-solid fa-receipt" aria-hidden="true"></i> <?= esc($receiptLabel) ?></label>
                        <input type="file" name="f24_receipt_file" id="f24_receipt_file" class="ip-file-input"
                               accept=".pdf,.jpg,.png,application/pdf,image/jpeg,image/png">
                        <p class="ip-field-help"><?= esc($formats . ' ' . trans('f24_receipt_help', '', 'La ricevuta del versamento. Per caricarne molte insieme usa Importa quietanze.')) ?></p>
                        <?php /* Il protocollo si legge dalla quietanza ma si salva con la delega. */ ?>
                        <input type="hidden" name="f24_receipt_protocol" id="f24_receipt_protocol"
                               value="<?= esc((string) $model->formValue('f24_receipt_protocol')) ?>">
                        <p class="ip-number-help<?= !empty($receipt_note_error) ? ' ip-field-error' : '' ?>" id="f24-receipt-status" role="status" data-no-info-tip<?= empty($receipt_note) ? ' hidden' : '' ?>><?= esc($receipt_note ?? '') ?></p>
                        <?php if (!empty($f24_id) && $model->formValue('f24_receipt_file')): ?>
                            <?= view('f24/partial_attachment', [
                                'label'       => $receiptLabel,
                                'downloadUrl' => site_url('f24/receipt/' . (int) $f24_id),
                                'previewUrl'  => site_url('f24/receipt/view/' . (int) $f24_id),
                                'removeForm'  => 'f24-remove-receipt',
                                'protocol'    => (string) $model->formValue('f24_receipt_protocol'),
                            ]) ?>
                        <?php endif; ?>
                        <?php if (!empty($errors['f24_receipt_protocol'])): ?><span class="ip-field-error"><?= esc($errors['f24_receipt_protocol']) ?></span><?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <?php /* Righe dei tributi, facoltative: la delega resta un totale con
                 il modello allegato. Compilate, l'importo diventa il loro saldo
                 e l'app sa che cosa si è compensato (il credito IVA annuale,
                 codice 6099, esce dal riporto della liquidazione). */ ?>
        <?php
        $lineAmount = static fn ($v): string => is_numeric($v) && (float) $v != 0.0 ? format_amount((float) $v) : (string) ($v === null || is_numeric($v) ? '' : $v);
        ?>
        <section class="ip-doc-section" id="f24-lines"
                 data-thousands="<?= esc((string) get_setting('thousands_separator', '.'), 'attr') ?>"
                 data-decimal="<?= esc((string) get_setting('decimal_point', ','), 'attr') ?>"
                 data-currency-symbol="<?= esc((string) currency_symbol(), 'attr') ?>"
                 data-currency-placement="<?= esc((string) get_setting('currency_symbol_placement', 'before'), 'attr') ?>">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">3</span>
                <h2 class="ip-doc-section__title"><?= trans('f24_lines_title', '', 'Tributi') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <p class="ip-number-help ip-f24-lines-help"><?= trans('f24_lines_help', '', 'Facoltativo. Con le righe l\'importo è il loro saldo; il credito IVA 6099 si scala da solo dalla liquidazione.') ?></p>
                <?php if (!empty($errors['f24_lines'])): ?><p class="ip-field-error" role="alert"><?= esc($errors['f24_lines']) ?></p><?php endif; ?>
                <?php /* Blocchi per sezione, come nel dettaglio della quietanza:
                         ogni tipologia ha il suo titolo e la sua tabella; le righe
                         lette dal PDF finiscono nel blocco della loro sezione. */ ?>
                <div data-f24-blocks>
                    <?php foreach (($line_groups ?? []) as $section => $group): ?>
                        <?= view('f24/partial_lines_block', [
                            'section' => $section,
                            'label'   => $group['label'],
                            'rows'    => array_map(static fn (array $line): array => [
                                'code'    => (string) ($line['f24_line_code'] ?? ''),
                                'year'    => (string) ($line['f24_line_year'] ?? ''),
                                'debit'   => $lineAmount($line['f24_line_debit'] ?? ''),
                                'credit'  => $lineAmount($line['f24_line_credit'] ?? ''),
                                'section' => (string) ($line['f24_line_section'] ?? $section),
                                'details' => (string) ($line['f24_line_details'] ?? ''),
                            ], $group['lines']),
                        ]) ?>
                    <?php endforeach; ?>
                </div>
                <?php /* Le sezioni che il modulo non ha ancora: prima un blocco
                         nuovo nasceva solo dalla quietanza letta, e a mano si
                         scriveva soltanto nell'Erario — un contributo INPS o
                         l'IMU finivano salvati come tributi erariali. Le voci
                         delle sezioni già presenti si nascondono (script).
                         Strategia «fixed»: la card ha overflow nascosto e il
                         menu, aperto in fondo alla sezione, veniva tagliato
                         dopo la prima voce. */ ?>
                <div class="dropdown ip-f24-add-section" data-f24-add-section>
                    <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
                            data-bs-popper-config='{"strategy":"fixed"}'>
                        <i class="fa fa-solid fa-plus" aria-hidden="true"></i><?= trans('f24_section_add', '', 'Aggiungi sezione') ?>
                    </button>
                    <ul class="dropdown-menu">
                        <?php foreach (($section_labels ?? []) as $sectionKey => $sectionLabel): ?>
                            <li data-f24-section-item="<?= esc($sectionKey, 'attr') ?>"><button type="button" class="dropdown-item" data-f24-section-add="<?= esc($sectionKey, 'attr') ?>"><?= esc($sectionLabel) ?></button></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="ip-f24-totals" data-f24-totals hidden>
                    <span class="ip-f24-totals__label"><?= trans('f24_lines_totals', '', 'Totali delle righe') ?></span>
                    <dl class="ip-f24-totals__figures">
                        <div><dt><?= trans('f24_line_debit', '', 'A debito') ?></dt><dd data-f24-debit></dd></div>
                        <div><dt><?= trans('f24_line_credit', '', 'A credito') ?></dt><dd data-f24-line-credit></dd></div>
                        <div class="ip-f24-totals__balance"><dt><?= trans('f24_lines_balance', '', 'Saldo') ?></dt><dd data-f24-total></dd></div>
                    </dl>
                </div>
                <p class="ip-field-error ip-f24-totals__message" data-f24-total-message role="alert" hidden></p>
                <span class="visually-hidden" data-f24-total-status role="status"></span>
                <?php /* Controllo del credito IVA 6099: dice quanto credito resta
                         per l'anno della delega e quanto ne hanno già preso le
                         altre. Non blocca il salvataggio — un 6099 che supera il
                         credito si segnala, non si rifiuta: la cifra può venire
                         da una dichiarazione che l'app non conosce ancora. */ ?>
                <?php $credit = $vat_credit ?? []; ?>
                <div class="ip-f24-credit" data-f24-credit
                     data-available="<?= esc(number_format((float) ($credit['available'] ?? 0), 2, '.', ''), 'attr') ?>"
                     data-other="<?= esc(number_format((float) ($credit['other'] ?? 0), 2, '.', ''), 'attr') ?>"
                     data-credit-year="<?= (int) ($credit['credit_year'] ?? 0) ?>"
                     data-manual="<?= !empty($credit['manual']) ? '1' : '0' ?>">
                    <p class="ip-number-help">
                        <?= esc(sprintf(trans('f24_credit_title', '', 'Credito IVA %d compensato nel %d'), (int) ($credit['credit_year'] ?? 0), (int) ($credit['year'] ?? 0))) ?>
                        ·
                        <?= esc(sprintf(trans('f24_credit_available', '', 'disponibile %s'), format_currency((float) ($credit['available'] ?? 0)))) ?><?php if (!empty($credit['manual'])): ?> <?= esc(trans('f24_credit_manual', '', '(scritto a mano in Liquidazione IVA)')) ?><?php endif; ?>
                        ·
                        <?= esc(sprintf(trans('f24_credit_other', '', 'già compensato in altre deleghe %s'), format_currency((float) ($credit['other'] ?? 0)))) ?>
                        ·
                        <?= esc(trans('f24_credit_here', '', 'in questa delega')) ?>
                        <span data-f24-credit-here><?= esc(format_currency((float) ($credit['here'] ?? 0))) ?></span>
                    </p>
                    <p class="ip-field-error" data-f24-credit-warning role="alert"<?= ($credit['over'] ?? 0) > 0 ? '' : ' hidden' ?>>
                        <?= esc(sprintf(trans('f24_credit_over', '', 'Supera il credito disponibile di %s: controlla le righe 6099, il salvataggio resta possibile.'), format_currency((float) ($credit['over'] ?? 0)))) ?>
                    </p>
                </div>
                <template id="f24-line-template"><?= view('f24/partial_line', ['line' => ['code' => '', 'year' => '', 'debit' => '', 'credit' => '']]) ?></template>
                <template id="f24-block-template"><?= view('f24/partial_lines_block', ['section' => 'ERARIO', 'label' => '', 'rows' => []]) ?></template>
            </div>
        </section>
    </div>
</form>
<?php /* I form di rimozione stanno fuori dal form principale: un form dentro un
         form non è valido, e il browser lo scarta facendo finire il click sul
         form grande. I pulsanti li richiamano con l'attributo form="...". */ ?>
<?php if (!empty($f24_id) && $model->formValue('f24_file')): ?>
<form method="post" action="<?= site_url('f24/remove-document/' . (int) $f24_id . '/model') ?>" id="f24-remove-model" class="ip-inline-form">
    <?= csrf_field() ?>
</form>
<?php endif; ?>
<?php if (!empty($f24_id) && $model->formValue('f24_receipt_file')): ?>
<form method="post" action="<?= site_url('f24/remove-document/' . (int) $f24_id . '/receipt') ?>" id="f24-remove-receipt" class="ip-inline-form">
    <?= csrf_field() ?>
</form>
<?php endif; ?>
<script>
    (function () {
        // Agganciato alla sezione, che ogni navigazione parziale ricrea: niente
        // ascoltatori su document che si moltiplicherebbero a ogni visita.
        const box = document.getElementById('f24-lines');
        if (!box) { return; }
        const blocksEl = box.querySelector('[data-f24-blocks]');
        const amount = document.getElementById('f24_amount');
        const totalsEl = box.querySelector('[data-f24-totals]');
        const debitEl = box.querySelector('[data-f24-debit]');
        const lineCreditEl = box.querySelector('[data-f24-line-credit]');
        const totalEl = box.querySelector('[data-f24-total]');
        const totalMessage = box.querySelector('[data-f24-total-message]');
        const totalStatus = box.querySelector('[data-f24-total-status]');
        const tpl = document.getElementById('f24-line-template');
        const blockTpl = document.getElementById('f24-block-template');
        const sectionOrder = <?= json_encode(\App\Services\F24Lines::SECTIONS) ?>;

        // Una riga nuova nasce nel blocco della sua sezione: il campo nascosto
        // porta la sezione, così al salvataggio la riga torna nel suo blocco.
        const makeRow = (l, section) => {
            const row = tpl.content.cloneNode(true).firstElementChild;
            row.querySelector('[name="line_section[]"]').value = section;
            row.querySelector('[name="line_code[]"]').value = l.code || '';
            row.querySelector('[name="line_year[]"]').value = l.year ?? '';
            row.querySelector('[name="line_debit[]"]').value = l.debit || '';
            row.querySelector('[name="line_credit[]"]').value = l.credit || '';
            const details = String(l.details || '');
            row.querySelector('[name="line_details[]"]').value = details;
            return row;
        };

        // Il menu «Aggiungi sezione» offre solo le sezioni che il modulo non
        // ha: un secondo blocco INPS dividerebbe le righe di una sezione in
        // due tabelle. Con tutte presenti il menu sparisce.
        const addSection = box.querySelector('[data-f24-add-section]');
        const syncSections = () => {
            if (!addSection) { return; }
            let missing = 0;
            addSection.querySelectorAll('[data-f24-section-item]').forEach((item) => {
                const present = !!blocksEl.querySelector('.ip-f24-block[data-f24-section="' + item.dataset.f24SectionItem + '"]');
                item.hidden = present;
                if (!present) { missing++; }
            });
            addSection.hidden = missing === 0;
        };

        // Un blocco nuovo va al suo posto nell'ordine del dettaglio
        // dell'Agenzia, non in coda: INPS dopo Erario anche se aggiunto dopo IMU.
        const makeBlock = (section, label) => {
            const block = blockTpl.content.cloneNode(true).firstElementChild;
            block.dataset.f24Section = section;
            block.querySelector('.ip-f24-block__title').textContent = label;
            return block;
        };
        const placeBlock = (block) => {
            const rank = (s) => { const i = sectionOrder.indexOf(s); return i < 0 ? sectionOrder.length : i; };
            const next = [...blocksEl.querySelectorAll('.ip-f24-block')]
                .find((b) => rank(b.dataset.f24Section) > rank(block.dataset.f24Section));
            blocksEl.insertBefore(block, next || null);
        };

        // Un blocco resta finché ha righe; tolta l'ultima sparisce, tranne
        // quando è l'unico: la sezione vuota deve tenere il suo pulsante.
        const pruneBlocks = () => {
            const blocks = blocksEl ? blocksEl.querySelectorAll('.ip-f24-block') : [];
            if (blocks.length > 1) {
                blocks.forEach((block) => {
                    if (!block.querySelector('tbody tr')) { block.remove(); }
                });
            }
            syncSections();
        };
        const th = box.dataset.thousands || '.';
        const dec = box.dataset.decimal || ',';
        const curSym = box.dataset.currencySymbol || '€';
        const curPlace = box.dataset.currencyPlacement || 'before';

        // Controllo del credito 6099: stessi numeri del server (anno del
        // credito e anno della delega), così quello che si legge mentre si
        // scrive è quello che la pagina direbbe dopo un salvataggio.
        const creditBox = box.querySelector('[data-f24-credit]');
        const creditHereEl = creditBox ? creditBox.querySelector('[data-f24-credit-here]') : null;
        const creditWarnEl = creditBox ? creditBox.querySelector('[data-f24-credit-warning]') : null;
        const creditYear = creditBox ? Number(creditBox.dataset.creditYear || 0) : 0;
        const creditCents = (name) => Math.round(Number(creditBox.dataset[name] || 0) * 100);
        const creditAvailable = creditBox ? creditCents('available') : 0;
        const creditOther = creditBox ? creditCents('other') : 0;
        const creditManual = creditBox ? creditBox.dataset.manual === '1' : false;
        const vatCode = <?= json_encode(\App\Services\F24Lines::VAT_ANNUAL_CREDIT) ?>;
        const creditOverText = <?= json_encode(trans('f24_credit_over', '', 'Supera il credito disponibile di %s: controlla le righe 6099, il salvataggio resta possibile.')) ?>;

        // Con una cifra scritta a mano in Liquidazione IVA il confronto è solo
        // con l'aggiunta di questa delega: chi l'ha scritta ha già tolto le
        // compensazioni che conosceva.
        const updateCredit = (vat) => {
            if (!creditBox) { return; }
            creditHereEl.textContent = formatCurrency(vat);
            const over = Math.max(0, (creditManual ? vat : vat + creditOther) - creditAvailable);
            creditWarnEl.hidden = over === 0;
            creditWarnEl.textContent = creditOverText.replace('%s', formatCurrency(over));
        };

        const parse = (v) => {
            v = String(v || '').trim();
            if (v === '') { return 0; }
            const n = Number(v.split(th).join('').replace(dec, '.'));
            return Number.isFinite(n) ? Math.round(n * 100) : NaN;
        };
        // A mano e non con toLocaleString: in italiano non raggruppa le cifre
        // sotto i 10.000, e il campo deve somigliare agli altri importi.
        const format = (cents) => {
            const [int, frac] = (cents / 100).toFixed(2).split('.');
            return int.replace(/\B(?=(\d{3})+(?!\d))/g, th) + dec + frac;
        };
        const formatCurrency = (cents) => {
            const num = format(cents);
            if (curPlace === 'before') { return curSym + num; }
            if (curPlace === 'beforespace') { return curSym + '\u00A0' + num; }
            if (curPlace === 'afterspace') { return num + '\u00A0' + curSym; }
            return num + curSym;
        };

        // Il totale nella testata è lo stesso importo del campo: resta
        // sott'occhio anche quando si è scorso fino ai tributi in fondo, e
        // segue le righe mentre si scrivono, senza dover risalire.
        const headerTotal = document.querySelector('[data-f24-total-mirror]');
        const setHeaderTotal = (cents) => {
            if (headerTotal) { headerTotal.textContent = Number.isFinite(cents) ? formatCurrency(cents) : '—'; }
        };
        const syncHeaderTotal = () => {
            const raw = String(amount.value || '').trim();
            setHeaderTotal(raw === '' ? NaN : parse(raw));
        };

        // Il riepilogo distingue le due somme dal saldo che finisce nella delega.
        const showTotals = (debit, credit, visible, message = '') => {
            const balance = formatCurrency(Math.max(0, debit - credit));
            totalsEl.hidden = !visible;
            if (visible) {
                debitEl.textContent = formatCurrency(debit);
                lineCreditEl.textContent = formatCurrency(credit);
                totalEl.textContent = balance;
            }
            totalMessage.hidden = message === '';
            totalMessage.textContent = message;
            const status = message || (visible ? <?= json_encode(trans('f24_lines_balance', '', 'Saldo')) ?> + ': ' + balance : '');
            if (totalStatus.textContent !== status) { totalStatus.textContent = status; }
        };

        // Con almeno una riga compilata l'importo è il saldo delle righe: il
        // campo diventa di sola lettura, e il server lo ricalcola comunque.
        const refresh = () => {
            let debit = 0, credit = 0, filled = 0, bad = false, vat = 0;
            box.querySelectorAll('tbody tr').forEach((tr) => {
                const d = parse(tr.querySelector('[name="line_debit[]"]').value);
                const c = parse(tr.querySelector('[name="line_credit[]"]').value);
                const code = tr.querySelector('[name="line_code[]"]').value.trim();
                if (code === vatCode && Number(tr.querySelector('[name="line_year[]"]').value) === creditYear && !Number.isNaN(c)) {
                    vat += c;
                }
                if (code === '' && d === 0 && c === 0) { return; }
                filled++;
                if (Number.isNaN(d) || Number.isNaN(c)) { bad = true; return; }
                debit += d; credit += c;
            });
            updateCredit(vat);
            if (filled === 0) {
                amount.readOnly = false;
                showTotals(0, 0, false);
                syncHeaderTotal();
                return;
            }
            amount.readOnly = true;
            if (bad) {
                showTotals(0, 0, false, <?= json_encode(trans('f24_lines_bad', '', 'Controlla gli importi delle righe.')) ?>);
                syncHeaderTotal();
                return;
            }
            const saldo = debit - credit;
            showTotals(debit, credit, true, saldo < 0 ? <?= json_encode(trans('f24_lines_negative', '', 'I crediti superano i debiti.')) ?> : '');
            amount.value = format(Math.max(0, saldo));
            setHeaderTotal(Math.max(0, saldo));
        };

        box.addEventListener('click', (e) => {
            const add = e.target.closest('[data-f24-add]');
            if (add) {
                const block = add.closest('.ip-f24-block');
                const row = makeRow({}, block ? block.dataset.f24Section : 'ERARIO');
                block.querySelector('tbody').appendChild(row);
                row.querySelector('input[type="text"]').focus();
                refresh();
            }
            const pick = e.target.closest('[data-f24-section-add]');
            if (pick) {
                const section = pick.dataset.f24SectionAdd;
                let block = blocksEl.querySelector('.ip-f24-block[data-f24-section="' + section + '"]');
                if (!block) {
                    block = makeBlock(section, pick.textContent.trim());
                    placeBlock(block);
                }
                const row = makeRow({}, section);
                block.querySelector('tbody').appendChild(row);
                // Il blocco Erario vuoto di partenza non serve più se si è
                // scelta un'altra sezione: resterebbe un titolo senza righe.
                pruneBlocks();
                row.querySelector('input[type="text"]').focus();
                refresh();
            }
            const remove = e.target.closest('[data-f24-remove]');
            if (remove) {
                remove.closest('tr').remove();
                pruneBlocks();
                refresh();
            }
        });
        box.addEventListener('input', refresh);
        // Senza righe l'importo si scrive a mano: la testata lo segue anche lì.
        if (amount) { amount.addEventListener('input', syncHeaderTotal); }
        refresh();
        syncSections();

        // Lettura della quietanza appena scelta: i tributi letti dal PDF
        // compilano le righe qui sopra — e l'importo diventa il loro saldo,
        // come quando si scrivono a mano — più data di versamento e
        // protocollo. Le righe presenti si sostituiscono: chi sceglie un
        // altro file sta dicendo che è quello il documento, e le righe
        // vecchie erano di un altro. La POST non scrive niente ma rinnova il
        // token: quello nuovo arriva nel JSON e va rimesso nel campo nascosto,
        // perché il salvataggio subito dopo parte dallo stesso modulo.
        const receiptInput = document.getElementById('f24_receipt_file');
        const receiptStatus = document.getElementById('f24-receipt-status');
        const paidInput = document.getElementById('f24_paid_date');
        const protocolInput = document.getElementById('f24_receipt_protocol');
        const dueInput = document.getElementById('f24_due_date');
        const periodInput = document.getElementById('f24_period');
        const bankInput = document.getElementById('bank_account_id');
        // La scadenza nasce col valore di oggi già nel campo: finché resta
        // quello, chi compila non l'ha toccata e la data del documento può
        // prenderne il posto come presunta; cambiata a mano, non si tocca.
        const initialDue = dueInput ? dueInput.value : '';
        const parseUrl = <?= json_encode(site_url('f24/parse_receipt')) ?>;
        const readLinesText = <?= json_encode(trans('f24_receipt_parsed_lines', '', '%d tributi letti dalla quietanza')) ?>;
        const readAmountText = <?= json_encode(trans('f24_receipt_parsed_amount', '', 'Importo, data e protocollo letti dalla quietanza')) ?>;
        const readingText = <?= json_encode(trans('f24_receipt_reading', '', 'Lettura della quietanza in corso…')) ?>;
        const readFailedText = <?= json_encode(trans('f24_receipt_read_failed', '', 'Quietanza non letta: riprova o compila a mano.')) ?>;

        const setReceiptStatus = (text, isError) => {
            if (!receiptStatus) { return; }
            receiptStatus.hidden = text === '';
            receiptStatus.textContent = text;
            receiptStatus.classList.toggle('ip-field-error', !!isError);
        };

        if (receiptInput) {
            receiptInput.addEventListener('change', () => {
                const file = receiptInput.files && receiptInput.files[0];
                if (!file) {
                    setReceiptStatus('', false);
                    return;
                }

                const form = receiptInput.closest('form');
                const token = form ? form.querySelector('input[type="hidden"]') : null;
                const data = new FormData();
                if (token) { data.append(token.name, token.value); }
                data.append('receipt', file);

                // Nuovo file: i dati del documento precedente non valgono più.
                if (protocolInput) { protocolInput.value = ''; }
                if (paidInput) { paidInput.value = ''; }
                setReceiptStatus(readingText, false);
                fetch(parseUrl, { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then((r) => r.json().then((j) => ({ ok: r.ok, j })))
                    .then(({ ok, j }) => {
                        if (!j) {
                            setReceiptStatus(readFailedText, true);
                            return;
                        }

                        // La lettura è una POST come le altre e rinnova il
                        // token: il modulo resta aperto, quindi il campo
                        // nascosto prende quello appena arrivato. Senza,
                        // il salvataggio subito dopo veniva respinto come
                        // «pagina rimasta aperta troppo a lungo».
                        if (j.csrf && token) {
                            token.value = String(j.csrf);
                        }

                        if (!ok) {
                            setReceiptStatus(readFailedText, true);
                            return;
                        }
                        if (j.error) {
                            setReceiptStatus(String(j.error), true);
                            return;
                        }

                        if (j.date_display && paidInput) { paidInput.value = j.date_display; }
                        if (j.protocol && protocolInput) { protocolInput.value = j.protocol; }

                        // I dati della delega che mancano si compilano dal
                        // documento, senza sovrascrivere quelli già scritti:
                        // scadenza presunta, periodo del versamento, conto
                        // dalla filiale ABI/CAB quando è unico.
                        if (j.date_display && dueInput && (dueInput.value === '' || dueInput.value === initialDue)) {
                            dueInput.value = j.date_display;
                        }
                        if (j.date && periodInput && periodInput.value.trim() === '') {
                            const parts = String(j.date).split('-');
                            if (parts.length === 3) { periodInput.value = parts[1] + '/' + parts[0]; }
                        }
                        if (j.bank_account_id && bankInput && bankInput.value === '') {
                            bankInput.value = String(j.bank_account_id);
                            bankInput.dispatchEvent(new Event('change', { bubbles: true }));
                        }

                        if (j.lines && j.lines.length) {
                            // I blocchi si rifanno dalle sezioni del documento,
                            // come nel dettaglio della quietanza: le righe del
                            // PDF entrano nel blocco della loro tipologia.
                            blocksEl.replaceChildren();
                            const bySection = new Map();
                            j.lines.forEach((l) => {
                                const s = String(l.section || 'ERARIO').toUpperCase();
                                if (!bySection.has(s)) { bySection.set(s, { label: l.section_label || s, lines: [] }); }
                                bySection.get(s).lines.push(l);
                            });
                            const ordered = sectionOrder.filter((s) => bySection.has(s))
                                .concat([...bySection.keys()].filter((s) => !sectionOrder.includes(s)));
                            ordered.forEach((s) => {
                                const group = bySection.get(s);
                                const block = makeBlock(s, group.label);
                                group.lines.forEach((l) => block.querySelector('tbody').appendChild(makeRow(l, s)));
                                blocksEl.appendChild(block);
                            });
                            syncSections();
                            // Stesso giro di chi scrive a mano: il saldo delle
                            // righe riscrive l'importo e lo chiude in sola lettura.
                            box.dispatchEvent(new Event('input', { bubbles: true }));
                            setReceiptStatus(j.warning ? String(j.warning) : readLinesText.replace('%d', String(j.lines.length)), false);
                        } else if (j.amount !== null && j.amount !== undefined) {
                            amount.value = format(Math.round(Number(j.amount) * 100));
                            amount.readOnly = false;
                            syncHeaderTotal();
                            setReceiptStatus(j.warning ? String(j.warning) : readAmountText, false);
                        } else if (j.warning) {
                            setReceiptStatus(String(j.warning), false);
                        } else {
                            setReceiptStatus(readFailedText, true);
                        }
                    })
                    .catch(() => setReceiptStatus(readFailedText, true));
            });
        }
    })();
</script>
<?= $this->endSection() ?>
