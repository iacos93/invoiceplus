<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
$this->setVar('pageTitle', trans('unit_types', '', 'Tipologie di unità'));
$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('units') . '">'
         . '<i class="fa fa-solid fa-cubes" aria-hidden="true"></i> ' . esc(trans('units', '', 'Unità')) . '</a> '
         . '<a class="btn btn-sm btn-primary" href="' . site_url('unit_types/form') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('new') . '</a>';
?>
<?= $this->include('layout/headerbar', ['title' => trans('unit_types', '', 'Tipologie di unità'), 'actions' => $actions]) ?>

<div id="content" class="table-content">
    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label"><?= esc(trans('unit_types', '', 'Tipologie di unità')) ?></span>
                <span class="badge text-bg-secondary"><?= count($types) ?></span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="unit-types-list-table">

            <thead>
            <tr>
                <th scope="col"><?= trans('unit_type_name', '', 'Nome della tipologia') ?></th>
                <th scope="col"><?= trans('unit_type_order', '', 'Ordine') ?></th>
                <th scope="col"><?= trans('options') ?></th>
            </tr>
            </thead>

            <tbody>
            <?php foreach ($types as $type): ?>
                <tr>
                    <td data-label="<?= esc(trans('unit_type_name', '', 'Nome della tipologia')) ?>"><?= esc($type['unit_type_name']) ?></td>
                    <td data-label="<?= esc(trans('unit_type_order', '', 'Ordine')) ?>"><?= (int) $type['unit_type_order'] ?></td>
                    <td data-label="<?= esc(trans('options')) ?>">
                        <div class="options btn-group">
                            <button type="button" class="btn btn-secondary btn-sm dropdown-toggle"
                               data-bs-toggle="dropdown">
                                <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options') ?>
                            </button>
                            <ul class="dropdown-menu">
                                <li>
                                    <a href="<?= site_url('unit_types/form/' . $type['unit_type_id']) ?>">
                                        <i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit') ?>
                                    </a>
                                </li>
                                <li>
                                    <form action="<?= site_url('unit_types/delete/' . $type['unit_type_id']) ?>"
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
            <?php if (empty($types)): ?>
                <?= $this->include('layout/empty_row', [
                    'colspan'   => 3,
                    'icon'      => 'fa-solid fa-tags',
                    'message'   => trans('no_unit_types', '', 'Nessuna tipologia presente.'),
                    'cta_url'   => site_url('unit_types/form'),
                    'cta_label' => trans('new'),
                ]) ?>
            <?php endif; ?>
            </tbody>

        </table>
    </div>
</div>

<?= $this->endSection() ?>
