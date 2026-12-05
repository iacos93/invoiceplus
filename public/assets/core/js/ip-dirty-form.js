/* -----------------------------------------------------------------------------
   Guardia sulle modifiche non salvate (form lunghi)
   -----------------------------------------------------------------------------
   La scheda azienda è alta più di due schermate e si compila in punti
   distanti: chi ha cambiato tre campi e clicca una voce del menu perdeva
   tutto senza un avviso, perché la navigazione parziale sostituisce solo
   #main-content e nessun unload segnala l'uscita. Il blocco delle righe
   documento lo faceva già (ip-doc-items.js) con una modale; qui la stessa
   cosa, agganciata però al form invece che alle righe del documento, così
   vale per qualunque scheda lunga: basta `data-dirty-guard` sul <form> e le
   quattro etichette (data-leave-title/body/ok/cancel), che restano nel
   markup dove si traducono.

   Tre strade portano via dalla pagina e vanno coperte tutte e tre: il clic
   su un link interno, il bottone «Annulla» (che non è un link: porta un
   history.back() scritto inline) e il ritorno indietro del browser. Ognuna
   arriva senza unload, quindi l'avviso del browser non scatterebbe.
   -------------------------------------------------------------------------- */
(function () {
    'use strict';

    var MODAL_ID = 'ip-confirm-modal';

    function label(form, key, fallback) {
        return form.dataset[key] || fallback;
    }

    /* Impronta dei valori del form: si confronta con quella iniziale invece di
       ascoltare i singoli eventi. Le tendine che si inizializzano riscrivono il
       valore della <select> e fanno partire un change senza che nessuno abbia
       toccato niente: con un contatore di eventi la scheda risultava modificata
       appena aperta, con il confronto no. */
    function snapshot(form) {
        var parts = [];

        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || el.disabled) { return; }
            if (el.type === 'submit' || el.type === 'button' || el.type === 'reset') { return; }

            if (el.type === 'file') {
                // Un logo scelto e non ancora salvato è una modifica come le
                // altre: il valore del campo non si può leggere, il numero di
                // file sì.
                parts.push(el.name + '=' + (el.files ? el.files.length : 0));
            } else if (el.type === 'checkbox' || el.type === 'radio') {
                parts.push(el.name + '=' + (el.checked ? '1' : '0'));
            } else if (el.options && el.multiple) {
                var scelte = [];
                Array.prototype.forEach.call(el.options, function (option) {
                    if (option.selected) { scelte.push(option.value); }
                });
                parts.push(el.name + '=' + scelte.join(','));
            } else {
                parts.push(el.name + '=' + el.value);
            }
        });

        return parts.join('\u0000');
    }

    /* Modale di conferma condivisa (#ip-confirm-modal, layout/confirm_modal).
       Se manca — o manca Bootstrap — si esce senza chiedere: meglio perdere le
       modifiche che restare bloccati nella pagina. */
    function ask(form, onLeave, onCancel) {
        var modalEl = document.getElementById(MODAL_ID);
        var ok      = document.getElementById('ip-confirm-ok');

        if (!modalEl || !ok || !window.bootstrap || !bootstrap.Modal) {
            onLeave();
            return;
        }

        var title   = document.getElementById('ip-confirm-modal-title');
        var body    = document.getElementById('ip-confirm-modal-body');
        var cancel  = document.getElementById('ip-confirm-cancel');
        var modal   = bootstrap.Modal.getOrCreateInstance(modalEl);
        var okLabel = ok.querySelector('.ip-confirm-ok-label');

        title.textContent  = label(form, 'leaveTitle', 'Uscire senza salvare?');
        body.textContent   = label(form, 'leaveBody', '');
        cancel.textContent = label(form, 'leaveCancel', 'Annulla');
        if (okLabel) { okLabel.textContent = label(form, 'leaveOk', 'Esci senza salvare'); }

        var leaving = false;

        function onOk() {
            leaving = true;
            cleanup();
            modal.hide();
            onLeave();
        }

        // Chiusura per Esc o «Continua a modificare»: il gestore va tolto qui,
        // altrimenti il clic successivo navigherebbe due volte.
        function onHidden() {
            if (leaving) { return; }
            cleanup();
            if (typeof onCancel === 'function') { onCancel(); }
        }

        function cleanup() {
            ok.removeEventListener('click', onOk);
            modalEl.removeEventListener('hidden.bs.modal', onHidden);
        }

        ok.addEventListener('click', onOk);
        modalEl.addEventListener('hidden.bs.modal', onHidden);
        modal.show();
    }

    function guard(form) {
        if (form.dataset.dirtyGuardReady === '1') { return; }
        form.dataset.dirtyGuardReady = '1';

        var entryUrl = window.location.href;
        var initial  = null;
        var dirty    = false;
        var pending  = null;

        // L'impronta si prende dopo che i componenti hanno finito di
        // inizializzarsi: le loro riscritture non sono modifiche.
        function remember() {
            initial = snapshot(form);
        }

        if (window.requestAnimationFrame) {
            requestAnimationFrame(remember);
        } else {
            remember();
        }

        function refresh() {
            if (initial !== null) { dirty = snapshot(form) !== initial; }
        }

        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        form.addEventListener('submit', function () {
            // Il form parte: quello che contiene è la nuova base, altrimenti
            // ipNavigate — che richiama ipBeforeNavigate — vedrebbe ancora la
            // differenza e chiederebbe conferma sopra la richiesta di salvataggio.
            initial = snapshot(form);
            dirty   = false;
        });

        // ipOn lega i listener di pagina al signal che la navigazione parziale
        // annulla: senza, dopo aver lasciato la scheda il gestore del clic
        // resterebbe attaccato al documento di un'altra pagina.
        ipOn(document, 'click', function (event) {
            refresh();
            if (!dirty || event.defaultPrevented || event.button !== 0) { return; }
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }

            var target = event.target;

            // «Annulla» è un <button> con history.back() inline: non passa
            // dalla navigazione parziale come un link, e senza fermarlo qui
            // tornerebbe indietro scavalcando la domanda.
            var cancel = target.closest ? target.closest('#btn-cancel') : null;
            if (cancel) {
                event.preventDefault();
                event.stopImmediatePropagation();
                ask(form, function () {
                    dirty   = false;
                    pending = null;
                    window.history.back();
                });
                return;
            }

            var link = target.closest ? target.closest('a[href]') : null;
            if (!link || link.target || link.hasAttribute('download')) { return; }

            var href = link.getAttribute('href');
            if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) { return; }
            if (window.ipIsDownloadUrl && window.ipIsDownloadUrl(link.href)) { return; }

            event.preventDefault();
            pending = link.href;
            ask(form, function () { leave(link.href); }, function () { pending = null; });
        }, true);

        // Il ritorno indietro arriva qui con l'indirizzo di destinazione già
        // nella barra degli indirizzi (popstate): si ricorda per poterlo
        // raggiungere dopo la conferma. Per la ricerca della testata e gli
        // altri casi l'indirizzo è ancora quello della scheda.
        window.ipBeforeNavigate = function () {
            refresh();
            if (!dirty) { return; }

            if (window.location.href !== entryUrl) {
                pending = window.location.href;
            }

            ask(form, function () { leave(pending || entryUrl); }, function () { pending = null; });
            return false;
        };

        ipOn(window, 'beforeunload', function (event) {
            refresh();
            if (!dirty) { return; }
            event.preventDefault();
            event.returnValue = '';
        });

        function leave(url) {
            // Idem qui: ipNavigate richiama ipBeforeNavigate, che ricalcola
            // «sporco» dai valori. Senza aggiornare l'impronta si riaprirebbe
            // la stessa domanda appena confermata.
            initial = snapshot(form);
            dirty   = false;
            pending = null;

            if (typeof window.ipNavigate === 'function') {
                window.ipNavigate(url);
            } else {
                window.location.href = url;
            }
        }
    }

    function init() {
        document.querySelectorAll('form[data-dirty-guard]').forEach(guard);
    }

    // Lo script del bundle gira anche per le pagine montate dopo: con la
    // navigazione parziale il DOMContentLoaded non torna.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    document.addEventListener('ip:page-ready', init);
})();
