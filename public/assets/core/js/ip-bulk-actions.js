/*
 * Selezione multipla nelle liste documenti.
 *
 * La barra delle azioni compare solo quando c'è almeno una riga selezionata:
 * a riposo non occupa spazio e non offre comandi che non si possono usare.
 *
 * Il JavaScript qui fa solo tre cose — casella "tutte", conteggio, e
 * abilitazione della barra. Gli id viaggiano nel POST perché le caselle
 * dichiarano form="ip-bulk-form" nel markup: se questo script non parte, la
 * selezione funziona comunque (barra sempre visibile, invio corretto), si
 * perde solo il conteggio. Nessuna raccolta di id via JS, nessuna richiesta
 * asincrona.
 */
(function () {
    "use strict";

    var FORM = "ip-bulk-form";

    var NBSP = "\u00A0";

    function boxes() {
        return Array.prototype.slice.call(document.querySelectorAll(".ip-bulk-check"));
    }

    /*
     * Un importo come lo scrive format_currency() lato server.
     *
     * I separatori, i decimali e la posizione del simbolo sono impostazioni
     * dell'utente, non convenzioni da indovinare: la configurazione arriva in
     * data-currency, quindi qui c'è solo la stessa formattazione applicata a
     * una somma invece che a un valore già noto al server.
     */
    function money(value, cfg) {
        var decimals = parseInt(cfg.decimals, 10) || 0;
        var fixed    = Math.abs(value).toFixed(decimals);
        var parts    = fixed.split(".");
        var whole    = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, cfg.thousands || "");
        var out      = decimals > 0 && parts[1] !== undefined
            ? whole + (cfg.decimal || "") + parts[1]
            : whole;

        if (value < 0) {
            out = "-" + out;
        }

        var symbol = cfg.symbol || "";

        switch (cfg.placement) {
            case "before":      return symbol + out;
            case "beforespace": return symbol + NBSP + out;
            case "after":       return out + symbol;
            default:            return out + NBSP + symbol;
        }
    }

    /*
     * «Tutte le righe filtrate».
     *
     * Le caselle conoscono una pagina; quando l'elenco filtrato è più lungo,
     * la barra può agire su tutto — ma solo dicendolo. I numeri arrivano dal
     * server (totale filtrato e righe in pagina) e i testi dalle lingue: qui
     * non si contano righe né si inventano frasi.
     */
    function scopeBox() {
        return document.getElementById("ip-bulk-scope");
    }

    function scopeInput() {
        return document.getElementById("ip-bulk-scope-input");
    }

    function scopeAll() {
        var input = scopeInput();
        return !!(input && input.value === "all");
    }

    function toPage() {
        var input = scopeInput();
        if (input && input.value !== "page") { input.value = "page"; }
    }

    function scopeData() {
        var box = scopeBox();
        if (!box) { return null; }

        var total = parseInt(box.getAttribute("data-total"), 10) || 0;
        var page  = parseInt(box.getAttribute("data-page"), 10) || 0;

        return {
            total: total,
            page: page,
            fuori: Math.max(0, total - page),
            labelAll: box.getAttribute("data-template-all") || "%d",
            labelOutside: box.getAttribute("data-template-outside") || "%d",
            labelPage: box.getAttribute("data-template-page") || "",
            confirm: box.getAttribute("data-template-confirm") || ""
        };
    }

    /* Riempie i segnaposto nell'ordine: un %d o %s per ogni valore. */
    function fill(template, values) {
        var out = template;

        values.forEach(function (value) {
            out = out.replace(/%[ds]/, String(value));
        });

        return out;
    }

    /*
     * Lo stato «tutte» si vede in tre punti: l'etichetta del comando, la nota
     * con quante righe restano fuori e la conferma delle azioni, che su 133
     * righe non può chiedere delle 25 spuntate. Il testo originale di ogni
     * conferma si conserva in data-confirm-base: riscriverlo sopra senza
     * memoria lo allungherebbe a ogni giro.
     */
    function paintScope() {
        var data  = scopeData();
        var input = scopeInput();
        var box   = scopeBox();

        if (!data || !input || !box) { return; }

        var all    = input.value === "all";
        var toggle = box.querySelector("#ip-bulk-scope-toggle");
        var note   = box.querySelector("#ip-bulk-scope-note");

        box.hidden = false;

        if (toggle) {
            toggle.textContent = all ? data.labelPage : fill(data.labelAll, [data.total]);
            toggle.setAttribute("aria-pressed", all ? "true" : "false");
        }

        if (note) {
            note.hidden = !all;
            note.textContent = all ? fill(data.labelOutside, [data.fuori]) : "";
        }

        document.querySelectorAll("#ip-bulk-form [data-confirm-body]").forEach(function (el) {
            if (!el.hasAttribute("data-confirm-base")) {
                el.setAttribute("data-confirm-base", el.getAttribute("data-confirm-body") || "");
            }

            var base = el.getAttribute("data-confirm-base");

            el.setAttribute(
                "data-confirm-body",
                all ? base + " " + fill(data.confirm, [data.total, data.fuori]) : base
            );
        });
    }

    function sync() {
        var all     = boxes();
        var checked = all.filter(function (c) { return c.checked; });
        var bar     = document.getElementById("ip-bulk-bar");
        var count   = document.getElementById("ip-bulk-count");
        var master  = document.getElementById("ip-bulk-all");
        // In «tutte» i numeri sono quelli dell'elenco filtrato: le caselle, da
        // sole, conoscono solo la pagina mostrata.
        var allScope = scopeAll() ? scopeData() : null;

        if (bar) {
            bar.hidden = checked.length === 0;
            // La barra flotta sopra il fondo pagina: finché è visibile il
            // contenuto si allunga della sua altezza (--ip-bulk-bar-h, letta
            // da custom.css su body.ip-bulk-active) così pager e ultima riga
            // restano raggiungibili invece che coperti. L'altezza va misurata:
            // i bottoni vanno a capo e la barra non ha un'altezza fissa.
            document.body.classList.toggle("ip-bulk-active", checked.length > 0);
            if (checked.length > 0) {
                document.documentElement.style.setProperty("--ip-bulk-bar-h", bar.offsetHeight + "px");
            }
        }

        if (count) {
            // Il testo completo sta nel markup tradotto (data-template) così
            // la stringa resta nei file di lingua e non qui dentro.
            var tpl  = count.getAttribute("data-template") || "%s";
            var next = tpl.replace("%s", String(allScope ? allScope.total : checked.length));

            // Si scrive solo se cambia davvero. Scrivere textContent sostituisce
            // il nodo di testo, cioè è una mutazione childList: con l'observer
            // qui sotto agganciato, una riscrittura incondizionata si
            // richiamava da sola a ogni giro e bloccava la pagina.
            if (count.textContent !== next) {
                count.textContent = next;
            }
        }

        var total = document.getElementById("ip-bulk-total");

        if (total) {
            var cfg = {};

            try {
                cfg = JSON.parse(total.getAttribute("data-currency") || "{}") || {};
            } catch (e) {
                cfg = {};
            }

            var sum   = 0;
            var due   = 0;
            var hasAmount = false;
            var residuale = false;

            checked.forEach(function (c) {
                if (c.dataset.amount !== undefined) {
                    sum += parseFloat(c.dataset.amount) || 0;
                    hasAmount = true;
                }

                // Solo le fatture portano il residuo: le altre liste non hanno
                // un «da incassare» e non devono mostrare una riga in più.
                if (c.dataset.balance !== undefined) {
                    due += parseFloat(c.dataset.balance) || 0;
                    residuale = true;
                }
            });

            var text = "";

            if (hasAmount) {
                text = (total.getAttribute("data-template-total") || "%s").replace("%s", money(sum, cfg));

                if (residuale) {
                    text += " \u00B7 " + (total.getAttribute("data-template-balance") || "%s").replace("%s", money(due, cfg));
                }
            }

            // Come per il conteggio: scrivere textContent sostituisce il nodo di
            // testo, quindi solo quando il testo cambia davvero.
            if (total.textContent !== text) {
                total.textContent = text;
            }

            // In «tutte» la somma delle caselle sarebbe quella della sola
            // pagina: meglio niente che una cifra sbagliata da leggere come
            // l'importo dell'intera selezione.
            total.hidden = text === "" || allScope !== null;
        }

        if (master) {
            master.checked = all.length > 0 && checked.length === all.length;
            // Selezione parziale: lo stato indeterminato è l'unico modo per
            // dire "alcune sì, altre no" senza mentire in nessuna direzione.
            master.indeterminate = checked.length > 0 && checked.length < all.length;
        }

        paintScope();
    }

    function init(root) {
        root = root || document;

        var master = root.querySelector("#ip-bulk-all");
        if (master && !master.dataset.ipReady) {
            master.dataset.ipReady = "1";
            master.addEventListener("change", function () {
                toPage();
                boxes().forEach(function (c) { c.checked = master.checked; });
                sync();
            });
        }

        root.querySelectorAll(".ip-bulk-check").forEach(function (c) {
            if (c.dataset.ipReady) { return; }
            c.dataset.ipReady = "1";
            if (!c.getAttribute("form")) { c.setAttribute("form", FORM); }
            c.addEventListener("change", function () {
                // Togliendo una riga la selezione non è più «tutte»: tornare
                // alla pagina è l'unica lettura onesta di quel clic.
                toPage();
                sync();
            });
        });

        var toggle = root.querySelector("#ip-bulk-scope-toggle");
        if (toggle && !toggle.dataset.ipReady) {
            toggle.dataset.ipReady = "1";
            toggle.addEventListener("click", function () {
                var input = scopeInput();
                if (!input) { return; }

                var everything = input.value !== "all";
                input.value = everything ? "all" : "page";

                // Le caselle restano spuntate: sono la pagina, e la barra si
                // regge su almeno una selezione.
                if (everything) {
                    boxes().forEach(function (c) { c.checked = true; });
                }

                sync();
            });
        }

        var clear = root.querySelector("#ip-bulk-clear");
        if (clear && !clear.dataset.ipReady) {
            clear.dataset.ipReady = "1";
            clear.addEventListener("click", function () {
                toPage();
                boxes().forEach(function (c) { c.checked = false; });
                sync();
            });
        }

        sync();
    }

    var observedResults = null;

    function observeResults() {
        var results = document.getElementById("filter_results") || document.querySelector(".ip-table-card");
        if (!window.MutationObserver || !results || results === observedResults) { return; }
        observedResults = results;

        // Le righe filtrate dalla ricerca live vengono ridisegnate: le nuove
        // caselle vanno agganciate, e il conteggio rifatto perché la
        // selezione precedente può essere sparita dal DOM.
        //
        // L'observer guarda il contenitore dei risultati, non tutto il body:
        // deve reagire alle righe ridisegnate, non a ogni pannello che un
        // altro componente monta da qualche parte nella pagina.
        new MutationObserver(function (mutations) {
            var dirty = false;
            mutations.forEach(function (m) {
                if (m.addedNodes && m.addedNodes.length) { dirty = true; }
            });
            if (dirty) { init(document); }
        }).observe(results, { childList: true, subtree: true });
    }

    function boot() {
        if (!document.getElementById(FORM)) { return; }
        init(document);
        observeResults();
    }

    document.addEventListener("DOMContentLoaded", function () {
        boot();

        // Al ridimensionamento i bottoni ri-wrappano: l'altezza pubblicata
        // va riallineata, ma solo mentre la barra è effettivamente visibile.
        window.addEventListener("resize", function () {
            var bar = document.getElementById("ip-bulk-bar");
            if (bar && !bar.hidden) {
                document.documentElement.style.setProperty("--ip-bulk-bar-h", bar.offsetHeight + "px");
            }
        });
    });

    // Le liste rimontate dalla navigazione parziale hanno caselle nuove.
    document.addEventListener("ip:page-ready", boot);
})();
