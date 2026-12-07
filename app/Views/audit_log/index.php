<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
use App\Services\AuditLog;

$this->setVar('pageTitle', trans('audit_log', '', 'Registro modifiche'));

$azioni = [
    'insert' => [trans('audit_action_insert', '', 'Creato'), 'text-bg-success'],
    'update' => [trans('audit_action_update', '', 'Modificato'), 'text-bg-primary'],
    'delete' => [trans('audit_action_delete', '', 'Eliminato'), 'text-bg-danger'],
];
$origini = [
    'web' => '', 'mcp' => 'MCP', 'link' => trans('audit_source_link', '', 'Link pubblico'), 'cli' => trans('audit_source_cli', '', 'Riga di comando'),
    'sistema' => trans('audit_source_system', '', 'Sistema'), 'portale' => trans('audit_source_portal', '', 'Portale clienti'),
];
$collegamenti = [
    'ip_invoices' => 'invoices/view/', 'ip_quotes' => 'quotes/view/', 'ip_clients' => 'clients/view/',
    'ip_suppliers' => 'suppliers/view/', 'ip_delivery_notes' => 'delivery_notes/view/',
];
$totale = isset($pager) ? $pager->getTotal('ip_audit_log') : count($rows);
?>
<?= $this->include('layout/headerbar', ['title' => trans('audit_log', '', 'Registro modifiche')]) ?>

<div id="content" class="table-content">
    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <span class="ip-table-card-label"><?= esc(trans('audit_log', '', 'Registro modifiche')) ?></span>
                <span class="badge text-bg-secondary"><?= (int) $totale ?></span>
            </div>
        </div>

        <form method="get" action="<?= site_url('audit_log') ?>" class="ip-audit-filters">
            <div class="ip-audit-filter">
                <label for="audit_table"><?= esc(trans('audit_filter_type', '', 'Tipo di record')) ?></label>
                <select name="table" id="audit_table" class="form-control simple-select form-control-sm" data-minimum-results-for-search="Infinity">
                    <option value=""><?= esc(trans('audit_filter_all', '', 'Tutti')) ?></option>
                    <?php foreach (AuditLog::ENTITA as $tabella => $nome): ?>
                        <option value="<?= esc($tabella) ?>" <?= $filtri['table'] === $tabella ? 'selected' : '' ?>><?= esc($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ip-audit-filter">
                <label for="audit_action"><?= esc(trans('audit_filter_action', '', 'Azione')) ?></label>
                <select name="action" id="audit_action" class="form-control simple-select form-control-sm" data-minimum-results-for-search="Infinity">
                    <option value=""><?= esc(trans('audit_filter_all', '', 'Tutti')) ?></option>
                    <?php foreach ($azioni as $codice => [$nome]): ?>
                        <option value="<?= esc($codice) ?>" <?= $filtri['action'] === $codice ? 'selected' : '' ?>><?= esc($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ip-audit-filter">
                <label for="audit_user"><?= esc(trans('audit_filter_user', '', 'Utente')) ?></label>
                <select name="user_id" id="audit_user" class="form-control simple-select form-control-sm">
                    <option value=""><?= esc(trans('audit_filter_all', '', 'Tutti')) ?></option>
                    <?php foreach ($users as $uid => $nome): ?>
                        <option value="<?= (int) $uid ?>" <?= $filtri['user_id'] === $uid ? 'selected' : '' ?>><?= esc($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ip-audit-filter">
                <label for="audit_from"><?= esc(trans('audit_filter_from', '', 'Dal')) ?></label>
                <input type="date" name="from" id="audit_from" class="form-control form-control-sm" value="<?= esc($filtri['from']) ?>">
            </div>
            <div class="ip-audit-filter">
                <label for="audit_to"><?= esc(trans('audit_filter_to', '', 'Al')) ?></label>
                <input type="date" name="to" id="audit_to" class="form-control form-control-sm" value="<?= esc($filtri['to']) ?>">
            </div>
            <div class="ip-audit-filter ip-audit-filter--grow">
                <label for="audit_q"><?= esc(trans('audit_filter_search', '', 'Cerca')) ?></label>
                <input type="search" name="q" id="audit_q" class="form-control form-control-sm" value="<?= esc($filtri['q']) ?>"
                       placeholder="<?= esc(trans('audit_filter_search_hint', '', 'Numero documento, nome, valore…')) ?>">
            </div>
            <div class="ip-audit-filter ip-audit-filter--actions">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-solid fa-filter" aria-hidden="true"></i> <?= esc(trans('audit_filter_apply', '', 'Filtra')) ?></button>
                <a class="btn btn-secondary btn-sm" href="<?= site_url('audit_log') ?>"><?= esc(trans('audit_filter_reset', '', 'Azzera')) ?></a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse" id="audit-log-table">
                <thead>
                <tr>
                    <th scope="col"><?= esc(trans('audit_col_when', '', 'Quando')) ?></th>
                    <th scope="col"><?= esc(trans('audit_col_who', '', 'Chi')) ?></th>
                    <th scope="col"><?= esc(trans('audit_col_action', '', 'Azione')) ?></th>
                    <th scope="col"><?= esc(trans('audit_col_record', '', 'Record')) ?></th>
                    <th scope="col"><?= esc(trans('audit_col_changes', '', 'Modifiche')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r):
                    $quando  = strtotime((string) $r['created_at']) ?: 0;
                    $cambi   = $r['changes'] ? (json_decode((string) $r['changes'], true) ?: []) : [];
                    [$azioneNome, $azioneClasse] = $azioni[$r['action']] ?? [$r['action'], 'text-bg-secondary'];
                    $origine = $origini[$r['source']] ?? '';
                    $tipo    = AuditLog::ENTITA[$r['entity_table']] ?? $r['entity_table'];
                    $link    = isset($collegamenti[$r['entity_table']], $r['entity_id']) && $r['action'] !== 'delete'
                        ? site_url($collegamenti[$r['entity_table']] . (int) $r['entity_id']) : null;
                    $etichetta = trim((string) $r['entity_label']) !== '' ? $r['entity_label'] : ($r['entity_id'] ? '#' . $r['entity_id'] : '');
                ?>
                    <tr>
                        <td data-cell="date" data-label="<?= esc(trans('audit_col_when', '', 'Quando')) ?>">
                            <?= esc(date_from_mysql(date('Y-m-d', $quando))) ?> <span class="text-muted"><?= esc(date('H:i', $quando)) ?></span>
                        </td>
                        <td data-cell="client" data-label="<?= esc(trans('audit_col_who', '', 'Chi')) ?>">
                            <?= esc($r['user_label'] ?: trans('audit_unknown_user', '', 'Programma')) ?>
                            <?php if ($origine !== ''): ?><span class="badge text-bg-secondary"><?= esc($origine) ?></span><?php endif; ?>
                        </td>
                        <td data-cell="status" data-label="<?= esc(trans('audit_col_action', '', 'Azione')) ?>">
                            <span class="badge <?= esc($azioneClasse) ?>"><?= esc($azioneNome) ?></span>
                        </td>
                        <td data-cell="number" data-label="<?= esc(trans('audit_col_record', '', 'Record')) ?>">
                            <span class="text-muted"><?= esc($tipo) ?></span>
                            <?php if ($link): ?><a href="<?= $link ?>"><?= esc($etichetta) ?></a><?php else: ?><?= esc($etichetta) ?><?php endif; ?>
                        </td>
                        <td data-label="<?= esc(trans('audit_col_changes', '', 'Modifiche')) ?>">
                            <?php if ($cambi === []): ?>
                                <span class="text-muted">—</span>
                            <?php else: ?>
                                <ul class="ip-audit-changes">
                                    <?php foreach ($cambi as $colonna => [$prima, $dopo]): ?>
                                        <li>
                                            <span class="ip-audit-field"><?= esc(AuditLog::nomeCampo((string) $colonna)) ?></span>
                                            <?php if ($r['action'] === 'update'): ?>
                                                <span class="ip-audit-old"><?= $prima === null ? '—' : esc($prima) ?></span>
                                                <i class="fa fa-solid fa-arrow-right" aria-hidden="true"></i>
                                                <span class="ip-audit-new"><?= $dopo === null ? '—' : esc($dopo) ?></span>
                                            <?php else: ?>
                                                <span class="ip-audit-new"><?= esc((string) ($dopo ?? $prima)) ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($rows)): ?>
                    <?= $this->include('layout/empty_row', [
                        'colspan' => 5,
                        'icon'    => 'fa-solid fa-clock-rotate-left',
                        'message' => trans('audit_empty', '', 'Nessuna modifica registrata con questi filtri.'),
                    ]) ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= $this->include('layout/pager_footer', ['group' => 'ip_audit_log']) ?>
    </div>
</div>

<?= $this->endSection() ?>
