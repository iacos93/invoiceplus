import { expect, test } from '@playwright/test';

import { login } from './helpers';

/**
 * Le schermate strette e le reti lente non si vedono nei test PHPUnit né
 * nella suite browser normale, che gira a viewport desktop. Qui si controlla
 * quello che conta davvero: nessuno scorrimento orizzontale e una pagina
 * utilizzabile anche quando gli asset arrivano con parecchia latenza.
 */
test.describe('telefono e rete lenta', () => {
    test.use({ viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true });

    test('le pagine principali non scorrono in orizzontale', async ({ page }) => {
        await login(page);

        // Elenchi, form, schede e impostazioni: sono le schermate che si aprono
        // più spesso. Si conta il documento, non un singolo componente: una
        // tabella larga 30 px basta a trascinare tutta la pagina.
        for (const path of ['/dashboard', '/email_templates', '/clients', '/invoices', '/settings']) {
            await page.goto(path);
            await expect(page.locator('#main-content')).toBeVisible();
            await expect(page.locator('h1.headerbar-title')).toBeVisible();

            const larghezze = await page.evaluate(() => ({
                documento: document.documentElement.scrollWidth,
                finestra: document.documentElement.clientWidth,
            }));

            expect(larghezze.documento, `${path} scorre in orizzontale`).toBeLessThanOrEqual(larghezze.finestra);
        }
    });

    test('la pagina resta utilizzabile con la rete rallentata', async ({ page }) => {
        const errori: string[] = [];
        page.on('pageerror', (errore) => errori.push(errore.message));

        await login(page);

        // Dopo il login: rallentare anche l'autenticazione renderebbe il test
        // lento senza aggiungere nulla. 400 kbit/s e 200 ms di latenza sono
        // una rete mobile debole, non un caso estremo.
        const cdp = await page.context().newCDPSession(page);
        await cdp.send('Network.enable');
        await cdp.send('Network.emulateNetworkConditions', {
            offline: false,
            latency: 200,
            downloadThroughput: (400 * 1024) / 8,
            uploadThroughput: (200 * 1024) / 8,
        });

        await page.goto('/email_templates', { waitUntil: 'load' });
        await expect(page.locator('h1.headerbar-title')).toHaveText('Modelli email');

        // Lo skeleton può comparire durante l'attesa, ma non deve restare
        // sopra al contenuto una volta che la pagina è arrivata.
        await expect(page.locator('#ip-page-skeleton')).toHaveJSProperty('hidden', true);

        await cdp.detach();
        expect(errori, 'Errori JavaScript in locale con rete lenta').toEqual([]);
    });

    test('la ricerca globale interrompe la query abbandonata', async ({ page }) => {
        await login(page);

        // Con una rete veloce la prima risposta arriva prima della seconda
        // digitazione e non c'è niente da interrompere: rallentarla rende
        // visibile il caso che conta.
        const cdp = await page.context().newCDPSession(page);
        await cdp.send('Network.enable');
        await cdp.send('Network.emulateNetworkConditions', {
            offline: false,
            latency: 800,
            downloadThroughput: 20 * 1024,
            uploadThroughput: 20 * 1024,
        });

        let interrotte = 0;
        page.on('requestfailed', (richiesta) => {
            if (richiesta.url().includes('search/global')
                && richiesta.failure()?.errorText === 'net::ERR_ABORTED') {
                interrotte++;
            }
        });

        await page.fill('#ip-global-search-input', 'abc');
        await page.waitForTimeout(450); // oltre il debounce di 300 ms
        await page.fill('#ip-global-search-input', 'abcd');
        await page.waitForTimeout(1200);

        expect(interrotte, 'la prima ricerca è rimasta in volo').toBeGreaterThanOrEqual(1);
        await cdp.detach();
    });
});
