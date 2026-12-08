<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php $this->setVar('pageTitle', trans('import_archive', '', 'Importa archivio fatture')); ?>
<?php
$actions = '<button type="submit" form="archive_import_form" class="btn btn-sm btn-success"><i class="fa fa-solid fa-upload" aria-hidden="true"></i> ' . trans('import', '', 'Importa') . '</button>';
?>
<?= $this->include('layout/headerbar', ['title' => trans('import_archive', '', 'Importa archivio fatture'), 'actions' => $actions]) ?>

<div id="content" class="ip-doc-form ip-import-layout">
    <form method="POST" action="<?= site_url('import/archive') ?>" enctype="multipart/form-data" id="archive_import_form">
        <?= csrf_field() ?>

        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">1</span>
                <h2 class="ip-doc-section__title"><?= trans('import_archive_file', '', 'Archivio da importare') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-field ip-file-drop">
                    <label class="ip-doc-label" for="archive"><?= trans('import_archive_label', '', 'ZIP esportato dal gestionale, o un singolo XML / .p7m') ?></label>
                    <input type="file" name="archive" id="archive" class="ip-file-input" required
                           accept=".zip,.xml,.p7m,application/zip,application/xml,text/xml">
                    <p class="ip-field-help"><?= trans('import_archive_help', '', 'Per esempio l\'esportazione completa di Fatture in Cloud: cartelle, PDF e fogli di calcolo possono restare dentro, vengono letti solo gli XML delle fatture.') ?></p>
                </div>
            </div>
        </section>

        <?php
        // Le stesse regole delle due importazioni separate, dette una volta
        // sola: chi carica l'archivio non sa (e non deve sapere) quale delle
        // due pagine avrebbe usato per ciascun documento.
        ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step"><i class="fa fa-solid fa-circle-info" aria-hidden="true"></i></span>
                <h2 class="ip-doc-section__title"><?= trans('import_what_happens', '', 'Cosa succede all\'importazione') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <ul class="ip-import-notes">
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('import_archive_note_1', '', 'Le fatture emesse dall\'azienda attiva vanno fra le fatture, già "Inviate" e in sola lettura; le ricevute fra le spese.') ?></li>
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('import_archive_note_2', '', 'Clienti e fornitori mancanti vengono aggiunti in anagrafica.') ?></li>
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('import_archive_note_3', '', 'Le fatture mai trasmesse allo SdI (cartella "non inviate") non vengono importate: vanno emesse da qui.') ?></li>
                    <li><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('import_archive_note_4', '', 'Si può ricaricare lo stesso archivio: i documenti già presenti vengono saltati.') ?></li>
                </ul>
            </div>
        </section>
    </form>
</div>

<?= $this->endSection() ?>
