<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$expenseId = (int) $expense['expense_id'];
$title     = !empty($credit) ? trans('stock_return', '', 'Scarica reso a magazzino') : trans('stock_receive', '', 'Carica a magazzino');
$this->setVar('pageTitle', $title);

// Senza XML restano tre righe vuote da compilare.
$blankRows = array_fill(0, 3, ['description' => '', 'quantity' => null]);
$split     = $lines !== [] ? \App\Services\StockReceiving::split($lines, $plan) : ['goods' => $blankRows, 'skipped' => []];
$rows      = $split['goods'];

$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('expenses/form/' . $expenseId) . '"><i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i> ' . trans('expense', '', 'Spesa') . '</a>';

// Il comando c'è solo se resta una riga di merce: su una fattura di sole
// spese non c'è niente da registrare. Senza prodotti in catalogo si carica
// lo stesso, creandoli con «Nuovo prodotto».
if ($rows !== []) {
    $actions .= '<button type="submit" form="receive_form" class="btn btn-sm btn-success"><i class="fa fa-solid fa-check" aria-hidden="true"></i> ' . trans('stock_register', '', 'Registra') . '</button>';
}

$statusLabel = [
    \App\Services\StockReceiving::STATUS_LOADED  => trans('stock_line_loaded', '', 'già caricata'),
    \App\Services\StockReceiving::STATUS_LINKED  => trans('stock_line_linked', '', 'riconosciuta'),
    \App\Services\StockReceiving::STATUS_IGNORED => trans('stock_line_ignored', '', 'non caricare'),
    \App\Services\StockReceiving::STATUS_UNKNOWN => trans('stock_line_unknown', '', 'da abbinare'),
];
?>
<?= $this->include('layout/headerbar', ['title' => $title, 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <p class="ip-field-help" data-info-tip-for="#headerbar .headerbar-title"><?= esc(trans('stock_receive_help', '', 'Si abbinano le righe di merce: spese accessorie e riferimenti a DDT o ordini non passano dal magazzino. L\'abbinamento si ricorda per fornitore e «Pezzi per unità» converte le confezioni (2 scatole da 12 caricano 24 pezzi). «Nuovo prodotto» crea la voce in catalogo con il prezzo d\'acquisto; «Non caricare» non ripropone la riga.')) ?></p>
    <?php if (!empty($credit)): ?>
        <div class="alert alert-info small">
            <i class="fa fa-solid fa-info-circle" aria-hidden="true"></i>
            <?= esc(trans('stock_return_help', '', 'Nota di credito del fornitore: le righe abbinate escono dal magazzino come reso. Se la nota è solo uno sconto sul prezzo e non torna merce, lascia le righe su «Non caricare».')) ?>
        </div>
    <?php endif; ?>
    <?php if ($loaded > 0): ?>
        <div class="alert alert-warning small">
            <i class="fa fa-solid fa-exclamation-triangle" aria-hidden="true"></i>
            <?= esc(sprintf(trans('stock_already_loaded', '', 'Da questa spesa risultano già %d carichi: le righe della fattura già caricate non si ricaricano, quelle scritte a mano si sommano.'), $loaded)) ?>
        </div>
    <?php endif; ?>

    <?php if ($products === [] && $lines === []): ?>
        <div class="empty-state card">
            <div class="card-body empty-body">
                <i class="fa fa-solid fa-cubes empty-state-icon" aria-hidden="true"></i>
                <p class="empty-state-text"><?= trans('stock_no_products', '', 'Crea prima un prodotto: il magazzino segue le righe di fattura prese dal catalogo.') ?></p>
            </div>
        </div>
    <?php else: ?>
        <form method="POST" action="<?= site_url('stock/receive/' . $expenseId) ?>" id="receive_form">
            <?= csrf_field() ?>
            <div class="card ip-table-card">
                <div class="card-header ip-table-card-header">
                    <div class="ip-table-card-title">
                        <span class="ip-table-card-label"><?= esc(trans('stock_goods_lines', '', 'Righe di merce')) ?></span>
                        <?php if ($lines !== []): ?>
                            <span class="badge text-bg-secondary"><?= count($rows) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php // La data del movimento sta accanto alle righe a cui si
                          // riferisce: una card per un campo solo le separava. ?>
                    <div class="ip-receive-date">
                        <label class="ip-doc-label" for="movement_date"><?= trans('date', '', 'Data') ?></label>
                        <input type="text" name="movement_date" id="movement_date" class="form-control datepicker" value="<?= esc(date_from_mysql(substr((string) $expense['expense_date'], 0, 10))) ?>">
                    </div>
                </div>

                <?php if ($rows !== []): ?>
                    <div class="table-responsive">
                        <table class="table ip-table-card-collapse ip-receive-table">
                            <thead><tr>
                                <th scope="col"><?= trans('description', '', 'Descrizione') ?></th>
                                <th scope="col"><?= trans('product', '', 'Prodotto') ?></th>
                                <th scope="col"><?= trans('quantity', '', 'Quantità') ?></th>
                                <th scope="col"><?= trans('stock_factor', '', 'Pezzi per unità') ?></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($rows as $i => $line):
                                $p      = $plan[$i] ?? null;
                                $status = $p['status'] ?? null;
                                $done   = $status === \App\Services\StockReceiving::STATUS_LOADED;
                                $pick   = $p['product_id'] ?? null;
                                $qty    = $line['quantity'];
                            ?>
                                <tr<?= $done ? ' class="ip-receive-done"' : '' ?>>
                                    <td data-label="<?= esc(trans('description', '', 'Descrizione'), 'attr') ?>"><?= esc($line['description'] !== '' ? $line['description'] : '—') ?>
                                        <?php if (isset($statusLabel[$status])): ?> <span class="badge text-bg-<?= match ($status) { \App\Services\StockReceiving::STATUS_LINKED => 'success', \App\Services\StockReceiving::STATUS_UNKNOWN => 'warning', default => 'secondary' } ?>"><?= esc($statusLabel[$status]) ?></span><?php endif; ?></td>
                                    <td data-label="<?= esc(trans('product', '', 'Prodotto'), 'attr') ?>">
                                        <select name="product_id[<?= $i ?>]" class="form-control simple-select" data-allow-clear<?= $done ? ' disabled' : '' ?>
                                                data-placeholder="<?= esc(trans('stock_skip', '', 'Non caricare'), 'attr') ?>"
                                                aria-label="<?= esc(trans('product', '', 'Prodotto') . ' ' . ($i + 1), 'attr') ?>">
                                            <option value=""></option>
                                            <?php if ($p !== null && empty($credit)): ?>
                                                <option value="new"><?= esc(trans('stock_new_product', '', '+ Nuovo prodotto da questa riga')) ?></option>
                                            <?php endif; ?>
                                            <?php foreach ($products as $product): ?>
                                                <option value="<?= (int) $product['product_id'] ?>"<?= (int) $product['product_id'] === (int) $pick ? ' selected' : '' ?>><?= esc(trim($product['product_sku'] . ' ' . $product['product_name'])) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td data-label="<?= esc(trans('quantity', '', 'Quantità'), 'attr') ?>">
                                        <input type="text" inputmode="decimal" name="quantity[<?= $i ?>]" class="form-control"<?= $done ? ' disabled' : '' ?>
                                               aria-label="<?= esc(trans('quantity', '', 'Quantità') . ' ' . ($i + 1), 'attr') ?>"
                                               value="<?= $qty === null ? '' : esc(format_amount((float) $qty)) ?>">
                                    </td>
                                    <td data-label="<?= esc(trans('stock_factor', '', 'Pezzi per unità'), 'attr') ?>">
                                        <input type="text" inputmode="decimal" name="factor[<?= $i ?>]" class="form-control"<?= $done ? ' disabled' : '' ?>
                                               aria-label="<?= esc(trans('stock_factor', '', 'Pezzi per unità') . ' ' . ($i + 1), 'attr') ?>"
                                               value="<?= esc(format_amount((float) ($p['factor'] ?? 1))) ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if ($split['skipped'] !== []): ?>
                    <p class="ip-receive-skip" data-no-info-tip><?= esc(sprintf(trans('stock_skipped_note', '', 'Righe non di magazzino, non caricate: %s.'), implode(' · ', $split['skipped']))) ?></p>
                <?php elseif ($rows === [] && $lines !== []): ?>
                    <p class="ip-receive-skip" data-no-info-tip><?= esc(trans('stock_no_goods', '', 'Nessuna riga di merce in questa fattura: non c\'è niente da caricare.')) ?></p>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
