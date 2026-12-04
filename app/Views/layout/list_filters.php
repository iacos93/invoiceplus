<?php
/**
 * Partial: barra filtri di una lista.
 *
 * Un solo componente per desktop e telefono: prima i gruppi erano scritti due
 * volte (uno nell'headerbar, uno nel sottomenu mobile) e le due copie
 * divergevano — il filtro "Preferiti" esisteva solo su desktop. Qui il markup
 * nasce da un elenco di gruppi, quindi le voci sono sempre le stesse ovunque.
 *
 * Parametri attesi:
 *   $groups array  elenco di [
 *       'label'   => string|null,   // etichetta del gruppo ("Stato", "Tipo")
 *       'filter'  => bool,          // false per i gruppi che sono un
 *                                   // commutatore (schede Clienti/Fornitori):
 *                                   // non contano come filtro acceso e non
 *                                   // portano il segno, perché una delle due
 *                                   // schede è sempre scelta
 *       'buttons' => list<[
 *           'url'    => string,
 *           'label'  => string,
 *           'active' => bool,
 *           'icon'   => string|null, // es. 'fa-solid fa-star'
 *       ]>,
 *   ]
 *
 *   $compact bool  ogni gruppo diventa un menu a tendina con il valore scelto
 *                  sul pulsante, invece della striscia a gruppi. Serve alle
 *                  liste che vogliono i filtri dentro la testata della card
 *                  (elenco fatture) senza una fascia di comandi in più.
 */
$_lf     = (array) ($this->renderVars['options'] ?? []);
$groups  = $_lf['groups'] ?? ($groups ?? []);
$compact = (bool) ($_lf['compact'] ?? ($compact ?? false));
?>
<?php if ($compact): ?>
<?php
// Sotto i 576px i tre menu stanno chiusi dietro un pulsante solo: aperti
// occupavano tre righe di testata (~159px invece di ~65), cioè più spazio dei
// comandi che erano venuti a togliere, e il telefono apriva l'elenco a metà
// schermo. Il numero dice quante partite sono accese oltre al «Tutte» di ogni
// gruppo, così si vede che l'elenco è filtrato anche a pannello chiuso.
$activeFilters = 0;

foreach ($groups as $group) {
    if (($group['filter'] ?? true) === false) {
        continue;
    }

    foreach (array_slice((array) ($group['buttons'] ?? []), 1) as $button) {
        if (!empty($button['active'])) {
            $activeFilters++;
            break;
        }
    }
}
?>
<button type="button" class="btn btn-sm btn-secondary ip-filter-toggle d-sm-none"
        data-bs-toggle="collapse" data-bs-target="#ip-table-filters"
        aria-controls="ip-table-filters" aria-expanded="false">
    <i class="fa fa-solid fa-filter" aria-hidden="true"></i> <?= esc(trans('filter', '', 'Filtra')) ?>
    <?php if ($activeFilters > 0): ?>
        <span class="ip-btn-count"><?= $activeFilters ?></span>
    <?php endif; ?>
</button>
<?php
// L'id è fisso perché di liste con i filtri compatti ce n'è una sola (elenco
// fatture). Da 576px in su il pulsante non esiste e il contenitore è tenuto
// aperto dalla regola in 05-liste.css.
?>
<div class="ip-table-filters collapse d-sm-flex" id="ip-table-filters">
    <?php $filterIndex = 0; ?>
    <?php foreach ($groups as $group): ?>
        <?php if (empty($group['buttons'])) {
            continue;
        } ?>
        <?php
        $groupLabel  = (string) ($group['label'] ?? '');
        $activeBtn   = null;
        $activeIndex = 0;

        foreach ($group['buttons'] as $index => $button) {
            if (!empty($button['active'])) {
                $activeBtn   = $button;
                $activeIndex = (int) $index;
                break;
            }
        }

        // La prima voce è sempre il "Tutte" che equivale a nessun filtro: se
        // nessuna risulta attiva il pulsante mostra quella, così dice a che
        // punto è il filtro invece di lasciare un menu senza valore.
        $activeBtn ??= $group['buttons'][0];
        // Un filtro acceso si vede anche a menu chiuso: prima il conteggio
        // stava nel pulsante "Filtra" del telefono, che qui non c'è più. Un
        // commutatore non è un filtro acceso: la scheda scelta è sempre una.
        $isFiltered = ($group['filter'] ?? true) !== false && $activeIndex > 0;
        $menuId     = 'ip-filter-menu-' . $filterIndex;
        $toggleName = trim($groupLabel . ': ' . (string) ($activeBtn['label'] ?? ''), ': ');
        $filterIndex++;
        ?>
        <div class="ip-filter-select dropdown">
            <button type="button" class="btn btn-sm btn-secondary dropdown-toggle<?= $isFiltered ? ' has-filter' : '' ?>"
                    id="<?= $menuId ?>-toggle" aria-expanded="false"
                    data-bs-toggle="dropdown" aria-controls="<?= $menuId ?>"
                    aria-label="<?= esc($toggleName, 'attr') ?>">
                <?php if ($groupLabel !== ''): ?>
                    <span class="ip-filter-select__label"><?= esc($groupLabel) ?></span>
                <?php endif; ?>
                <span class="ip-filter-select__value"><?= esc($activeBtn['label'] ?? '') ?></span>
            </button>
            <ul class="dropdown-menu" id="<?= $menuId ?>" aria-labelledby="<?= $menuId ?>-toggle">
                <?php foreach ($group['buttons'] as $button): ?>
                    <?php $isActive = !empty($button['active']); ?>
                    <li>
                        <a class="dropdown-item<?= $isActive ? ' active' : '' ?>"
                           href="<?= esc($button['url'] ?? '#', 'attr') ?>"
                           aria-current="<?= $isActive ? 'true' : 'false' ?>">
                            <span class="ip-filter-select__check" aria-hidden="true"><?= $isActive ? '<i class="fa fa-solid fa-check"></i>' : '' ?></span>
                            <?php if (!empty($button['icon'])): ?>
                                <i class="fa <?= esc($button['icon']) ?>" aria-hidden="true"></i>
                            <?php endif; ?>
                            <?= esc($button['label'] ?? '') ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<div class="ip-filter-bar">
    <?php foreach ($groups as $group): ?>
        <?php if (empty($group['buttons'])) {
            continue;
        } ?>
        <?php $groupLabel = (string) ($group['label'] ?? ''); ?>
        <div class="ip-filter-group">
            <?php if ($groupLabel !== ''): ?>
                <span class="ip-filter-group__label"><?= esc($groupLabel) ?></span>
            <?php endif; ?>
            <div class="btn-group btn-group-sm index-options"
                 role="group"
                 <?= $groupLabel !== '' ? 'aria-label="' . esc($groupLabel, 'attr') . '"' : '' ?>>
                <?php foreach ($group['buttons'] as $button): ?>
                    <?php $isActive = !empty($button['active']); ?>
                    <a href="<?= esc($button['url'] ?? '#', 'attr') ?>"
                       class="btn <?= $isActive ? 'btn-primary' : 'btn-secondary' ?>"
                       aria-pressed="<?= $isActive ? 'true' : 'false' ?>">
                        <?php if (!empty($button['icon'])): ?>
                            <i class="fa <?= esc($button['icon']) ?>" aria-hidden="true"></i>
                        <?php endif; ?>
                        <?= esc($button['label'] ?? '') ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
