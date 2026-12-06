<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
$pageTitle = trans('email_template_preview', '', 'Anteprima modello email');
$this->setVar('pageTitle', $pageTitle);

$actions = '<a class="btn btn-sm btn-secondary" href="' . site_url('email_templates') . '">'
         . '<i class="fa fa-solid fa-arrow-left" aria-hidden="true"></i> ' . trans('email_templates') . '</a>';
?>
<?= $this->include('layout/headerbar', ['title' => $pageTitle, 'actions' => $actions]) ?>

<div id="content">
    <div class="card">
        <div class="card-header"><?= trans('email_template_preview', '', 'Anteprima modello email') ?></div>
        <div class="card-body">
            <div class="ip-mail-preview__meta small mb-3">
                <?php if ($from !== ''): ?>
                    <div><strong><?= trans('email_preview_from', '', 'Da') ?>:</strong> <?= esc($from) ?></div>
                <?php endif; ?>
                <div><strong><?= trans('email_preview_to', '', 'A') ?>:</strong> <?= esc(trans('email_preview_recipient', '', 'Mario Rossi <mario.rossi@example.test>')) ?></div>
                <div><strong><?= trans('subject') ?>:</strong> <?= esc($subject) ?></div>
                <?php if ($title !== ''): ?>
                    <div><strong><?= trans('email_template') ?>:</strong> <?= esc($title) ?></div>
                <?php endif; ?>
            </div>

            <?php /* Il corpo può essere HTML scritto a mano nel modello: nell'iframe
                     non esegue script e non eredita il CSS dell'applicazione, quindi
                     si vede come in un client di posta senza poter toccare la pagina.
                     allow-same-origin serve solo a misurare l'altezza del contenuto
                     (senza allow-scripts il documento resta muto). */ ?>
            <div class="ip-mail-preview__desk">
                <iframe id="email_preview_frame"
                        class="ip-mail-preview__frame"
                        sandbox="allow-same-origin"
                        title="<?= esc(trans('email_template_preview', '', 'Anteprima modello email'), 'attr') ?>"
                        srcdoc="<?= esc($document, 'attr') ?>"></iframe>
            </div>

            <p class="ip-mail-preview__meta small mt-2 mb-0">
                <?= trans('email_preview_note', '', 'Anteprima: l\'intestazione e i recapiti sono quelli dell\'azienda attiva; i tag del corpo sono sostituiti da valori di esempio. I campi personalizzati ({{ip_cf_...}}) restano visibili perché dipendono dal cliente.') ?>
            </p>
        </div>
    </div>
</div>

<script>
    ipReady(function () {
        var frame = document.getElementById('email_preview_frame');
        if (!frame) { return; }

        /* L'altezza segue il messaggio: un'email di dieci righe non deve
           lasciare sotto mezza pagina di bianco. Il massimo lo mette il CSS;
           oltre, si scorre dentro il riquadro. */
        var fit = function () {
            var doc;
            try { doc = frame.contentDocument; } catch (e) { return; }
            if (!doc || !doc.body) { return; }

            var altezza = Math.ceil(doc.body.getBoundingClientRect().height);
            if (altezza > 0) { frame.style.height = Math.max(altezza, 160) + 'px'; }
        };

        ipOn(frame, 'load', function () {
            fit();
            window.setTimeout(fit, 150);
            try {
                var doc = frame.contentDocument;
                if (doc && doc.fonts && doc.fonts.ready) { doc.fonts.ready.then(fit); }
            } catch (e) { /* niente API Font Loading */ }
        });
        ipOn(window, 'resize', fit, { passive: true });

        // L'iframe può essere già caricato quando lo script arriva (bfcache,
        // oppure lo script parte dopo il load): senza questo il riquadro
        // resterebbe all'altezza minima.
        try {
            if (frame.contentDocument && frame.contentDocument.readyState === 'complete') { fit(); }
        } catch (e) { /* documento non accessibile: resta l'altezza del CSS */ }
    });
</script>

<?= $this->endSection() ?>
