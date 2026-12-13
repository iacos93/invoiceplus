<?php
/**
 * Le azioni agiscono sul file già salvato, non su quello appena scelto.
 * Un riepilogo separato dal caricamento distingue i due anche su telefono.
 *
 * @var string $label
 * @var string $downloadUrl
 * @var string $previewUrl
 * @var string $removeForm
 * @var string $protocol
 */
$attached = trans('f24_document_attached', '', 'Allegato salvato');
?>
<div class="ip-f24-attachment" role="group" aria-label="<?= esc($label . ' — ' . $attached, 'attr') ?>">
    <div class="ip-f24-attachment__meta">
        <span class="ip-f24-attachment__status"><i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= esc($attached) ?></span>
        <?php if ($protocol !== ''): ?>
            <span class="ip-f24-attachment__protocol"><?= esc(trans('protocol', '', 'Protocollo')) ?> <span><?= esc($protocol) ?></span></span>
        <?php endif; ?>
    </div>
    <div class="ip-header-actions">
        <a class="btn btn-sm btn-secondary" href="<?= esc($downloadUrl) ?>" data-no-pjax data-no-skeleton>
            <i class="fa fa-solid fa-download" aria-hidden="true"></i> <?= trans('f24_download_document', '', 'Scarica') ?></a>
        <a class="btn btn-sm btn-secondary" href="<?= esc($previewUrl) ?>" target="_blank" rel="noopener" data-bs-toggle="tooltip" title="<?= esc(trans('f24_view_document', '', 'Visualizza nel browser'), 'attr') ?>">
            <i class="fa fa-solid fa-eye" aria-hidden="true"></i> <?= trans('preview', '', 'Anteprima') ?>
        </a>
        <button type="submit" form="<?= esc($removeForm, 'attr') ?>" class="btn btn-sm btn-secondary" data-confirm-title="<?= esc(trans('f24_remove_document', '', 'Rimuovi documento'), 'attr') ?>" data-confirm-body="<?= esc(trans('f24_remove_document_confirm', '', 'Rimuovere il documento allegato? Il file verrà eliminato.'), 'attr') ?>">
            <i class="fa fa-solid fa-trash" aria-hidden="true"></i> <?= trans('remove', '', 'Rimuovi') ?>
        </button>
    </div>
</div>
