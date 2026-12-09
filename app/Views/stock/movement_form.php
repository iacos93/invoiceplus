<?php
/**
 * Modulo di un movimento: $products per scegliere, oppure $product fisso.
 *
 * $compact lo rende una sezione della card dell'elenco (Magazzino) invece di
 * una card a sé: è lo stesso modulo, cambia solo il guscio attorno.
 */
$compactForm = !empty($compact);

ob_start();
?>
    <form method="POST" action="<?= site_url('stock/save') ?>">
        <?= csrf_field() ?>
        <div class="ip-doc-grid ip-stock-form__grid<?= isset($product) ? ' ip-stock-form__grid--single' : '' ?>">
            <?php if (isset($product)): ?>
                <input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>">
            <?php else: ?>
                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="product_id"><?= trans('product', '', 'Prodotto') ?></label>
                    <select name="product_id" id="product_id" class="form-control simple-select">
                        <?php foreach ($products as $row): ?>
                            <option value="<?= (int) $row['product_id'] ?>"><?= esc(trim($row['product_sku'] . ' ' . $row['product_name'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="ip-doc-field">
                <label class="ip-doc-label" for="movement_type"><?= trans('stock_type', '', 'Movimento') ?></label>
                <select name="movement_type" id="movement_type" class="form-control simple-select" data-minimum-results-for-search="Infinity">
                    <option value="carico"><?= trans('stock_load', '', 'Carico') ?></option>
                    <option value="scarico"><?= trans('stock_unload', '', 'Scarico') ?></option>
                    <option value="inventario"><?= trans('stock_inventory', '', 'Inventario (quantità contata)') ?></option>
                </select>
            </div>
            <div class="ip-doc-field">
                <label class="ip-doc-label" for="movement_date"><?= trans('date', '', 'Data') ?></label>
                <input type="text" name="movement_date" id="movement_date" class="form-control datepicker" value="<?= esc(date_from_mysql(date('Y-m-d'))) ?>">
            </div>
            <div class="ip-doc-field">
                <label class="ip-doc-label" for="quantity"><?= trans('quantity', '', 'Quantità') ?></label>
                <input type="text" inputmode="decimal" name="quantity" id="quantity" class="form-control">
            </div>
            <div class="ip-doc-field">
                <label class="ip-doc-label" for="movement_note"><?= trans('notes', '', 'Note') ?></label>
                <input type="text" name="movement_note" id="movement_note" class="form-control" maxlength="190">
            </div>
        </div>
        <div class="ip-form-actions"><button type="submit" class="btn btn-sm btn-success"><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('stock_register', '', 'Registra') ?></button></div>
    </form>
<?php
$movementForm = (string) ob_get_clean();
?>
<?php if ($compactForm): ?>
    <div class="ip-stock-form">
        <div class="ip-stock-block"><span class="ip-table-card-label"><?= esc(trans('stock_new_movement', '', 'Nuovo movimento')) ?></span></div>
        <?= $movementForm ?>
    </div>
<?php else: ?>
    <section class="ip-doc-section">
        <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('stock_new_movement', '', 'Nuovo movimento') ?></h2></div>
        <div class="ip-doc-section__body">
            <?= $movementForm ?>
        </div>
    </section>
<?php endif; ?>
