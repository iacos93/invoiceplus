<?php
/**
 * Pager condiviso per le pagine elenco.
 *
 * Iniettato da $pager->links($group, 'ip_pager'): qui $pager e' un
 * CodeIgniter\Pager\PagerRenderer. Usa il query string ?page= quindi
 * preserva il path e gli altri parametri GET (lo stato filtro, la
 * ricerca live, ecc.). Bootstrap 5.
 */

use CodeIgniter\Pager\PagerRenderer;

/** @var PagerRenderer $pager */
if ($pager->getPageCount() <= 1) {
    return;
}

$pager->setSurroundCount(2);

// Le righe per pagina fanno parte dell'indirizzo: ?per_page=25 con
// ?page_ip_invoices=2 dice che cosa si sta guardando, e senza il parametro la
// pagina successiva tornerebbe al numero predefinito. CodeIgniter ricopia la
// query della richiesta nella base dei link, ma la ricopia com'e': un per_page
// costruito a mano e fuori misura resterebbe appeso alle URL mentre la lista
// mostra il valore di ripiego, e i link racconterebbero una pagina che non e'
// quella che si legge. Qui si scrive nelle URL il numero che la lista usa
// davvero — list_per_page(), gia' validato — anche a chi era arrivato senza
// sceglierlo: cosi' il conto delle righe viaggia con il link invece di
// dipendere da che cosa la richiesta aveva in $_GET.
$righePerPagina = list_per_page();
$conRighePerPagina = static function (string $url) use ($righePerPagina): string {
    $pezzi = parse_url($url);

    if ($pezzi === false) {
        return $url;
    }

    $query = [];

    if (isset($pezzi['query'])) {
        parse_str($pezzi['query'], $query);
    }

    if ((string) ($query['per_page'] ?? '') === (string) $righePerPagina) {
        return $url;
    }

    $query['per_page'] = (string) $righePerPagina;

    $base = isset($pezzi['scheme'], $pezzi['host'])
        ? $pezzi['scheme'] . '://' . $pezzi['host'] . (isset($pezzi['port']) ? ':' . $pezzi['port'] : '')
        : '';

    return $base . ($pezzi['path'] ?? '')
        . '?' . http_build_query($query, '', '&')
        . (isset($pezzi['fragment']) ? '#' . $pezzi['fragment'] : '');
};
?>

<nav class="ip-pager" aria-label="<?= esc(trans('page_navigation', '', 'Navigazione pagine')) ?>">
    <span class="ip-pager-info">
        <?= esc(sprintf(trans('page_of', '', 'Pagina %s di %s'), $pager->getCurrentPageNumber(), $pager->getPageCount())) ?>
    </span>
    <ul class="pagination pagination-sm mb-0">
        <?php if ($pager->hasPrevious()): ?>
            <li class="page-item">
                <a class="page-link" href="<?= $conRighePerPagina($pager->getFirst()) ?>" aria-label="<?= esc(trans('first', '', 'Prima')) ?>">
                    <i class="fa fa-solid fa-angle-double-left" aria-hidden="true"></i>
                </a>
            </li>
            <li class="page-item">
                <a class="page-link" href="<?= $conRighePerPagina($pager->getPrevious()) ?>" aria-label="<?= esc(trans('previous', '', 'Precedente')) ?>">
                    <i class="fa fa-solid fa-angle-left" aria-hidden="true"></i>
                </a>
            </li>
        <?php else: ?>
            <li class="page-item disabled"><span class="page-link"><i class="fa fa-solid fa-angle-double-left" aria-hidden="true"></i></span></li>
            <li class="page-item disabled"><span class="page-link"><i class="fa fa-solid fa-angle-left" aria-hidden="true"></i></span></li>
        <?php endif; ?>

        <?php foreach ($pager->links() as $link): ?>
            <li class="page-item <?= $link['active'] ? 'active' : '' ?>">
                <a class="page-link" href="<?= $conRighePerPagina($link['uri']) ?>"><?= $link['title'] ?></a>
            </li>
        <?php endforeach; ?>

        <?php if ($pager->hasNext()): ?>
            <li class="page-item">
                <a class="page-link" href="<?= $conRighePerPagina($pager->getNext()) ?>" aria-label="<?= esc(trans('next', '', 'Successiva')) ?>">
                    <i class="fa fa-solid fa-angle-right" aria-hidden="true"></i>
                </a>
            </li>
            <li class="page-item">
                <a class="page-link" href="<?= $conRighePerPagina($pager->getLast()) ?>" aria-label="<?= esc(trans('last', '', 'Ultima')) ?>">
                    <i class="fa fa-solid fa-angle-double-right" aria-hidden="true"></i>
                </a>
            </li>
        <?php else: ?>
            <li class="page-item disabled"><span class="page-link"><i class="fa fa-solid fa-angle-right" aria-hidden="true"></i></span></li>
            <li class="page-item disabled"><span class="page-link"><i class="fa fa-solid fa-angle-double-right" aria-hidden="true"></i></span></li>
        <?php endif; ?>
    </ul>
</nav>
