<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$this->setVar('pageTitle', trans('deadlines', '', 'Scadenze'));

$today = new DateTimeImmutable('today');

// Etichette dei tre tipi di scadenza: usate nella legenda sotto la griglia e
// nel badge del popover del giorno. Le stesse tinte di stato dell'app.
$typeInfo = [
    'invoice' => ['label' => trans('invoice', '', 'Fattura'), 'icon' => 'fa-regular fa-file-lines'],
    'f24'     => ['label' => 'F24', 'icon' => 'fa-solid fa-building-columns'],
    'task'    => ['label' => trans('tasks', '', 'Attività'), 'icon' => 'fa-regular fa-square-check'],
];

// Sottoscrizione: si configura una volta e poi non serve più, quindi non sta
// aperta sopra la griglia a ogni visita. Un pulsante in testata apre la
// barra; se il feed non è ancora stato generato il pulsante lo segnala.
// Cambio vista: due letture dello stesso mese, la griglia (dove cade una
// scadenza) e l'elenco (cosa scade, in ordine di data). Sono due collegamenti
// e non un interruttore da script: la pagina che si ottiene è la stessa, e
// ricaricarla non perde il mese aperto.
$view_switch = '<div class="btn-group btn-group-sm ip-calendar-view" role="group" aria-label="' . esc(trans('calendar_view', '', 'Vista'), 'attr') . '">'
    . '<a class="btn btn-sm ' . ($view_mode === 'mese' ? 'btn-primary' : 'btn-secondary') . '"'
    . ' href="' . site_url('calendar/' . $year . '/' . $month . '?vista=mese') . '"'
    . ($view_mode === 'mese' ? ' aria-current="page"' : '') . '>'
    . '<i class="fa fa-solid fa-calendar" aria-hidden="true"></i> ' . trans('calendar_view_month', '', 'Mese') . '</a>'
    . '<a class="btn btn-sm ' . ($view_mode === 'elenco' ? 'btn-primary' : 'btn-secondary') . '"'
    . ' href="' . site_url('calendar?vista=elenco') . '"'
    . ($view_mode === 'elenco' ? ' aria-current="page"' : '') . '>'
    . '<i class="fa fa-solid fa-list" aria-hidden="true"></i> ' . trans('calendar_view_list', '', 'Elenco') . '</a>'
    . '</div>';

// Cambiando mese la vista scelta deve restare: senza questo parametro i tre
// pulsanti in testata riportavano alla griglia, e chi leggeva l'elenco se lo
// vedeva sparire a ogni freccia.
$keep_view = $view_mode === 'elenco' ? '?vista=elenco' : '';

$actions = $view_switch . '<button type="button" class="btn btn-secondary btn-sm ip-calendar-feed-toggle" data-ip-feed-toggle'
    . ' aria-expanded="false" aria-controls="ip-calendar-feed">'
    . '<i class="fa fa-solid fa-rss" aria-hidden="true"></i> ' . trans('calendar_subscribe', '', 'Sottoscrivi')
    . '</button>';

// Le frecce dei mesi hanno senso solo sulla griglia: l'elenco mostra tutte le
// scadenze aperte, senza un mese.
if ($view_mode === 'mese') {
    // Il tooltip dice quale mese la freccia apre: la sola freccia, senza
    // nome, si capiva solo dopo averla premuta.
    $prevMonthLabel = (\App\Services\FinanceService::monthNames()[$prev_month] ?? $prev_month) . ' ' . $prev_year;
    $nextMonthLabel = (\App\Services\FinanceService::monthNames()[$next_month] ?? $next_month) . ' ' . $next_year;
    $actions .= '<div class="btn-group btn-group-sm ip-calendar-nav">'
    . '<a class="btn btn-secondary" href="' . site_url('calendar/' . $prev_year . '/' . $prev_month . $keep_view) . '" data-bs-toggle="tooltip" title="' . esc($prevMonthLabel, 'attr') . '" aria-label="' . esc(trans('previous', '', 'Precedente') . ': ' . $prevMonthLabel, 'attr') . '"><i class="fa fa-solid fa-chevron-left" aria-hidden="true"></i></a>'
    . '<a class="btn btn-secondary" href="' . site_url('calendar/' . (int) $today->format('Y') . '/' . (int) $today->format('n') . $keep_view) . '">' . trans('today', '', 'Oggi') . '</a>'
    . '<a class="btn btn-secondary" href="' . site_url('calendar/' . $next_year . '/' . $next_month . $keep_view) . '" data-bs-toggle="tooltip" title="' . esc($nextMonthLabel, 'attr') . '" aria-label="' . esc(trans('next', '', 'Successivo') . ': ' . $nextMonthLabel, 'attr') . '"><i class="fa fa-solid fa-chevron-right" aria-hidden="true"></i></a>'
    . '</div>';
}

// Il riepilogo laterale raggruppa le scadenze del mese per stato, non in una
// lista piatta: "scadute" e "oggi" saltano subito all'occhio, il resto è il
// programma. Stesso linguaggio a sezioni delle altre pagine.
$upcoming_sections = [
    ['label' => trans('calendar_overdue', '', 'Scadute'), 'cls' => 'is-overdue-group', 'items' => []],
    ['label' => trans('today', '', 'Oggi'), 'cls' => '', 'items' => []],
    ['label' => trans('calendar_planned', '', 'In programma'), 'cls' => '', 'items' => []],
];
foreach ($upcoming as $event) {
    if ($event['overdue']) {
        $upcoming_sections[0]['items'][] = $event;
    } elseif ($event['date'] === $today->format('Y-m-d')) {
        $upcoming_sections[1]['items'][] = $event;
    } else {
        $upcoming_sections[2]['items'][] = $event;
    }
}

// Totali in testa al riepilogo: quanto scade nel mese e quanto di quello è
// già scaduto. La griglia dice "quando", questa riga dice "quanto" senza
// dover sommare a mente gli importi della lista.
$month_amount   = 0.0;
$overdue_amount = 0.0;
foreach ($upcoming as $event) {
    if ($event['amount'] !== null) {
        $month_amount += (float) $event['amount'];
        if ($event['overdue']) {
            $overdue_amount += (float) $event['amount'];
        }
    }
}
?>
<?= $this->include('layout/headerbar', ['title' => esc($view_mode === 'mese' ? $month_label : trans('deadlines', '', 'Scadenze')), 'actions' => $actions]) ?>

<div id="content">

    <?php /* Sottoscrizione: la stessa cosa che apri qui a mano, ma dentro
             Google Calendar o il tuo client CalDAV. Un solo URL di sola
             lettura, non un accesso all'app — vedi il commento in
             CalendarService::toIcs(). */ ?>
    <div id="ip-calendar-feed" hidden>
    <?php if ($feed_url): ?>
        <div class="ip-calendar-feed-bar">
            <div class="ip-calendar-feed-bar__main">
                <i class="fa fa-solid fa-rss ip-calendar-feed-bar__icon" aria-hidden="true"></i>
                <span class="ip-calendar-feed-bar__label">
                    <?= trans('calendar_feed_active', '', 'Sottoscrivi questo calendario da Google Calendar o da un client CalDAV (Apple Calendario, Thunderbird, Nextcloud...) con:') ?>
                </span>
                <code class="ip-calendar-feed-bar__url"><?= esc($feed_url) ?></code>
                <div class="ip-calendar-feed-bar__actions">
                    <a href="<?= esc($calendar_add_links['apple']) ?>" class="btn btn-outline-secondary btn-sm ip-calendar-feed-bar__btn">
                        <i class="fa fa-brands fa-apple" aria-hidden="true"></i> <?= trans('calendar_feed_add_apple', '', 'Apple Calendario') ?>
                    </a>
                    <a href="<?= esc($calendar_add_links['google']) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm ip-calendar-feed-bar__btn">
                        <i class="fa fa-brands fa-google" aria-hidden="true"></i> <?= trans('calendar_feed_add_google', '', 'Google Calendar') ?>
                    </a>
                    <a href="<?= esc($calendar_add_links['outlook']) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm ip-calendar-feed-bar__btn">
                        <i class="fa fa-brands fa-microsoft" aria-hidden="true"></i> <?= trans('calendar_feed_add_outlook', '', 'Outlook') ?>
                    </a>
                </div>
            </div>
            <a href="<?= site_url('settings') ?>#calendar_feed_url" class="ip-calendar-feed-bar__link">
                <?= trans('calendar_feed_manage', '', 'Gestisci in Impostazioni') ?>
            </a>
        </div>
    <?php else: ?>
        <div class="ip-calendar-feed-bar ip-calendar-feed-bar--missing">
            <div class="ip-calendar-feed-bar__main">
                <i class="fa fa-solid fa-rss ip-calendar-feed-bar__icon" aria-hidden="true"></i>
                <span class="ip-calendar-feed-bar__label">
                    <?= trans('calendar_feed_missing', '', 'Nessun feed attivo: generane uno in Impostazioni per sottoscrivere queste scadenze da Google Calendar o CalDAV.') ?>
                </span>
            </div>
            <a href="<?= site_url('settings') ?>#calendar_feed_url" class="btn btn-outline-warning btn-sm ip-calendar-feed-bar__btn">
                <?= trans('calendar_feed_generate', '', 'Genera il feed') ?>
            </a>
        </div>
    <?php endif; ?>
    </div>

    <div class="ip-calendar-layout<?= $view_mode === 'elenco' ? ' ip-calendar-layout--single' : '' ?>">

<?php if ($view_mode === 'elenco'): ?>
        <?php
        // Elenco delle scadenze aperte per fascia di ritardo: era lo
        // Scadenzario, ora legge dalla stessa lista della griglia e del feed
        // (CalendarService) invece di una query sua.
        $list_url   = site_url('calendar') . '?vista=elenco';
        $typeChips  = [
            ''        => [trans('all_deadlines', '', 'Tutte'), array_sum($type_counts)],
            'invoice' => [trans('invoices', '', 'Fatture'), $type_counts['invoice'] ?? 0],
            'f24'     => ['F24', $type_counts['f24'] ?? 0],
            'task'    => [trans('tasks', '', 'Attività'), $type_counts['task'] ?? 0],
        ];

        // Solo fatture: «Scaduto» sommava anche F24 e bollo da versare, che
        // non sono crediti da incassare (il calcolo è in agingSummary()).
        $open_count    = $summary['open'];
        $receivable    = $summary['receivable'];
        $overdue_total = $summary['overdue'];
        ?>
        <div class="ip-schedule-filter btn-group btn-group-sm" role="group" aria-label="<?= esc(trans('type', '', 'Tipo'), 'attr') ?>">
            <?php foreach ($typeChips as $chipKey => [$chipLabel, $chipCount]): ?>
                <a class="btn btn-sm <?= $type_filter === $chipKey ? 'btn-primary' : 'btn-secondary' ?>"
                   href="<?= esc($list_url . ($chipKey !== '' ? '&tipo=' . $chipKey : ''), 'attr') ?>"
                   <?= $type_filter === $chipKey ? 'aria-current="page"' : '' ?>>
                    <?= esc($chipLabel) ?> <span class="ip-schedule-filter__count"><?= (int) $chipCount ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($open_count === 0): ?>
            <div class="card ip-calendar-card">
                <div class="card-body">
                    <p class="ip-number-help m-0"><?= trans('no_open_deadlines', '', 'Nessuna scadenza aperta.') ?></p>
                </div>
            </div>
        <?php else: ?>
            <?= view('layout/summary_strip', ['items' => [
                ['label' => trans('open_deadlines', '', 'Scadenze aperte'), 'value' => (string) $open_count],
                ['label' => trans('total_balance', '', 'Da incassare'), 'value' => $receivable > 0 ? format_currency($receivable) : null],
                ['label' => trans('overdue', '', 'Scaduto'), 'value' => $overdue_total > 0 ? format_currency($overdue_total) : null, 'tone' => 'danger'],
            ]]) ?>

            <?php
            // Il piè con pager e righe per pagina chiude l'ultima card della
            // pagina: le fasce sono pezzi di un solo elenco paginato.
            $pageBuckets = array_keys(array_filter($buckets, static fn (array $b): bool => $b['events'] !== []));
            $lastBucket  = end($pageBuckets);
            ?>
            <?php foreach ($buckets as $bucketKey => $bucket): ?>
                <?php if ($bucket['events'] === []) { continue; } ?>
                <div class="card ip-table-card ip-schedule-bucket ip-schedule-bucket--<?= esc($bucket['class']) ?>">
                    <div class="card-header ip-table-card-header">
                        <div class="ip-table-card-title">
                            <span class="ip-table-card-label"><?= esc(trans('schedule_' . $bucketKey, '', $bucket['label'])) ?></span>
                            <span class="badge text-bg-secondary"><?= (int) $bucket['count'] ?></span>
                        </div>
                        <span class="ip-schedule-bucket-total"><?= format_currency($bucket['total']) ?></span>
                    </div>
                    <div class="table-responsive">
                        <?php /* Larghezze fisse e uguali in ogni fascia: con la larghezza
                                 automatica ogni card misurava le sue colonne, e Saldo e
                                 Opzioni cadevano in un punto diverso a ogni fascia. */ ?>
                        <table class="table table-hover ip-table-card-collapse ip-schedule-table">
                            <colgroup>
                                <col class="ip-schedule-table__date">
                                <col class="ip-schedule-table__type">
                                <col>
                                <col class="ip-schedule-table__amount">
                                <col class="ip-schedule-table__actions">
                            </colgroup>
                            <thead>
                            <tr>
                                <th scope="col"><?= trans('due_date', '', 'Scadenza') ?></th>
                                <th scope="col"><?= trans('type', '', 'Tipo') ?></th>
                                <th scope="col"><?= trans('description', '', 'Descrizione') ?></th>
                                <th scope="col" class="amount"><?= trans('balance', '', 'Saldo') ?></th>
                                <th scope="col" class="ip-schedule-actions-head"><?= trans('options', '', 'Opzioni') ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($bucket['events'] as $event): ?>
                                <?php $left = (int) $event['days_left']; ?>
                                <tr>
                                    <td data-label="<?= esc(trans('due_date', '', 'Scadenza'), 'attr') ?>">
                                        <span class="<?= $left < 0 ? 'text-danger fw-semibold' : '' ?>"><?= esc(date_from_mysql($event['date'])) ?></span>
                                        <span class="ip-schedule-days">
                                            <?php if ($left < 0): ?>
                                                <?= esc(sprintf(trans('days_late', '', '%s g di ritardo'), abs($left))) ?>
                                            <?php elseif ($left === 0): ?>
                                                <?= trans('due_today', '', 'oggi') ?>
                                            <?php else: ?>
                                                <?= esc(sprintf(trans('days_left', '', 'fra %s g'), $left)) ?>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td data-label="<?= esc(trans('type', '', 'Tipo'), 'attr') ?>">
                                        <span class="ip-agenda-event__badge ip-agenda-event__badge--<?= esc($event['type']) ?>"><?= esc($typeInfo[$event['type']]['label'] ?? $event['type']) ?></span>
                                    </td>
                                    <td data-label="<?= esc(trans('description', '', 'Descrizione'), 'attr') ?>">
                                        <a href="<?= esc($event['url'], 'attr') ?>"><?= esc($event['title']) ?></a>
                                    </td>
                                    <td class="amount" data-label="<?= esc(trans('balance', '', 'Saldo'), 'attr') ?>">
                                        <?php if ($event['amount'] !== null): ?>
                                            <strong><?= format_currency($event['amount']) ?></strong>
                                            <?php if (($event['type'] ?? '') === 'invoice' && ($event['paid'] ?? 0) > 0): ?>
                                                <small class="ip-schedule-days"><?= esc(sprintf(trans('schedule_of_total', '', 'su %s, pagato %s'), format_currency($event['total']), format_currency($event['paid']))) ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="<?= esc(trans('options', '', 'Opzioni'), 'attr') ?>">
                                        <?php
                                        // Comandi a icona: «Inserisci pagamento» ripetuto per esteso
                                        // su ogni riga occupava un terzo della tabella. Il nome
                                        // resta nel titolo e, con la riga a cui si riferisce, per
                                        // i lettori di schermo. Non sono un .btn-group: incassare e
                                        // sollecitare sono due comandi distinti.
                                        $rowName = esc($event['title']);
                                        ?>
                                        <div class="ip-schedule-actions">
                                            <?php if ($event['type'] === 'invoice'): ?>
                                                <?php $payLabel = trans('enter_payment', '', 'Incassa'); ?>
                                                <a class="btn btn-sm btn-secondary" href="<?= site_url('payments/form?invoice_id=' . (int) $event['invoice_id']) ?>" data-bs-toggle="tooltip" title="<?= esc($payLabel, 'attr') ?>">
                                                    <i class="fa fa-solid fa-money-bill-1" aria-hidden="true"></i><span class="visually-hidden"><?= esc($payLabel) ?>: <?= $rowName ?></span>
                                                </a>
                                                <?php if (!empty($event['can_remind'])): ?>
                                                    <?php $remindLabel = trans('send_email', '', 'Sollecita'); ?>
                                                    <a class="btn btn-sm btn-secondary" href="<?= site_url('mailer/invoice/' . (int) $event['invoice_id']) ?>" data-bs-toggle="tooltip" title="<?= esc($remindLabel, 'attr') ?>">
                                                        <i class="fa fa-solid fa-envelope" aria-hidden="true"></i><span class="visually-hidden"><?= esc($remindLabel) ?>: <?= $rowName ?></span>
                                                    </a>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?php $openLabel = trans('open_deadline', '', 'Apri'); ?>
                                                <a class="btn btn-sm btn-secondary" href="<?= esc($event['url'], 'attr') ?>" data-bs-toggle="tooltip" title="<?= esc($openLabel, 'attr') ?>">
                                                    <i class="fa fa-solid fa-chevron-right" aria-hidden="true"></i><span class="visually-hidden"><?= esc($openLabel) ?>: <?= $rowName ?></span>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($bucketKey === $lastBucket): ?>
                        <?= $this->include('layout/pager_footer', ['group' => $group ?? 'ip_calendar']) ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
<?php else: ?>
        <div class="card ip-calendar-card">
            <div class="table-responsive">
                <table class="ip-calendar-grid">
                    <thead>
                    <tr>
                        <?php foreach ($weekday_labels as $wd_i => $wd): ?>
                            <?php
                            // Giorno della settimana reale di questa colonna:
                            // sabato (6) e domenica (0) restano sempre weekend,
                            // qualunque sia il giorno d'inizio impostato.
                            $wd_real = ($week_start + $wd_i) % 7;
                            ?>
                            <th scope="col" class="<?= in_array($wd_real, [0, 6], true) ? 'is-weekend' : '' ?>"><?= esc($wd) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($weeks as $week): ?>
                        <tr>
                            <?php $w = 0; ?>
                            <?php foreach ($week as $cell): ?>
                                <?php
                                // Stessa logica dell'intestazione: la colonna $w
                                // corrisponde al giorno reale ($week_start + $w) % 7.
                                $w_real = ($week_start + $w) % 7;
                                ?>
                                <?php if ($cell === null): ?>
                                    <td class="ip-calendar-cell is-empty"></td>
                                <?php else: ?>
                                    <?php
                                    $cell_has_events = !empty($cell['events']);
                                    $cell_n_events   = count($cell['events']);
                                    ?>
                                    <td class="ip-calendar-cell <?= $cell['is_today'] ? 'is-today' : '' ?> <?= $cell['date'] < $today->format('Y-m-d') ? 'is-past' : '' ?> <?= in_array($w_real, [0, 6], true) ? 'is-weekend' : '' ?> <?= $cell_has_events ? 'has-events' : '' ?>"
                                        <?= $cell['is_today'] ? 'aria-current="date"' : '' ?>>
                                        <?php if ($cell_has_events): ?>
                                            <button type="button"
                                                    class="ip-calendar-daynum"
                                                    data-day-popover
                                                    aria-haspopup="dialog"
                                                    aria-expanded="false"
                                                    title="<?= $cell_n_events ?> <?= trans('calendar_events', '', 'scadenze') ?>"
                                                    aria-label="<?= $cell['day'] ?> — <?= $cell_n_events ?> <?= trans('calendar_events', '', 'scadenze') ?>">
                                                <?= $cell['day'] ?>
                                            </button>
                                        <?php else: ?>
                                            <span class="ip-calendar-daynum"><?= $cell['day'] ?></span>
                                        <?php endif; ?>
                                        <?php foreach (array_slice($cell['events'], 0, 3) as $event): ?>
                                            <a href="<?= esc($event['url']) ?>"
                                               class="ip-calendar-event ip-calendar-event--<?= esc($event['type']) ?> <?= $event['overdue'] ? 'is-overdue' : '' ?>"
                                               title="<?= esc(($event['overdue'] ? trans('calendar_overdue_one', '', 'Scaduta') . ': ' : '') . $event['title']) ?>">
                                                <?php // Il rosso da solo non basta: chi non lo distingue, e lo
                                                      // screen reader, devono sapere che la scadenza è passata. ?>
                                                <?php if ($event['overdue']): ?>
                                                    <i class="fa fa-solid fa-circle-exclamation ip-calendar-event__icon" aria-hidden="true"></i><span class="ip-visually-hidden"><?= trans('calendar_overdue_one', '', 'Scaduta') ?>: </span>
                                                <?php endif; ?>
                                                <?= esc($event['title']) ?>
                                            </a>
                                        <?php endforeach; ?>
                                        <?php if ($cell_n_events > 3): ?>
                                            <button type="button" class="ip-calendar-event-more" data-day-popover
                                                    aria-haspopup="dialog" aria-expanded="false">
                                                +<?= $cell_n_events - 3 ?> <?= trans('more', '', 'altre') ?>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($cell_has_events): ?>
                                            <template class="ip-calendar-popover-tpl">
                                                <div class="ip-calendar-popover__head">
                                                    <span class="ip-calendar-popover__day"><?= $cell['day'] ?></span>
                                                    <span class="ip-calendar-popover__count"><?= $cell_n_events ?> <?= trans('calendar_events', '', 'scadenze') ?></span>
                                                </div>
                                                <ul class="ip-calendar-popover__list">
                                                    <?php foreach ($cell['events'] as $event): ?>
                                                        <li class="ip-calendar-popover__item ip-calendar-popover__item--<?= esc($event['type']) ?><?= $event['overdue'] ? ' is-overdue' : '' ?>">
                                                            <a href="<?= esc($event['url']) ?>">
                                                                <span class="ip-calendar-popover__badge ip-calendar-popover__badge--<?= esc($event['type']) ?>"><?= esc($typeInfo[$event['type']]['label'] ?? $event['type']) ?></span>
                                                                <span class="ip-calendar-popover__title"><?php if ($event['overdue']): ?><i class="fa fa-solid fa-circle-exclamation ip-calendar-event__icon" aria-hidden="true"></i><span class="ip-visually-hidden"><?= trans('calendar_overdue_one', '', 'Scaduta') ?>: </span><?php endif; ?><?= esc($event['title']) ?></span>
                                                                <?php if ($event['amount'] !== null): ?>
                                                                    <span class="ip-calendar-popover__amount"><?= format_currency($event['amount']) ?></span>
                                                                <?php endif; ?>
                                                            </a>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </template>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            <?php $w++; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php /* Legenda dei tre tipi: la griglia usa le stesse tinte della
                     cartoleria (vedi sezione CSS), la legenda lo dice a chi non
                     arriva dal resto dell'app. */ ?>
            <div class="ip-calendar-legend">
                <span class="ip-calendar-legend__label"><?= trans('calendar_legend', '', 'Legenda') ?></span>
                <span class="ip-calendar-legend__item ip-calendar-legend__item--invoice"><?= esc($typeInfo['invoice']['label']) ?></span>
                <span class="ip-calendar-legend__item ip-calendar-legend__item--f24">F24</span>
                <span class="ip-calendar-legend__item ip-calendar-legend__item--task"><?= esc($typeInfo['task']['label']) ?></span>
                <span class="ip-calendar-legend__item is-overdue"><?= trans('overdue', '', 'Scaduto') ?></span>
            </div>
        </div>

        <aside class="ip-calendar-side">
            <div class="card">
                <div class="card-header">
                    <span class="card-header-icon"><i class="fa fa-regular fa-calendar-check" aria-hidden="true"></i></span>
                    <?= trans('calendar_upcoming', '', 'Scadenze del mese') ?>
                    <span class="badge text-bg-secondary"><?= count($upcoming) ?></span>
                </div>
                <div class="card-body no-padding">
                    <?php if (empty($upcoming)): ?>
                        <p class="ip-number-help" style="padding: var(--ip-card-body-y) var(--ip-card-pad-x)">
                            <?= trans('calendar_no_upcoming', '', 'Nessuna scadenza in questo mese.') ?>
                        </p>
                    <?php else: ?>
                        <dl class="ip-calendar-totals">
                            <div>
                                <dt><?= trans('calendar_month_amount', '', 'In scadenza nel mese') ?></dt>
                                <dd><?= format_currency($month_amount) ?></dd>
                            </div>
                            <?php if ($overdue_amount > 0): ?>
                                <div class="is-overdue">
                                    <dt><?= trans('calendar_overdue_amount', '', 'Di cui scaduto') ?></dt>
                                    <dd><?= format_currency($overdue_amount) ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                        <?php foreach ($upcoming_sections as $section): ?>
                            <?php if ($section['items']): ?>
                                <p class="ip-calendar-group <?= $section['cls'] ?>">
                                    <?= esc($section['label']) ?>
                                    <span class="ip-calendar-group__count"><?= count($section['items']) ?></span>
                                </p>
                                <ul class="ip-calendar-list">
                                    <?php foreach ($section['items'] as $event): ?>
                                        <li class="<?= $event['overdue'] ? 'is-overdue' : '' ?>">
                                            <a href="<?= esc($event['url']) ?>">
                                                <span class="ip-calendar-list__date">
                                                    <?= date('d/m', strtotime($event['date'])) ?>
                                                </span>
                                                <span class="ip-calendar-list__title"><?= esc($event['title']) ?></span>
                                                <?php if ($event['amount'] !== null): ?>
                                                    <span class="ip-calendar-list__amount"><?= format_currency($event['amount']) ?></span>
                                                <?php endif; ?>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </aside>
<?php endif; ?>

    </div>
</div>

<script>
    // Barra di sottoscrizione: aperta e chiusa dal pulsante in testata.
    (function () {
        var toggle = document.querySelector('[data-ip-feed-toggle]');
        var bar = document.getElementById('ip-calendar-feed');
        if (!toggle || !bar) { return; }
        toggle.addEventListener('click', function () {
            bar.hidden = !bar.hidden;
            toggle.setAttribute('aria-expanded', bar.hidden ? 'false' : 'true');
        });
    })();
</script>
<script>
    // Popover del giorno: clicca sul numero del giorno (o su "+N altre") per
    // vedere tutte le scadenze di quel giorno. Pannello montato in <body>
    // (stesso pattern di IPSelect), posizionato sopra la cella; si chiude con
    // Escape, click fuori o scroll. Il contenuto viene clonato dal <template>
    // dentro la cella: stessa resa server-side, nessun JSON da tenere in sync.
    (function () {
        var panel = null;
        var currentTrigger = null;

        function close() {
            if (!panel) { return; }
            panel.remove();
            panel = null;
            if (currentTrigger) {
                currentTrigger.setAttribute('aria-expanded', 'false');
            }
            currentTrigger = null;
        }

        function place(el, anchor) {
            var rect = anchor.getBoundingClientRect();
            var pad = 8;
            var top = rect.bottom + pad;
            var left = rect.left;
            if (left + el.offsetWidth > window.innerWidth - pad) {
                left = Math.max(pad, window.innerWidth - el.offsetWidth - pad);
            }
            if (top + el.offsetHeight > window.innerHeight - pad) {
                top = Math.max(pad, rect.top - el.offsetHeight - pad);
            }
            el.style.top = top + 'px';
            el.style.left = left + 'px';
        }

        function open(cell, trigger) {
            var tpl = cell.querySelector('template.ip-calendar-popover-tpl');
            if (!tpl) { return; }

            close();

            panel = document.createElement('div');
            panel.className = 'ip-calendar-popover';
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('tabindex', '-1');
            panel.setAttribute('aria-label', (tpl.content.querySelector('.ip-calendar-popover__day') || { textContent: '' }).textContent.trim());
            panel.appendChild(tpl.content.cloneNode(true));
            document.body.appendChild(panel);

            currentTrigger = trigger;
            trigger.setAttribute('aria-expanded', 'true');
            place(panel, cell);
        }

        ipOn(document, 'click', function (e) {
            var trigger = e.target.closest('[data-day-popover]');
            if (trigger) {
                var cell = trigger.closest('.ip-calendar-cell');
                if (cell) {
                    e.preventDefault();
                    open(cell, trigger);
                }
                return;
            }
            if (panel && !panel.contains(e.target)) {
                close();
            }
        });

        ipOn(document, 'keydown', function (e) {
            if (e.key === 'Escape' && panel) {
                close();
                if (currentTrigger) { currentTrigger.focus(); }
            }
        });

        // Scroll (incluso lo scroll della sidebar, catturato in fase di
        // capturing): un pannello fisso ancorato a una cella che si muove
        // diventa subito sbagliato, meglio chiuderlo. Lo scroll interno alla
        // lista del pannello invece lo lascia aperto.
        ipOn(window, 'scroll', function (e) {
            if (panel && !(e.target instanceof Node && panel.contains(e.target))) {
                close();
            }
        }, true);
        ipOn(window, 'resize', function () { close(); });
    })();
</script>
<?= $this->endSection() ?>