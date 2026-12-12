<?php
/**
 * Una riga dei tributi del modulo F24, usata sia per le righe salvate sia nel
 * <template> da cui il pulsante «Aggiungi tributo» le clona.
 *
 * Le righe non hanno id fissi (si aggiungono e tolgono), quindi i campi non
 * possono avere un <label for>: ognuno porta il proprio nome con aria-label,
 * e le intestazioni della tabella lo mostrano a chi vede.
 *
 * @var array{code: string, year: string, debit: string, credit: string} $line
 */
?>
<?php /* Sotto i 576px la tabella si legge come una scheda per riga: le
         intestazioni spariscono e ogni casella porta la propria in data-label,
         così i quattro campi restano identificabili anche stretti. */ ?>
<tr>
    <td data-label="<?= esc(trans('f24_line_code', '', 'Codice tributo'), 'attr') ?>">
        <input type="text" name="line_code[]" class="form-control form-control-sm" maxlength="6" autocomplete="off"
               aria-label="<?= esc(trans('f24_line_code', '', 'Codice tributo'), 'attr') ?>" value="<?= esc($line['code']) ?>"></td>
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
