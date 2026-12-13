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
<?= $this->include('layout/headerbar', ['title' => $product['product_name'], 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <?php if ($history !== []): ?>
        <div class="card ip-table-card">
            <div class="card-header ip-table-card-header">
                <div class="ip-table-card-title">
                    <span class="ip-table-card-label"><?= esc(trans('stock_movements', '', 'Movimenti')) ?></span>
                    <span class="badge text-bg-secondary"><?= count($history) ?></span>
                </div>
                <div class="ip-stock-level">
                    <span class="ip-stock-level__label"><?= esc(trans('stock_level', '', 'Giacenza')) ?></span>
                    <strong><?= esc(format_amount($level)) ?></strong>
                </div>
            </div>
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
                                    <?php if ($row['invoice_id']): ?>
                                        <a href="<?= site_url('invoices/view/' . $row['invoice_id']) ?>"><?= esc(trans('invoice', '', 'Fattura') . ' ' . $row['number']) ?></a>
                                    <?php else: ?>
                                        <a href="<?= site_url('delivery_notes/view/' . $row['delivery_note_id']) ?>"><?= esc(trans('delivery_note', '', 'DDT') . ' ' . $row['number']) ?></a>
                                    <?php endif; ?>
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
                                        <?php // Azione unica della riga: icona sola, con il nome
                                              // per chi legge con uno schermo. Il pulsante a testo
                                              // in ogni riga pesava più dei movimenti stessi. ?>
                                        <button type="button" class="btn btn-sm btn-secondary tip" data-bs-toggle="confirm"
                                                data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                                                data-confirm-body="<?= esc(trans('stock_delete_warning', '', 'Eliminare il movimento?'), 'attr') ?>"
                                                data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1"
                                                title="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>">
                                            <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i><span class="visually-hidden"><?= trans('delete', '', 'Elimina') ?></span>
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
    <?php else: ?>
        <div class="card ip-table-card">
            <div class="card-header ip-table-card-header">
                <div class="ip-table-card-title">
                    <span class="ip-table-card-label"><?= esc(trans('stock_movements', '', 'Movimenti')) ?></span>
                </div>
                <div class="ip-stock-level">
                    <span class="ip-stock-level__label"><?= esc(trans('stock_level', '', 'Giacenza')) ?></span>
                    <strong><?= esc(format_amount($level)) ?></strong>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table ip-table-card-collapse">
                    <tbody>
                    <?= $this->include('layout/empty_row', [
                        'colspan' => 4,
                        'icon'    => 'fa-solid fa-clock-rotate-left',
                        'message' => trans('stock_no_movements', '', 'Nessun movimento registrato: il primo carico fissa la data da cui il magazzino comincia a contare.'),
                    ]) ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?= view('stock/movement_form', ['product' => $product]) ?>

    <section class="ip-doc-section">
        <div class="ip-doc-section__head"><h2 class="ip-doc-section__title"><?= trans('stock_alerts', '', 'Avviso di sottoscorta') ?></h2></div>
        <div class="ip-doc-section__body">
            <form method="POST" action="<?= site_url('stock/minimum/' . (int) $product['product_id']) ?>">
                <?= csrf_field() ?>
                <div class="ip-doc-grid">
                    <div class="ip-doc-field">
                        <label class="ip-doc-label" for="product_min_stock"><?= trans('stock_minimum', '', 'Scorta minima') ?></label>
                        <input type="text" inputmode="decimal" name="product_min_stock" id="product_min_stock" class="form-control ip-input-short"
                               value="<?= ($product['product_min_stock'] ?? null) === null ? '' : esc(format_amount($product['product_min_stock'])) ?>">
                        <p class="ip-field-help"><?= esc(trans('stock_minimum_help', '', 'Sotto questa quantità il prodotto è segnato «Sotto scorta» nell\'elenco e il titolare riceve un\'email. Vuoto vuol dire nessun avviso.')) ?></p>
                    </div>
                </div>
                <div class="ip-form-actions"><button type="submit" class="btn btn-sm btn-secondary"><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('save', '', 'Salva') ?></button></div>
            </form>
        </div>
    </section>
</div>
<?= $this->endSection() ?>
