/*
 * Service worker di Invoice+ (PWA).
 *
 * Fa due sole cose, di proposito:
 *
 *  1. tiene in cache i file statici di /assets (CSS, JS, caratteri, immagini),
 *     così l'app installata si apre subito anche con rete lenta;
 *  2. quando la rete manca del tutto mostra offline.html al posto della
 *     pagina d'errore del browser.
 *
 * NON mette in cache pagine né risposte dell'applicazione. Sono dati fiscali
 * dietro una sessione: una copia in cache resterebbe leggibile dopo il logout,
 * mostrerebbe i documenti di un'azienda a chi ha cambiato azienda, e farebbe
 * vedere importi vecchi come fossero veri. Le pagine passano sempre dalla rete
 * e questo script non le tocca: niente respondWith, il browser fa da solo.
 *
 * Cambiare VERSIONE butta via le cache precedenti alla prossima attivazione.
 *
 * Il browser registra questo file a un indirizzo con ?v=<impronta> e con
 * updateViaCache: 'none' (layout/pwa_head.php): così una copia rimasta in una
 * cache intermedia dell'indirizzo nudo non blocca un aggiornamento, e lo
 * script viene ricontrollato a ogni caricamento invece di essere riusato.
 */
const VERSIONE = 'v6';   // anche offline.html è in cache: cambiarla vuol dire cambiare questa
const CACHE_STATICI = 'invoiceplus-statici-' + VERSIONE;
const BASE = new URL('./', self.location).pathname;   // l'app può stare in una sottocartella
const OFFLINE = BASE + 'offline.html';
// Solo file che non hanno una versione da mettere nell'indirizzo. Gli asset
// stanno fuori: qui l'indirizzo sarebbe quello nudo, e una copia salvata
// all'installazione resterebbe quella di settimane prima (proprio ciò che
// ?v= serve a evitare). Le pagine li chiedono già versionati.
const PRECACHE = [
    OFFLINE,
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_STATICI)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((nomi) => Promise.all(
                nomi.filter((n) => n.startsWith('invoiceplus-') && n !== CACHE_STATICI)
                    .map((n) => caches.delete(n))
            ))
            .then(() => self.clients.claim())
    );
});

// Gli asset hanno ?v=<impronta del contenuto> nell'indirizzo: quando il file
// cambia l'indirizzo cambia. La vecchia versione dello stesso file va tolta, o
// la cache crescerebbe di una copia a ogni aggiornamento.
async function salva(cache, request, response) {
    const url = new URL(request.url);
    const chiavi = await cache.keys();
    await Promise.all(
        chiavi
            .filter((k) => {
                const u = new URL(k.url);
                return u.pathname === url.pathname && u.search !== url.search;
            })
            .map((k) => cache.delete(k))
    );
    await cache.put(request, response);
}

async function statico(request) {
    const cache = await caches.open(CACHE_STATICI);
    const inCache = await cache.match(request);
    const versionato = new URL(request.url).searchParams.has('v');

    // Indirizzo versionato: il contenuto non cambia mai, la cache basta.
    if (inCache && versionato) {
        return inCache;
    }

    // Senza ?v= l'indirizzo non cambia quando il file cambia: si chiede al
    // server, non alla cache HTTP del browser (che per quell'indirizzo può
    // tenere una copia vecchia anche per anni). La copia in cache resta come
    // rete di sicurezza per quando la rete manca. Prima si serviva subito la
    // copia vecchia aggiornandola in sottofondo: bastava una risposta ferma
    // in cache per non uscirne più.
    const rete = fetch(request, { cache: versionato ? 'default' : 'reload' })
        .then((response) => {
            if (response.ok && response.type === 'basic') {
                salva(cache, request, response.clone());
            }
            return response;
        });

    if (!versionato && inCache) {
        return rete.catch(() => inCache);
    }

    return rete;
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname.startsWith(BASE + 'assets/')) {
        event.respondWith(statico(request));
        return;
    }

    // Apertura di una pagina: sempre dalla rete. Solo se la rete non risponde
    // affatto si mostra la pagina "sei offline".
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE))
        );
    }
});
