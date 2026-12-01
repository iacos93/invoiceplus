<?php
/**
 * Pannello Sicurezza account: codici di recupero appena generati, livello di
 * protezione, verifica in due passaggi (TOTP) e passkey dell'utente collegato.
 *
 * Il profilo (Impostazioni > Account utenti) ne mostra solo un riassunto con
 * il rimando a questa pagina. Il pannello contiene form propri: va incluso
 * FUORI da altri <form>. Dati: Security::panelData().
 */

// Tre metodi allo stesso rango (password, app, passkey): il misuratore li
// conta, il colore dice il livello. La password c'e' sempre, quindi si parte
// da uno e non da zero.
$passkeyCount = count($passkeys);
$methodsOn    = 1 + ($mfa_enabled ? 1 : 0) + ($passkeyCount > 0 ? 1 : 0);

if ($methodsOn === 3) {
    $levelClass = 'is-strong';
    $levelLabel = trans('security_level_strong', '', 'Protezione solida');
    $levelTip   = trans('security_tip_both', '', 'Accedi con un fattore oltre alla password: chi ruba la password resta fuori.');
} elseif ($methodsOn === 2) {
    $levelClass = 'is-good';
    $levelLabel = trans('security_level_good', '', 'Protezione discreta');
    $levelTip   = trans('security_tip_one', '', 'Hai un fattore aggiuntivo. Aggiungine un altro per non dipendere da un solo metodo.');
} else {
    $levelClass = 'is-weak';
    $levelLabel = trans('security_level_weak', '', 'Protezione debole');
    $levelTip   = trans('security_tip_none', '', 'Solo la password ti separa da chiunque. Attiva almeno un fattore aggiuntivo.');
}

if ($totp_pending) {
    $mfaState = ['is-warning', trans('mfa_pending_badge', '', 'Da confermare')];
} elseif ($mfa_enabled) {
    $mfaState = ['is-success', trans('active', '', 'Attivo')];
} else {
    $mfaState = ['is-muted', trans('mfa_off_badge', '', 'Disattivo')];
}

$passkeyState = $passkeyCount > 0
    ? ['is-success', sprintf(trans('passkeys_count', '', 'Registrate: %s'), $passkeyCount)]
    : ['is-muted', trans('passkeys_count_none', '', 'Nessuna')];

// Marchio a tocchi concentrici, lo stesso del pulsante "Accedi con passkey".
$passkeyMark = '<svg class="ip-passkey-mark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
    . '<path d="M8.2 7.1c-1.6 1.3-2.7 3.1-2.7 5.1 0 1.4.3 2.7.7 3.9"/><path d="M11.9 5.6c.4 0 .9.1 1.3.2 1.8.4 3.4 1.3 4.5 2.7"/>'
    . '<path d="M9.5 9.5c-.7 1-1.1 2.1-1.1 3.3 0 .9.2 1.9.4 2.7"/><path d="M12.9 8.3c.9.3 1.7.8 2.3 1.4.7.8 1.1 1.7 1.1 2.7 0 .8-.1 1.6-.4 2.3"/>'
    . '<path d="M10.2 11.8c0-1.1.8-2 2-2 .5 0 1 .2 1.4.6"/><path d="M13.1 12.2c.1.6.1 1.2 0 1.8"/><path d="M11.9 15.3c-.5-.4-.8-.9-.8-1.5"/></svg>';
?>

    <?php if ($backup_codes): ?>
        <!-- Codici di recupero appena generati: mostrati una volta sola, percio'
             stanno in cima alla pagina e non sotto le schede, dove dopo
             l'attivazione restavano fuori dallo schermo. Numerati e spezzati a meta' (XXXXX-XXXXX) perche' vengono
             ricopiati a mano: un trattino e un indice dimezzano gli errori
             di lettura. Il download e' generato nel browser da un Blob, non
             da un endpoint: i codici non devono ripassare dal server dopo
             il primo render, ne' finire in un log di accesso. -->
        <section class="card ip-backup-card" aria-labelledby="ip-backup-title">
            <div class="card-header">
                <h2 class="ip-sec-title" id="ip-backup-title"><i class="fa fa-solid fa-exclamation-triangle fa-fw" aria-hidden="true"></i>
                    <?= trans('mfa_backup_codes_title', '', 'Codici di recupero') ?></h2>
                <span class="ip-status-pill is-danger"><?= esc(trans('mfa_backup_codes_shown_once', '', 'Mostrati una sola volta')) ?></span>
            </div>
            <div class="card-body">
                <p class="mb-3"><?= trans('mfa_backup_codes_once', '', 'Salva questi codici in un posto sicuro: non saranno mai più mostrati. Ogni codice funziona una sola volta, per entrare quando non hai l\'app a portata di mano.') ?></p>
                <ol class="ip-backup-grid" id="ip-backup-codes">
                    <?php foreach ($backup_codes as $code): ?>
                        <?php $half = intdiv(strlen($code), 2); ?>
                        <li class="ip-backup-stub" data-code="<?= esc($code, 'attr') ?>"><?= esc(substr($code, 0, $half)) ?><span class="ip-backup-sep" aria-hidden="true">-</span><?= esc(substr($code, $half)) ?></li>
                    <?php endforeach; ?>
                </ol>
                <div class="ip-backup-actions">
                    <div class="ip-backup-actions__save">
                        <button type="button" class="btn btn-sm btn-primary" id="ip-backup-download"
                                data-filename="invoiceplane-codici-recupero-<?= date('Y-m-d') ?>.txt"
                                data-header="<?= esc(trans('mfa_backup_codes_file_header', '', 'Invoice+ - codici di recupero'), 'attr') ?>">
                            <i class="fa fa-solid fa-download fa-margin" aria-hidden="true"></i> <?= trans('mfa_backup_codes_download', '', 'Scarica .txt') ?>
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary" id="ip-backup-copy"
                                data-copy-ok="<?= esc(trans('copied', '', 'Copiati'), 'attr') ?>">
                            <i class="fa fa-solid fa-clipboard fa-margin" aria-hidden="true"></i> <span><?= trans('mfa_backup_codes_copy', '', 'Copia') ?></span>
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="window.print()">
                            <i class="fa fa-solid fa-print fa-margin" aria-hidden="true"></i> <?= trans('print', '', 'Stampa') ?>
                        </button>
                    </div>
                    <form method="post" action="<?= site_url('security/backup/ack') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-success">
                            <i class="fa fa-solid fa-check fa-margin" aria-hidden="true"></i> <?= trans('mfa_backup_codes_saved', '', 'Ho salvato i codici') ?>
                        </button>
                    </form>
                </div>
            </div>
        </section>
    <?php endif; ?>

<div class="ip-security__grid">

    <!-- Riepilogo: nel DOM viene per primo perche' sul telefono apre la pagina;
         su schermo largo la griglia lo sposta nella colonna di destra. -->
    <aside class="card ip-security__level <?= $levelClass ?>" aria-labelledby="ip-level-title">
        <div class="card-header">
            <h2 class="ip-sec-title" id="ip-level-title"><i class="fa fa-solid fa-shield fa-fw" aria-hidden="true"></i>
                <?= trans('security_overview', '', 'Livello di protezione') ?></h2>
        </div>
        <div class="card-body no-padding">
            <div class="ip-sec-row ip-level">
                <p class="ip-level__label"><?= esc($levelLabel) ?></p>
                <div class="ip-level__meter" aria-hidden="true">
                    <?php for ($i = 1; $i <= 3; $i++): ?>
                        <span<?= $i <= $methodsOn ? ' class="is-on"' : '' ?>></span>
                    <?php endfor; ?>
                </div>
                <p class="ip-level__count"><?= esc(sprintf(trans('security_methods_active', '', 'Metodi attivi: %s di 3'), $methodsOn)) ?></p>
                <p class="ip-sec-note"><?= esc($levelTip) ?></p>
            </div>
            <ul class="ip-sec-list">
                <li class="ip-sec-row ip-level__method">
                    <i class="fa fa-solid fa-lock fa-fw" aria-hidden="true"></i>
                    <span class="ip-level__name"><?= trans('password', '', 'Password') ?></span>
                    <span class="ip-status-pill is-success"><?= trans('security_password_state', '', 'Attiva') ?></span>
                </li>
                <li class="ip-sec-row ip-level__method">
                    <i class="fa fa-solid fa-mobile-screen-button fa-fw" aria-hidden="true"></i>
                    <span class="ip-level__name"><?= trans('mfa_app', '', 'App authenticator') ?></span>
                    <span class="ip-status-pill <?= $mfaState[0] ?>"><?= esc($mfaState[1]) ?></span>
                </li>
                <li class="ip-sec-row ip-level__method">
                    <i class="fa fa-solid fa-fingerprint fa-fw" aria-hidden="true"></i>
                    <span class="ip-level__name"><?= trans('passkeys_title', '', 'Passkey') ?></span>
                    <span class="ip-status-pill <?= $passkeyState[0] ?>"><?= esc($passkeyState[1]) ?></span>
                </li>
            </ul>
            <div class="ip-sec-row">
                <a class="btn btn-sm btn-secondary" href="<?= site_url('users/change_password/' . $user['user_id']) ?>">
                    <i class="fa fa-solid fa-lock" aria-hidden="true"></i> <?= trans('change_password', '', 'Cambia password') ?>
                </a>
            </div>
        </div>
    </aside>

    <div class="ip-security__factors">

        <!-- ======================= MFA (TOTP) ======================= -->
        <section class="card" aria-labelledby="ip-mfa-title">
            <div class="card-header">
                <h2 class="ip-sec-title" id="ip-mfa-title"><i class="fa fa-solid fa-mobile-screen-button fa-fw" aria-hidden="true"></i>
                    <?= trans('mfa_title', '', 'Verifica in due passaggi') ?></h2>
                <span class="ip-status-pill <?= $mfaState[0] ?>"><?= esc($mfaState[1]) ?></span>
            </div>
            <div class="card-body no-padding">

                <?php if ($totp_pending): ?>
                    <!-- Setup in corso, in due passi numerati: il QR e' il
                         "ticket" da timbrare con l'app, il segreto una riga
                         stampata con copia rapida. -->
                    <ol class="ip-sec-list ip-steps">
                        <li class="ip-sec-row ip-step">
                            <h3 class="ip-step__title"><?= trans('mfa_step_scan', '', 'Scansiona il codice') ?></h3>
                            <p class="ip-sec-note"><?= trans('mfa_setup_help', '', 'Scansiona il codice con l\'app authenticator (Google Authenticator, Microsoft Authenticator, 1Password…) e inserisci il codice che genera per attivare la verifica.') ?></p>
                            <div class="ip-step__scan">
                                <span class="ip-totp-ticket">
                                    <img src="<?= $totp_qr ?>" alt="<?= esc(trans('mfa_qr_alt', '', 'Codice QR per l\'app authenticator'), 'attr') ?>" width="168" height="168">
                                </span>
                                <div class="ip-step__manual">
                                    <span class="ip-step__caption" id="totp_secret_label"><?= trans('mfa_secret', '', 'Chiave segreta') ?></span>
                                    <div class="ip-secret-line" role="group" aria-labelledby="totp_secret_label">
                                        <span id="totp_secret"><?= esc($totp_pending) ?></span>
                                        <button type="button" class="ip-copy-btn" data-copy-target="#totp_secret"
                                                data-copy-ok="<?= esc(trans('mfa_copied', '', 'Copiato'), 'attr') ?>"
                                                title="<?= esc(trans('mfa_copy_secret', '', 'Copia la chiave'), 'attr') ?>"
                                                aria-label="<?= esc(trans('mfa_copy_secret', '', 'Copia la chiave'), 'attr') ?>">
                                            <i class="fa fa-solid fa-paste" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <p class="ip-sec-note"><?= trans('mfa_secret_manual', '', 'Se non riesci a scansionare il QR, inserisci la chiave a mano.') ?></p>
                                </div>
                            </div>
                        </li>
                        <li class="ip-sec-row ip-step">
                            <h3 class="ip-step__title"><label for="mfa_code"><?= trans('mfa_step_code', '', 'Inserisci il codice a 6 cifre') ?></label></h3>
                            <form method="post" action="<?= site_url('security/totp/confirm') ?>" class="ip-sec-form ip-field-row">
                                <?= csrf_field() ?>
                                <input type="text" name="mfa_code" id="mfa_code" class="form-control ip-code-input"
                                       placeholder="000000" required autocomplete="one-time-code"
                                       inputmode="numeric" pattern="[0-9]*" maxlength="6" autofocus>
                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="fa fa-solid fa-check" aria-hidden="true"></i> <?= trans('mfa_activate', '', 'Attiva') ?>
                                </button>
                                <button type="submit" class="btn btn-sm btn-secondary" form="ip-totp-cancel"><?= trans('cancel', '', 'Annulla') ?></button>
                            </form>
                            <?php /* Annulla vive in un form suo: dentro quello di conferma
                                     il campo "required" ne bloccherebbe l'invio. */ ?>
                            <form method="post" action="<?= site_url('security/totp/cancel') ?>" id="ip-totp-cancel">
                                <?= csrf_field() ?>
                            </form>
                        </li>
                    </ol>

                <?php elseif ($mfa_enabled): ?>
                    <div class="ip-sec-row">
                        <p class="ip-sec-text"><?= trans('mfa_enabled_help', '', 'L\'accesso richiede un codice dall\'app authenticator o una passkey.') ?></p>
                    </div>
                    <div class="ip-sec-row ip-codes-left">
                        <div>
                            <p class="ip-codes-left__count"><?= esc(sprintf(trans('mfa_backup_codes_left', '', 'Codici di recupero rimasti: %s'), $backup_left)) ?></p>
                            <p class="ip-sec-note">
                                <?= $backup_left <= 2
                                    ? trans('mfa_backup_codes_low', '', 'Stanno per finire: per generarne di nuovi disattiva e riattiva la verifica.')
                                    : trans('mfa_backup_codes_use', '', 'Servono a entrare senza telefono, ognuno una sola volta.') ?>
                            </p>
                        </div>
                        <?php if ($backup_left <= 2): ?>
                            <span class="ip-status-pill is-warning"><?= trans('mfa_backup_codes_low_badge', '', 'In esaurimento') ?></span>
                        <?php endif; ?>
                    </div>
                    <details class="ip-sec-row ip-factor-danger">
                        <summary><?= trans('mfa_disable', '', 'Disattiva la verifica in due passaggi') ?></summary>
                        <form method="post" action="<?= site_url('security/totp/disable') ?>" class="ip-factor-danger__form">
                            <?= csrf_field() ?>
                            <label for="mfa_disable_code"><?= trans('mfa_disable_code_help', '', 'Codice o codice di recupero') ?></label>
                            <div class="ip-sec-form ip-field-row">
                                <input type="text" name="mfa_code" id="mfa_disable_code" class="form-control ip-code-input"
                                       required autocomplete="one-time-code" maxlength="10">
                                <button type="submit" class="btn btn-sm btn-danger">
                                    <i class="fa fa-solid fa-times" aria-hidden="true"></i> <?= trans('mfa_disable_confirm', '', 'Disattiva') ?>
                                </button>
                            </div>
                            <p class="ip-sec-note"><?= trans('mfa_disable_why_code', '', 'Serve un codice valido: chi ha solo la sessione aperta non deve poter spegnere la protezione.') ?></p>
                        </form>
                    </details>

                <?php else: ?>
                    <div class="ip-sec-row ip-sec-invite">
                        <p class="ip-sec-text"><?= trans('mfa_disabled_help', '', 'La verifica in due passaggi aggiunge un codice dell\'app authenticator al login con password.') ?></p>
                        <form method="post" action="<?= site_url('security/totp/setup') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="fa fa-solid fa-mobile-screen-button" aria-hidden="true"></i> <?= trans('mfa_enable', '', 'Attiva la verifica in due passaggi') ?>
                            </button>
                        </form>
                    </div>
                <?php endif; ?>

            </div>
        </section>

        <!-- ======================= PASSKEY ======================= -->
        <section class="card" aria-labelledby="ip-passkey-title">
            <div class="card-header">
                <h2 class="ip-sec-title" id="ip-passkey-title"><i class="fa fa-solid fa-fingerprint fa-fw" aria-hidden="true"></i>
                    <?= trans('passkeys_title', '', 'Passkey') ?></h2>
                <span class="ip-status-pill <?= $passkeyState[0] ?>"><?= esc($passkeyState[1]) ?></span>
            </div>
            <div class="card-body no-padding">
                <div class="ip-sec-row">
                    <p class="ip-sec-text"><?= trans('passkeys_help', '', 'Una passkey sostituisce password e secondo fattore: ti identifichi con biometria o PIN del dispositivo (Face ID, Windows Hello, impronta…). Si usa per accedere con un tocco, anche da solo, senza password.') ?></p>
                </div>

                <?php if (!$passkeys): ?>
                    <div class="ip-sec-row ip-empty-passkeys">
                        <?= $passkeyMark ?>
                        <span><?= trans('passkeys_none', '', 'Nessuna passkey registrata.') ?></span>
                    </div>
                <?php else: ?>
                    <?php /* Elenco e non tabella: tre colonne di date per una o due
                             chiavi lasciavano soprattutto spazio vuoto e un "—"
                             per "mai usata". Ogni riga dice cosa e' la chiave e
                             quando e' servita l'ultima volta, in una frase. */ ?>
                    <ul class="ip-sec-list">
                        <?php foreach ($passkeys as $passkey): ?>
                            <?php $lastUsed = $passkey['passkey_last_used_at'] ?? null; ?>
                            <li class="ip-sec-row ip-passkey-item">
                                <span class="ip-passkey-item__icon" aria-hidden="true"><i class="fa fa-solid fa-fingerprint"></i></span>
                                <span class="ip-passkey-item__body">
                                    <span class="ip-passkey-item__name"><?= esc($passkey['passkey_name']) ?></span>
                                    <span class="ip-passkey-item__meta">
                                        <?= esc(sprintf(trans('passkey_registered_on', '', 'Registrata il %s'), date('d/m/Y', strtotime($passkey['passkey_created_at'])))) ?>
                                        &middot;
                                        <?= $lastUsed
                                            ? esc(sprintf(trans('passkey_last_used_on', '', 'ultimo accesso %s'), date('d/m/Y H:i', strtotime($lastUsed))))
                                            : esc(trans('passkey_never_used', '', 'mai usata per accedere')) ?>
                                    </span>
                                </span>
                                <form method="post" action="<?= site_url('security/passkey/delete/' . $passkey['passkey_id']) ?>" class="ip-passkey-item__action">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger ip-passkey-item__delete"
                                            aria-label="<?= esc(sprintf(trans('passkey_delete_named', '', 'Elimina la passkey %s'), $passkey['passkey_name']), 'attr') ?>"
                                            title="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>"
                                            data-bs-toggle="confirm"
                                            data-confirm-title="<?= esc(trans('confirm', '', 'Conferma')) ?>"
                                            data-confirm-body="<?= esc(trans('passkey_delete_warning', '', 'Eliminare questa passkey? Non potrai più usarla per accedere.')) ?>"
                                            data-confirm-ok="<?= esc(trans('delete', '', 'Elimina')) ?>"
                                            data-confirm-danger="1">
                                        <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <form id="ip-passkey-register" class="ip-sec-row ip-passkey-register">
                    <label for="passkey_name"><?= trans('passkey_name_label', '', 'Nome della nuova passkey') ?></label>
                    <div class="ip-sec-form ip-field-row">
                        <input type="text" name="passkey_name" id="passkey_name" class="form-control"
                               placeholder="<?= esc(trans('passkey_name_placeholder', '', 'Nome del dispositivo (es. iPhone di Marco)'), 'attr') ?>" maxlength="100">
                        <button type="button" class="btn btn-sm btn-primary ip-passkey-btn" id="ip-passkey-add"
                                data-webauthn="register" data-status="ip-webauthn-status"
                                data-name-input="#passkey_name"
                                data-busy="<?= esc(trans('passkey_busy', '', 'Attendi la richiesta sul dispositivo…'), 'attr') ?>">
                            <?= $passkeyMark ?>
                            <?= trans('passkey_register', '', 'Registra una passkey') ?>
                        </button>
                    </div>
                    <p class="ip-webauthn-status" id="ip-webauthn-status" role="status" aria-live="polite"></p>
                </form>
            </div>
        </section>
    </div>
</div>

<script>
    /* Copia della chiave segreta: niente plugin, clipboard API con fallback
       alla selezione del testo. Feedback visivo sull'icona per un secondo e
       mezzo, senza tocchi — il pulsante comunica "fatto" cambiando simbolo. */
    (function () {
        var btn = document.querySelector('.ip-copy-btn');
        if (!btn || !navigator.clipboard) { return; }
        var target = document.querySelector(btn.dataset.copyTarget);
        btn.addEventListener('click', function () {
            navigator.clipboard.writeText(target.textContent).then(function () {
                var icon = btn.querySelector('.fa');
                icon.classList.replace('fa-paste', 'fa-check');
                var original = btn.title;
                btn.title = btn.dataset.copyOk || original;
                setTimeout(function () {
                    icon.classList.replace('fa-check', 'fa-paste');
                    btn.title = original;
                }, 1500);
            });
        });
    })();

    /* Codici di recupero: testo semplice, un codice per riga, con data e
       intestazione per riconoscere il file tra sei mesi. */
    (function () {
        var list = document.getElementById('ip-backup-codes');
        if (!list) { return; }
        var codes = Array.prototype.map.call(list.querySelectorAll('[data-code]'), function (li) { return li.dataset.code; });
        var dl = document.getElementById('ip-backup-download');
        var asText = function () {
            return dl.dataset.header + '\n' + new Date().toLocaleString() + '\n\n' +
                codes.map(function (c, i) { return (i + 1 < 10 ? ' ' : '') + (i + 1) + '. ' + c; }).join('\n') + '\n';
        };
        dl.addEventListener('click', function () {
            var url = URL.createObjectURL(new Blob([asText()], {type: 'text/plain;charset=utf-8'}));
            var a = document.createElement('a');
            a.href = url; a.download = dl.dataset.filename;
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        });
        var cp = document.getElementById('ip-backup-copy');
        if (!navigator.clipboard) { cp.hidden = true; return; }
        cp.addEventListener('click', function () {
            navigator.clipboard.writeText(codes.join('\n')).then(function () {
                var label = cp.querySelector('span'), icon = cp.querySelector('.fa'), orig = label.textContent;
                label.textContent = cp.dataset.copyOk; icon.classList.replace('fa-clipboard', 'fa-check');
                setTimeout(function () { label.textContent = orig; icon.classList.replace('fa-check', 'fa-clipboard'); }, 1500);
            });
        });
    })();
</script>

<script src="<?php _core_asset('js/webauthn.js'); ?>"></script>
