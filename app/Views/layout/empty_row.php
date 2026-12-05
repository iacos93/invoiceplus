<?php
/**
 * Partial: riga di stato vuoto di una tabella.
 *
 * Prima ogni lista se la scriveva da sola: chi usava <tr class="empty-row">
 * con icona e pulsante (clienti, fornitori), chi un <td colspan> con una frase
 * e basta (DDT, F24, prodotti). Nella stessa applicazione il vuoto aveva
 * quindi due aspetti, e quelli senza pulsante costringevano a cercare la voce
 * di menu per creare il primo documento.
 *
 * Va incluso dentro <tbody>: emette una <tr> completa.
 *
 * Parametri:
 *   colspan   int     numero di colonne della tabella (obbligatorio)
 *   message   string  testo mostrato
 *   icon      string  classe Font Awesome già presente nel subset
 *   cta_url   string  destinazione del pulsante (opzionale)
 *   cta_label string  etichetta del pulsante (opzionale, richiede cta_url)
 *   cta_icon  string  icona del pulsante (default: fa-solid fa-plus)
 *   actions   list<array{url: string, label: string, icon?: string}>
 *                     più chiamate all'azione (le spese ne hanno due: nuova
 *                     spesa e importa XML). Sostituisce cta_url/cta_label e
 *                     tiene il pulsante «Azzera i filtri» per primo.
 *   filters   list<string>  filtri accesi, già in parole («dic 2026»,
 *                     «Stato: Inviate»): senza, l'elenco vuoto non dice
 *                     perché è vuoto (ListFilters)
 *   clear_url string  lista senza filtri: il pulsante «Azzera i filtri»
 *                     compare solo da due filtri in su
 *
 * La classe .empty-row non è decorativa: il CSS nasconde l'intestazione della
 * tabella quando l'unica riga è questa, e la ricerca live la riaccende quando
 * si svuota il filtro.
 */
$_er = (array) ($this->renderVars['options'] ?? []);

$erColspan  = max(1, (int) ($_er['colspan'] ?? 1));
$erMessage  = (string) ($_er['message'] ?? '');
$erIcon     = (string) ($_er['icon'] ?? 'fa-solid fa-info-circle');
$erCtaUrl   = (string) ($_er['cta_url'] ?? '');
$erCtaLabel = (string) ($_er['cta_label'] ?? '');
$erCtaIcon  = (string) ($_er['cta_icon'] ?? 'fa-solid fa-plus');

// Una o più chiamate all'azione: il parametro nuovo (actions) copre il caso
// delle spese, che sotto il messaggio ne hanno due; le altre liste passano la
// sola cta_url come prima.
$erActions = array_values(array_filter((array) ($_er['actions'] ?? []), static fn ($a): bool => is_array($a) && (string) ($a['url'] ?? '') !== '' && (string) ($a['label'] ?? '') !== ''));

if ($erActions === [] && $erCtaUrl !== '' && $erCtaLabel !== '') {
    $erActions = [['url' => $erCtaUrl, 'label' => $erCtaLabel, 'icon' => $erCtaIcon]];
}

$erFilters  = array_values(array_filter((array) ($_er['filters'] ?? []), static fn ($f): bool => (string) $f !== ''));
$erClearUrl = (string) ($_er['clear_url'] ?? '');

// Un solo pulsante, e solo quando serve: con un filtro solo la via d'uscita è
// già il menu che l'ha acceso, e un secondo comando per la stessa cosa è il
// rumore da cui questa riga è nata. Con due o più non c'è un comando unico che
// li spenga tutti, quindi vale la pena averlo.
$erClear = $erClearUrl !== '' && count($erFilters) > 1;
?>
<tr class="empty-row">
    <td colspan="<?= $erColspan ?>">
        <i class="fa <?= esc($erIcon, 'attr') ?> empty-icon" aria-hidden="true"></i>
        <?= esc($erMessage) ?>
        <?php if ($erFilters !== []): ?>
            <div class="empty-filters">
                <?= esc(trans('empty_filters', '', 'Filtri attivi:')) ?>
                <span class="empty-filters__list"><?= esc(implode(' · ', $erFilters)) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($erActions !== [] || $erClear): ?>
            <div class="empty-actions">
                <?php if ($erClear): ?>
                    <a href="<?= esc($erClearUrl, 'attr') ?>" class="empty-cta">
                        <i class="fa fa-solid fa-rotate-left" aria-hidden="true"></i> <?= esc(trans('clear_filters', '', 'Azzera i filtri')) ?>
                    </a>
                <?php endif; ?>
                <?php foreach ($erActions as $azione): ?>
                    <a href="<?= esc($azione['url'], 'attr') ?>" class="empty-cta">
                        <i class="fa <?= esc((string) ($azione['icon'] ?? 'fa-solid fa-plus'), 'attr') ?>" aria-hidden="true"></i> <?= esc($azione['label']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </td>
</tr>
