<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
/**
 * Prima nota di un conto o di tutti i conti insieme: saldo d'inizio periodo,
 * movimenti in ordine di data con il saldo progressivo, saldo di fine periodo.
 *
 * Il conto si sceglie nella testata della card, accanto al filtro per segno:
 * «Tutti i conti» e ogni conto portano con sé periodo e tipo di movimento.
 */
$this->setVar('pageTitle', trans('prima_nota', '', 'Prima nota'));

// array_merge e non +: il conto e il tipo di movimento cambiano da un link
// all'altro, mentre periodo e scelte non toccate restano tali.
$query = static fn (array $extra = []): string => http_build_query(array_filter(array_merge([
    'account'  => $account['bank_account_id'] ?? 'all',
    'from'     => $from,
    'to'       => $to,
    'movement' => $kind,
], $extra), static fn ($v) => $v !== null && $v !== ''));

$movements = [
    ''   => trans('all', '', 'Tutto'),
    'in' => trans('prima_nota_in', '', 'Entrate'),
    'out' => trans('prima_nota_out', '', 'Uscite'),
];

$euro       = static fn (float $v): string => format_currency($v);
$totale     = isset($pager) ? $pager->getTotal($group) : 0;
$contoCol   = $account === null;
$colspan    = $contoCol ? 6 : 5;
$contiTotal = array_sum(array_column($ledger['accounts'] ?? [], 'balance'));
$contiCount = array_sum(array_column($ledger['accounts'] ?? [], 'count'));
?>
<?= $this->include('layout/headerbar', ['title' => trans('prima_nota', '', 'Prima nota')]) ?>

<div id="content" class="table-content">

    <?php if ($accounts !== []): ?>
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
                <span class="ip-table-card-label"><?= esc($account['bank_account_name'] ?? trans('prima_nota_all_accounts', '', 'Tutti i conti')) ?></span>
                <span class="badge text-bg-secondary"><?= (int) $totale ?></span>
            </div>
            <div class="ip-prima-nota-controls">
                <?php if ($accounts !== []): ?>
                    <form method="get" action="<?= site_url('prima_nota') ?>" class="ip-prima-nota-account">
                        <?php if ($from !== null): ?>
                            <input type="hidden" name="from" value="<?= esc($from, 'attr') ?>">
                        <?php endif; ?>
                        <?php if ($to !== null): ?>
                            <input type="hidden" name="to" value="<?= esc($to, 'attr') ?>">
                        <?php endif; ?>
                        <?php if ($kind !== null): ?>
                            <input type="hidden" name="movement" value="<?= esc($kind, 'attr') ?>">
                        <?php endif; ?>
                        <label class="visually-hidden" for="pn_account"><?= esc(trans('bank_account', '', 'Conto')) ?></label>
                        <select id="pn_account" name="account" class="form-control form-control-sm simple-select" data-minimum-results-for-search="Infinity" onchange="this.form.requestSubmit()">
                            <option value="all"<?= $account === null ? ' selected' : '' ?>><?= esc(trans('prima_nota_all_accounts', '', 'Tutti i conti') . ' — ' . $euro($contiTotal) . ' (' . (int) $contiCount . ')') ?></option>
                            <?php foreach ($ledger['accounts'] as $a): ?>
                                <option value="<?= (int) $a['id'] ?>"<?= $account !== null && (int) $a['id'] === (int) $account['bank_account_id'] ? ' selected' : '' ?>><?= esc($a['name'] . ' — ' . $euro($a['balance']) . ' (' . (int) $a['count'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>
                <div class="btn-group btn-group-sm index-options" role="group" aria-label="<?= esc(trans('prima_nota_movement_filter', '', 'Tipo di movimento'), 'attr') ?>">
                    <?php foreach ($movements as $value => $label): ?>
                        <?php $active = ($kind ?? '') === $value; ?>
                        <a class="btn <?= $active ? 'btn-primary' : 'btn-secondary' ?>" aria-pressed="<?= $active ? 'true' : 'false' ?>" href="<?= site_url('prima_nota') ?>?<?= esc($query(['movement' => $value !== '' ? $value : null]), 'attr') ?>"><?= esc($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if ($accounts !== []): ?>
            <form method="get" action="<?= site_url('prima_nota') ?>" class="ip-audit-filters">
                <input type="hidden" name="account" value="<?= esc($account['bank_account_id'] ?? 'all', 'attr') ?>">
                <?php if ($kind !== null): ?>
                    <input type="hidden" name="movement" value="<?= esc($kind, 'attr') ?>">
                <?php endif; ?>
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
                    <?php if ($contoCol): ?>
                        <th scope="col"><?= trans('bank_account', '', 'Conto') ?></th>
                    <?php endif; ?>
                    <th scope="col"><?= trans('description', '', 'Descrizione') ?></th>
                    <th scope="col" class="amount"><?= trans('prima_nota_in', '', 'Entrate') ?></th>
                    <th scope="col" class="amount"><?= trans('prima_nota_out', '', 'Uscite') ?></th>
                    <th scope="col" class="amount"><?= trans('balance', '', 'Saldo') ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ($accounts === []): ?>
                    <tr class="empty-row">
                        <td colspan="<?= $colspan ?>">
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
                        <td colspan="<?= $colspan ?>">
                            <i class="fa fa-solid fa-inbox empty-icon" aria-hidden="true"></i>
                            <?php if ($kind !== null): ?>
                                <?= trans('prima_nota_empty_filter', '', 'Nessun movimento di questo tipo nel periodo.') ?>
                            <?php elseif ($account === null): ?>
                                <?= trans('prima_nota_empty_all', '', 'Nessun movimento su nessun conto nel periodo.') ?>
                            <?php else: ?>
                                <?= trans('prima_nota_empty', '', 'Nessun incasso o spesa su questo conto nel periodo.') ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="<?= esc(trans('date', '', 'Data')) ?>" class="ip-num"><?= esc(date_from_mysql($row['date'])) ?></td>
                            <?php if ($contoCol): ?>
                                <td data-label="<?= esc(trans('bank_account', '', 'Conto')) ?>"><?= esc($row['account_name'] ?? '') ?></td>
                            <?php endif; ?>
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

        <?php if ($ledger['before_opening'] > 0): ?>
            <?php /* Detto apertamente: altrimenti sembra che quei movimenti
                     siano spariti, mentre sono già dentro il saldo iniziale. */ ?>
            <p class="ip-number-help ip-prima-nota-note" data-no-info-tip>
                <?= (int) $ledger['before_opening'] ?> <?= trans('prima_nota_before_opening', '', 'movimenti precedenti alla data del saldo di apertura del conto sono già compresi nel saldo iniziale e non sono elencati.') ?>
            </p>
        <?php endif; ?>

        <?= $this->include('layout/pager_footer', [
            'group' => $group,
            'export' => [[
                'url'   => site_url('prima_nota/export') . '?' . $query(),
                'label' => trans('prima_nota_export', '', 'Esporta CSV'),
                'icon'  => 'fa-solid fa-download',
            ]],
        ]) ?>
    </div>
</div>

<?= $this->endSection() ?>
