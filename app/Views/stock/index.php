<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$this->setVar('pageTitle', trans('stock', '', 'Magazzino'));

// La testata porta un filtro, non una seconda casella «Cerca»: i prodotti li
// trova la ricerca globale in topbar. «Sotto scorta» è il taglio che quella
// ricerca non sa fare, e sostituisce la fascia gialla che elencava gli stessi
// prodotti della tabella restando ferma mentre si scorreva l'elenco.
$stato        = (string) ($stato ?? '');
$filterGroups = [
    \App\Libraries\ListFilters::gruppo(trans('stock_state', '', 'Stato'), 'stato', ['low' => trans('stock_low', '', 'Sotto scorta')], $stato, site_url('stock'), trans('all', '', 'Tutte')),
];
$filtriAttivi = \App\Libraries\ListFilters::etichette($filterGroups, 0, [], 0);

$emptyMessage = $stato === 'low'
    ? trans('stock_no_low', '', 'Nessun prodotto sotto la scorta minima.')
    : ($products === []
        ? trans('stock_no_products', '', 'Crea prima un prodotto: il magazzino segue le righe di fattura prese dal catalogo.')
        : trans('stock_empty', '', 'Nessun prodotto a magazzino: registra un carico o un inventario.'));

// Come «Nuova fattura» nelle fatture: il comando di creazione sta nella testata,
// non dentro lo stato vuoto, così resta lo stesso anche con l'elenco pieno.
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('products/form') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('new_product', '', 'Nuovo prodotto') . '</a>';

// Senza prodotti ma con fatture da caricare, la tabella vuota e il suo «Crea
// prima un prodotto» non servono: l'elenco delle fatture dice già cosa manca,
// e il messaggio contraddirebbe le righe che si vedono sotto.
$soloDaCaricare = $rows === [] && $products === [] && $stato === '' && $pending !== [];
?>
<?= $this->include('layout/headerbar', ['title' => trans('stock', '', 'Magazzino'), 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form">
    <p class="ip-field-help" data-info-tip-for="#headerbar .headerbar-title"><?= esc(
        trans('stock_help', '', 'Compaiono i prodotti con almeno un movimento. Dalla data del primo si scalano da sole le quantità fatturate (bozze escluse) e quelle dei DDT di vendita, omaggio e campionatura non ancora fatturati.')
        . ' ' . trans('stock_low_email', '', 'Quando un prodotto scende sotto la scorta minima arriva anche un\'email al titolare.')
    ) ?></p>

    <div class="card ip-table-card">
        <?php if (!$soloDaCaricare): ?>
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label"><?= esc(trans('stock', '', 'Magazzino')) ?></span>
                <span class="badge text-bg-secondary"><?= count($rows) ?></span>
            </div>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="stock-list-table">
                <thead><tr>
                    <th scope="col"><?= trans('product', '', 'Prodotto') ?></th>
                    <th scope="col" class="text-end"><?= trans('stock_level', '', 'Giacenza') ?></th>
                    <th scope="col" class="text-end"><?= trans('stock_minimum', '', 'Scorta minima') ?></th>
                    <th scope="col" class="text-end"><?= trans('stock_value', '', 'Valore al costo') ?></th>
                </tr></thead>
                <tbody>
                <?php if ($rows === []): ?>
                    <?= $this->include('layout/empty_row', [
                        'colspan'   => 4,
                        'icon'      => 'fa-solid fa-cubes',
                        'message'   => $emptyMessage,
                        'filters'   => $filtriAttivi,
                        'clear_url' => site_url('stock'),
                        'cta_url'   => $products === [] && $stato === '' ? site_url('products/form') : '',
                        'cta_label' => $products === [] && $stato === '' ? trans('new_product', '', 'Nuovo prodotto') : '',
                    ]) ?>
                <?php else: ?>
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
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($pending !== []): ?>
            <div class="ip-stock-block">
                <span class="ip-table-card-label" id="stock-pending-title"><?= esc(trans('stock_pending_card', '', 'Fatture fornitori con righe da caricare')) ?></span>
                <span class="badge text-bg-secondary"><?= (int) $pager->getTotal('stock_pending') ?></span>
            </div>
            <p class="ip-field-help" data-info-tip-for="stock-pending-title"><?= esc(trans('stock_pending_help', '', 'Righe nuove che nessun abbinamento riconosce: abbinale a un prodotto o segnale «Non caricare».')) ?></p>
            <div class="table-responsive">
                <table class="table table-hover ip-table-card-collapse ip-stock-pending">
                    <thead><tr>
                        <th scope="col"><?= trans('date', '', 'Data') ?></th>
                        <th scope="col"><?= trans('supplier', '', 'Fornitore') ?></th>
                        <th scope="col" class="text-end"><?= trans('stock_pending_lines', '', 'Righe da abbinare') ?></th>
                        <th scope="col" class="ip-stock-pending__actions"><span class="visually-hidden"><?= trans('options', '', 'Opzioni') ?></span></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($pending as $e): ?>
                        <tr>
                            <td data-label="<?= esc(trans('date', '', 'Data'), 'attr') ?>" class="text-nowrap"><?= esc(date_from_mysql(substr((string) $e['expense_date'], 0, 10))) ?></td>
                            <td data-label="<?= esc(trans('supplier', '', 'Fornitore'), 'attr') ?>"><a href="<?= site_url('stock/receive/' . (int) $e['expense_id']) ?>"><?= esc(trim($e['supplier_name'] . ' ' . $e['expense_number'])) ?></a></td>
                            <td class="text-end text-nowrap" data-label="<?= esc(trans('stock_pending_lines', '', 'Righe da abbinare'), 'attr') ?>"><?= (int) $e['expense_stock_pending'] ?></td>
                            <td class="ip-stock-pending__actions">
                                <form method="POST" action="<?= site_url('stock/receive/' . (int) $e['expense_id'] . '/dismiss') ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-secondary btn-sm" data-bs-toggle="tooltip" title="<?= esc(trans('stock_dismiss_title', '', 'Non caricare nessuna riga di questa fattura: non verrà più proposta'), 'attr') ?>">
                                        <i class="fa fa-solid fa-eye-slash" aria-hidden="true"></i> <?= trans('stock_skip', '', 'Non caricare') ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= $this->include('layout/pager_footer', ['group' => 'stock_pending']) ?>
        <?php endif; ?>

        <?php if ($products !== []): ?>
            <?= view('stock/movement_form', ['products' => $products, 'compact' => true]) ?>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
