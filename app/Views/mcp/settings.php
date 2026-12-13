<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
/**
 * Configurazione dell'integrazione MCP.
 *
 * Pagina dedicata (fuori da Impostazioni): la chiave del server /mcp e' il
 * segreto che gli agenti AI esterni usano come bearer token, e l'azienda
 * selezionata fissa il perimetro dei dati su cui possono operare. Il form e'
 * volutamente minimale: la chiave si rigenera via ajax, l'URL deriva da
 * site_url('mcp'), resta solo l'azienda da scegliere.
 *
 * Ottimizzazioni UI rispetto all'originale:
 *  - badge di stato live dell'endpoint (attivo / non configurato);
 *  - snippet di configurazione client gia' pronto da copiare;
 *  - conferma prima di rigenerare la chiave (azione distruttiva);
 *  - feedback toast alla copia dell'endpoint;
 *  - copia della chiave: il valore memorizzato non sta nella pagina, quindi il
 *    pulsante lo chiede al server (mcp/ajax/reveal_key) e lo mostra nel campo
 *    prima di copiarlo; senza questo la copia non copiava niente.
 */

$this->setVar('pageTitle', trans('mcp_settings', '', 'Integrazione MCP'));

// La chiave è write-only: il valore memorizzato è il ciphertext e serve solo
// a sapere se l'integrazione è configurata, non va mai stampato. Il campo
// parte vuoto e si riempie solo con la risposta di mcp/ajax/get_key.
// La chiave può stare anche fuori dal database (mcp.key in .env): conta quella,
// perché è quella che il server /mcp confronta. Lo stato mostrato deve dire la
// verità in entrambi i casi, altrimenti un'installazione con la chiave in .env
// sembrerebbe non configurata.
$mcpCompanyId = (string) get_setting('mcp_company_id', '0');
$mcpActive    = mcp_key_configured();
$mcpUrl       = site_url('mcp');
?>

<form method="post" action="<?= site_url('mcp/settings') ?>" id="form-mcp-settings">

    <?= csrf_field() ?>

    <?= $this->include('layout/headerbar', [
        'title'   => trans('mcp_settings', '', 'Integrazione MCP'),
        'actions' => header_actions(['hide_cancel_button' => true]),
    ]) ?>

    <div id="content">
        <div class="ip-form-pane">
            <div class="ip-account-layout ip-account-layout--wide">

                <div class="ip-account-layout__main">

                    <!-- Stato dell'endpoint: dà subito conferma che l'integrazione è operativa. -->
                    <div class="ip-mcp-status alert <?= $mcpActive ? 'alert-success' : 'alert-warning' ?> d-flex align-items-center mb-3" role="status">
                        <span class="badge ip-status text-bg-<?= $mcpActive ? 'success' : 'warning' ?> me-2">
                            <?= $mcpActive ? trans('mcp_active') : trans('mcp_inactive') ?>
                        </span>
                        <span class="ip-mcp-status__text">
                            <?= $mcpActive ? trans('mcp_status_active_help') : trans('mcp_status_inactive_help') ?>
                        </span>
                    </div>

                    <section class="ip-doc-section">
                        <div class="ip-doc-section__head">
                            <span class="ip-doc-step">1</span>
                            <h2 class="ip-doc-section__title"><?= trans('mcp_key') ?></h2>
                        </div>
                        <div class="ip-doc-section__body">
                            <div class="ip-doc-grid">
                                <?= $this->include('mcp/_key_field') ?>

                                <div class="ip-doc-field">
                                    <label class="ip-doc-label" for="mcp_company_id">
                                        <?= trans('mcp_company') ?>
                                    </label>
                                    <select name="mcp_company_id" id="mcp_company_id" class="form-control simple-select">
                                        <option value="0" <?= check_select($mcpCompanyId, '0') ?>>
                                            <?= trans('mcp_company_default', '', 'Predefinita') ?>
                                        </option>
                                        <?php foreach ($companies as $company): ?>
                                            <option value="<?= (int) $company['company_id'] ?>"
                                                <?= check_select($mcpCompanyId, (string) $company['company_id']) ?>>
                                                <?= esc($company['company_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="ip-doc-section">
                        <div class="ip-doc-section__head">
                            <span class="ip-doc-step">2</span>
                            <h2 class="ip-doc-section__title"><?= trans('mcp_url') ?></h2>
                        </div>
                        <div class="ip-doc-section__body">
                            <div class="ip-doc-grid">
                                <div class="ip-doc-field ip-doc-field--wide">
                                    <label class="ip-doc-label" for="mcp_url">
                                        <?= trans('mcp_url') ?>
                                    </label>
                                    <?php /* ip-secret-group come nel campo della chiave:
                                             l'endpoint è un valore da copiare, non da leggere, e i
                                             due pulsanti Copia della pagina devono avere lo stesso corpo. */ ?>
                                    <div class="input-group ip-secret-group">
                                        <input type="text" id="mcp_url" class="form-control" readonly
                                               value="<?= esc($mcpUrl) ?>">
                                        <button id="btn_copy_mcp_url" type="button" class="btn btn-secondary ip-secret-copy"
                                                data-bs-toggle="tooltip" title="<?= esc(trans('copy', '', 'Copia'), 'attr') ?>"
                                                aria-label="<?= esc(trans('copy', '', 'Copia'), 'attr') ?>">
                                            <i class="fa fa-solid fa-copy" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <p class="ip-field-help"><?= trans('mcp_help') ?></p>
                                </div>
                            </div>

                            <div class="ip-doc-field ip-doc-field--wide mt-2">
                                <label class="ip-doc-label">
                                    <?= trans('mcp_client_config') ?>
                                </label>
                                <p class="ip-field-help"><?= trans('mcp_client_config_help') ?></p>
                                <pre class="ip-mcp-snippet"><code>{
  "mcpServers": {
    "invoiceplane": {
      "url": "<?= esc($mcpUrl) ?>",
      "headers": {
        "Authorization": "Bearer LA_TUA_CHIAVE"
      }
    }
  }
}</code></pre>
                            </div>
                        </div>
                    </section>

                </div>

            </div>
        </div>
    </div>

</form>

<script>
    ipReady(function () {
        var tokenName   = '<?= csrf_token() ?>';
        var tokenInput  = document.querySelector('input[name="' + tokenName + '"]');
        var tokenField  = document.getElementById('mcp_key');
        var generateBtn = document.getElementById('btn_generate_mcp_key');
        var copyKeyBtn  = document.getElementById('btn_copy_mcp_key');
        var copyBtn     = document.getElementById('btn_copy_mcp_url');
        var urlInput    = document.getElementById('mcp_url');
        var revealUrl   = '<?= site_url('mcp/ajax/reveal_key') ?>';

        // Toast volante: riusa il container e lo stile dei flashdata (layout/alerts.php).
        function showToast(message, variant) {
            variant = variant || 'success';
            var icons = {
                success: 'check-circle',
                info: 'circle-info',
                warning: 'circle-exclamation',
                danger: 'triangle-exclamation'
            };
            var container = document.getElementById('ip-toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'ip-toast-container';
                container.className = 'ip-toast-container';
                container.setAttribute('aria-live', 'polite');
                container.setAttribute('aria-atomic', 'true');
                document.body.appendChild(container);
            }
            var el = document.createElement('div');
            el.className = 'toast fade ip-toast ip-toast--' + variant;
            el.setAttribute('role', 'alert');
            el.setAttribute('aria-live', 'assertive');
            el.setAttribute('aria-atomic', 'true');
            el.setAttribute('data-bs-delay', '3000');

            var body = document.createElement('div');
            body.className = 'toast-body';

            var icon = document.createElement('i');
            icon.className = 'fa fa-solid fa-' + (icons[variant] || icons.success) + ' ip-toast-icon';
            icon.setAttribute('aria-hidden', 'true');

            var text = document.createElement('div');
            text.className = 'ip-toast-message';
            // textContent, non innerHTML: i messaggi non devono interpretare
            // markup e la chiave non deve mai passare dal DOM come HTML.
            text.textContent = message;

            body.appendChild(icon);
            body.appendChild(text);
            el.appendChild(body);
            container.appendChild(el);

            if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
                var t = new bootstrap.Toast(el, {delay: 3000});
                t.show();
                el.addEventListener('hidden.bs.toast', function () { el.remove(); });
            }
        }

        // Copia negli appunti con fallback al comando del browser: se l'API
        // Clipboard è negata (documento non a fuoco, pannello incorporato,
        // http) il campo è comunque selezionato e document.execCommand('copy')
        // recupera il caso più comune — in Chromium copia anche quando
        // writeText risponde «Document is not focused».
        function copyText(value, onSuccess, onFailure) {
            function fallback() {
                var copied = false;
                try {
                    copied = document.execCommand('copy');
                } catch (e) {
                    copied = false;
                }
                if (copied) {
                    onSuccess();
                } else {
                    onFailure();
                }
            }

            // Fuori da un contesto sicuro writeText è garantito negato: si va
            // dritti al comando sincrono invece di attendere un rifiuto.
            if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(onSuccess, fallback);
                return;
            }
            fallback();
        }

        // POST che si aspetta JSON. Una sessione scaduta o un token CSRF
        // consumato da un'altra scheda non arrivano come errore: il filtro
        // rimanda alla pagina (303) e qui si scarica il suo HTML, che r.json()
        // non riesce a leggere. L'errore resta marcato, perché è l'unico caso
        // che si può riprovare da soli.
        function postOnce(url) {
            var fd = new FormData();
            fd.append(tokenName, tokenInput.value);

            return fetch(url, {method: 'POST', body: fd})
                .then(function (r) {
                    var type = r.headers.get('content-type') || '';
                    if (!r.ok || type.indexOf('application/json') === -1) {
                        var err = new Error('risposta non JSON: ' + r.status);
                        err.nonJson = true;
                        throw err;
                    }

                    return r.json();
                })
                .then(function (data) {
                    // CSRF monouso: il token va rinnovato anche quando la
                    // chiave non c'è, altrimenti il clic successivo è già
                    // destinato a fallire.
                    if (data && data.token) {
                        tokenInput.value = data.token;
                    }

                    return data;
                });
        }

        // Il token CSRF è monouso e vive in un cookie: se un'altra scheda — o
        // una richiesta partita mentre questa pagina era in secondo piano — lo
        // ha già consumato, il POST non torna JSON ma il rimando alla pagina.
        // In produzione succedeva davvero: una get_key ha risposto 303 e la
        // chiave non è mai arrivata. Invece di lasciare l'utente a ricaricare,
        // qui si rilegge la pagina, si prende il token nuovo e si riprova una
        // volta sola (un secondo giro con lo stesso esito sarebbe un ciclo).
        function postJson(url) {
            return postOnce(url).catch(function (e) {
                if (!e || !e.nonJson) {
                    throw e;
                }

                return fetch(window.location.href, {cache: 'no-store', credentials: 'same-origin'})
                    .then(function (r) { return r.text(); })
                    .then(function (html) {
                        var page  = new DOMParser().parseFromString(html, 'text/html');
                        var field = page.querySelector('input[name="' + tokenName + '"]');

                        // Sessione scaduta: la pagina riletta è il login. Ha
                        // anche lui un token CSRF, quindi si controlla che sia
                        // davvero questa pagina (#mcp_key) e non un altro
                        // form: lì ricaricare non serve, serve rientrare.
                        if (!field || !field.value || !page.querySelector('#mcp_key')) {
                            throw e;
                        }
                        tokenInput.value = field.value;

                        return postOnce(url);
                    });
            });
        }

        // Lo snippet client segue la chiave mostrata nel campo: se resta il
        // segnaposto, chi lo copia incolla una configurazione che non funziona.
        function setSnippetKey(key) {
            var snippet = document.querySelector('.ip-mcp-snippet code');
            if (snippet) {
                // textContent: la chiave non deve mai passare da innerHTML.
                snippet.textContent = snippet.textContent.replace(
                    /Bearer .*$/m,
                    function () { return 'Bearer ' + key; }
                );
            }
        }

        // La chiave memorizzata non sta nell'HTML: il server la manda solo a
        // chi la chiede dalla pagina, e solo dietro sessione amministrativa.
        // Senza questo il pulsante Copia non aveva niente da copiare.
        function revealKey() {
            return postJson(revealUrl).then(function (data) {
                if (!data || !data.key) {
                    return null;
                }
                tokenField.value = data.key;
                tokenField.select();
                setSnippetKey(data.key);

                return data.key;
            });
        }

        // Come nelle Impostazioni: per un attimo l'icona diventa una spunta,
        // così la copia si vede anche senza leggere il toast.
        function flashCopied(btn) {
            if (!btn) {
                return;
            }
            btn.classList.add('is-copied');
            setTimeout(function () { btn.classList.remove('is-copied'); }, 1500);
        }

        function copyKeyField() {
            tokenField.select();
            copyText(tokenField.value,
                function () {
                    flashCopied(copyKeyBtn);
                    showToast('<?= esc(trans('mcp_key_copied', '', 'Chiave copiata negli appunti'), 'js') ?>', 'success');
                },
                function () {
                    // La copia è negata (il browser chiede un gesto dell'utente
                    // che qui non c'è più): il campo va lasciato a fuoco e
                    // selezionato, così Ctrl+C funziona subito.
                    tokenField.focus();
                    showToast('<?= esc(trans('mcp_copy_failed', '', 'Copia non riuscita: la chiave è selezionata, premi Ctrl+C'), 'js') ?>', 'warning');
                });
        }

        if (!tokenInput || !tokenField || !generateBtn) {
            return;
        }

        // La conferma (rigenerare invalida subito i client già configurati) la
        // chiede la modale dell'app prima di chiamare questa funzione.
        window.ipMcpRegenerateKey = function () {
            postJson('<?= site_url('mcp/ajax/get_key') ?>')
                .then(function (data) {
                    if (!data || !data.key) {
                        // Il server può rifiutare la rigenerazione quando la
                        // chiave viene da .env: il messaggio dice dove cambiarla.
                        showToast(
                            (data && data.message) || '<?= esc(trans('mcp_key_generate_failed', '', 'Generazione non riuscita: ricarica la pagina e riprova'), 'js') ?>',
                            'warning'
                        );

                        return;
                    }
                    // Il server salva già la chiave cifrata e non la rimanda
                    // nell'HTML: questa è l'unica occasione per vederla in
                    // chiaro. La si mette nel campo, la si seleziona e la si copia.
                    tokenField.value = data.key;
                    tokenField.select();
                    setSnippetKey(data.key);
                    copyKeyField();
                }, function () {
                    // Sessione scaduta o CSRF consumato: senza questo il
                    // pulsante non dava alcun segno e sembrava rotto.
                    showToast('<?= esc(trans('mcp_key_generate_failed', '', 'Generazione non riuscita: ricarica la pagina e riprova'), 'js') ?>', 'warning');
                });
        };

        if (copyKeyBtn) {
            copyKeyBtn.addEventListener('click', function () {
                // Campo già pieno (chiave appena generata o appena rivelata):
                // si copia e basta.
                if (tokenField.value) {
                    copyKeyField();

                    return;
                }

                // Campo vuoto: la chiave si chiede al server, si mostra nel
                // campo e si copia. Prima qui non si copiava niente e l'unica
                // via era rigenerarla, sconnetttendo i client configurati.
                copyKeyBtn.disabled = true;
                revealKey().then(function (key) {
                    copyKeyBtn.disabled = false;
                    if (!key) {
                        showToast('<?= esc(trans('mcp_key_not_generated', '', 'Nessuna chiave configurata: generala prima di copiarla'), 'js') ?>', 'warning');

                        return;
                    }
                    copyKeyField();
                }, function () {
                    copyKeyBtn.disabled = false;
                    // La chiave non è mai arrivata: il campo è vuoto, dire che
                    // è selezionata mandava a premere Ctrl+C su niente.
                    showToast('<?= esc(trans('mcp_key_reveal_failed', '', 'Impossibile leggere la chiave: ricarica la pagina e riprova'), 'js') ?>', 'warning');
                });
            });
        }

        if (copyBtn && urlInput) {
            copyBtn.addEventListener('click', function () {
                urlInput.select();
                copyText(urlInput.value,
                    function () {
                        flashCopied(copyBtn);
                        showToast('<?= esc(trans('mcp_copied'), 'js') ?>', 'success');
                    },
                    function () {
                        showToast('<?= esc(trans('mcp_url_copy_failed', '', 'Copia non riuscita: l\'endpoint è selezionato, premi Ctrl+C'), 'js') ?>', 'warning');
                    });
            });
        }
    });
</script>

<?= $this->endSection() ?>
