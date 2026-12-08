<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
$this->setVar('pageTitle', trans('mepa_categories', '', 'Categorie MePA'));
$actions = '<button type="submit" form="mepa-check-form" class="btn btn-sm btn-secondary">'
         . '<i class="fa fa-solid fa-rotate" aria-hidden="true"></i> ' . esc(trans('mepa_check_now', '', 'Controlla ora')) . '</button> '
         . '<a class="btn btn-sm btn-secondary" href="' . site_url('families') . '">' . esc(trans('cancel')) . '</a> '
         . '<button type="submit" form="mepa-form" class="btn btn-sm btn-success">'
         . '<i class="fa fa-solid fa-check" aria-hidden="true"></i> ' . esc(trans('mepa_create', '', 'Crea famiglie')) . '</button>';
?>
<?= $this->include('layout/headerbar', ['title' => trans('mepa_categories', '', 'Categorie MePA'), 'actions' => $actions]) ?>

<div id="content">
    <form id="mepa-check-form" method="POST" action="<?= site_url('families/mepa/check') ?>" hidden><?= csrf_field() ?></form>
    <form id="mepa-form" method="POST" action="<?= site_url('families/mepa') ?>">
        <?= csrf_field() ?>
        <div class="card">
            <div class="card-body">
                <p class="ip-mepa-intro"><?= esc(trans('mepa_intro')) ?></p>
                <p class="text-muted small mb-0"><?= esc($checked !== ''
                    ? sprintf(trans('mepa_checked', '', 'Elenco controllato in automatico ogni settimana; ultimo controllo %s.'), $checked)
                    : trans('mepa_never_checked', '', 'Elenco incluso nell\'app: il controllo automatico settimanale non è ancora girato.')) ?>
                    <?= esc(trans('mepa_source_note', '', 'Il riferimento ufficiale resta il capitolato di ciascun bando su acquistinretepa.it.')) ?></p>
                <?php if ($error !== ''): ?>
                    <p class="small text-danger mb-0"><?= esc(sprintf(trans('mepa_check_failed', '', 'Controllo non riuscito (%s): resta l\'elenco precedente.'), $error)) ?></p>
                <?php endif; ?>
                <?php if ($changes !== null && ($changes['added'] !== [] || $changes['removed'] !== [])): ?>
                    <p class="small mb-0"><?= esc(sprintf(trans('mepa_last_changes', '', 'Ultimo cambiamento del %s: %d nuove, %d tolte, %d famiglie rinominate.'),
                        date_from_mysql($changes['date']), count($changes['added']), count($changes['removed']), count($changes['renamed'] ?? []))) ?></p>
                <?php endif; ?>
                <?php if ($orphans !== []): ?>
                    <p class="small text-warning-emphasis mb-0"><?= esc(sprintf(trans('mepa_orphans', '', 'Famiglie non più nell\'elenco MePA, da rinominare a mano: %s.'), implode(', ', $orphans))) ?></p>
                <?php endif; ?>
                <div class="ip-live-search ip-mepa-search">
                    <i class="fa fa-solid fa-search" aria-hidden="true"></i>
                    <input type="text" id="mepa-filter" class="form-control" autocomplete="off"
                           placeholder="<?= esc(trans('mepa_search', '', 'Cerca categoria…')) ?>"
                           aria-label="<?= esc(trans('mepa_search', '', 'Cerca categoria…')) ?>">
                </div>
            </div>
        </div>

        <?php foreach ($bandi as $bando => $voci): $gid = 'mepa-' . md5($bando); ?>
        <div class="card ip-mepa-bando">
            <div class="card-header"><h2 class="h6 mb-0" id="<?= $gid ?>"><?= esc($bando) ?> <span class="badge text-bg-secondary"><?= count($voci) ?></span></h2></div>
            <div class="card-body ip-mepa-list" role="group" aria-labelledby="<?= $gid ?>">
                <?php foreach ($voci as $i => $voce): $id = $gid . '-' . $i; $gia = isset($existing[mb_strtolower($voce)]); ?>
                <div class="form-check ip-mepa-item">
                    <input class="form-check-input" type="checkbox" id="<?= $id ?>" name="categories[]" value="<?= esc($voce) ?>"<?= $gia ? ' checked disabled' : '' ?>>
                    <label class="form-check-label" for="<?= $id ?>"><?= esc($voce) ?><?php if ($gia): ?> <span class="badge text-bg-light"><?= esc(trans('mepa_already', '', 'già famiglia')) ?></span><?php endif; ?></label>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </form>
</div>

<script>
(function () {
    var input = document.getElementById('mepa-filter');
    if (!input || input.dataset.ipBound) return;
    input.dataset.ipBound = '1';
    input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase();
        document.querySelectorAll('.ip-mepa-bando').forEach(function (card) {
            var shown = 0;
            card.querySelectorAll('.ip-mepa-item').forEach(function (row) {
                var hit = !q || row.textContent.toLowerCase().indexOf(q) !== -1;
                row.hidden = !hit;
                if (hit) shown++;
            });
            card.hidden = shown === 0;
        });
    });
})();
</script>

<?= $this->endSection() ?>
