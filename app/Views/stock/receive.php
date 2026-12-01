<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$expenseId = (int) $expense['expense_id'];
$title     = trans('stock_receive', '', 'Carica a magazzino');
$this->setVar('pageTitle', $title);
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('expenses/form/' . $expenseId) . '"><i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i> ' . trans('expense', '', 'Spesa') . '</a>';

if ($products !== []) {
    $actions .= '<button type="submit" form="receive_form" class="btn btn-sm btn-success"><i class="fa fa-solid fa-check" aria-hidden="true"></i> ' . trans('stock_register', '', 'Registra') . '</button>';
}

// Senza XML restano tre righe vuote da compilare.
$rows = $lines !== [] ? $lines : array_fill(0, 3, ['description' => '', 'quantity' => null]);
?>
<?= $this->include('layout/headerbar', ['title' => $title, 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <?php if ($loaded > 0): ?>
        <div class="alert alert-warning small">
            <i class="fa fa-solid fa-exclamation-triangle" aria-hidden="true"></i>
            <?= esc(sprintf(trans('stock_already_loaded', '', 'Da questa spesa risultano già %d carichi: registrandone altri si sommano.'), $loaded)) ?>
        </div>
    <?php endif; ?>

    <?php if ($products === []): ?>
        <div class="empty-state card">
            <div class="card-body empty-body">
                <i class="fa fa-solid fa-cubes empty-state-icon" aria-hidden="true"></i>
                <p class="empty-state-text"><?= trans('stock_no_products', '', 'Crea prima un prodotto: il magazzino segue le righe di fattura prese dal catalogo.') ?></p>
            </div>
        </div>
    <?php else: ?>
        <form method="POST" action="<?= site_url('stock/receive/' . $expenseId) ?>" id="receive_form">
            <?= csrf_field() ?>
            <section class="ip-doc-section">
            <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('stock_load', '', 'Carico') ?></h2></div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid">
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="movement_date"><?= trans('date', '', 'Data') ?></label>
                        <input type="text" name="movement_date" id="movement_date" class="form-control datepicker" value="<?= esc(date_from_mysql(substr((string) $expense['expense_date'], 0, 10))) ?>">
                    </div>
                </div>
            </div>
        </section>
            <div class="card ip-table-card">
                <div class="table-responsive">
                    <table class="table ip-table-card-collapse ip-receive-table">
                        <thead><tr>
                            <th scope="col"><?= trans('description', '', 'Descrizione') ?></th>
                            <th scope="col"><?= trans('product', '', 'Prodotto') ?></th>
                            <th scope="col"><?= trans('quantity', '', 'Quantità') ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($rows as $i => $line): ?>
                            <tr>
                                <td data-label="<?= esc(trans('description', '', 'Descrizione'), 'attr') ?>"><?= esc($line['description'] !== '' ? $line['description'] : '—') ?></td>
                                <td data-label="<?= esc(trans('product', '', 'Prodotto'), 'attr') ?>">
                                    <select name="product_id[]" class="form-control simple-select" data-allow-clear
                                            data-placeholder="<?= esc(trans('stock_skip', '', 'Non caricare'), 'attr') ?>"
                                            aria-label="<?= esc(trans('product', '', 'Prodotto') . ' ' . ($i + 1), 'attr') ?>">
                                        <option value=""></option>
                                        <?php foreach ($products as $product): ?>
                                            <option value="<?= (int) $product['product_id'] ?>"><?= esc(trim($product['product_sku'] . ' ' . $product['product_name'])) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td data-label="<?= esc(trans('quantity', '', 'Quantità'), 'attr') ?>">
                                    <input type="text" inputmode="decimal" name="quantity[]" class="form-control"
                                           aria-label="<?= esc(trans('quantity', '', 'Quantità') . ' ' . ($i + 1), 'attr') ?>"
                                           value="<?= $line['quantity'] === null ? '' : esc(format_amount((float) $line['quantity'])) ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
