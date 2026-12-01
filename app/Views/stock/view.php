<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$this->setVar('pageTitle', $product['product_name']);
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('stock') . '"><i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i> ' . trans('stock', '', 'Magazzino') . '</a>';
$types   = ['carico' => trans('stock_load', '', 'Carico'), 'scarico' => trans('stock_unload', '', 'Scarico'), 'inventario' => trans('stock_inventory_short', '', 'Inventario')];
$history = array_merge(
    $movements,
    array_map(static fn(array $s): array => $s + ['sale' => true], $sales)
);
usort($history, static fn(array $a, array $b): int => $b['date'] <=> $a['date']);
?>
<?= $this->include('layout/headerbar', ['title' => $product['product_name'] . ' · ' . format_amount($level), 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <?= view('stock/movement_form', ['product' => $product]) ?>

    <div class="card"><div class="card-body">
        <form method="POST" action="<?= site_url('stock/minimum/' . (int) $product['product_id']) ?>">
            <?= csrf_field() ?>
            <label class="ip-doc-label" for="product_min_stock"><?= trans('stock_minimum', '', 'Scorta minima') ?></label>
            <div class="ip-field-row ip-inline-field">
                <input type="text" inputmode="decimal" name="product_min_stock" id="product_min_stock" class="form-control"
                       value="<?= ($product['product_min_stock'] ?? null) === null ? '' : esc(format_amount($product['product_min_stock'])) ?>">
                <button type="submit" class="btn btn-secondary"><?= trans('save', '', 'Salva') ?></button>
            </div>
        </form>
    </div></div>

    <?php if ($history !== []): ?>
        <div class="card ip-table-card">
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse">
                    <thead><tr>
                        <th scope="col"><?= trans('date', '', 'Data') ?></th>
                        <th scope="col"><?= trans('stock_type', '', 'Movimento') ?></th>
                        <th scope="col" class="text-end"><?= trans('quantity', '', 'Quantità') ?></th>
                        <th scope="col"><?= trans('options', '', 'Opzioni') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($history as $row): ?>
                        <?php $isSale = !empty($row['sale']); ?>
                        <tr>
                            <td data-label="<?= esc(trans('date', '', 'Data'), 'attr') ?>" class="text-nowrap"><?= esc(date_from_mysql($row['date'])) ?></td>
                            <td data-label="<?= esc(trans('stock_type', '', 'Movimento'), 'attr') ?>">
                                <?php if ($isSale): ?>
                                    <a href="<?= site_url('invoices/view/' . $row['invoice_id']) ?>"><?= esc(trans('invoice', '', 'Fattura') . ' ' . $row['number']) ?></a>
                                <?php else: ?>
                                    <?= esc($types[$row['movement_type']] ?? $row['movement_type']) ?>
                                    <?php if (!empty($row['movement_note'])): ?><p class="ip-number-help"><?= esc($row['movement_note']) ?></p><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?= esc(trans('quantity', '', 'Quantità'), 'attr') ?>" class="text-end text-nowrap"><?= esc(format_amount($isSale ? -$row['quantity'] : $row['quantity'])) ?></td>
                            <td data-label="<?= esc(trans('options', '', 'Opzioni'), 'attr') ?>">
                                <?php if (!$isSale): ?>
                                    <form method="POST" action="<?= site_url('stock/delete/' . (int) $row['movement_id']) ?>">
                                        <?= csrf_field() ?>
                                        <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="confirm"
                                                data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                                data-confirm-body="<?= esc(trans('stock_delete_warning', '', 'Eliminare il movimento?'), 'attr') ?>"
                                                data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1">
                                            <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?>
                                        </button>
                                    </form>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
