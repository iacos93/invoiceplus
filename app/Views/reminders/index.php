<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
use App\Services\ReminderService;

$this->setVar('pageTitle', trans('reminders_title', '', 'Solleciti in programma'));
// Le impostazioni sono riservate agli amministratori: a chi consulta soltanto il link porterebbe a un rifiuto.
$actions = (int) session('user_type') !== 1 ? '' : '<a class="btn btn-sm btn-secondary" href="' . site_url('settings') . '"><i class="fa fa-solid fa-gear" aria-hidden="true"></i> '
         . esc(trans('reminders_settings', '', 'Impostazioni')) . '</a>';
?>
<?= $this->include('layout/headerbar', ['title' => trans('reminders_title', '', 'Solleciti in programma'), 'actions' => $actions]) ?>

<div id="content" class="table-content">
    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label" id="reminders-title"><?= esc(trans('reminders_title', '', 'Solleciti in programma')) ?></span>
                <span class="badge text-bg-secondary"><?= count($rows) ?></span>
                <span class="badge <?= $enabled ? 'text-bg-success' : 'text-bg-warning' ?>">
                    <?= esc($enabled ? trans('reminders_on', '', 'Attivi') : trans('reminders_off', '', 'Disattivati')) ?>
                </span>
            </div>
        </div>

        <p class="ip-field-help" data-info-tip-for="reminders-title">
            <?= esc(sprintf(
                trans('reminders_rule', '', 'Un cliente che ha attivato i solleciti riceve il primo %d giorni dopo la scadenza, poi uno ogni %d giorni, fino a %d. Il testo e il PDF sono quelli «in ritardo» delle impostazioni.'),
                $params['days_after'],
                $params['repeat_days'],
                $params['max'],
            )) ?>
            <?php if (! $enabled): ?>
                <strong><?= esc(trans('reminders_off_note', '', 'Finché sono disattivati non parte nulla: questa è solo l\'anteprima di cosa partirebbe.')) ?></strong>
            <?php endif; ?>
        </p>

        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="reminders-table">
                <thead>
                <tr>
                    <th scope="col"><?= esc(trans('reminders_col_invoice', '', 'Fattura')) ?></th>
                    <th scope="col"><?= esc(trans('reminders_col_client', '', 'Cliente')) ?></th>
                    <th scope="col"><?= esc(trans('reminders_col_due', '', 'Scaduta il')) ?></th>
                    <th scope="col"><?= esc(trans('reminders_col_balance', '', 'Saldo')) ?></th>
                    <th scope="col"><?= esc(trans('reminders_col_sent', '', 'Già inviati')) ?></th>
                    <th scope="col"><?= esc(trans('reminders_col_next', '', 'Prossimo')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r):
                    $d       = $r['decisione'];
                    $ritardo = (int) ((strtotime($oggi) - strtotime((string) $r['invoice_date_due'])) / 86400);
                ?>
                    <tr>
                        <td data-cell="number" data-label="<?= esc(trans('reminders_col_invoice', '', 'Fattura')) ?>">
                            <a href="<?= site_url('invoices/view/' . (int) $r['invoice_id']) ?>"><?= esc($r['invoice_number'] ?: '#' . $r['invoice_id']) ?></a>
                        </td>
                        <td data-cell="client" data-label="<?= esc(trans('reminders_col_client', '', 'Cliente')) ?>"><?= esc(format_client($r)) ?></td>
                        <td data-cell="date" data-label="<?= esc(trans('reminders_col_due', '', 'Scaduta il')) ?>">
                            <?= esc(date_from_mysql((string) $r['invoice_date_due'])) ?>
                            <span class="text-muted">(<?= (int) $ritardo ?> <?= esc(trans('reminders_days_late', '', 'giorni')) ?>)</span>
                        </td>
                        <td class="amount" data-cell="amount" data-label="<?= esc(trans('reminders_col_balance', '', 'Saldo')) ?>"><?= esc(format_currency($r['invoice_balance'])) ?></td>
                        <td data-label="<?= esc(trans('reminders_col_sent', '', 'Già inviati')) ?>">
                            <?= (int) $r['invoice_reminder_count'] ?>/<?= (int) $params['max'] ?>
                            <?php if (! empty($r['invoice_last_reminder_sent'])): ?>
                                <span class="text-muted">· <?= esc(date_from_mysql((string) $r['invoice_last_reminder_sent'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-cell="status" data-label="<?= esc(trans('reminders_col_next', '', 'Prossimo')) ?>">
                            <?php if ($d['stato'] === ReminderService::INVIO): ?>
                                <span class="badge text-bg-primary"><?= esc(trans('reminders_today', '', 'Parte al prossimo giro')) ?></span>
                            <?php elseif ($d['stato'] === ReminderService::ATTESA): ?>
                                <span class="badge text-bg-secondary"><?= esc(trans('reminders_from', '', 'Dal')) ?> <?= esc(date_from_mysql((string) $d['quando'])) ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-warning"><?= esc(trans('reminders_excluded', '', 'Non parte')) ?></span>
                                <span class="text-muted"><?= esc($d['motivo']) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($rows)): ?>
                    <?= $this->include('layout/empty_row', [
                        'colspan' => 6,
                        'icon'    => 'fa-solid fa-bell',
                        'message' => trans('reminders_empty', '', 'Nessuna fattura scaduta di clienti con i solleciti automatici attivi. Si attivano dalla scheda del cliente.'),
                    ]) ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?= $this->endSection() ?>
