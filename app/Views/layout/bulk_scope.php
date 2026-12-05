<?php
/**
 * Partial: le righe della pagina o tutte le righe filtrate.
 *
 * Le caselle spuntano una pagina per volta; quando l'elenco filtrato è più
 * lungo di così, un'azione di gruppo deve poter agire su tutto e dirlo. Il
 * modulo porta con sé i filtri della lista, così il controller rilegge gli id
 * con la stessa query della pagina; lo script cambia il campo scope, mostra
 * quante righe restano fuori e aggiunge quel numero alle conferme. Senza
 * JavaScript il campo resta «page» e la barra fa quello che faceva prima.
 *
 * Parametri:
 *   $total    int    righe dell'elenco filtrato, tutte le pagine
 *   $visibili int    righe della pagina mostrata
 *   $filtri   array  nome => valore o lista di valori, come li rilegge il
 *                    controller (year, month, fav, sign, sdi, status, paid…)
 */
$_bs = (array) ($this->renderVars['options'] ?? []);

$total    = (int) ($_bs['total'] ?? 0);
$visibili = (int) ($_bs['visibili'] ?? 0);
$filtri   = (array) ($_bs['filtri'] ?? []);

if ($total <= 0) {
    return;
}
?>
<input type="hidden" name="scope" id="ip-bulk-scope-input" value="page">
<?php foreach ($filtri as $nome => $valore): ?>
    <?php // Anche i valori vuoti viaggiano: «anno 0» vuol dire tutti gli anni, 
          // e senza il campo il controller ricadrebbe su quello della topbar. ?>
    <?php foreach ((array) $valore as $singolo): ?>
        <input type="hidden" name="<?= esc(is_array($valore) ? $nome . '[]' : (string) $nome, 'attr') ?>" value="<?= esc((string) $singolo, 'attr') ?>">
    <?php endforeach; ?>
<?php endforeach; ?>
<?php
// Con tutto in una pagina non c'è niente da estendere: il comando non
// comparirebbe, e mostrarlo disabilitato sarebbe un altro comando inutile
// nella barra.
if ($total <= $visibili) {
    return;
}
?>
<span class="ip-bulk-bar__scope" id="ip-bulk-scope" hidden
      data-total="<?= $total ?>"
      data-page="<?= $visibili ?>"
      data-template-all="<?= esc(trans('bulk_scope_all', '', 'Seleziona tutte le %d righe filtrate'), 'attr') ?>"
      data-template-outside="<?= esc(trans('bulk_scope_outside', '', '%d fuori dalla pagina'), 'attr') ?>"
      data-template-page="<?= esc(trans('bulk_scope_page', '', 'Solo la pagina'), 'attr') ?>"
      data-template-confirm="<?= esc(trans('bulk_scope_confirm', '', 'Agirai su tutte le %d righe filtrate: %d sono fuori dalla pagina mostrata.'), 'attr') ?>">
    <button type="button" class="btn btn-sm btn-secondary" id="ip-bulk-scope-toggle"></button>
    <span class="ip-bulk-bar__scope-note" id="ip-bulk-scope-note" hidden></span>
</span>
