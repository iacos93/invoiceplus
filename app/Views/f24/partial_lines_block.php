<?php
/**
 * Un blocco di tributi di una sezione, come nel dettaglio della quietanza:
 * intestazione con la tipologia e la sua tabella con «Aggiungi tributo».
 * Usato sia per i blocchi già formati dal server sia nel <template> da cui
 * lo script ne crea di nuovi quando la quietanza appena scelta porta
 * sezioni che nel modulo non ci sono ancora.
 *
 * @var string $section sezione in maiuscolo (ERARIO, INPS, INAIL, …)
 * @var string $label   nome mostrato della sezione
 * @var list<array{code: string, year: string, debit: string, credit: string, section?: string}> $rows
 */
?>
<div class="ip-f24-block" data-f24-section="<?= esc($section, 'attr') ?>">
    <h3 class="ip-f24-block__title"><?= esc($label) ?></h3>
    <div class="table-responsive">
        <table class="table ip-f24-lines">
            <thead>
            <tr>
                <th scope="col"><?= trans('f24_line_code', '', 'Codice tributo') ?></th>
                <th scope="col"><?= trans('f24_line_year', '', 'Anno di riferimento') ?></th>
                <th scope="col" class="text-end"><?= trans('f24_line_debit', '', 'A debito') ?></th>
                <th scope="col" class="text-end"><?= trans('f24_line_credit', '', 'A credito') ?></th>
                <th scope="col"><span class="visually-hidden"><?= trans('actions', '', 'Azioni') ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $line): ?>
                <?= view('f24/partial_line', ['line' => $line]) ?>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr>
                <td colspan="5">
                    <button type="button" class="btn btn-secondary" data-f24-add>
                        <i class="fa fa-solid fa-plus" aria-hidden="true"></i> <?= trans('f24_line_add', '', 'Aggiungi tributo') ?>
                    </button>
                </td>
            </tr>
            </tfoot>
        </table>
    </div>
</div>
