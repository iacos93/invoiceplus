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
        <?= trans('vat_help', '', 'Riepilogo gestionale: vendite per data di emissione, acquisti per data del documento. Il conguaglio del pro rata è solo stimato (vedi sotto) e non entra nella liquidazione. I registri seguono la data del documento anche per cassa.') ?>
    </div>

    <?php
    // Il risultato dell'anno viene prima: la liquidazione è ciò che si apre la
    // pagina per leggere, impostazioni e LIPE si toccano di rado. Stava in
    // fondo, sotto il modulo, e i totali dell'anno non c'erano affatto.
    $vatDebit    = array_sum(array_column($periods, 'debit'));
    $vatDeduct   = array_sum(array_column($periods, 'credit'));
    $vatPayable  = array_sum(array_column($periods, 'payable'));
    $lastPeriod  = $periods === [] ? null : $periods[array_key_last($periods)];
    $vatYearEnd  = $lastPeriod === null ? 0.0 : (float) $lastPeriod['credit_carried'];
    ?>
    <?= view('layout/summary_strip', ['items' => [
        ['label' => trans('vat_debit', '', 'IVA a debito'), 'value' => format_currency($vatDebit)],
        ['label' => trans('vat_deductible', '', 'IVA detraibile'), 'value' => format_currency($vatDeduct)],
        ['label' => trans('vat_payable_year', '', 'Da versare nell\'anno'), 'value' => format_currency($vatPayable), 'tone' => $vatPayable > 0 ? 'warning' : 'default'],
        ['label' => trans('vat_credit_year_end', '', 'A credito a fine anno'), 'value' => format_currency($vatYearEnd), 'tone' => $vatYearEnd > 0 ? 'success' : 'default'],
        // L'IVA in scissione sta accanto ai totali perché si legge insieme a
        // loro (è la ragione del credito che cresce), ma non è un addendo:
        // la versa l'ente. Il perché va nel tooltip; senza fatture split la
        // voce sparisce (value null, il partial la salta).
        ['label' => trans('vat_split_short', '', 'IVA versata da enti'),
         'value' => $vat_split > 0 ? format_currency($vat_split) : null,
         'hint'  => trans('vat_split_paid_by_entities_help', '', 'Fuori dal debito della liquidazione: la versa la pubblica amministrazione.')],
    ]]) ?>

    <?php
    // Dodici righe di «0,00 €» con lo stesso peso delle cifre vere rendono
    // la tabella illeggibile: gli zeri restano (la colonna deve sommare a
    // vista) ma in tono attenuato, e l'occhio va da solo dove c'è qualcosa.
    $amount = static fn (float $v): string => abs($v) < 0.005
        ? '<span class="ip-vat-zero">' . format_currency(0) . '</span>'
        : format_currency($v);
    // La riga che si apre la pagina per cercare è la prossima scadenza: la
    // prima da oggi in poi, nell'anno mostrato. Negli anni chiusi non c'è.
    $nextDeadline = null;
    foreach ($periods as $p) {
        if ($p['deadline'] >= date('Y-m-d')) {
            $nextDeadline = $p['deadline'];
            break;
        }
    }
    ?>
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
                    <?php $isNext = $row['deadline'] === $nextDeadline; ?>
                    <tr<?= $isNext ? ' class="ip-vat-next"' : '' ?>>
                        <td data-label="<?= esc(trans('period', '', 'Periodo'), 'attr') ?>"><a href="<?= site_url('vat/register/sales?year=' . $year . '&period=' . $row['index']) ?>"><?= esc(ucfirst((string) $name)) ?></a></td>
                        <td data-label="<?= esc(trans('vat_debit', '', 'IVA a debito'), 'attr') ?>" class="text-end text-nowrap"><?= $amount((float) $row['debit']) ?></td>
                        <td data-label="<?= esc(trans('vat_deductible', '', 'IVA detraibile'), 'attr') ?>" class="text-end text-nowrap"><?= $amount((float) $row['credit']) ?></td>
                        <td data-label="<?= esc(trans('vat_carried', '', 'Riporti'), 'attr') ?>" class="text-end text-nowrap"><?= $amount((float) $carried) ?></td>
                        <td data-label="<?= esc(trans('vat_payable', '', 'Da versare'), 'attr') ?>" class="text-end text-nowrap">
                            <?= $row['payable'] > 0 ? '<strong class="ip-vat-due">' . format_currency($row['payable']) . '</strong>' : $amount(0.0) ?>
                            <?php if ($row['advance'] > 0): ?>
                                <p class="ip-number-help"><?= esc(sprintf(trans('vat_advance_deducted', '', 'acconto scalato: %s'), format_currency($row['advance']))) ?></p>
                            <?php endif; ?>
                            <?php if ($row['interest'] > 0): ?>
                                <p class="ip-number-help"><?= esc(sprintf(trans('vat_interest_included', '', 'interessi 1%%: %s'), format_currency($row['interest']))) ?></p>
                            <?php elseif ($row['debt_carried'] > 0): ?>
                                <p class="ip-number-help"><?= trans('vat_below_minimum', '', 'sotto il minimo: si riporta') ?></p>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?= esc(trans('vat_credit_left', '', 'A credito'), 'attr') ?>" class="text-end text-nowrap"><?= $amount((float) $row['credit_carried']) ?></td>
                        <td data-label="<?= esc(trans('due_date', '', 'Scadenza'), 'attr') ?>" class="text-end text-nowrap">
                            <?php if ($isNext): ?><span class="ip-vat-next__tag"><?= trans('vat_next_deadline', '', 'Prossima') ?></span><?php endif; ?>
                            <?= esc(date_from_mysql($row['deadline'])) ?>
                        </td>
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
                <?php /* I totali dell'anno anche sotto l'ultimo periodo: la
                         striscia in testa serve a leggerli appena aperta la
                         pagina, questa riga a chiude il conto del registro.
                         «Riporti» resta vuota: sommare i crediti riportati
                         periodo per periodo non significa niente. */ ?>
                <tfoot>
                <tr class="fw-semibold">
                    <td class="ip-table-total-label"><?= trans('total', '', 'Totale') ?> <?= (int) $year ?></td>
                    <td data-label="<?= esc(trans('vat_debit', '', 'IVA a debito'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($vatDebit) ?></td>
                    <td data-label="<?= esc(trans('vat_deductible', '', 'IVA detraibile'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($vatDeduct) ?></td>
                    <td></td>
                    <td data-label="<?= esc(trans('vat_payable_year', '', 'Da versare nell\'anno'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($vatPayable) ?></td>
                    <td data-label="<?= esc(trans('vat_credit_year_end', '', 'A credito a fine anno'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($vatYearEnd) ?></td>
                    <td></td>
                    <td></td>
                </tr>
                </tfoot>
            </table>
            </div>
        </div>


    <?php
    // Stima del pro rata definitivo, solo informativa: si mostra quando c'è
    // qualcosa da conguagliare (operazioni esenti, o una percentuale
    // provvisoria diversa da 100). Non entra nella liquidazione sopra.
    $stima = $pro_rata_estimate ?? null;
    if ($stima !== null && $stima['percent'] !== null && ($stima['exempt'] > 0 || (float) $stima['provisional'] !== 100.0)):
        $conguaglio = (float) $stima['adjustment'];
    ?>
    <section class="ip-doc-section">
        <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('vat_prorata_estimate_title', '', 'Pro rata: stima del conguaglio') ?></h2></div>
        <div class="ip-doc-section__body">
            <?= view('layout/summary_strip', ['items' => [
                ['label' => trans('vat_prorata_definitive', '', 'Pro rata definitivo stimato'), 'value' => $stima['percent'] . '%'],
                ['label' => trans('vat_prorata_provisional', '', 'Provvisorio applicato'), 'value' => rtrim(rtrim(number_format((float) $stima['provisional'], 2, ',', ''), '0'), ',') . '%'],
                ['label' => $conguaglio >= 0 ? trans('vat_prorata_extra', '', 'IVA in più da detrarre') : trans('vat_prorata_back', '', 'IVA da restituire'),
                 'value' => format_currency(abs($conguaglio)), 'tone' => $conguaglio < 0 ? 'warning' : 'success'],
            ]]) ?>
            <p class="ip-number-help">
                <?= esc(sprintf(
                    trans('vat_prorata_basis', '', 'Calcolo sulle vendite dell\'anno: %s con diritto a detrazione, %s esenti, arrotondato all\'unità come dice l\'art. 19-bis del DPR 633/1972 (ora nel Testo unico IVA). Il conguaglio si espone nella dichiarazione annuale o nella liquidazione di dicembre: qui è solo una stima e non cambia la tabella.'),
                    format_currency($stima['with_right']),
                    format_currency($stima['exempt'])
                )) ?>
            </p>
            <p class="ip-number-help">
                <?= esc(trans('vat_prorata_limits', '', 'Non riconosce le esclusioni del comma 2: cessioni di beni ammortizzabili, passaggi interni, operazioni esenti accessorie o estranee all\'attività. Se ne hai, correggi la percentuale con il tuo commercialista.')) ?>
            </p>
        </div>
    </section>
    <?php endif; ?>

    <section class="ip-doc-section">
            <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('settings', '', 'Impostazioni') ?></h2></div>
            <div class="ip-doc-section__body">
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
                <div class="ip-doc-field ip-doc-field--check">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" name="cash" id="vat_cash" value="1" <?= $cash ? 'checked' : '' ?>>
                        <label class="form-check-label" for="vat_cash"><?= trans('vat_cash', '', 'IVA per cassa') ?></label>
                    </div>
                </div>
                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="pro_rata"><?= trans('vat_pro_rata', '', 'Pro rata di detraibilità (%)') ?></label>
                    <input type="text" inputmode="decimal" name="pro_rata" id="pro_rata" class="form-control" value="<?= esc((string) $pro_rata) ?>">
                </div>
                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="advance"><?= trans('vat_advance', '', 'Acconto di dicembre versato') ?></label>
                    <input type="text" inputmode="decimal" name="advance" id="advance" class="form-control" value="<?= esc(format_amount($advance)) ?>">
                    <p class="ip-number-help">
                        <?= esc(sprintf(trans('vat_advance_suggested', '', 'Metodo storico: %s (codice %s, entro il %s).'), format_currency($suggested), VatService::advanceTaxCode($periodicity), date_from_mysql(VatService::advanceDeadline($year)))) ?>
                        <?php if (isset($f24['Acconto IVA ' . $year])): ?>
                            <a href="<?= site_url('f24/form/' . (int) $f24['Acconto IVA ' . $year]['f24_id']) ?>"><?= trans('f24_registered', '', 'Delega registrata') ?></a>
                        <?php elseif ($suggested > 0 && !$forfettario): ?>
                            <a href="<?= site_url('f24/form') ?>?amount=<?= number_format($suggested, 2, '.', '') ?>&amp;period=<?= rawurlencode('Acconto IVA ' . $year) ?>&amp;due=<?= VatService::advanceDeadline($year) ?>"><?= trans('register_f24', '', 'Registra F24') ?></a>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="opening_credit"><?= esc(sprintf(trans('vat_opening_credit', '', 'Credito IVA dal %d'), $year - 1)) ?></label>
                    <?php /* Vuoto = riporto automatico: la cifra calcolata sta nel
                             segnaposto e nella nota, non nel valore, altrimenti
                             il primo «Salva» la scriverebbe e il riporto smetterebbe
                             di seguire le correzioni all'anno prima. */ ?>
                    <input type="text" inputmode="decimal" name="opening_credit" id="opening_credit" class="form-control"
                           value="<?= $opening_auto ? '' : esc(format_amount($opening)) ?>"
                           placeholder="<?= $opening_auto ? esc(format_amount($opening), 'attr') : '' ?>"
                           aria-describedby="opening_credit_help">
                    <p class="ip-number-help" id="opening_credit_help">
                        <?php if (!$opening_auto): ?>
                            <?= esc(sprintf(trans('vat_opening_manual', '', 'Cifra scritta a mano. Svuota il campo per riportare da solo il credito con cui chiude il %d.'), $year - 1)) ?>
                        <?php elseif ($credit_used + $credit_used_f24 > 0): ?>
                            <?= esc(sprintf(trans('vat_opening_auto_used', '', 'Riportato da solo: %s, cioè %s con cui chiude il %d meno %s usati fuori dalla liquidazione.'), format_currency($opening), format_currency($carried_credit), $year - 1, format_currency($credit_used + $credit_used_f24))) ?>
                        <?php else: ?>
                            <?= esc(sprintf(trans('vat_opening_auto', '', 'Riportato da solo: %s, il credito con cui chiude il %d. Se una parte è stata compensata in F24 o chiesta a rimborso, scrivila nel campo qui accanto.'), format_currency($opening), $year - 1)) ?>
                        <?php endif; ?>
                    </p>
                </div>
                <?php /* La parte del credito usata fuori dalla liquidazione
                         (compensazione orizzontale in F24, rimborso) che le deleghe
                         non dicono da sole: quelle con le righe dei tributi la
                         contano già, qui va solo il resto. */ ?>
                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="credit_used"><?= trans('vat_credit_used', '', 'Credito usato fuori dalla liquidazione') ?></label>
                    <input type="text" inputmode="decimal" name="credit_used" id="credit_used" class="form-control"
                           value="<?= $credit_used > 0 ? esc(format_amount($credit_used)) : '' ?>" placeholder="0,00"
                           aria-describedby="credit_used_help">
                    <p class="ip-number-help" id="credit_used_help"><?= esc(sprintf(trans('vat_credit_used_help', '', 'Chiesto a rimborso o compensato nel %d in deleghe F24 registrate senza righe. Si toglie dal credito riportato.'), $year)) ?><?php if ($credit_used_f24 > 0): ?> <?= esc(sprintf(trans('vat_credit_used_f24', '', 'Già contati dalle deleghe F24 con il codice 6099: %s.'), format_currency($credit_used_f24))) ?><?php endif; ?></p>
                </div>
                            <?php if (!$forfettario): ?>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="declarant"><?= trans('lipe_declarant', '', 'Codice fiscale del dichiarante (LIPE, per le società)') ?></label>
                        <input type="text" name="declarant" id="declarant" class="form-control" maxlength="16" value="<?= esc($declarant) ?>">
                    </div>
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="declarant_role"><?= trans('lipe_role', '', 'Codice carica del dichiarante') ?></label>
                        <input type="number" name="declarant_role" id="declarant_role" class="form-control" min="1" max="15" value="<?= (int) $role ?>">
                    </div>
                <?php endif; ?>
            </div>
<div class="ip-form-actions"><button type="submit" class="btn btn-sm btn-success"><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('save', '', 'Salva') ?></button></div>
        
        </form>
            </div>
        </section>
        <?php if (!$forfettario): ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('lipe_title', '', 'Comunicazione delle liquidazioni (LIPE)') ?></h2></div>
            <div class="ip-doc-section__body">
                <p class="ip-number-help"><?= trans('lipe_help', '', 'Scarica l\'XML del trimestre, controllalo, firmalo e trasmettilo dal portale «Fatture e Corrispettivi». Non gestisce liquidazione di gruppo, subfornitura, versamenti auto UE e crediti d\'imposta.') ?></p>
                <div class="ip-form-actions">
                    <?php for ($quarter = 1; $quarter <= 4; $quarter++): ?>
                        <a class="btn btn-sm btn-secondary" data-no-pjax href="<?= site_url('vat/lipe/' . $quarter . '?year=' . (int) $year) ?>">
                            <i class="fa fa-solid fa-download" aria-hidden="true"></i> <?= esc(sprintf(trans('quarter_n', '', '%d° trimestre'), $quarter)) ?>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

</div>
<?= $this->endSection() ?>
