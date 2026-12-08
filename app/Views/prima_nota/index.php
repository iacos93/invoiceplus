<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
/**
 * Prima nota di un conto: saldo d'inizio periodo, incassi e spese in ordine
 * di data con il saldo progressivo, saldo di fine periodo.
 *
 * I filtri riusano quelli del Registro modifiche (stessa riga sopra la
 * tabella) e il riepilogo è la striscia condivisa: niente stili propri.
 */
$this->setVar('pageTitle', trans('prima_nota', '', 'Prima nota'));

$query = static fn (array $extra = []): string => http_build_query(array_filter([
    'account' => $account['bank_account_id'] ?? null,
    'from'    => $from,
    'to'      => $to,
] + $extra, static fn ($v) => $v !== null && $v !== ''));

$actions = $account === null ? '' : '<a class="btn btn-sm btn-secondary" href="' . site_url('prima_nota/export') . '?' . esc($query(), 'attr') . '">'
         . '<i class="fa fa-solid fa-download" aria-hidden="true"></i> ' . trans('prima_nota_export', '', 'Esporta CSV') . '</a>';

$euro   = static fn (float $v): string => format_currency($v);
$totale = isset($pager) ? $pager->getTotal($group) : 0;
?>
<?= $this->include('layout/headerbar', ['title' => trans('prima_nota', '', 'Prima nota'), 'actions' => $actions]) ?>

<div id="content" class="table-content">

    <?php if ($ledger !== null): ?>
        <?= view('layout/summary_strip', ['items' => [
            ['label' => trans('prima_nota_opening', '', 'Saldo iniziale'), 'value' => $euro($ledger['opening'])],
            ['label' => trans('prima_nota_in', '', 'Entrate'), 'value' => $euro($ledger['in']), 'tone' => $ledger['in'] > 0 ? 'success' : 'default'],
            ['label' => trans('prima_nota_out', '', 'Uscite'), 'value' => $euro(-$ledger['out']), 'tone' => $ledger['out'] > 0 ? 'danger' : 'default'],
            ['label' => trans('prima_nota_closing', '', 'Saldo finale'), 'value' => $euro($ledger['closing']), 'tone' => $ledger['closing'] < 0 ? 'danger' : 'default'],
        ]]) ?>
    <?php endif; ?>

    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label"><?= esc($account['bank_account_name'] ?? trans('prima_nota', '', 'Prima nota')) ?></span>
                <span class="badge text-bg-secondary"><?= (int) $totale ?></span>
            </div>
        </div>

        <?php if ($accounts !== []): ?>
            <form method="get" action="<?= site_url('prima_nota') ?>" class="ip-audit-filters">
                <div class="ip-audit-filter ip-audit-filter--grow">
                    <label for="pn_account"><?= esc(trans('bank_account', '', 'Conto')) ?></label>
                    <select name="account" id="pn_account" class="form-control simple-select form-control-sm">
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= (int) $a['bank_account_id'] ?>" <?= (int) $a['bank_account_id'] === (int) ($account['bank_account_id'] ?? 0) ? 'selected' : '' ?>><?= esc($a['bank_account_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ip-audit-filter">
                    <label for="pn_from"><?= esc(trans('audit_filter_from', '', 'Dal')) ?></label>
                    <input type="date" name="from" id="pn_from" class="form-control form-control-sm" value="<?= esc($from ?? '') ?>">
                </div>
                <div class="ip-audit-filter">
                    <label for="pn_to"><?= esc(trans('audit_filter_to', '', 'Al')) ?></label>
                    <input type="date" name="to" id="pn_to" class="form-control form-control-sm" value="<?= esc($to ?? '') ?>">
                </div>
                <div class="ip-audit-filter ip-audit-filter--actions">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-solid fa-filter" aria-hidden="true"></i> <?= esc(trans('audit_filter_apply', '', 'Filtra')) ?></button>
                </div>
            </form>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="prima-nota-table">
                <thead>
                <tr>
                    <th scope="col"><?= trans('date', '', 'Data') ?></th>
                    <th scope="col"><?= trans('description', '', 'Descrizione') ?></th>
                    <th scope="col" class="amount"><?= trans('prima_nota_in', '', 'Entrate') ?></th>
                    <th scope="col" class="amount"><?= trans('prima_nota_out', '', 'Uscite') ?></th>
                    <th scope="col" class="amount"><?= trans('balance', '', 'Saldo') ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ($account === null): ?>
                    <tr class="empty-row">
                        <td colspan="5">
                            <i class="fa fa-solid fa-university empty-icon" aria-hidden="true"></i>
                            <?= trans('prima_nota_no_accounts', '', 'Per tenere la prima nota serve almeno un conto di saldo.') ?>
                            <div class="empty-actions">
                                <a href="<?= site_url('bank_accounts/form') ?>" class="empty-cta">
                                    <i class="fa fa-solid fa-plus" aria-hidden="true"></i> <?= trans('bank_account_add_first', '', 'Aggiungi il primo conto') ?>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php elseif ($rows === []): ?>
                    <tr class="empty-row">
                        <td colspan="5">
                            <i class="fa fa-solid fa-inbox empty-icon" aria-hidden="true"></i>
                            <?= trans('prima_nota_empty', '', 'Nessun incasso o spesa su questo conto nel periodo.') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="<?= esc(trans('date', '', 'Data')) ?>" class="ip-num"><?= esc(date_from_mysql($row['date'])) ?></td>
                            <td data-label="<?= esc(trans('description', '', 'Descrizione')) ?>">
                                <?php if (!empty($row['url']) && ($row['kind'] ?? '') !== 'movement'): ?>
                                    <a class="ip-ledger-doc" href="<?= site_url($row['url']) ?>"><i class="fa fa-solid <?= ($row['kind'] ?? '') === 'payment' ? 'fa-file-invoice' : 'fa-cart-shopping' ?>" aria-hidden="true"></i><?= esc($row['description']) ?></a>
                                <?php else: ?>
                                    <?= esc($row['description']) ?>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?= esc(trans('prima_nota_in', '', 'Entrate')) ?>" class="amount<?= $row['amount'] >= 0 ? ' text-success' : '' ?>"><?= $row['amount'] >= 0 ? esc($euro($row['amount'])) : '' ?></td>
                            <td data-label="<?= esc(trans('prima_nota_out', '', 'Uscite')) ?>" class="amount<?= $row['amount'] < 0 ? ' text-danger' : '' ?>"><?= $row['amount'] < 0 ? esc($euro(-$row['amount'])) : '' ?></td>
                            <td data-label="<?= esc(trans('balance', '', 'Saldo')) ?>" class="amount"><strong><?= esc($euro($row['balance'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($ledger !== null && $ledger['before_opening'] > 0): ?>
            <?php /* Detto apertamente: altrimenti sembra che quei movimenti
                     siano spariti, mentre sono già dentro il saldo iniziale. */ ?>
            <p class="ip-number-help ip-prima-nota-note" data-no-info-tip>
                <?= (int) $ledger['before_opening'] ?> <?= trans('prima_nota_before_opening', '', 'movimenti precedenti alla data del saldo di apertura del conto sono già compresi nel saldo iniziale e non sono elencati.') ?>
            </p>
        <?php endif; ?>

        <?= $this->include('layout/pager_footer', ['group' => $group]) ?>
    </div>
</div>

<?= $this->endSection() ?>
