<?php
/**
 * Una riga dei tributi del modulo F24, usata sia per le righe salvate sia nel
 * <template> da cui il pulsante «Aggiungi tributo» le clona.
 *
 * Le righe non hanno id fissi (si aggiungono e tolgono), quindi i campi non
 * possono avere un <label for>: ognuno porta il proprio nome con aria-label,
 * e le intestazioni della tabella lo mostrano a chi vede. La sezione viaggia
 * nascosta: la decide il blocco in cui la riga sta, come nel dettaglio
 * dell'Agenzia, e al salvataggio torna col suo valore. Gli estremi
 * identificativi (la matricola INPS/INAIL) stanno sotto il codice in
 * lettura e viaggiano nascosti come la sezione.
 *
 * @var array{code: string, year: string, debit: string, credit: string, section?: string, details?: string} $line
 */
?>
<?php /* Sotto i 576px la tabella si legge come una scheda per riga: le
         intestazioni spariscono e ogni casella porta la propria in data-label,
         così i quattro campi restano identificabili anche stretti. */ ?>
<tr>
    <?php /* Il tetto è 10 e non 6: le causali INAIL portano il suffisso dopo
             «|» («902026|P»), e troncarle qui le riscriverebbe al primo
             salvataggio del modulo. */ ?>
    <td data-label="<?= esc(trans('f24_line_code', '', 'Codice tributo'), 'attr') ?>">
        <input type="hidden" name="line_section[]" value="<?= esc(strtoupper((string) ($line['section'] ?? 'ERARIO')), 'attr') ?>">
        <input type="hidden" name="line_details[]" value="<?= esc((string) ($line['details'] ?? ''), 'attr') ?>">
        <input type="text" name="line_code[]" class="form-control form-control-sm" maxlength="10" autocomplete="off"
               aria-label="<?= esc(trans('f24_line_code', '', 'Codice tributo'), 'attr') ?>" value="<?= esc($line['code']) ?>">
        <span class="ip-f24-line-details" data-f24-details<?= empty($line['details']) ? ' hidden' : '' ?>><?= esc((string) ($line['details'] ?? '')) ?></span></td>
    <td data-label="<?= esc(trans('f24_line_year', '', 'Anno di riferimento'), 'attr') ?>">
        <input type="text" name="line_year[]" class="form-control form-control-sm" inputmode="numeric" maxlength="4"
               aria-label="<?= esc(trans('f24_line_year', '', 'Anno di riferimento'), 'attr') ?>" value="<?= esc($line['year']) ?>"></td>
    <td data-label="<?= esc(trans('f24_line_debit', '', 'A debito'), 'attr') ?>">
        <input type="text" name="line_debit[]" class="form-control form-control-sm text-end" inputmode="decimal"
               aria-label="<?= esc(trans('f24_line_debit', '', 'A debito'), 'attr') ?>" value="<?= esc($line['debit']) ?>"></td>
    <td data-label="<?= esc(trans('f24_line_credit', '', 'A credito'), 'attr') ?>">
        <input type="text" name="line_credit[]" class="form-control form-control-sm text-end" inputmode="decimal"
               aria-label="<?= esc(trans('f24_line_credit', '', 'A credito'), 'attr') ?>" value="<?= esc($line['credit']) ?>"></td>
    <td class="text-end ip-field-row">
        <button type="button" class="btn btn-secondary ip-field-icon" data-f24-remove
                aria-label="<?= esc(trans('f24_line_remove', '', 'Togli tributo'), 'attr') ?>" title="<?= esc(trans('f24_line_remove', '', 'Togli tributo'), 'attr') ?>">
            <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i>
        </button>
    </td>
</tr>
