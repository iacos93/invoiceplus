<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
$this->setVar('pageTitle', trans('reconciliation', '', 'Riconciliazione bancaria'));
$btn = function ($key, $label) use ($state) {
    $cls = ($state === $key) ? 'btn-primary' : 'btn-secondary';
    return '<a href="' . site_url('reconciliation') . '?state=' . $key . '" class="btn ' . $cls . '">' . $label . '</a>';
};
$filters = '<div class="btn-group btn-group-sm index-options">'
         . $btn('open', trans('to_reconcile', '', 'Da abbinare'))
         . $btn('done', trans('reconciled', '', 'Abbinati'))
         . $btn('all',  trans('all', '', 'Tutti'))
         . '</div>';
?>
<?= $this->include('layout/headerbar', ['title' => trans('reconciliation', '', 'Riconciliazione bancaria'), 'filters' => $filters]) ?>

<div id="content" class="ip-doc-form">

    <?php
    // I riepiloghi coprono il filtro intero, non solo i movimenti della pagina.
    $transactionCount = (int) $summary['count'];
    $ip_open_count    = (int) $summary['open'];
    $sumIn            = (float) $summary['sum_in'];
    $sumOut           = (float) $summary['sum_out'];
    $deleteAllHelp    = selected_year() > 0
        ? 'Eliminare tutti i movimenti da abbinare dell\'azienda attiva per l\'anno selezionato? I movimenti già abbinati restano.'
        : 'Eliminare tutti i movimenti da abbinare dell\'azienda attiva? I movimenti già abbinati restano.';
    ?>
    <?= view('layout/summary_strip', ['items' => [
        ['label' => trans('transactions', '', 'Movimenti'), 'value' => (string) $transactionCount],
        ['label' => trans('to_reconcile', '', 'Da abbinare'), 'value' => (string) $ip_open_count, 'tone' => $ip_open_count ? 'warning' : 'default'],
        ['label' => 'Entrate', 'value' => format_currency($sumIn)],
        ['label' => 'Uscite', 'value' => format_currency($sumOut), 'tone' => $sumOut < 0 ? 'danger' : 'default'],
    ]]) ?>


    <section class="ip-doc-section">
        <div class="ip-doc-section__head">
            <span class="ip-doc-step"><i class="fa fa-solid fa-upload" aria-hidden="true"></i></span>
            <h2 class="ip-doc-section__title"><?= trans('import_statement', '', 'Importa estratto conto') ?></h2>
            <?php /* Niente elenco dei formati in testata: lo ripete per intero
                     la zona di caricamento qui sotto, dove serve. */ ?>
        </div>
        <div class="ip-doc-section__body">
            <?php /* Il caricamento non è una riga da aggiungere a una tabella:
                     è l'azione principale della sezione. Usa quindi la stessa
                     drop-zone dell'import (ip-import-drop), con il conto in
                     colonna accanto — prima un IPSelect da 120px stretto fra
                     file e pulsante non lasciava capire cosa fosse obbligatorio. */ ?>
            <form method="POST" action="<?= site_url('reconciliation/import') ?>"
                  enctype="multipart/form-data" class="ip-statement-upload" id="statement-upload">
                <?= csrf_field() ?>

                <label class="ip-import-drop" for="statement_file">
                    <span class="ip-import-drop__icon"><i class="fa fa-solid fa-cloud-upload" aria-hidden="true"></i></span>
                    <span class="ip-import-drop__text">
                        <span class="ip-import-drop__title">Trascina qui l’estratto conto o <u>sfoglia</u></span>
                        <span class="ip-import-drop__sub">CSV o Excel con intestazione, CAMT.053 (.xml) o rendicontazione CBI · un file per volta</span>
                    </span>
                    <input type="file" name="statement" id="statement_file"
                           accept=".csv,.xlsx,.xml,.txt,.cbi,.dat" required>
                </label>

                <div class="ip-statement-upload__side">
                    <label class="ip-doc-label" for="bank_account_id"><?= trans('bank_account', '', 'Conto') ?></label>
                    <select name="bank_account_id" id="bank_account_id" class="form-control input-sm simple-select"
                            data-placeholder="<?= esc(trans('no_account_selected', '', 'Nessun conto specifico'), 'attr') ?>">
                        <option value=""><?= trans('no_account_selected', '', 'Nessun conto specifico') ?></option>
                        <?php foreach ($accounts as $account): ?>
                            <?php /* Il conto predefinito è già scelto: un movimento
                                     senza conto non compare in Prima nota né nel
                                     saldo, e dimenticarlo costava un reimport. */ ?>
                            <option value="<?= (int) $account['bank_account_id'] ?>"<?= db_bool($account['bank_account_is_default'] ?? false) ? ' selected' : '' ?>><?= esc($account['bank_account_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <p class="ip-statement-file" id="statement_chosen" hidden>
                        <i class="fa fa-regular fa-file-lines" aria-hidden="true"></i>
                        <span></span>
                    </p>

                    <?php /* Acceso di serie: abbina solo quando numero in
                             causale e importo coincidono senza alternative, e
                             il movimento resta segnato come automatico. */ ?>
                    <div class="form-check ip-statement-auto">
                        <input type="checkbox" class="form-check-input" name="auto_match" id="auto_match" value="1" checked>
                        <label class="form-check-label" for="auto_match"
                               title="<?= esc(trans('auto_match', '', 'Abbina in automatico i movimenti certi'), 'attr') ?>"><?= trans('auto_match_short', '', 'Abbinamento automatico') ?></label>
                    </div>

                    <button type="submit" class="btn btn-sm btn-primary w-100">
                        <i class="fa fa-solid fa-upload" aria-hidden="true"></i> <?= trans('import_statement', '', 'Importa estratto conto') ?>
                    </button>
                </div>
            </form>

        </div>
    </section>

    <section class="ip-doc-section">
        <div class="ip-doc-section__head">
            <span class="ip-doc-step"><i class="fa fa-solid fa-right-left" aria-hidden="true"></i></span>
            <h2 class="ip-doc-section__title"><?= trans('transactions', '', 'Movimenti') ?></h2>
            <?php /* Il numero sta accanto al titolo, come nelle card degli
                     elenchi: spinto a destra finiva qui accanto al pulsante e
                     nelle regole in fondo alla testata, due posti diversi
                     per lo stesso dato. */ ?>
            <span class="ip-doc-section__count"><?= $transactionCount ?></span>
            <?php if ($ip_open_count > 0): ?>
                <form method="POST" action="<?= site_url('reconciliation/delete') ?>" class="ip-recon-delete-all">
                    <?= csrf_field() ?>
                    <input type="hidden" name="all" value="1">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="confirm"
                            data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                            data-confirm-body="<?= esc($deleteAllHelp, 'attr') ?>"
                            data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1">
                        <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> Elimina da abbinare (<?= $ip_open_count ?>)
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php /* Prima era una tabella a quattro colonne in cui l'azione
                 (abbinare) stava compressa nell'ultima cella accanto a una
                 causale bancaria spesso lunghissima. Ogni movimento è una
                 riga a cinque colonne con la sua intestazione — data,
                 descrizione, importo e azioni — così il verso del denaro si
                 legge dall'icona e dal colore prima ancora che dalla cifra,
                 e la proposta di abbinamento ha lo spazio per mostrare il
                 perché. Tracce fisse per importo e azioni: con la larghezza
                 al contenuto ogni riga partiva da un punto diverso e la
                 tabella si leggeva a scalini. Lo stato (nessun documento,
                 abbinato) sta nella seconda riga della descrizione, non
                 accanto ai pulsanti: i comandi restano su una riga sola. */ ?>
        <div class="ip-recon-thead" aria-hidden="true">
            <span class="ip-recon-thead__cell is-center"><?= trans('date', '', 'Data') ?></span>
            <span></span>
            <span class="ip-recon-thead__cell"><?= trans('description', '', 'Descrizione') ?></span>
            <span class="ip-recon-thead__cell is-right"><?= trans('amount', '', 'Importo') ?></span>
            <span></span>
        </div>
        <ul class="ip-recon-list">
            <?php $mesi = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic']; ?>
            <?php foreach ($transactions as $t): ?>
                <?php
                $amount = (float) $t['transaction_amount'];
                $isIn   = $amount >= 0;
                $done   = db_bool($t['is_reconciled']);
                $ts     = strtotime((string) $t['transaction_date']);
                $rowLinks      = $done ? ($links[(int) $t['transaction_id']] ?? []) : [];
                $hasCandidates = !$done && !empty($t['candidates']);
                ?>
                <?php $panel = 'recon-classify-' . (int) $t['transaction_id']; ?>
                <?php $expensePanel = 'recon-expense-' . (int) $t['transaction_id']; ?>
                <li class="ip-recon-row<?= $done ? ' is-done' : '' ?>">
                    <span class="ip-recon-date" aria-label="<?= esc(date_from_mysql($t['transaction_date']), 'attr') ?>">
                        <span class="ip-recon-date__day"><?= $ts ? date('d', $ts) : '' ?></span>
                        <span class="ip-recon-date__month"><?= $ts ? $mesi[(int) date('n', $ts) - 1] . ' ' . date('y', $ts) : '' ?></span>
                    </span>

                    <span class="ip-recon-dir <?= $isIn ? 'is-in' : 'is-out' ?>"
                          title="<?= $isIn ? 'Entrata' : 'Uscita' ?>">
                        <i class="fa fa-solid <?= $isIn ? 'fa-arrow-down' : 'fa-arrow-up' ?>" aria-hidden="true"></i>
                    </span>

                    <span class="ip-recon-desc">
                        <?php /* Una riga sola, come le altre celle delle liste:
                                 la causale intera sta nel title e nella
                                 finestra di scelta del documento. */ ?>
                        <span class="ip-recon-desc__text" title="<?= esc((string) $t['transaction_description'], 'attr') ?>"><?= esc($t['transaction_description']) ?></span>
                        <span class="ip-recon-desc__meta">
                            <?php if (!empty($t['bank_account_name'])): ?>
                                <span><i class="fa fa-solid fa-building-columns" aria-hidden="true"></i> <?= esc($t['bank_account_name']) ?></span>
                            <?php endif; ?>
                            <?php if ($done): ?>
                                <?php if (!empty($t['bank_account_name'])): ?><span class="ip-recon-meta-sep" aria-hidden="true">·</span><?php endif; ?>
                                <span class="ip-recon-matched">
                                    <i class="fa fa-solid <?= !empty($t['transaction_label']) ? 'fa-tags' : 'fa-circle-check' ?>" aria-hidden="true"></i>
                                    <?php if (!empty($t['transaction_label'])): ?>
                                        <?= esc($t['transaction_label']) ?>
                                    <?php elseif ($rowLinks): ?>
                                        <?php foreach ($rowLinks as $i => $link): ?>
                                            <?= $i ? '·' : '' ?>
                                            <?php if ($link['link_type'] === 'invoice'): ?>
                                                <a href="<?= site_url('invoices/view/' . (int) $link['document_id']) ?>"><?= trans('invoice', '', 'Fattura') ?><?= count($rowLinks) > 1 ? ' ' . format_currency(abs((float) $link['link_amount'])) : '' ?></a>
                                            <?php else: ?>
                                                <a href="<?= site_url('expenses/form/' . (int) $link['document_id']) ?>"><?= trans('expense', '', 'Spesa') ?><?= count($rowLinks) > 1 ? ' ' . format_currency(abs((float) $link['link_amount'])) : '' ?></a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php elseif (!empty($t['invoice_id'])): ?>
                                        <a href="<?= site_url('invoices/view/' . (int) $t['invoice_id']) ?>"><?= trans('invoice', '', 'Fattura') ?></a>
                                    <?php elseif (!empty($t['expense_id'])): ?>
                                        <a href="<?= site_url('expenses/form/' . (int) $t['expense_id']) ?>"><?= trans('expense', '', 'Spesa') ?></a>
                                    <?php else: ?>
                                        <?= trans('matched', '', 'Abbinato') ?>
                                    <?php endif; ?>
                                    <?php if (db_bool($t['is_auto_matched'] ?? false)): ?>
                                        <span class="ip-recon-auto" title="<?= esc(!empty($t['rule_id']) ? 'Classificato da una regola' : 'Abbinato in automatico all\'import: controllalo', 'attr') ?>">
                                            <?= !empty($t['rule_id']) ? trans('by_rule', '', 'regola') : trans('automatic', '', 'automatico') ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                            <?php elseif (!$hasCandidates): ?>
                                <?php if (!empty($t['bank_account_name'])): ?><span class="ip-recon-meta-sep" aria-hidden="true">·</span><?php endif; ?>
                                <?php if (!empty($t['prior_invoice_date'])): ?>
                                    <?php /* La fattura citata è di prima dell'archivio: non c'è
                                             niente da cercare, e «Nessun documento» faceva
                                             pensare a un abbinamento sfuggito. */ ?>
                                    <span class="ip-recon-none is-prior" title="<?= esc(trans('recon_prior_invoice_hint', '', 'La fattura citata è anteriore alla prima fattura in archivio: classifica il movimento.'), 'attr') ?>">
                                        <i class="fa fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
                                        <?= esc(sprintf(trans('recon_prior_invoice', '', 'Fattura del %s, precedente all\'archivio'), date_from_mysql($t['prior_invoice_date']))) ?>
                                    </span>
                                <?php else: ?>
                                <span class="ip-recon-none">
                                    <i class="fa fa-regular fa-circle-question" aria-hidden="true"></i>
                                    <?= trans('no_candidates', '', 'Nessun documento corrispondente') ?>
                                </span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </span>
                    </span>

                    <span class="ip-recon-amount <?= $isIn ? 'is-in' : 'is-out' ?>"><?= format_currency($amount) ?></span>

                    <div class="ip-recon-action">
                        <?php if ($done): ?>
                            <?php /* Stesso quadrato di Classifica ed Elimina:
                                     il testo resta come nome accessibile. */ ?>
                            <form method="POST" action="<?= site_url('reconciliation/unmatch/' . (int) $t['transaction_id']) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-secondary ip-recon-undo"
                                        data-bs-toggle="tooltip" title="<?= esc(trans('unmatch', '', 'Annulla abbinamento'), 'attr') ?>">
                                    <i class="fa fa-solid fa-rotate-left" aria-hidden="true"></i><span class="visually-hidden"><?= trans('unmatch', '', 'Annulla abbinamento') ?></span>
                                </button>
                            </form>
                        <?php elseif ($hasCandidates): ?>
                            <?php
                            // Una proposta che regge solo sull'importo è un
                            // indizio, non un riscontro: un pieno di metano da
                            // 28,87 coincide per caso con una fattura Amazon.
                            // Si mostra attenuata e con il pulsante secondario,
                            // così l'occhio va prima ai riscontri veri.
                            $best   = $t['candidates'][0];
                            $strong = !empty($best['mentioned']) || !empty($best['named']);
                            ?>
                            <form method="POST" action="<?= site_url('reconciliation/match') ?>" class="ip-recon-match">
                                <?= csrf_field() ?>
                                <input type="hidden" name="transaction_id" value="<?= (int) $t['transaction_id'] ?>">
                                <?php if (count($t['candidates']) === 1): ?>
                                    <?php /* Un solo candidato: una tendina con
                                             una voce sola è rumore, la proposta
                                             si mostra come testo leggibile. */ ?>
                                    <input type="hidden" name="target" value="<?= esc($best['target'], 'attr') ?>">
                                    <span class="ip-recon-suggest<?= $strong ? '' : ' is-weak' ?>">
                                        <span class="ip-recon-suggest__label"><?= esc($best['label']) ?> · <?= format_currency($best['amount']) ?></span>
                                        <span class="ip-recon-suggest__why"><?= $strong ? '' : '<strong>' . trans('amount_only', '', 'Solo importo') . '</strong> · ' ?><?= esc(implode(', ', $best['reasons'])) ?></span>
                                    </span>
                                <?php else: ?>
                                    <?php /* Più candidati: la stessa casella della
                                             proposta singola, con la tendina al posto
                                             del nome. Le voci portano documento e
                                             importo; il perché della voce scelta sta
                                             sotto, come nella proposta singola. Con i
                                             motivi dentro la voce la tendina misurava
                                             quanto la frase più lunga e spingeva i
                                             comandi fuori dalla card. */ ?>
                                    <span class="ip-recon-suggest is-choice<?= $strong ? '' : ' is-weak' ?>">
                                        <select name="target" class="form-control input-sm simple-select"
                                                aria-label="<?= esc(trans('match_target', '', 'Documento da abbinare'), 'attr') ?>">
                                            <?php foreach ($t['candidates'] as $c): ?>
                                                <?php $cStrong = !empty($c['mentioned']) || !empty($c['named']); ?>
                                                <option value="<?= esc($c['target'], 'attr') ?>"
                                                        data-why="<?= esc(implode(', ', $c['reasons']), 'attr') ?>"
                                                        data-strong="<?= $cStrong ? '1' : '0' ?>"><?= esc($c['label']) ?> · <?= format_currency($c['amount']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <span class="ip-recon-suggest__why"><?= $strong ? '' : '<strong>' . trans('amount_only', '', 'Solo importo') . '</strong> · ' ?><?= esc(implode(', ', $best['reasons'])) ?></span>
                                    </span>
                                <?php endif; ?>
                                <button type="submit" class="btn btn-sm <?= $strong ? 'btn-primary' : 'btn-secondary' ?>">
                                    <i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('match', '', 'Abbina') ?>
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php if (!$done): ?>
                            <?php /* Prima ogni movimento aperto aveva una riga
                                     in più, «Non è un documento? Classifica»,
                                     che raddoppiava l'altezza della lista per
                                     un'azione secondaria. Ora è un pulsante
                                     accanto all'abbinamento che apre il modulo
                                     sotto la riga. */ ?>
                            <?php
                            // Prima parola utile della causale: apre la ricerca
                            // con un indizio, senza costringere a digitare.
                            $pickStop  = ['SALDO', 'PAGAMENTO', 'BONIFICO', 'FATTURE', 'FATTURA', 'NRR', 'NUMERO', 'DEL', 'DELLA', 'VS', 'ANNO', 'ADDEBITO', 'CARTA', 'SDD', 'PAG', 'PER'];
                            $pickQuery = '';
                            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtoupper((string) $t['transaction_description'])) ?: [] as $pickWord) {
                                if (mb_strlen($pickWord) >= 3 && !in_array($pickWord, $pickStop, true)) {
                                    $pickQuery = $pickWord;
                                    break;
                                }
                            }
                            ?>
                            <?php /* La spesa stava in fondo al pannello di
                                     «Classifica», un quadrato con la sola
                                     icona delle etichette: chi cercava come
                                     mettere in prima nota un'uscita senza
                                     fattura non la trovava. Ora ha un
                                     pulsante suo, solo sulle uscite, che apre
                                     un pannello con il solo modulo della spesa.
                                     Sta in testa ai comandi: c'è solo sulle
                                     uscite, e in mezzo spostava di una
                                     posizione «Classifica» ed «Elimina» da una
                                     riga all'altra. Così «Scegli documento»,
                                     «Classifica» ed «Elimina» (e «Annulla
                                     abbinamento» al posto del cestino) cadono
                                     sempre nello stesso punto. */ ?>
                            <?php if (!$isIn): ?>
                                <button type="button" class="btn btn-sm btn-secondary ip-recon-classify-btn ip-recon-expense-btn"
                                        aria-expanded="false" aria-controls="<?= $expensePanel ?>"
                                        data-bs-toggle="tooltip" title="<?= esc(trans('record_expense_hint', '', 'Senza fattura: registra la spesa in prima nota'), 'attr') ?>">
                                    <i class="fa fa-solid fa-receipt" aria-hidden="true"></i><?= trans('record_in_prima_nota', '', 'Prima nota') ?>
                                </button>
                            <?php endif; ?>
                            <?php /* Secondario anche senza proposta: primario su
                                     ogni riga aperta, la lista diventava una
                                     colonna di blocchi blu e l'«Abbina» di un
                                     riscontro vero non spiccava più. */ ?>
                            <button type="button" class="btn btn-sm btn-secondary ip-recon-pick"
                                    data-transaction="<?= (int) $t['transaction_id'] ?>"
                                    data-query="<?= esc($pickQuery, 'attr') ?>"
                                    data-amount="<?= esc((string) abs((float) $t['transaction_amount']), 'attr') ?>"
                                    data-direction="<?= $isIn ? 'in' : 'out' ?>"
                                    data-date="<?= esc(date_from_mysql($t['transaction_date']), 'attr') ?>"
                                    data-description="<?= esc((string) $t['transaction_description'], 'attr') ?>"
                                    data-bs-toggle="tooltip" title="<?= esc(trans('pick_document_hint', '', 'Abbina a una fattura o a una spesa esistente'), 'attr') ?>">
                                <i class="fa fa-solid fa-magnifying-glass" aria-hidden="true"></i><?= trans('pick_document', '', 'Scegli documento') ?>
                            </button>
                            <button type="button" class="btn btn-sm btn-secondary ip-recon-classify-btn"
                                    aria-expanded="false" aria-controls="<?= $panel ?>"
                                    data-bs-toggle="tooltip" title="<?= esc(trans('classify_hint', '', 'Non è un documento: classifica'), 'attr') ?>">
                                <i class="fa fa-solid fa-tags" aria-hidden="true"></i><?= trans('classify', '', 'Classifica') ?>
                            </button>
                            <form method="POST" action="<?= site_url('reconciliation/delete') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="transaction_ids[]" value="<?= (int) $t['transaction_id'] ?>">
                                <button type="button" class="btn btn-sm btn-secondary ip-recon-delete tip" data-bs-toggle="confirm"
                                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                        data-confirm-body="Eliminare questo movimento dalla lista?"
                                        data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1"
                                        title="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>">
                                    <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i><span class="visually-hidden"><?= trans('delete', '', 'Elimina') ?></span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if (!$done): ?>
                        <?php
                        // Parola proposta per la regola: la prima della causale
                        // che non è un numero, come esempio nel segnaposto (mai
                        // come valore, che creerebbe regole non volute).
                        preg_match('/[A-Za-zÀ-ÿ][\w.\/-]{2,}/u', (string) $t['transaction_description'], $word);
                        ?>
                        <div class="ip-recon-classify" id="<?= $panel ?>" hidden>
                            <form method="POST" action="<?= site_url('reconciliation/classify') ?>" class="ip-recon-classify__form ip-field-row">
                                <?= csrf_field() ?>
                                <input type="hidden" name="transaction_id" value="<?= (int) $t['transaction_id'] ?>">
                                <?php $fid = 'cl' . (int) $t['transaction_id']; ?>
                                <div>
                                    <label class="ip-doc-label" for="<?= $fid ?>_label"><?= trans('label', '', 'Etichetta') ?></label>
                                    <?php /* Etichetta pronta per gli incassi di fatture del
                                             gestionale precedente: una per anno, così si
                                             ritrovano insieme. */ ?>
                                    <input type="text" class="form-control" id="<?= $fid ?>_label" name="label" maxlength="100" required
                                           value="<?= !empty($t['prior_invoice_date']) ? esc(sprintf(trans('recon_prior_invoice_label', '', 'Incasso fatture %s'), substr((string) $t['prior_invoice_date'], 0, 4)), 'attr') : '' ?>"
                                           placeholder="<?= esc('Commissioni bancarie', 'attr') ?>">
                                </div>
                                <div>
                                    <label class="ip-doc-label" for="<?= $fid ?>_pattern"><?= trans('rule_pattern', '', 'Crea una regola per la parola (facoltativo)') ?></label>
                                    <input type="text" class="form-control" id="<?= $fid ?>_pattern" name="rule_pattern" maxlength="150"
                                           placeholder="<?= esc(mb_strtoupper($word[0] ?? 'COMMISSIONI'), 'attr') ?>">
                                </div>
                                <?php /* Icona come «Registra spesa» qui sotto: i due esiti del
                                         pannello si presentano allo stesso modo. */ ?>
                                <button type="submit" class="btn btn-primary"><i class="fa fa-solid fa-tags" aria-hidden="true"></i><?= trans('classify', '', 'Classifica') ?></button>
                            </form>
                        </div>
                        <?php if (!$isIn): ?>
                        <div class="ip-recon-classify" id="<?= $expensePanel ?>" hidden>
                                <?php /* Un'uscita senza fattura (carta, farmacia, pedaggio)
                                         è un costo: diventa una spesa già pagata sul conto
                                         del movimento. Il fornitore proposto è la causale
                                         fino al primo « - », che negli estratti della carta
                                         separa l'esercente dalla località. */ ?>
                                <?php $ip_supplier = trim(explode(' - ', (string) $t['transaction_description'])[0]); ?>
                                <form method="POST" action="<?= site_url('reconciliation/expense') ?>" class="ip-recon-classify__form ip-field-row is-expense">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="transaction_id" value="<?= (int) $t['transaction_id'] ?>">
                                    <div>
                                        <label class="ip-doc-label" for="<?= $fid ?>_supplier"><?= trans('expense_from_movement', '', 'Fornitore o descrizione della spesa') ?></label>
                                        <input type="text" class="form-control" id="<?= $fid ?>_supplier" name="supplier_name" maxlength="150" required
                                               value="<?= esc(mb_substr($ip_supplier, 0, 150), 'attr') ?>">
                                    </div>
                                    <div>
                                        <label class="ip-doc-label" for="<?= $fid ?>_category"><?= trans('category', '', 'Categoria') ?></label>
                                        <select class="form-control simple-select" id="<?= $fid ?>_category" name="expense_category_id" data-allow-clear="true"
                                                data-placeholder="<?= esc(trans('none', '', 'Nessuna'), 'attr') ?>">
                                            <option value=""><?= esc(trans('none', '', 'Nessuna')) ?></option>
                                            <?php foreach ($categories as $ip_cat): ?>
                                                <option value="<?= (int) $ip_cat['expense_category_id'] ?>"><?= esc($ip_cat['expense_category_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-primary"><i class="fa fa-solid fa-check" aria-hidden="true"></i><?= trans('record_expense', '', 'Registra spesa') ?></button>
                                </form>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            <?php if (empty($transactions)): ?>
                <li class="ip-recon-empty">
                    <i class="fa fa-solid fa-inbox" aria-hidden="true"></i>
                    <?= trans('no_transactions', '', 'Nessun movimento. Importa un estratto conto per iniziare.') ?>
                </li>
            <?php endif; ?>
        </ul>
        <?= $this->include('layout/pager_footer', ['group' => 'ip_bank_transactions']) ?>
    </section>

    <section class="ip-doc-section">
        <div class="ip-doc-section__head">
            <span class="ip-doc-step"><i class="fa fa-solid fa-tags" aria-hidden="true"></i></span>
            <h2 class="ip-doc-section__title" id="bank_rules_title"><?= trans('bank_rules', '', 'Regole per i movimenti senza documento') ?></h2>
            <span class="ip-doc-section__count"><?= count($rules) ?></span>
        </div>
        <div class="ip-doc-section__body">
            <p class="ip-number-help ip-recon-rules-help" data-info-tip-for="bank_rules_title"><?= trans('bank_rules_help', '', 'Commissioni, F24, stipendi: se la causale contiene la parola indicata, il movimento viene chiuso con l\'etichetta, oppure, per le uscite, registrato come spesa pagata con l\'etichetta come fornitore; all\'import e subito su quelli aperti. Un movimento che cita il numero di un documento non viene mai classificato da una regola.') ?></p>

            <?php if ($rules): ?>
                <ul class="ip-recon-rules">
                    <?php $versi = ['in' => 'entrate', 'out' => 'uscite', 'any' => 'entrate e uscite']; ?>
                    <?php $categoryNames = array_column($categories, 'expense_category_name', 'expense_category_id'); ?>
                    <?php foreach ($rules as $rule): ?>
                        <li>
                            <?php $ip_rule_expense = db_bool($rule['rule_creates_expense'] ?? false); ?>
                            <span><code><?= esc($rule['rule_pattern']) ?></code> → <?= $ip_rule_expense ? esc(trans('expense', '', 'Spesa')) . ' ' : '' ?><strong><?= esc($rule['rule_label']) ?></strong>
                                <span class="ip-recon-desc__meta">(<?= esc($versi[$rule['rule_direction']] ?? $rule['rule_direction']) ?><?= $ip_rule_expense && !empty($rule['expense_category_id']) && isset($categoryNames[(int) $rule['expense_category_id']]) ? ' · ' . esc($categoryNames[(int) $rule['expense_category_id']]) : '' ?>)</span></span>
                            <?php /* Stesso comando dei movimenti: cestino in un quadrato
                                     da 30px, con conferma. Il link «Elimina» in
                                     testo cancellava al primo clic. */ ?>
                            <form method="POST" action="<?= site_url('reconciliation/rules/delete/' . (int) $rule['rule_id']) ?>">
                                <?= csrf_field() ?>
                                <button type="button" class="btn btn-sm btn-secondary ip-recon-delete tip" data-bs-toggle="confirm"
                                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                        data-confirm-body="<?= esc(trans('bank_rule_delete_confirm', '', 'Eliminare la regola? I movimenti già classificati restano come sono.'), 'attr') ?>"
                                        data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1"
                                        title="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>">
                                    <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i><span class="visually-hidden"><?= trans('delete', '', 'Elimina') ?> <?= esc($rule['rule_pattern']) ?></span>
                                </button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form method="POST" action="<?= site_url('reconciliation/rules/save') ?>" class="ip-recon-classify__form is-rule ip-field-row">
                <?= csrf_field() ?>
                <div>
                    <label class="ip-doc-label" for="rule_pattern"><?= trans('rule_word', '', 'Parola nella causale') ?></label>
                    <input type="text" class="form-control" id="rule_pattern" name="rule_pattern" maxlength="150" required placeholder="F24">
                </div>
                <div>
                    <label class="ip-doc-label" for="rule_direction"><?= trans('direction', '', 'Verso') ?></label>
                    <select class="form-control simple-select" id="rule_direction" name="rule_direction" data-minimum-results-for-search="Infinity">
                        <option value="out">Uscite</option>
                        <option value="in">Entrate</option>
                        <option value="any">Entrate e uscite</option>
                    </select>
                </div>
                <div>
                    <label class="ip-doc-label" for="rule_label"><?= trans('rule_label_or_supplier', '', 'Etichetta o fornitore') ?></label>
                    <input type="text" class="form-control" id="rule_label" name="rule_label" maxlength="100" required placeholder="Imposte e contributi">
                </div>
                <button type="submit" class="btn btn-primary"><?= trans('add_rule', '', 'Aggiungi regola') ?></button>
                <?php /* Seconda riga: invece della sola etichetta la regola può
                         registrare una spesa pagata, con l'etichetta come
                         fornitore. Vale solo per le uscite. */ ?>
                <div class="ip-recon-rule-expense">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="rule_creates_expense" name="rule_creates_expense" value="1">
                        <label class="form-check-label" for="rule_creates_expense"><?= trans('rule_creates_expense', '', 'Registra come spesa (solo uscite)') ?></label>
                    </div>
                    <div>
                        <label class="visually-hidden" for="rule_category"><?= trans('category', '', 'Categoria') ?></label>
                        <select class="form-control simple-select" id="rule_category" name="expense_category_id" data-placeholder="<?= esc(trans('category', '', 'Categoria'), 'attr') ?>">
                            <option value=""><?= esc(trans('no_category', '', 'Nessuna categoria')) ?></option>
                            <?php foreach ($categories as $ip_cat): ?>
                                <option value="<?= (int) $ip_cat['expense_category_id'] ?>"><?= esc($ip_cat['expense_category_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>
        </div>
    </section>
</div>

<?php /* Scelta manuale: i candidati automatici non coprono i casi in cui la
         causale cita un numero breve o una denominazione diversa. */ ?>
<div class="modal fade" id="ip-pick-modal" tabindex="-1" aria-labelledby="ip-pick-title" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="ip-pick-title"><?= trans('pick_document', '', 'Scegli documento') ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-bs-toggle="tooltip" title="<?= esc(trans('close', '', 'Chiudi'), 'attr') ?>" aria-label="<?= esc(trans('close', '', 'Chiudi'), 'attr') ?>"></button>
            </div>
            <div class="modal-body">
                <?php /* La finestra copre la lista: senza il movimento qui
                         sopra si sceglie il documento a memoria. */ ?>
                <div class="ip-pick-movement">
                    <span><span id="ip-pick-movement-text" class="ip-pick-movement__text"></span><span id="ip-pick-movement-date" class="ip-pick-movement__date"></span></span>
                    <strong id="ip-pick-movement-amount" class="ip-pick-amount"></strong>
                </div>
                <label class="ip-doc-label" for="ip-pick-q"><?= trans('pick_document_search', '', 'Numero, cliente o fornitore') ?></label>
                <input type="search" id="ip-pick-q" class="form-control" minlength="2" autocomplete="off">
                <div id="ip-pick-results" class="ip-pick-results mt-2" aria-live="polite"></div>
                <p class="ip-field-help"><?= trans('pick_document_help', '', 'Scegli un documento esistente anche se non compare fra i suggerimenti: l’abbinamento registra il pagamento come gli altri.') ?></p>
            </div>
        </div>
    </div>
</div>
<form method="POST" action="<?= site_url('reconciliation/match') ?>" id="ip-pick-form">
    <?= csrf_field() ?>
    <input type="hidden" name="transaction_id" id="ip-pick-transaction">
    <input type="hidden" name="target" id="ip-pick-target">
</form>

<?php /* Il nome del file scelto va mostrato: la drop-zone da sola non dice
         cosa verrà caricato, e con il trascinamento non c'è nessun campo che
         lo mostri. Lo script sta dentro il contenuto sostituito da pjax, così
         viene rieseguito a ogni navigazione. */ ?>
<script>
(function () {
    "use strict";
    // Apre e chiude il modulo di classificazione della riga. Delegato sul
    // documento con ipOn, che lo stacca al cambio di pagina: lo script gira
    // a ogni navigazione parziale e non si accumulano ascoltatori.
    if (typeof ipOn === 'function') {
        ipOn(document, 'click', function (e) {
            var btn = e.target.closest ? e.target.closest('.ip-recon-classify-btn') : null;
            if (!btn) { return; }
            var panel = document.getElementById(btn.getAttribute('aria-controls'));
            if (!panel) { return; }
            var open = panel.hidden;
            // Classifica e prima nota sono due esiti alternativi dello stesso
            // movimento: aprirne uno chiude l'altro, o la riga si allunga di
            // due moduli che si escludono a vicenda.
            if (open) {
                var row = btn.closest('.ip-recon-row');
                (row ? row.querySelectorAll('.ip-recon-classify-btn[aria-expanded="true"]') : []).forEach(function (other) {
                    var otherPanel = document.getElementById(other.getAttribute('aria-controls'));
                    if (otherPanel) { otherPanel.hidden = true; }
                    other.setAttribute('aria-expanded', 'false');
                });
            }
            panel.hidden = !open;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                var first = panel.querySelector('input[type="text"]');
                if (first) { first.focus(); }
            }
        });

        // Fra più candidati il perché e il peso del pulsante seguono la voce
        // scelta: un documento proposto per il solo importo resta un indizio
        // anche quando lo si sceglie al posto del primo.
        ipOn(document, 'change', function (e) {
            var select = e.target;
            if (!select.matches || !select.matches('.ip-recon-suggest.is-choice select')) { return; }
            var option = select.options[select.selectedIndex];
            var box    = select.closest('.ip-recon-suggest');
            var why    = box ? box.querySelector('.ip-recon-suggest__why') : null;
            var submit = select.closest('form') ? select.closest('form').querySelector('button[type="submit"]') : null;
            if (!option || !box || !why) { return; }
            var strong = option.getAttribute('data-strong') === '1';
            why.textContent = '';
            if (!strong) {
                var tag = document.createElement('strong');
                tag.textContent = '<?= esc(trans('amount_only', '', 'Solo importo'), 'js') ?>';
                why.appendChild(tag);
                why.appendChild(document.createTextNode(' · '));
            }
            why.appendChild(document.createTextNode(option.getAttribute('data-why') || ''));
            box.classList.toggle('is-weak', !strong);
            if (submit) {
                submit.classList.toggle('btn-primary', strong);
                submit.classList.toggle('btn-secondary', !strong);
            }
        });
    }
})();

(function () {
    "use strict";
    var form = document.getElementById('statement-upload');
    if (!form) { return; }

    var input = form.querySelector('input[type="file"]');
    var drop  = input ? input.closest('.ip-import-drop') : null;
    var row   = document.getElementById('statement_chosen');
    var name  = row ? row.querySelector('span') : null;
    if (!input || !drop || !row || !name) { return; }

    function show() {
        var file = input.files && input.files[0];
        if (!file) {
            row.hidden = true;
            name.textContent = '';
            return;
        }
        name.textContent = file.name + ' · ' + (file.size / 1024).toFixed(1).replace('.', ',') + ' KB';
        row.hidden = false;
    }

    input.addEventListener('change', show);

    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-dragover'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) {
            e.preventDefault();
            if (ev === 'drop' && e.dataTransfer && e.dataTransfer.files[0]) {
                input.files = e.dataTransfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
            setTimeout(function () { drop.classList.remove('is-dragover'); }, 80);
        });
    });
})();

(function () {
    "use strict";
    // Il documento scelto a mano viaggia sulla stessa route dell'Abbina:
    // il controller riceve "tipo:id" e usa i servizi di sempre.
    var modalEl = document.getElementById('ip-pick-modal');
    var form    = document.getElementById('ip-pick-form');
    if (!modalEl || !form || !window.bootstrap || !bootstrap.Modal) { return; }

    var input      = document.getElementById('ip-pick-q');
    var results    = document.getElementById('ip-pick-results');
    var transactionInput = document.getElementById('ip-pick-transaction');
    var targetInput      = document.getElementById('ip-pick-target');
    var modal      = bootstrap.Modal.getOrCreateInstance(modalEl);
    var url        = '<?= site_url('reconciliation/documents') ?>';
    var timer      = null;
    var richiesta  = 0;
    var transactionId = '0';
    var amount = '';
    var direction = 'in';

    function money(value) {
        // In italiano il browser non separa le migliaia sotto 10.000: il resto
        // dell'app sì.
        return new Intl.NumberFormat('it-IT', {style: 'currency', currency: 'EUR', useGrouping: 'always'}).format(value || 0);
    }

    function render(items) {
        results.textContent = '';
        if (!items.length) {
            results.textContent = '<?= esc(trans('pick_document_empty', '', 'Nessun documento trovato.'), 'js') ?>';
            return;
        }
        items.forEach(function (item) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ip-pick-result';
            btn.setAttribute('data-target', item.type + ':' + item.id);
            btn.disabled = !!item.linked;

            var main = span(btn, 'ip-pick-result__main');
            span(main, 'ip-pick-result__label', item.label);
            var meta = span(main, 'ip-pick-result__meta');
            if (item.date_label) { span(meta, '', item.date_label); }
            if (item.linked) {
                span(meta, 'ip-pick-tag', '<?= esc(trans('pick_linked', '', 'Già abbinato'), 'js') ?>');
            } else if (item.settled) {
                span(meta, 'ip-pick-tag', '<?= esc(trans('pick_settled', '', 'Saldato'), 'js') ?>');
            } else if (item.open < item.amount - 0.01) {
                span(meta, 'ip-pick-tag is-open', '<?= esc(trans('pick_open', '', 'Residuo'), 'js') ?> ' + money(item.open));
            } else {
                span(meta, 'ip-pick-tag is-open', '<?= esc(trans('pick_to_pay', '', 'Da saldare'), 'js') ?>');
            }
            if (item.same_amount) { span(meta, 'ip-pick-tag is-same', '<?= esc(trans('pick_same_amount', '', 'Importo uguale'), 'js') ?>'); }

            span(btn, 'ip-pick-amount', money(item.amount));
            results.appendChild(btn);
        });
    }

    // textContent, mai innerHTML: nomi e numeri arrivano dall'archivio.
    function span(parent, className, text) {
        var el = document.createElement('span');
        el.className = className;
        if (text) { el.textContent = text; }
        parent.appendChild(el);
        return el;
    }

    function search() {
        var q = input.value.trim();
        var numero = ++richiesta;
        var params = [];

        if (q.length >= 2) { params.push('q=' + encodeURIComponent(q)); }
        if (amount && parseFloat(amount) > 0) { params.push('amount=' + encodeURIComponent(amount)); }

        if (!params.length) { results.textContent = ''; return; }
        params.push('direction=' + direction);

        fetch(url + '?' + params.join('&'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (items) { if (numero === richiesta) { render(items); } })
            .catch(function () { if (numero === richiesta) { results.textContent = ''; } });
    }

    if (typeof ipOn === 'function') {
        ipOn(document, 'click', function (e) {
            var btn = e.target.closest ? e.target.closest('.ip-recon-pick') : null;
            if (!btn) { return; }
            transactionId = btn.getAttribute('data-transaction') || '0';
            amount = btn.getAttribute('data-amount') || '';
            direction = btn.getAttribute('data-direction') || 'in';
            document.getElementById('ip-pick-movement-text').textContent = btn.getAttribute('data-description') || '';
            document.getElementById('ip-pick-movement-date').textContent = btn.getAttribute('data-date') || '';
            document.getElementById('ip-pick-movement-amount').textContent = money((direction === 'out' ? -1 : 1) * parseFloat(amount || '0'));
            input.value = btn.getAttribute('data-query') || '';
            results.textContent = '';
            modal.show();
            input.focus();
            search();
        });
    }

    input.addEventListener('input', function () {
        if (timer) { clearTimeout(timer); }
        timer = setTimeout(search, 300);
    });

    results.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-target]') : null;
        if (!btn) { return; }
        transactionInput.value = transactionId;
        targetInput.value = btn.getAttribute('data-target');
        form.submit();
    });
})();
</script>

<?= $this->endSection() ?>
