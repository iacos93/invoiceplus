<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
$this->setVar('pageTitle', ($type_id ?? null) ? trans('edit') : trans('add_unit_type', '', 'Nuova tipologia di unità'));
$titolo = ($type_id ?? null) ? trans('edit') . ' — ' . $model->formValue('unit_type_name') : trans('add_unit_type', '', 'Nuova tipologia di unità');
?>

<form method="post" action="<?= site_url('unit_types/form/' . ($type_id ?? '')) ?>">

    <?= csrf_field() ?>

    <?= $this->include('layout/headerbar', ['title' => $titolo, 'actions' => header_actions()]) ?>

    <div id="content">

        <div class="ip-form-pane">

            <div class="card"><div class="card-body">

            <div class="row">
                <div class="col-12 col-md-6">

                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="unit_type_name">
                        <?= trans('unit_type_name', '', 'Nome della tipologia') ?>
                    </label>
                    <input type="text" name="unit_type_name" id="unit_type_name" class="form-control" maxlength="50"
                            value="<?= esc(old('unit_type_name', $model->formValue('unit_type_name'))) ?>">
                    <?php if (!empty($errors['unit_type_name'])): ?>
                        <span class="ip-field-error"><?= esc($errors['unit_type_name']) ?></span>
                    <?php endif; ?>
                </div>

                </div>
                <div class="col-12 col-md-6">

                <div class="ip-doc-field">
                    <label class="ip-doc-label" for="unit_type_order">
                        <?= trans('unit_type_order', '', 'Ordine') ?>
                    </label>
                    <input type="number" name="unit_type_order" id="unit_type_order" class="form-control"
                           min="0" step="1" value="<?= esc(old('unit_type_order', $model->formValue('unit_type_order') ?: '0')) ?>">
                    <p class="ip-field-help"><?= trans('unit_type_order_help', '', 'Il numero decide la posizione nel menu delle unità: i più bassi vengono prima, «Altro» resta in fondo.') ?></p>
                    <?php if (!empty($errors['unit_type_order'])): ?>
                        <span class="ip-field-error"><?= esc($errors['unit_type_order']) ?></span>
                    <?php endif; ?>
                </div>

                </div>
            </div>

            </div></div>

        </div>

    </div>

</form>

<?= $this->endSection() ?>
