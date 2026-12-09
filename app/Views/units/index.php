<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
$this->setVar('pageTitle', trans('units'));
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('unit_types') . '">'
         . '<i class="fa fa-solid fa-tags" aria-hidden="true"></i> ' . esc(trans('unit_types', '', 'Tipologie di unità')) . '</a> '
         . '<a class="btn btn-sm btn-primary" href="' . site_url('units/form') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('new') . '</a>';

// I filtri nella testata della card, non una seconda casella «Cerca»: le unità
// le trova la ricerca globale in topbar, e qui resta il taglio che quella non
// sa fare — il tipo. «Altro» è lo stesso gruppo della colonna: le unità senza
// tipo e quelle con un tipo che l'app non conosce.
$scelteTipo = $unit_types ?? [];

$filterGroups = [
    \App\Libraries\ListFilters::gruppo(trans('type', '', 'Tipo'), 'type', $scelteTipo, (string) ($tipo ?? ''), site_url('units'), trans('all', '', 'Tutte')),
];
$filtriAttivi = \App\Libraries\ListFilters::etichette($filterGroups, 0, [], 0);
?>
<?= $this->include('layout/headerbar', ['title' => trans('units'), 'actions' => $actions]) ?>

<div id="content" class="table-content">
    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label"><?= esc(trans('units')) ?></span>
                <span class="badge text-bg-secondary"><?= isset($pager) ? $pager->getTotal('ip_units') : count($units) ?></span>
            </div>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="units-list-table">

            <thead>
            <tr>
                <th scope="col"><?= trans('unit_name') ?></th>
                <th scope="col"><?= trans('unit_name_plrl') ?></th>
                <th scope="col"><?= trans('unit_type', '', 'Tipo') ?></th>
                <th scope="col"><?= trans('options') ?></th>
            </tr>
            </thead>

            <tbody>
            <?php foreach ($units as $unit): ?>
                <tr>
                    <td data-label="<?= esc(trans('unit_name')) ?>"><?= esc($unit['unit_name']) ?></td>
                    <td data-label="<?= esc(trans('unit_name_plrl')) ?>"><?= esc($unit['unit_name_plrl']) ?></td>
                    <td data-label="<?= esc(trans('unit_type', '', 'Tipo')) ?>"><?= esc($type_labels[$unit['unit_type'] ?? ''] ?? $type_labels['altro']) ?></td>
                    <td data-label="<?= esc(trans('options')) ?>">
                        <div class="options btn-group">
                            <button type="button" class="btn btn-secondary btn-sm dropdown-toggle"
                               data-bs-toggle="dropdown">
                                <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options') ?>
                            </button>
                            <ul class="dropdown-menu">
                                <li>
                                    <a href="<?= site_url('units/form/' . $unit['unit_id']) ?>">
                                        <i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit') ?>
                                    </a>
                                </li>
                                <li>
                                    <form action="<?= site_url('units/delete/' . $unit['unit_id']) ?>"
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
            <?php if (empty($units)): ?>
                <?= $this->include('layout/empty_row', [
                    'colspan'   => 3,
                    'icon'      => 'fa-solid fa-cubes',
                    'message'   => $filtriAttivi === [] ? trans('no_units') : trans('no_units_filtered', '', 'Nessuna unità con questi filtri.'),
                    'filters'   => $filtriAttivi,
                    'clear_url' => site_url('units'),
                    'cta_url'   => site_url('units/form'),
                    'cta_label' => trans('new'),
                ]) ?>
            <?php endif; ?>
            </tbody>

        </table>

    </div>
    <?= $this->include('layout/pager_footer', ['group' => 'ip_units']) ?>
    </div>
</div>

<?= $this->endSection() ?>