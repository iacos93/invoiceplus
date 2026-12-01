<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php $this->setVar('pageTitle', trans('stock', '', 'Magazzino')); ?>
<?= $this->include('layout/headerbar', ['title' => trans('stock', '', 'Magazzino'), 'actions' => '']) ?>

<div id="content" class="ip-doc-form">
    <div class="alert alert-info small">
        <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
        <?= trans('stock_help', '', 'Compaiono i prodotti con almeno un movimento. Dalla data del primo si scalano da sole le quantità fatturate (bozze escluse) e quelle dei DDT di vendita, omaggio e campionatura non ancora fatturati.') ?>
    </div>

    <?php if ($products !== []): ?>
        <?= view('stock/movement_form', ['products' => $products]) ?>
    <?php endif; ?>

    <?php if ($rows === []): ?>
        <div class="empty-state card">
            <div class="card-body empty-body">
                <i class="fa fa-solid fa-cubes empty-state-icon" aria-hidden="true"></i>
                <p class="empty-state-text"><?= $products === []
                    ? trans('stock_no_products', '', 'Crea prima un prodotto: il magazzino segue le righe di fattura prese dal catalogo.')
                    : trans('stock_empty', '', 'Nessun prodotto a magazzino: registra un carico o un inventario.') ?></p>
            </div>
        </div>
    <?php else: ?>
        <div class="card ip-table-card">
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse">
                    <thead><tr>
                        <th scope="col"><?= trans('product', '', 'Prodotto') ?></th>
                        <th scope="col" class="text-end"><?= trans('stock_level', '', 'Giacenza') ?></th>
                        <th scope="col" class="text-end"><?= trans('stock_minimum', '', 'Scorta minima') ?></th>
                        <th scope="col" class="text-end"><?= trans('stock_value', '', 'Valore al costo') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="<?= esc(trans('product', '', 'Prodotto'), 'attr') ?>">
                                <a href="<?= site_url('stock/view/' . (int) $row['product_id']) ?>"><?= esc(trim($row['product_sku'] . ' ' . $row['product_name'])) ?></a>
                            </td>
                            <td data-label="<?= esc(trans('stock_level', '', 'Giacenza'), 'attr') ?>" class="text-end text-nowrap">
                                <?= esc(format_amount($row['level'])) ?>
                                <?php if ($row['low']): ?><span class="badge ip-status text-bg-warning"><?= trans('stock_low', '', 'Sotto scorta') ?></span><?php endif; ?>
                            </td>
                            <td data-label="<?= esc(trans('stock_minimum', '', 'Scorta minima'), 'attr') ?>" class="text-end text-nowrap"><?= $row['product_min_stock'] === null ? '—' : esc(format_amount($row['product_min_stock'])) ?></td>
                            <td data-label="<?= esc(trans('stock_value', '', 'Valore al costo'), 'attr') ?>" class="text-end text-nowrap"><?= format_currency($row['value']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
