<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?= $this->include('reports/partial_style') ?>
<?php $this->setVar('pageTitle', trans('reports')); ?>
<?= $this->include('layout/headerbar', ['title' => trans('reports')]) ?>

<div id="content">

    <?php
    // Hub dei report: griglia di card cliccabili, una per report.
    // La descrizione dice cosa si ottiene, non come e' costruito il report:
    // chi apre questa pagina sta scegliendo una domanda, non una query.
    // Lo stile e' in reports.css (.ip-report-hub).
    $ip_reports = [
        [
            'slug'  => 'sales_by_client',
            'icon'  => 'fa-solid fa-users',
            'label' => trans('sales_by_client'),
            'desc'  => trans('sales_by_client_desc', '', 'Fatturato e conteggio per cliente.'),
        ],
        [
            'slug'  => 'payment_history',
            'icon'  => 'fa-solid fa-credit-card',
            'label' => trans('payment_history'),
            'desc'  => trans('payment_history_desc', '', 'Incassi registrati nel periodo.'),
        ],
        [
            'slug'  => 'invoice_aging',
            'icon'  => 'fa-solid fa-hourglass-half',
            'label' => trans('invoice_aging'),
            'desc'  => trans('invoice_aging_desc', '', 'Scaduto per fascia di ritardo.'),
        ],
        [
            'slug'  => 'sales_by_year',
            'icon'  => 'fa-solid fa-calendar',
            'label' => trans('sales_by_date'),
            'desc'  => trans('sales_by_year_desc', '', 'Anni e trimestri, con o senza imposte.'),
        ],
    ];
    ?>

    <?php // La spiegazione va dietro la «i» del titolo: lo script in layout/base.php la sposta e nasconde il paragrafo. ?>
    <p class="ip-field-help" data-info-tip-for="#headerbar .headerbar-title">
        <?= esc(trans('reports_intro', '', 'Quattro prospetti sui dati dell\'azienda attiva. Ognuno si apre già calcolato sul periodo scelto nel contesto e conserva i propri filtri: qui si sceglie il prospetto, nella pagina si cambia il periodo.')) ?>
    </p>

    <div class="ip-report-hub">
        <?php foreach ($ip_reports as $report): ?>
            <a href="<?= site_url('reports/' . $report['slug']) ?>" class="ip-report-card">
                <div class="ip-report-card__head">
                    <span class="ip-report-card__icon">
                        <i class="fa <?= esc($report['icon'], 'attr') ?>" aria-hidden="true"></i>
                    </span>
                    <span class="ip-report-card__title"><?= esc($report['label']) ?></span>
                    <span class="ip-report-card__go" aria-hidden="true"><i class="fa fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                </div>
                <p class="ip-report-card__desc"><?= esc($report['desc']) ?></p>
            </a>
        <?php endforeach; ?>
    </div>

</div>

<?= $this->endSection() ?>
