<?php
/**
 * Un blocco di tributi di una sezione, come nel dettaglio della quietanza:
 * intestazione con la tipologia e il comando «Aggiungi tributo», sotto la
 * tabella delle righe. Usato sia per i blocchi già formati dal server sia nel
 * <template> da cui lo script ne crea di nuovi quando la quietanza appena
 * scelta porta sezioni che nel modulo non ci sono ancora.
 *
 * Il comando sta nell'intestazione e non in fondo alla tabella: un blocco
 * senza righe resta un titolo con il suo «Aggiungi», invece di una testata
 * di colonne sopra il vuoto.
 *
 * @var string $section sezione in maiuscolo (ERARIO, INPS, INAIL, …)
 * @var string $label   nome mostrato della sezione
 * @var list<array{code: string, year: string, debit: string, credit: string, section?: string, details?: string}> $rows
 */
?>
<div class="ip-f24-block" data-f24-section="<?= esc($section, 'attr') ?>">
    <div class="ip-f24-block__head">
        <h3 class="ip-f24-block__title"><?= esc($label) ?></h3>
        <button type="button" class="btn btn-secondary btn-sm" data-f24-add>
            <i class="fa fa-solid fa-plus" aria-hidden="true"></i> <?= trans('f24_line_add', '', 'Aggiungi tributo') ?>
        </button>
    </div>
    <table class="table ip-f24-lines">
        <thead>
        <tr>
            <th scope="col"><?= trans('f24_line_code', '', 'Codice tributo') ?></th>
            <th scope="col"><?= trans('year', '', 'Anno') ?></th>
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
    </table>
</div>
