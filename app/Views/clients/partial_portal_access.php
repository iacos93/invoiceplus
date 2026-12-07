<?php
/**
 * Accesso al portale clienti, dalla scheda del cliente.
 *
 * @var array<string, mixed>                                $client
 * @var list<array{user_id: int, user_name: string, user_email: string, stato: string, scade: ?string}> $portal_access
 */

use App\Services\PortalAccess;

$clientId = (int) $client['client_id'];
$etichette = [
    PortalAccess::ATTIVO      => [trans('portal_state_active', '', 'Attivo'), 'text-bg-success'],
    PortalAccess::INVITATO    => [trans('portal_state_invited', '', 'Invito inviato'), 'text-bg-info'],
    PortalAccess::SCADUTO     => [trans('portal_state_expired', '', 'Invito scaduto'), 'text-bg-warning'],
    PortalAccess::DISATTIVATO => [trans('portal_state_disabled', '', 'Disattivato'), 'text-bg-secondary'],
];
?>
<div class="card mb-3 ip-portal-access" id="portal-access">
    <div class="card-header ip-table-card-header">
        <div class="ip-table-card-title">
            <span class="ip-table-card-label"><?= esc(trans('portal_access', '', 'Accesso al portale')) ?></span>
        </div>
    </div>
    <div class="card-body no-padding">
        <?php if ($portal_access === []): ?>
            <p class="ip-portal-access__intro">
                <?= esc(trans('portal_access_none', '', 'Nessuno di questo cliente entra nel portale. Con un invito riceve un link per scegliersi la password e poi vede le sue fatture, i preventivi e i pagamenti.')) ?>
            </p>
        <?php else: ?>
            <ul class="ip-portal-access__list">
                <?php foreach ($portal_access as $accesso): ?>
                    <?php [$testo, $classe] = $etichette[$accesso['stato']]; ?>
                    <li class="ip-portal-access__row">
                        <div class="ip-portal-access__who">
                            <span class="ip-portal-access__name"><?= esc($accesso['user_name']) ?></span>
                            <span class="ip-portal-access__email"><?= esc($accesso['user_email']) ?></span>
                        </div>
                        <span class="badge ip-status <?= $classe ?>"><?= esc($testo) ?></span>
                        <?php if ($accesso['stato'] === PortalAccess::INVITATO && $accesso['scade'] !== null): ?>
                            <span class="ip-portal-access__note"><?= esc(trans('portal_until', '', 'fino al')) ?> <?= esc(date_from_mysql(substr($accesso['scade'], 0, 10))) ?></span>
                        <?php endif; ?>
                        <div class="ip-portal-access__actions">
                            <?php if ($accesso['stato'] !== PortalAccess::ATTIVO): ?>
                                <form method="post" action="<?= site_url('clients/portal/reinvite/' . $clientId . '/' . $accesso['user_id']) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-secondary">
                                        <i class="fa fa-solid fa-paper-plane" aria-hidden="true"></i>
                                        <?= esc(trans('portal_reinvite', '', 'Reinvia invito')) ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($accesso['stato'] !== PortalAccess::DISATTIVATO): ?>
                                <form method="post" action="<?= site_url('clients/portal/revoke/' . $clientId . '/' . $accesso['user_id']) ?>">
                                    <?= csrf_field() ?>
                                    <button type="button" class="btn btn-secondary"
                                            data-bs-toggle="confirm"
                                            data-confirm-title="<?= esc(trans('portal_revoke_title', '', 'Revocare l\'accesso?'), 'attr') ?>"
                                            data-confirm-body="<?= esc(sprintf(trans('portal_revoke_confirm', '', '%s non potrà più vedere i documenti di questo cliente.'), $accesso['user_email']), 'attr') ?>"
                                            data-confirm-ok="<?= esc(trans('portal_revoke', '', 'Revoca'), 'attr') ?>"
                                            data-confirm-danger="1">
                                        <?= esc(trans('portal_revoke', '', 'Revoca')) ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php /* L'indirizzo proposto è quello del cliente, ma si cambia: spesso
                 chi guarda le fatture è l'amministrazione, non la casella
                 generale scritta in anagrafica. */ ?>
        <form method="post" action="<?= site_url('clients/portal/invite/' . $clientId) ?>" class="ip-portal-access__invite">
            <?= csrf_field() ?>
            <div class="ip-portal-access__field">
                <label for="portal_email"><?= esc(trans('email', '', 'Email')) ?></label>
                <input type="email" id="portal_email" name="portal_email" class="form-control" required
                       value="<?= esc($portal_access === [] ? (string) ($client['client_email'] ?? '') : '', 'attr') ?>">
            </div>
            <div class="ip-portal-access__field">
                <label for="portal_name"><?= esc(trans('portal_contact_name', '', 'Nome del referente')) ?></label>
                <input type="text" id="portal_name" name="portal_name" class="form-control"
                       placeholder="<?= esc(format_client($client), 'attr') ?>">
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="fa fa-solid fa-paper-plane" aria-hidden="true"></i>
                <?= esc(trans('portal_invite', '', 'Invita al portale')) ?>
            </button>
        </form>
    </div>
</div>
