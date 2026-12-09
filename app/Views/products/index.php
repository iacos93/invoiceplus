<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php $this->setVar('pageTitle', trans('products')); ?>
<?php
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('products/form') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('new') . '</a>';

// Ricerca e filtri non convivono nella stessa testata: la casella «Cerca» della
// card era la seconda della pagina, dopo quella globale in topbar, con la stessa
// parola e un risultato diverso. Il catalogo lo trova la ricerca globale; qui
// restano i tagli che la ricerca globale non sa fare — famiglia, unità e imposta
// — come menu con il valore scelto sul pulsante, lo stesso componente degli
// altri elenchi. Ogni voce è un indirizzo, quindi un elenco filtrato si copia e
// si conserva; l'ordinamento scelto viaggia con i link (ListSort::conOrdine).
$filtri = array_merge(['family' => '', 'unit' => '', 'tax' => ''], is_array($filtri ?? null) ? $filtri : []);

// Le scelte dei menu nascono dalle righe già caricate dal controller, più la
// voce per le righe senza riferimento: i prodotti importati o scritti in fretta
// non hanno famiglia né unità, ed erano proprio quelli da sistemare.
$scelte = static function (array $righe, string $id, string $label, string $nessuno): array {
    $voci = [];

    foreach ($righe as $riga) {
        $voci[(string) $riga[$id]] = (string) $riga[$label];
    }

    $voci['none'] = $nessuno;

    return $voci;
};

$filterGroups = [
    \App\Libraries\ListFilters::gruppo(trans('family'), 'family', $scelte($families ?? [], 'family_id', 'family_name', trans('no_family', '', 'Senza famiglia')), $filtri['family'], site_url('products'), trans('all', '', 'Tutte')),
    \App\Libraries\ListFilters::gruppo(trans('product_unit'), 'unit', $scelte($units ?? [], 'unit_id', 'unit_name', trans('no_unit', '', 'Senza unità')), $filtri['unit'], site_url('products'), trans('all', '', 'Tutte')),
    \App\Libraries\ListFilters::gruppo(trans('tax_rate'), 'tax', $scelte($tax_rates ?? [], 'tax_rate_id', 'tax_rate_name', trans('no_tax_rate', '', 'Senza imposta')), $filtri['tax'], site_url('products'), trans('all', '', 'Tutte')),
];

// Perché l'elenco è vuoto: senza le etichette, un filtro lasciato acceso
// sembrava un catalogo senza prodotti.
$filtriAttivi = \App\Libraries\ListFilters::etichette($filterGroups, 0, [], 0);
?>
<?= $this->include('layout/headerbar', ['title' => trans('products'), 'actions' => $actions]) ?>

<div id="content" class="table-content">
    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label"><?= esc(trans('products')) ?></span>
                <span class="badge text-bg-secondary"><?= (int) $pager->getTotal('ip_products') ?></span>
            </div>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>

        <?= \App\Libraries\ListSort::select(['family' => trans('family'), 'sku' => trans('product_sku'), 'name' => trans('product_name'), 'price' => trans('product_price'), 'unit' => trans('product_unit'), 'tax' => trans('tax_rate')], $sort, $dir, current_url()) ?>

        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="products-list-table">

            <thead>
            <tr>
                <?= \App\Libraries\ListSort::th('family', trans('family'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('sku', trans('product_sku'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('name', trans('product_name'), $sort, $dir, current_url()) ?>
                <th scope="col"><?= trans('product_description') ?></th>
                <?= \App\Libraries\ListSort::th('price', trans('product_price'), $sort, $dir, current_url(), 'amount') ?>
                <?= \App\Libraries\ListSort::th('unit', trans('product_unit'), $sort, $dir, current_url()) ?>
                <?= \App\Libraries\ListSort::th('tax', trans('tax_rate'), $sort, $dir, current_url()) ?>
                <th scope="col"><?= trans('options') ?></th>
            </tr>
            </thead>

            <tbody>
            <?php foreach ($products as $product): ?>
                <tr>
                    <td data-label="<?= esc(trans('family')) ?>"><?= esc($product['family_name']) ?></td>
                    <td data-label="<?= esc(trans('product_sku')) ?>"><?= esc($product['product_sku']) ?></td>
                    <td data-label="<?= esc(trans('product_name')) ?>"><?= esc($product['product_name']) ?></td>
                    <td data-label="<?= esc(trans('product_description')) ?>"><?= nl2br(esc($product['product_description'])) ?></td>
                    <td class="amount" data-label="<?= esc(trans('product_price')) ?>"><?= format_currency($product['product_price']) ?></td>
                    <td data-label="<?= esc(trans('product_unit')) ?>"><?= esc($product['unit_name']) ?></td>
                    <td data-label="<?= esc(trans('tax_rate')) ?>"><?= $product['tax_rate_id'] ? esc($product['tax_rate_percent']) . '%' : trans('none') ?></td>
                    <td data-label="<?= esc(trans('options')) ?>">
                        <div class="options btn-group">
                            <button type="button" class="btn btn-secondary btn-sm dropdown-toggle"
                               data-bs-toggle="dropdown">
                                <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options') ?>
                            </button>
                            <ul class="dropdown-menu">
                                <li>
                                    <a href="<?= site_url('products/form/' . $product['product_id']) ?>">
                                        <i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit') ?>
                                    </a>
                                </li>
                                <li>
                                    <form action="<?= site_url('products/delete/' . $product['product_id']) ?>"
                                          method="POST">
                                        <?= csrf_field() ?>
                                        <button type="button" class="dropdown-button"
                                                data-bs-toggle="confirm" data-confirm-title="<?= esc(trans('confirm', '', 'Conferma')) ?>" data-confirm-body="<?= esc(trans('delete_record_warning')) ?>" data-confirm-ok="<?= esc(trans('delete', '', 'Elimina')) ?>" data-confirm-danger="1">
                                            <i class="fa fa-solid fa-trash-can fa-margin" aria-hidden="true"></i> <?= trans('delete') ?>
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($products)): ?>
                <?= $this->include('layout/empty_row', [
                    'colspan'   => 8,
                    'icon'      => 'fa-solid fa-database',
                    'message'   => $filtriAttivi === []
                        ? trans('no_products')
                        : trans('no_products_filtered', '', 'Nessun prodotto con questi filtri.'),
                    'filters'   => $filtriAttivi,
                    'clear_url' => site_url('products'),
                    'cta_url'   => site_url('products/form'),
                    'cta_label' => trans('new_product', '', 'Nuovo prodotto'),
                ]) ?>
            <?php endif; ?>
            </tbody>

        </table>

        <?= $this->include('layout/pager_footer', ['group' => 'ip_products']) ?>
    </div>

    </div>
</div>

<?= $this->endSection() ?>
