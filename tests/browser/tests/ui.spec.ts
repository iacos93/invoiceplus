import { expect, test, type Page } from '@playwright/test';

import { login } from './helpers';

/**
 * Le regole di impaginazione di CLAUDE.md, misurate su tutte le pagine.
 *
 * Sono difetti che non producono errori e che nessuno vede finché non apre
 * quella pagina a quella larghezza: una pagina che scorre di lato sul
 * telefono, un pulsante più basso del campo accanto, una tendina di un pixel
 * più corta degli altri campi. Qui si misurano le scatole, non l'aspetto: i
 * contrasti dei due temi restano da guardare a occhio.
 */
const PAGINE = [
    '/dashboard', '/security',
    '/clients/status/active', '/clients/form', '/suppliers/status/active', '/suppliers/form',
    '/quotes/status/all', '/quotes/form_create',
    '/invoices/status/all', '/invoices/form_create', '/invoices/archive', '/invoices/import',
    '/payments', '/payments/form', '/payments/online_logs',
    '/expenses', '/expenses/form', '/expenses/import',
    '/delivery_notes', '/delivery_notes/form',
    '/f24', '/f24/form', '/f24/import', '/riba',
    '/products', '/products/form', '/families', '/families/form', '/units', '/units/form',
    '/tasks/status/all', '/tasks/form', '/projects', '/projects/form',
    '/calendar?vista=elenco', '/calendar?vista=mese', '/reconciliation',
    '/prima_nota', '/prima_nota?account=all', '/finance',
    '/management', '/management/cashflow', '/management/accounts', '/management/budget', '/management/assign',
    '/import/form', '/reports', '/reports/invoice_aging', '/reports/payment_history',
    '/reports/sales_by_client', '/reports/sales_by_year',
    '/settings', '/invoice_groups', '/invoice_groups/form', '/tax_rates', '/tax_rates/form',
    '/fiscal_years', '/fiscal_years/form', '/bank_accounts', '/bank_accounts/form',
    '/expense_categories', '/payment_methods', '/custom_fields', '/custom_fields/form',
    '/email_templates', '/email_templates/form', '/email_senders',
    '/companies', '/companies/form', '/users', '/users/form',
    '/mcp/settings', '/system/status',
    '/imports_exports', '/exports', '/first_steps', '/invoices/recurring', '/sdi/settings',
    '/payment_methods/form', '/email_senders/form', '/expense_categories/form',
    '/management/accounts/form',
];

/** Righe che nascono vuote e si riempiono con un clic. */
const RIGHE_AGGIUNTE: Record<string, string> = {
    '/payments/form': '#payment_split_add',
    '/companies/form': '#tax-extra-add',
};

/** Schede di un documento, raggiunte dal primo collegamento dell'elenco. */
const DETTAGLI: Array<[string, RegExp]> = [
    ['/clients/status/all', /\/clients\/view\/\d+/],
    ['/suppliers/status/all', /\/suppliers\/view\/\d+/],
    ['/invoices/status/all?year=0', /\/invoices\/(view|edit)\/\d+/],
    ['/quotes/status/all?year=0', /\/quotes\/(view|edit)\/\d+/],
];

async function difetti(page: Page, tocco: boolean): Promise<string[]> {
    return page.evaluate((tocco) => {
        const visibile = (e: Element): boolean => {
            const r = e.getBoundingClientRect();

            return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden';
        };
        const nome = (e: Element): string => {
            const testo = (e.textContent || e.getAttribute('aria-label') || e.getAttribute('name') || '').trim().replace(/\s+/g, ' ');

            return `${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}.${[...e.classList].slice(0, 3).join('.')} «${testo.slice(0, 30)}»`;
        };
        const trovati: string[] = [];
        const radice = document.documentElement;

        for (const tema of ['light', 'dark']) {
            radice.dataset.theme = tema;
            radice.setAttribute('data-bs-theme', tema);

            if (radice.scrollWidth > radice.clientWidth) {
                trovati.push(`scorrimento orizzontale di ${radice.scrollWidth - radice.clientWidth}px (tema ${tema})`);
            }
        }

        const contenuto = document.querySelector('#main-content');
        if (!contenuto) {
            return [...trovati, 'manca #main-content'];
        }

        // Le sagome comuni: 30px i pulsanti, 44 sotto il dito. Nella testata
        // il pulsante resta disegnato a 30 anche sul tocco e il bersaglio da
        // 44 lo dà un ::before trasparente: si misura quello.
        const minima = tocco ? 44 : 30;
        const esclusi = '.btn-lg, .btn-link, .index-options > .btn, .input-group > .btn, .ip-secret-group > .btn';
        const bersaglio = (b: Element): number => {
            const alto = b.getBoundingClientRect().height;
            const prima = getComputedStyle(b, '::before');
            if (!b.closest('#headerbar') || prima.position !== 'absolute') {
                return alto;
            }

            return alto - parseFloat(prima.top) - parseFloat(prima.bottom);
        };

        for (const b of contenuto.querySelectorAll('.btn')) {
            if (visibile(b) && !b.matches(esclusi) && bersaglio(b) < minima - 0.5) {
                trovati.push(`pulsante alto ${bersaglio(b)}px invece di ${minima}: ${nome(b)}`);
            }
        }

        // I riquadri di riepilogo in testa alla pagina sono card: dalla card
        // che segue stanno a --ip-card-gap (12px). In Riconciliazione la
        // sezione sotto li toccava, perché la regola copriva solo .card.
        for (const s of contenuto.querySelectorAll('#content > .ip-summary')) {
            let dopo = s.nextElementSibling;
            while (dopo && (dopo.tagName === 'SCRIPT' || !visibile(dopo))) {
                dopo = dopo.nextElementSibling;
            }

            const distanza = dopo ? dopo.getBoundingClientRect().top - s.getBoundingClientRect().bottom : 12;
            if (Math.abs(distanza - 12) > 0.5) {
                trovati.push(`riepilogo a ${distanza}px dalla card sotto invece di 12: ${nome(dopo as Element)}`);
            }
        }

        // Sopra la prima card c'è lo stesso spazio che ai lati (--ip-page-pad):
        // sopra erano 16px, 10 sotto le schede e 12 in Pagamenti, contro i 20
        // dei lati. Conta solo una card che segue subito la testata: dopo una
        // barra dei periodi o un riepilogo vale la distanza fra blocchi.
        const testata = document.querySelector('#headerbar');
        const margine = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--ip-page-pad'));
        if (testata && visibile(testata) && window.scrollY === 0 && margine > 0) {
            const fondoTestata = testata.getBoundingClientRect().bottom;
            const blocchi = [...contenuto.querySelectorAll('.card, .ip-table-card, .ip-doc-section, .ip-window, .ip-tabs')]
                .filter((e) => visibile(e) && !testata.contains(e) && !e.closest('.modal, .dropdown-menu'))
                .sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top);
            const primo = blocchi[0];
            // Qualcosa di visibile sopra la card (testo, barra dei periodi,
            // riepilogo): la card non segue la testata e la regola non vale.
            const sopraLaCard = primo && [...contenuto.querySelectorAll('*')].some((e) => {
                if (testata.contains(e) || e.contains(primo) || primo.contains(e) || !visibile(e)) {
                    return false;
                }
                const r = e.getBoundingClientRect();
                return r.height > 0 && r.bottom <= primo.getBoundingClientRect().top + 0.5 && r.top >= fondoTestata - 0.5
                    && getComputedStyle(e).position !== 'fixed';
            });
            if (primo && !sopraLaCard) {
                const sopra = Math.round(primo.getBoundingClientRect().top - fondoTestata);
                if (Math.abs(sopra - margine) > 1) {
                    trovati.push(`prima card a ${sopra}px dalla testata invece di ${margine}: ${nome(primo)}`);
                }
            }
        }

        // La striscia di riepilogo: margine della pagina sotto la testata, la
        // distanza fra card dopo un altro blocco. Era 12, 24, 26, 28, 30 o 32
        // secondo la pagina, perché il suo padding si sommava ai margini.
        const passo = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--ip-card-gap'));
        for (const striscia of contenuto.querySelectorAll('#content > .ip-summary')) {
            if (!visibile(striscia) || window.scrollY !== 0) {
                continue;
            }
            const fratelli = [...(striscia.parentElement as Element).children];
            const prima = fratelli.slice(0, fratelli.indexOf(striscia)).reverse().find(visibile);
            const cima = striscia.getBoundingClientRect().top;
            const atteso = prima ? passo : margine;
            const da = prima ? prima.getBoundingClientRect().bottom : (testata as Element).getBoundingClientRect().bottom;
            if (Math.abs(cima - da - atteso) > 1) {
                trovati.push(`riepilogo a ${Math.round(cima - da)}px ${prima ? 'dal blocco sopra' : 'dalla testata'} invece di ${atteso}`);
            }
        }

        // Schede anagrafiche (cliente e fornitore): nel pannello ricco le
        // card stanno a --ip-card-gap fra loro e dalla barra delle schede,
        // in verticale come in orizzontale. Le righe di card del pannello
        // non sono figlie dirette di #content, quindi la regola della
        // bacheca non le raggiungeva: tenevano 16px di gutter del
        // framework, la riga scavalcava di 4px la card sopra e le
        // piastrelle del riepilogo stavano a 24px l'una dall'altra.
        const pannello = contenuto.querySelector('.tab-pane.tab-rich-content');
        if (pannello && visibile(pannello) && window.scrollY === 0) {
            type Rettangolo = { left: number; right: number; top: number; bottom: number };
            const verificaPasso = (rettangoli: Rettangolo[], dove: string) => {
                const righe = new Map<number, Rettangolo[]>();

                for (const r of rettangoli) {
                    const voce = [...righe.entries()].find(([t]) => Math.abs(t - r.top) <= 1);
                    if (voce) {
                        voce[1].push(r);
                    } else {
                        righe.set(Math.round(r.top), [r]);
                    }
                }

                const ordinate = [...righe.values()].sort((a, b) => a[0].top - b[0].top);

                for (let i = 0; i < ordinate.length; i++) {
                    const riga = [...ordinate[i]].sort((a, b) => a.left - b.left);

                    for (let j = 1; j < riga.length; j++) {
                        const distanza = riga[j].left - riga[j - 1].right;
                        if (Math.abs(distanza - passo) > 1) {
                            trovati.push(`${dove} a ${Math.round(distanza)}px in orizzontale invece di ${passo}`);
                        }
                    }

                    if (i > 0) {
                        const sopra = Math.max(...ordinate[i - 1].map((r) => r.bottom));
                        const distanza = Math.min(...riga.map((r) => r.top)) - sopra;
                        if (Math.abs(distanza - passo) > 1) {
                            trovati.push(`${dove} a ${Math.round(distanza)}px in verticale invece di ${passo}`);
                        }
                    }
                }
            };

            const card = [...pannello.querySelectorAll('.card')]
                .filter((c) => visibile(c) && !c.parentElement?.closest('.card'))
                .map((c) => c.getBoundingClientRect());
            verificaPasso(card, 'card della scheda');

            const barra = contenuto.querySelector('.ip-tabs');
            if (barra && visibile(barra) && card.length > 0) {
                const distanza = Math.min(...card.map((r) => r.top)) - barra.getBoundingClientRect().bottom;
                if (Math.abs(distanza - passo) > 1) {
                    trovati.push(`prima card a ${Math.round(distanza)}px dalla barra schede invece di ${passo}`);
                }
            }

            for (const selettore of ['.ip-client-stats', '.ip-client-codes']) {
                const griglia = pannello.querySelector(selettore);
                if (griglia) {
                    verificaPasso(
                        [...griglia.children].filter(visibile).map((e) => e.getBoundingClientRect()),
                        `piastrelle ${selettore}`
                    );
                }
            }
        }

        // Prima nota: il conto si sceglie nella testata della card (un menu
        // dei filtri, con le voci che puntano ai conti) e l'export sta nel piè
        // con pager e righe per pagina, non nella barra in alto.
        // Le pagine del pager portano anche loro il conto: si guardano solo
        // le voci che non cambiano pagina.
        const vociConto = [...contenuto.querySelectorAll('a')].filter((a) => {
            const href = a.getAttribute('href') || '';
            return /\/prima_nota\?(.*&)?account=/.test(href) && !/page_/.test(href);
        });
        if (vociConto.some((a) => !a.closest('.ip-table-card .card-header'))) {
            trovati.push('scelta del conto fuori dalla testata della card');
        }
        const esporta = [...contenuto.querySelectorAll('a')].find((a) => (a.getAttribute('href') || '').includes('/prima_nota/export'));
        if (esporta && !esporta.closest('.ip-table-card .card-footer')) {
            trovati.push('export CSV fuori dal piè della card');
        }

        // In fondo a una card c'è una linea sola: quella del piè (pager,
        // esportazioni) o il bordo della card. L'ultima riga della tabella che
        // ci arriva contro non aggiunge la sua, che faceva due righe parallele
        // (e senza piè una curva dentro l'angolo arrotondato).
        for (const guscio of contenuto.querySelectorAll('.card, .ip-doc-section')) {
            const tabelle = [...guscio.querySelectorAll('table')].filter(visibile);
            const tabella = tabelle[tabelle.length - 1];
            if (!tabella) {
                continue;
            }

            const righe = [...tabella.querySelectorAll(':scope > tbody > tr, :scope > tfoot > tr')].filter(visibile);
            const ultima = righe[righe.length - 1];
            const cella = ultima ? [...ultima.children].find(visibile) : undefined;
            if (!cella || getComputedStyle(cella).display !== 'table-cell') {
                continue;
            }

            const piede = [...guscio.querySelectorAll(':scope > .card-footer')].find(visibile);
            const fondo = piede ? piede.getBoundingClientRect().top : guscio.getBoundingClientRect().bottom - parseFloat(getComputedStyle(guscio).borderBottomWidth);
            const linea = parseFloat(getComputedStyle(cella).borderBottomWidth);
            const lineaSotto = piede ? parseFloat(getComputedStyle(piede).borderTopWidth) : parseFloat(getComputedStyle(guscio).borderBottomWidth);

            if (linea > 0 && lineaSotto > 0 && Math.abs(cella.getBoundingClientRect().bottom - fondo) < 1.5) {
                trovati.push(`due linee in fondo alla card (riga della tabella + ${piede ? 'piè' : 'bordo'}): ${nome(guscio)}`);
            }
        }

        // Ogni testo sta su un gradino della scala dei token (01-token.css,
        // da 10 a 32px). Fuori scala c'erano 11,7 (importi al 90%), 12,5 e 15
        // nei report, 19,2 nel titolo di pagina: nessuno se ne accorge a
        // occhio, ma la stessa cifra cambiava corpo da una pagina all'altra.
        // Restano fuori i testi a 0 (etichette accessibili dei pulsanti
        // «Opzioni») e la cifra dell'Indice in Bacheca, voluta più grande.
        const scala = new Set([10, 11, 12, 13, 14, 16, 18, 20, 22, 28, 32]);
        const segnalati = new Set<string>();
        const testi = document.createTreeWalker(contenuto, NodeFilter.SHOW_TEXT);
        for (let t = testi.nextNode(); t; t = testi.nextNode()) {
            const el = t.parentElement;
            if (!el || (t.textContent || '').trim().length < 2 || !visibile(el)
                || el.closest('svg, iframe, .ip-indice .card-value, .ip-visually-hidden, .visually-hidden')) {
                continue;
            }

            const corpo = Math.round(parseFloat(getComputedStyle(el).fontSize) * 100) / 100;
            if (corpo > 0 && !scala.has(corpo) && !segnalati.has(nome(el))) {
                segnalati.add(nome(el));
                trovati.push(`corpo ${corpo}px fuori dalla scala dei token: ${nome(el)}`);
            }
        }

        // Le tendine sono campi: 36px come gli altri, 30 le compatte.
        for (const s of contenuto.querySelectorAll('.ip-select__control')) {
            const attesa = s.closest('.ip-select--sm') ? 30 : 36;

            if (!tocco && visibile(s) && Math.abs(s.getBoundingClientRect().height - attesa) > 0.5) {
                trovati.push(`tendina alta ${s.getBoundingClientRect().height}px invece di ${attesa}: ${nome(s)}`);
            }
        }

        // Un pulsante in fila con un campo ne prende l'altezza (.ip-field-row).
        const campi = [...contenuto.querySelectorAll(
            'input.form-control, select.form-control:not(.ip-select__native), .form-select, .ip-select__control'
        )].filter(visibile);

        for (const b of contenuto.querySelectorAll('.btn')) {
            if (!visibile(b) || b.matches(esclusi)) {
                continue;
            }

            const rb = b.getBoundingClientRect();
            const vicino = campi.find((c) => {
                const rc = c.getBoundingClientRect();
                const sovrapposti = Math.min(rb.bottom, rc.bottom) - Math.max(rb.top, rc.top);
                const distanza = Math.max(rc.left - rb.right, rb.left - rc.right);

                return sovrapposti > Math.min(rb.height, rc.height) * 0.6 && distanza >= -1 && distanza < 40;
            });

            if (vicino && Math.abs(rb.height - vicino.getBoundingClientRect().height) > 1) {
                trovati.push(`pulsante di ${rb.height}px accanto a un campo di ${vicino.getBoundingClientRect().height}px: ${nome(b)}`);
            }
        }

        // Due pulsanti affiancati hanno la stessa altezza e non si toccano: un
        // margine dato a uno solo dei due alza la riga, e l'altro si stira.
        const pulsanti = [...contenuto.querySelectorAll('.btn')].filter(
            (b) => visibile(b) && !b.matches(esclusi) && !b.closest('.btn-group, .input-group')
        );

        pulsanti.forEach((a, i) => {
            for (const b of pulsanti.slice(i + 1)) {
                if (a.parentElement !== b.parentElement) {
                    continue;
                }

                const ra = a.getBoundingClientRect();
                const rb = b.getBoundingClientRect();
                const sovrapposti = Math.min(ra.bottom, rb.bottom) - Math.max(ra.top, rb.top);
                const distanza = Math.max(rb.left - ra.right, ra.left - rb.right);

                if (sovrapposti <= Math.min(ra.height, rb.height) * 0.6 || distanza > 40) {
                    continue;
                }

                if (Math.abs(ra.height - rb.height) > 1) {
                    trovati.push(`pulsanti affiancati alti ${ra.height} e ${rb.height}px: ${nome(a)} e ${nome(b)}`);
                } else if (distanza >= -1 && distanza < 3) {
                    trovati.push(`pulsanti attaccati: ${nome(a)} e ${nome(b)}`);
                }
            }
        });

        return trovati;
    }, tocco);
}

for (const [etichetta, larghezza, tocco] of [['desktop', 1280, false], ['telefono', 375, true]] as const) {
    test.describe(etichetta, () => {
        // Il service worker servirebbe asset vecchi da una visita precedente.
        test.use({ viewport: { width: larghezza, height: 860 }, hasTouch: tocco, isMobile: tocco, serviceWorkers: 'block' });

        test(`impaginazione di tutte le pagine (${etichetta})`, async ({ page }) => {
            test.setTimeout(240_000);

            const errori: string[] = [];
            let corrente = '';
            page.on('pageerror', (e) => errori.push(`${corrente}: errore JavaScript: ${e.message}`));

            await login(page);

            const percorsi = [...PAGINE];

            for (const [elenco, modello] of DETTAGLI) {
                await page.goto(elenco);
                const collegamenti = await page.locator('#main-content a[href]').evaluateAll(
                    (a) => a.map((e) => (e as HTMLAnchorElement).pathname)
                );
                const primo = collegamenti.find((c) => modello.test(c));

                if (primo) {
                    percorsi.push(primo);
                }
            }

            for (const percorso of percorsi) {
                corrente = percorso;
                const risposta = await page.goto(percorso);

                if (!risposta || risposta.status() >= 400) {
                    errori.push(`${percorso}: risposta ${risposta?.status()}`);
                    continue;
                }

                // Un rimando altrove misurerebbe un'altra pagina, e il controllo
                // resterebbe verde senza aver guardato quella richiesta.
                const arrivo = new URL(page.url()).pathname;

                if (arrivo !== percorso.split('?')[0]) {
                    errori.push(`${percorso}: rimanda a ${arrivo}`);
                    continue;
                }

                if (RIGHE_AGGIUNTE[percorso]) {
                    await page.click(RIGHE_AGGIUNTE[percorso]);
                }

                // Le animazioni d'ingresso spostano le scatole mentre si misura.
                await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; }' });

                errori.push(...(await difetti(page, tocco)).map((d) => `${percorso}: ${d}`));
            }

            expect(errori, errori.join('\n')).toEqual([]);
        });
    });
}

// Il riquadro del campo file è una zona sola: nome, spazio attorno e
// «Scegli file». Prima solo il pulsante apriva il selettore, e chi cliccava
// il nome — che ha cursor:pointer — non otteneva nulla.
test('il campo file si apre da tutta la sua area', async ({ page }) => {
    await login(page);
    await page.goto('/f24/form');

    const scelto = page.waitForEvent('filechooser');
    await page.locator('.ip-file__name').first().click();
    await scelto;
});

// Cambiare anno ricarica la stessa pagina con altri dati: si riparte dalla
// cima. Prima la pagina riprendeva lo scorrimento di prima (memoria delle
// liste) e in più scendeva di 55px per il focus su <main>.
test('il cambio anno riapre la pagina in cima', async ({ page }) => {
    await login(page);
    await page.goto('/expenses');
    await page.evaluate(() => window.scrollTo({ top: 600, behavior: 'instant' }));

    const anni = page.locator('.ip-year-menu__list button[name="year"]:not(.active)');
    await page.locator('.ip-year-menu__list').evaluate((form) => {
        (form.querySelector('button[name="year"]:not(.active)') as HTMLButtonElement).click();
    });
    await page.waitForLoadState('load');
    await page.waitForTimeout(300);

    expect(await anni.count()).toBeGreaterThan(0);
    expect(await page.evaluate(() => window.scrollY)).toBe(0);
});

// Il pannello Sicurezza del form utente sta fuori dal <form> ma dentro lo
// stesso #content: lo stacco dalla scheda sopra e' il margine inferiore di
// quella scheda (--ip-card-gap), che chiude il form. Un margine del pannello
// si sommava (+16px scritti a mano) e la scheda stava a 28px invece che 12:
// nella pila di schede lo stesso passo deve valere ovunque.
test('il pannello Sicurezza sta al passo delle altre schede del form utente', async ({ page }) => {
    await login(page);
    await page.goto('/users');
    const collegamenti = await page.locator('#main-content a[href]').evaluateAll(
        (a) => a.map((e) => (e as HTMLAnchorElement).pathname)
    );
    const primo = collegamenti.find((c) => /\/users\/form\/\d+$/.test(c));

    expect(primo, 'nessun collegamento alla scheda di un utente').toBeTruthy();
    await page.goto(primo as string);

    const distanze = await page.evaluate(() => {
        const visibile = (e: Element): boolean => {
            const r = e.getBoundingClientRect();

            return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden';
        };
        const passo = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--ip-card-gap'));
        const contenuto = document.querySelector('#main-content');
        const schede = [...(contenuto?.querySelectorAll('.card') ?? [])]
            .filter(visibile)
            .filter((c) => !c.parentElement?.closest('.card'))
            .sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top);
        const trovate: number[] = [];

        for (let i = 1; i < schede.length; i++) {
            const sopra = schede[i - 1].getBoundingClientRect();
            const sotto = schede[i].getBoundingClientRect();
            const sovrapposte = Math.min(sopra.right, sotto.right) - Math.max(sopra.left, sotto.left);

            if (sotto.top >= sopra.bottom - 0.5 && sovrapposte > Math.min(sopra.width, sotto.width) * 0.5) {
                trovate.push(Math.round(sotto.top - sopra.bottom));
            }
        }

        return { passo, trovate };
    });

    expect(distanze.passo).toBeGreaterThan(0);
    expect(distanze.trovate.length, 'nessuno stacco misurato fra le schede').toBeGreaterThan(0);

    for (const distanza of distanze.trovate) {
        expect(Math.abs(distanza - distanze.passo), `schede a ${distanza}px invece di ${distanze.passo}`).toBeLessThanOrEqual(1);
    }
});
