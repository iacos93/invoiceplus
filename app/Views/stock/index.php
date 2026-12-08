<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php $this->setVar('pageTitle', trans('stock', '', 'Magazzino')); ?>
<?= $this->include('layout/headerbar', ['title' => trans('stock', '', 'Magazzino'), 'actions' => '']) ?>

<div id="content" class="ip-doc-form">
    <div class="alert alert-info small">
        <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
        <?= trans('stock_help', '', 'Compaiono i prodotti con almeno un movimento. Dalla data del primo si scalano da sole le quantità fatturate (bozze escluse) e quelle dei DDT di vendita, omaggio e campionatura non ancora fatturati.') ?>
    </div>

    <?php if ($lowStock !== []): ?>
        <div class="alert alert-warning small" role="status">
            <i class="fa fa-solid fa-exclamation-triangle" aria-hidden="true"></i>
            <?= esc(sprintf(trans('stock_low_banner', '', 'Sotto la scorta minima: %s.'), implode(', ', array_map(
                static fn(array $p): string => trim($p['product_sku'] . ' ' . $p['product_name']) . ' (' . format_amount((float) $p['level']) . ')',
                $lowStock
            )))) ?>
            <?= esc(trans('stock_low_email', '', 'Quando un prodotto ci scende arriva anche un\'email al titolare.')) ?>
        </div>
    <?php endif; ?>

    <?php if ($pending !== []): ?>
        <div class="card ip-table-card">
            <div class="card-header ip-table-card-header">
                <div class="ip-table-card-title">
                    <span class="ip-table-card-label"><?= esc(trans('stock_pending_card', '', 'Fatture fornitori con righe da caricare')) ?></span>
                    <span class="badge text-bg-warning"><?= count($pending) ?></span>
                </div>
            </div>
            <p class="ip-stock-pending-help"><?= esc(trans('stock_pending_help', '', 'Righe nuove che nessun abbinamento riconosce: abbinale a un prodotto o segnale «Non caricare».')) ?></p>
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse">
                    <tbody>
                    <?php foreach ($pending as $e): ?>
                        <tr>
                            <td data-label="<?= esc(trans('date', '', 'Data'), 'attr') ?>"><?= esc(date_from_mysql(substr((string) $e['expense_date'], 0, 10))) ?></td>
                            <td data-label="<?= esc(trans('supplier', '', 'Fornitore'), 'attr') ?>"><a href="<?= site_url('stock/receive/' . (int) $e['expense_id']) ?>"><?= esc(trim($e['supplier_name'] . ' ' . $e['expense_number'])) ?></a></td>
                            <td class="text-end" data-label="<?= esc(trans('stock_line_unknown', '', 'da abbinare'), 'attr') ?>"><?= esc(sprintf(trans('stock_pending_title', '', 'Righe da abbinare: %d'), (int) $e['expense_stock_pending'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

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
