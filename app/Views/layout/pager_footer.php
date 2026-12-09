<?php
/**
 * Footer con il pager condiviso per le pagine elenco.
 *
 * Usato dalle viste lista subito prima della chiusura della card:
 *   <?= $this->include('layout/pager_footer', ['group' => 'ip_tax_rates']) ?>
 *
 * $this->include(view, [...]) in CodeIgniter 4 non estrae il secondo
 * parametro come variabili di vista (e' riservato alle render options,
 * es. cache): va letto da renderVars['options'], stesso trucco usato in
 * layout/headerbar.php.
 *
 * $pager arriva invece dallo scope della vista chiamante (dati del
 * controller), non serve passarlo esplicitamente.
 *
 * Le esportazioni della lista ('export' => [['url', 'label', 'icon'], ...])
 * stanno nello stesso piè di card, fra il selettore delle righe e il pager.
 * Prima erano una barra a sé sopra il footer: sotto la tabella si
 * impilavano tre fasce di fondo diverso (totali, esportazioni, pagine), e
 * l'occhio non capiva dove finiva la lista.
 */
use App\Libraries\ListPagination;

$_pf   = (array) ($this->renderVars['options'] ?? []);
$group = $_pf['group'] ?? ($group ?? '');
$exportLinks = (array) ($_pf['export'] ?? []);

if (!isset($pager) || empty($group) || ! method_exists($pager, 'getTotal')) {
    return;
}

$perPage = list_per_page();

// Il piè di card contiene due cose: il selettore delle righe per pagina e il
// pager. Entrambi servono solo quando la lista non sta in una pagina sola: con
// zero righe non c'è nulla da paginare, e con una lista che entra nella misura
// minima il selettore non ha alternative utili e il pager non ha una seconda
// pagina. Disegnarlo lo stesso lascerebbe il solo bordo sotto l'empty-state, o
// una tendina che non sposta una riga: ListPagination::perTotale() spiega il
// criterio e restituisce vuoto quando non c'è niente da scegliere.
$perPageOptions = ListPagination::perTotale(
    (int) $pager->getTotal($group),
    (int) get_setting('default_list_limit', ListPagination::DEFAULT_PER_PAGE),
    $perPage,
);

// Con la lista vuota non c'è niente da esportare: il footer sparisce come
// prima. Con una lista corta resta solo per le esportazioni.
if ((int) $pager->getTotal($group) === 0) {
    $exportLinks = [];
}

if ($perPageOptions === [] && $exportLinks === []) {
    return;
}
?>
<div class="card-footer ip-table-card-footer">
    <?php if ($perPageOptions !== []): ?>
    <div class="ip-per-page">
        <label for="ip-per-page-select"><?= esc(trans('rows_per_page', '', 'Righe per pagina')) ?></label>
        <select id="ip-per-page-select" class="form-control form-control-sm simple-select"
                data-minimum-results-for-search="Infinity">
            <?php foreach ($perPageOptions as $option): ?>
                <option value="<?= $option ?>"<?= $option === $perPage ? ' selected' : '' ?>><?= $option ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <?php if ($exportLinks !== []): ?>
    <div class="ip-list-export" role="group" aria-label="<?= esc(trans('export', '', 'Esporta'), 'attr') ?>">
        <?php foreach ($exportLinks as $link): ?>
            <a class="btn btn-sm btn-secondary" href="<?= esc($link['url'] ?? '#', 'attr') ?>">
                <i class="fa <?= esc($link['icon'] ?? 'fa-solid fa-file-arrow-down', 'attr') ?>" aria-hidden="true"></i>
                <?= esc($link['label'] ?? '') ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?= $pager->links($group, 'ip_pager') ?>
</div>
<?php if ($perPageOptions !== []): ?>
<script>
(function () {
    var select = document.getElementById('ip-per-page-select');
    if (!select) { return; }

    var cambia = function () {
        var params = new URLSearchParams(window.location.search);
        params.set('per_page', select.value);
        // Cambiando il numero di righe la pagina corrente non ha piu' senso:
        // si riparte dalla prima, eliminando page e page_<gruppo>.
        Array.from(params.keys()).forEach(function (key) {
            if (key === 'page' || key.indexOf('page_') === 0) { params.delete(key); }
        });

        var url = window.location.origin + window.location.pathname + '?' + params.toString();
        if (typeof window.ipNavigate === 'function') {
            window.ipNavigate(url, { scroll: 'keep' });
        } else {
            window.location.href = url;
        }
    };

    // ipOn esiste solo nel layout dell'area riservata (layout/base): il
    // portale cliente carica un altro layout, e senza questo ripiego il
    // selettore «Righe per pagina» restava muto proprio la' dove serviva.
    if (typeof ipOn === 'function') {
        ipOn(select, 'change', cambia);
    } else {
        select.addEventListener('change', cambia);
    }
})();
</script>
<?php endif; ?>
