<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php $this->setVar('pageTitle', trans('import_f24_receipts_title', '', 'Importa quietanze F24')); ?>
<?php
$actions = '<div class="ip-header-actions">'
    . '<a class="btn btn-sm btn-secondary" href="' . site_url('f24') . '">' . trans('back', '', 'Torna agli F24') . '</a>'
    . '<button type="submit" form="f24_import_form" class="btn btn-sm btn-success"><i class="fa fa-solid fa-upload" aria-hidden="true"></i> ' . trans('import', '', 'Importa') . '</button>'
    . '</div>';
?>
<?= $this->include('layout/headerbar', ['title' => trans('import_f24_receipts_title', '', 'Importa quietanze F24'), 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form ip-import-layout">
    <?php if ($results !== null): ?>
        <?php
        /* L'esito resta sulla pagina invece di finire in un toast: chi
           importa dieci quietanze deve poter vedere quali sono rimaste fuori
           e perché, per allegarle a mano alla delega giusta. */
        $labels = [
            'matched'   => ['text-bg-success', trans('f24_receipt_matched', '', 'Abbinata')],
            'created'   => ['text-bg-info', trans('f24_receipt_created', '', 'F24 creato')],
            'duplicate' => ['text-bg-secondary', trans('f24_receipt_duplicate', '', 'Già importata')],
            'unmatched' => ['text-bg-warning', trans('f24_receipt_unmatched', '', 'Da abbinare a mano')],
        ];
        ?>
        <?php /* Un elenco di file, quindi la card delle liste: nella sezione
                 da documento la tabella non aveva il rientro della testata né
                 le intestazioni delle altre liste. */ ?>
        <div class="card ip-table-card">
            <div class="card-header ip-table-card-header">
                <div class="ip-table-card-title">
                    <h2 class="ip-table-card-label">
                        <?= trans('import_result', '', 'Esito') ?>:
                        <?= (int) $matched ?> / <?= count($results) ?> <?= trans('f24_receipts_matched', '', 'quietanze registrate') ?>
                    </h2>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr>
                        <th scope="col"><?= trans('file', '', 'File') ?></th>
                        <th scope="col" class="amount"><?= trans('amount', '', 'Importo') ?></th>
                        <th scope="col"><?= trans('paid_on', '', 'Versato il') ?></th>
                        <th scope="col"><?= trans('protocol', '', 'Protocollo') ?></th>
                        <th scope="col"><?= trans('status', '', 'Esito') ?></th>
                        <th scope="col"><?= trans('actions', '', 'Azioni') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($results as $r): ?>
                        <tr>
                            <td class="text-break"><?= esc($r['name']) ?></td>
                            <td class="amount"><?= isset($r['data']['amount']) ? format_currency($r['data']['amount']) : '—' ?></td>
                            <td><?= !empty($r['data']['date']) ? esc(date_from_mysql($r['data']['date'])) : '—' ?></td>
                            <td><?= esc($r['data']['protocol'] ?? '—') ?></td>
                            <td>
                                <span class="badge ip-status <?= $labels[$r['status']][0] ?>"><?= $labels[$r['status']][1] ?></span>
                                <?php if (in_array($r['status'], ['matched', 'created'], true)): ?>
                                    <a href="<?= site_url('f24/form/' . (int) $r['f24_id']) ?>"><?= trans('view', '', 'Apri F24') ?></a>
                                    <?php if (!empty($r['lines_note'])): ?><div class="small text-muted"><?= esc($r['lines_note']) ?></div><?php endif; ?>
                                <?php elseif (!empty($r['reason'])): ?>
                                    <small class="text-muted"><?= esc($r['reason']) ?></small>
                                    <?php if (!empty($r['saved'])): ?>
                                        <div class="small"><?= trans('f24_pending_saved', '', 'Conservata tra le quietanze da abbinare.') ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (!empty($r['delega'])): ?>
                                    <?php /* La delega persa per un conflitto: si
                                           apre per vedere quale quietanza l'ha
                                           presa. */ ?>
                                    <div class="small"><a href="<?= site_url('f24/form/' . (int) $r['f24_id']) ?>"><?= esc($r['delega']) ?></a></div>
                                <?php endif; ?>
                                <?php if (!empty($r['candidates'])): ?>
                                    <?php /* Le deleghe possibili, ciascuna apribile:
                                           da lì si allega la quietanza a quella
                                           giusta. */ ?>
                                    <ul class="mb-0 small">
                                        <?php foreach ($r['candidates'] as $candidata): ?>
                                            <li><a href="<?= site_url('f24/form/' . (int) $candidata['id']) ?>"><?= esc($candidata['label']) ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                /* Il documento caricato, quando è stato conservato: sulla
                                   delega abbinata o creata passa dalla quietanza allegata,
                                   in attesa da abbinare passa dalla sua riga. Scarica lo
                                   porta via, Visualizza lo apre nel browser in una scheda
                                   nuova: controllare dieci quietanze non deve lasciare
                                   questa pagina. I doppioni e i file rifiutati non sono
                                   stati scritti, quindi non hanno nessun pulsante. */
                                $docScarica = $docVisualizza = null;
                                if (in_array($r['status'], ['matched', 'created'], true) && !empty($r['f24_id'])) {
                                    $docScarica    = site_url('f24/receipt/' . (int) $r['f24_id']);
                                    $docVisualizza = site_url('f24/receipt/view/' . (int) $r['f24_id']);
                                } elseif (!empty($r['pending_id'])) {
                                    $docScarica    = site_url('f24/import/file/' . (int) $r['pending_id']);
                                    $docVisualizza = site_url('f24/import/file/view/' . (int) $r['pending_id']);
                                }
                                ?>
                                <?php if ($docScarica !== null): ?>
                                    <a class="btn btn-sm btn-secondary" href="<?= $docScarica ?>" data-no-pjax data-no-skeleton><i class="fa fa-solid fa-download" aria-hidden="true"></i> <?= trans('f24_download_document', '', 'Scarica') ?></a>
                                    <a class="btn btn-sm btn-secondary" href="<?= $docVisualizza ?>" target="_blank" rel="noopener"><i class="fa fa-solid fa-eye" aria-hidden="true"></i> <?= trans('f24_view_document', '', 'Visualizza nel browser') ?></a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($results)): ?>
                        <tr><td colspan="6" class="text-muted"><?= trans('no_files', '', 'Nessun file caricato.') ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php
    /* Le quietanze che l'abbinamento non ha sistemato restano qui, con il
       file già salvato: prima venivano scartate e per allegarle bisognava
       ricaricare il PDF una per una. L'elenco sta sopra al caricamento perché
       è quello che c'è da fare adesso. */
    if (!empty($pending)):
    ?>
        <section class="ip-doc-section" id="f24-pending">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step"><i class="fa fa-solid fa-clock" aria-hidden="true"></i></span>
                <h2 class="ip-doc-section__title">
                    <?= trans('f24_pending_title', '', 'Quietanze da abbinare') ?>
                    <span class="badge text-bg-secondary"><?= count($pending) ?></span>
                </h2>
            </div>
            <div class="ip-doc-section__body">
                <p class="ip-number-help"><?= trans('f24_pending_help', '', 'Conservate con il file e i dati letti: scegli la delega e abbina, senza ricaricare il PDF.') ?></p>
                <?php /* Una scheda per quietanza, non una tabella: a 375px sette
                         colonne con un select dentro allargavano la pagina, e il
                         select restava largo 48px. */ ?>
                <?php
                /* Deleghe per id: quelle della quietanza arrivano già ordinate
                   per vicinanza al versamento, e le altre restano comunque
                   raggiungibili sotto, così si può correggere il suggerimento. */
                $deleghe = [];
                foreach ($open_f24 ?? [] as $f) {
                    $deleghe[(int) $f['f24_id']] = $f;
                }
                $etichettaDelega = static fn (array $f): string => date_from_mysql((string) $f['f24_due_date']) . ' · ' . format_currency($f['f24_amount']);
                ?>
                <ul class="ip-pending">
                    <?php foreach ($pending as $p): ?>
                        <li class="ip-pending__item">
                            <div>
                                <div class="ip-pending__head">
                                    <a class="ip-pending__file" href="<?= site_url('f24/import/file/view/' . (int) $p['receipt_id']) ?>" target="_blank" rel="noopener" title="<?= esc(trans('f24_view_document', '', 'Visualizza nel browser'), 'attr') ?>">
                                        <?= esc($p['receipt_original'] ?: $p['receipt_file']) ?>
                                    </a>
                                    <span class="ip-pending__amount"><?= $p['receipt_amount'] !== null ? format_currency($p['receipt_amount']) : '—' ?></span>
                                </div>
                                <p class="ip-pending__meta">
                                    <?= trans('paid_on', '', 'Versato il') ?> <?= !empty($p['receipt_date']) ? esc(date_from_mysql((string) $p['receipt_date'])) : '—' ?>
                                    · <?= trans('protocol', '', 'Protocollo') ?> <?= esc($p['receipt_protocol'] ?: '—') ?>
                                </p>
                                <?php if (!empty($p['receipt_reason'])): ?>
                                    <p class="ip-number-help"><?= esc((string) $p['receipt_reason']) ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="ip-pending__actions">
                                <a class="btn btn-sm btn-secondary" href="<?= site_url('f24/import/file/' . (int) $p['receipt_id']) ?>" data-no-pjax data-no-skeleton><i class="fa fa-solid fa-download" aria-hidden="true"></i> <?= trans('f24_download_document', '', 'Scarica') ?></a>
                                <a class="btn btn-sm btn-secondary" href="<?= site_url('f24/import/file/view/' . (int) $p['receipt_id']) ?>" target="_blank" rel="noopener"><i class="fa fa-solid fa-eye" aria-hidden="true"></i> <?= trans('f24_view_document', '', 'Visualizza nel browser') ?></a>
                                <form method="POST" action="<?= site_url('f24/import/attach/' . (int) $p['receipt_id']) ?>">
                                    <?= csrf_field() ?>
                                    <?php
                                    /* Le deleghe con lo stesso importo stanno in cima e la più
                                       vicina al versamento è già selezionata: sono quelle che
                                       l'abbinamento automatico non ha saputo decidere, e cercarle
                                       fra tutte le deleghe aperte era il lavoro da fare a mano. */
                                    $candidati = array_values(array_filter(
                                        array_map('intval', $p['f24_candidates'] ?? []),
                                        static fn (int $id): bool => isset($deleghe[$id])
                                    ));
                                    $suggerita = isset($p['f24_suggested']) ? (int) $p['f24_suggested'] : null;
                                    $altre     = array_values(array_diff(array_keys($deleghe), $candidati));
                                    ?>
                                    <select name="f24_id" class="form-control form-control-sm simple-select" required
                                            aria-label="<?= esc(trans('f24_pending_attach_to', '', 'Abbina a'), 'attr') ?>">
                                        <option value=""><?= trans('f24_pending_choose', '', 'Scegli la delega') ?></option>
                                        <?php if ($candidati !== []): ?>
                                            <optgroup label="<?= esc(trans('f24_pending_same_amount', '', 'Stesso importo'), 'attr') ?>">
                                                <?php foreach ($candidati as $id): ?>
                                                    <?php /* Scadenza e importo bastano a distinguerle:
                                                             il periodo allungava l'opzione fino a
                                                             non leggerne la fine. */ ?>
                                                    <option value="<?= $id ?>"<?= $id === $suggerita ? ' selected' : '' ?>><?= esc($etichettaDelega($deleghe[$id])) ?></option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                            <?php if ($altre !== []): ?>
                                                <optgroup label="<?= esc(trans('f24_pending_other_forms', '', 'Altre deleghe'), 'attr') ?>">
                                                    <?php foreach ($altre as $id): ?>
                                                        <option value="<?= $id ?>"><?= esc($etichettaDelega($deleghe[$id])) ?></option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php foreach ($deleghe as $id => $f): ?>
                                                <option value="<?= $id ?>"><?= esc($etichettaDelega($f)) ?></option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-primary">
                                        <i class="fa fa-solid fa-link" aria-hidden="true"></i> <?= trans('f24_pending_attach', '', 'Abbina') ?>
                                    </button>
                                </form>
                                <form method="POST" action="<?= site_url('f24/import/discard/' . (int) $p['receipt_id']) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-secondary"
                                            data-bs-toggle="confirm"
                                            data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                            data-confirm-body="<?= esc(trans('f24_pending_discard_confirm', '', 'Scartare la quietanza? Il file viene eliminato.'), 'attr') ?>"
                                            data-confirm-ok="<?= esc(trans('f24_pending_discard', '', 'Scarta'), 'attr') ?>" data-confirm-danger="1">
                                        <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('f24_pending_discard', '', 'Scarta') ?>
                                    </button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
    <?php endif; ?>

    <form method="POST" action="<?= site_url('f24/import') ?>" enctype="multipart/form-data" id="f24_import_form">
        <?= csrf_field() ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">1</span>
                <h2 class="ip-doc-section__title"><?= trans('select_files', '', 'Quietanze da importare') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-field ip-file-drop">
                    <label class="ip-doc-label" for="receipts"><?= trans('f24_receipts_pdf', '', 'Quietanze (PDF)') ?></label>
                    <input type="file" name="receipts[]" id="receipts" class="ip-file-input" multiple
                           accept=".pdf,application/pdf" aria-describedby="receipts_help">
                    <p class="ip-field-help" id="receipts_help"><?= trans('f24_import_hint', '', 'Trascina qui le quietanze scaricate da Entratel/Fisconline o dall\'home banking.') ?></p>
                </div>
            </div>
        </section>

        <?php
        // Come vengono abbinate le quietanze: prima era un paragrafo unico da
        // quattro righe sotto il campo. Qui è un elenco accanto, la stessa
        // frase spezzata sui suoi periodi, così si vede prima di caricare.
        ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step"><i class="fa fa-solid fa-circle-info" aria-hidden="true"></i></span>
                <h2 class="ip-doc-section__title"><?= trans('import_what_happens', '', 'Cosa succede all\'importazione') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <ul class="ip-import-notes">
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('f24_import_note_match', '', 'Ogni quietanza viene allegata all\'F24 con lo stesso importo ancora senza quietanza (pagato o da pagare).') ?></li>
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('f24_import_note_create', '', 'Se non ce n\'è uno, l\'F24 viene creato dalla quietanza.') ?></li>
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('f24_import_note_dupes', '', 'Quelle già importate (stesso protocollo) vengono saltate.') ?></li>
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('f24_import_note_pending', '', 'Quelle che non si possono abbinare restano in elenco con il loro file, pronte da abbinare a una delega.') ?></li>
                </ul>
            </div>
        </section>
    </form>
</div>

<?= $this->endSection() ?>
