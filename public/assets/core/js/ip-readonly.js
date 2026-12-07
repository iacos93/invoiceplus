/*
 * Account «Consultazione»: toglie dalla pagina i comandi di scrittura che il
 * server rifiuterebbe comunque (ReadOnlyPolicy, filtro d'accesso).
 *
 * Il rifiuto vero è del server: qui si nasconde soltanto, perché un pulsante
 * «Nuovo» che porta a un messaggio di rifiuto è una domanda inutile. La regola
 * arriva già in forma di dati nell'attributo data-access di <html>; senza
 * l'attributo (amministratori, portale) questo file non fa niente.
 */
(function () {
    'use strict';

    var raw = document.documentElement.getAttribute('data-access');

    if (!raw) {
        return;
    }

    var cfg;

    try {
        cfg = JSON.parse(raw);
    } catch (e) {
        return;
    }

    function relativePath(url) {
        try {
            var p = new URL(url, window.location.href).pathname;
            return (p.indexOf(cfg.base) === 0 ? p.slice(cfg.base.length) : p.replace(/^\//, '')).replace(/\/+$/, '').toLowerCase();
        } catch (e) {
            return '';
        }
    }

    function area(path) {
        var first = path.split('/')[0];

        if (cfg.config.indexOf(first) !== -1) {
            return null;
        }

        return cfg.map[first] || null;
    }

    function writable(path) {
        for (var i = 0; i < cfg.sempre.length; i++) {
            var s = cfg.sempre[i];

            if (path === s || (s.charAt(s.length - 1) === '/' && path.indexOf(s) === 0)) {
                return true;
            }
        }

        var a = area(path);

        return a !== null && cfg.scrivibili.indexOf(a) !== -1;
    }

    // Un link porta a una pagina di modifica quando il percorso ha un segmento
    // «form», «form_create», «create», «new», «delete», «edit», «copy», «from», «mailer» o
    // «import»: lo stesso criterio con cui sono scritte le rotte. «import»
    // esatto, non per prefisso: «imports_exports» è una pagina di lettura.
    function isWriteLink(path) {
        return /(^|\/)(form[a-z_]*|create[a-z_]*|new|delete[a-z_]*|edit|copy[a-z_]*|from|mailer|import)(\/|$)/.test(path);
    }

    function prune(root) {
        var scope = root && root.querySelectorAll ? root : document;

        scope.querySelectorAll('form[method="post" i], form[method="POST"]').forEach(function (form) {
            if (!writable(relativePath(form.getAttribute('action') || window.location.href))) {
                form.hidden = true;

                if (form.id) {
                    document.querySelectorAll('[form="' + form.id + '"]').forEach(function (b) { b.hidden = true; });
                }
            }
        });

        scope.querySelectorAll('a[href]').forEach(function (a) {
            var path = relativePath(a.getAttribute('href'));

            if (isWriteLink(path) && !writable(path)) {
                a.hidden = true;
            }
        });
    }

    prune(document);
    document.addEventListener('ip:page-ready', function () { prune(document); });
})();
