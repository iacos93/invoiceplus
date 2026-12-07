<?= $this->extend('layout/guest') ?>
<?= $this->section('content') ?>
<?php $this->setVar('pageTitle', trans('dashboard', '', 'Bacheca')); ?>
<?= $this->include('layout/headerbar', ['title' => trans('dashboard', '', 'Bacheca')]) ?>

<?php
/* Un elenco al posto di quattro schede uguali: il cliente viene qui a vedere
   cosa gli resta da fare, e quattro riquadri con un numero grande e un
   bottone ciascuno ripetevano la stessa cosa quattro volte, anche quando il
   numero era zero. Ogni riga è il collegamento; uno zero resta in grigio e lo
   scaduto si colora solo se c'è. */
$righe = [
    ['open_invoices', 'Fatture aperte', (int) $open_invoices, 'guest/invoices/status/open', false],
    ['overdue_invoices', 'Fatture scadute', (int) $overdue_invoices, 'guest/invoices/status/overdue', true],
    ['quotes_requiring_approval', 'Preventivi da approvare', (int) $open_quotes, 'guest/quotes/status/open', false],
    ['payments', 'Pagamenti', (int) $payments, 'guest/payments', false],
];
?>
<div id="content">
    <div class="card ip-guest-summary">
        <ul class="ip-guest-summary__list">
            <?php foreach ($righe as [$chiave, $testo, $numero, $percorso, $avviso]): ?>
            <li>
                <a class="ip-guest-summary__row" href="<?= ip_list_url($percorso) ?>">
                    <span><?= esc(trans($chiave, '', $testo)) ?></span>
                    <span class="ip-guest-summary__count<?= $numero === 0 ? ' is-zero' : ($avviso ? ' is-warning' : '') ?>"><?= $numero ?></span>
                    <i class="fa fa-chevron-right" aria-hidden="true"></i>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<?= $this->endSection() ?>
