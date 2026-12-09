import { expect, test } from '@playwright/test';

import { login } from './helpers';

/**
 * Un giro vero nel browser sulle cose che PHPUnit non tocca.
 */
test('login e cambio tema persistente', async ({ page }) => {
    await login(page);

    const html = page.locator('html');
    await expect(html).toHaveAttribute('data-theme', 'light');

    // Il selettore sta nel menu utente, come lo trova una persona.
    await page.locator('.ip-user-button').click();
    await page.locator('#ip-theme-toggle').click();
    await expect(html).toHaveAttribute('data-theme', 'dark');
    expect(await page.evaluate(() => localStorage.getItem('ip-theme'))).toBe('dark');

    // La scelta deve sopravvivere al ricaricamento: theme_head.php la applica
    // prima del foglio di stile, quindi non deve lampeggiare in chiaro.
    await page.reload();
    await expect(html).toHaveAttribute('data-theme', 'dark');

    await page.locator('.ip-user-button').click();
    await page.locator('#ip-theme-toggle').click();
    await expect(html).toHaveAttribute('data-theme', 'light');
});

test('le liste di configurazione non hanno una seconda ricerca: solo i filtri in testata', async ({ page }) => {
    await login(page);

    // Una sola ricerca per pagina, quella globale in alto: la testata della
    // card non ha una casella «Cerca», ha i filtri che la ricerca globale non
    // sa fare (tipo, famiglia, dove).
    const attese: Record<string, number> = {
        '/units': 1,
        '/tax_rates': 1,
        '/products': 3,
    };

    for (const [percorso, filtri] of Object.entries(attese)) {
        await page.goto(percorso);

        const testata = page.locator('#content .ip-table-card-header');
        await expect(testata.locator('.ip-live-search')).toHaveCount(0);
        await expect(testata.locator('.ip-filter-select')).toHaveCount(filtri);
    }
});

test('la lista prodotti cerca solo dalla topbar e filtra nella testata', async ({ page }) => {
    await login(page);
    await page.goto('/products');

    const testata = page.locator('#content .ip-table-card-header');
    await expect(testata.locator('.ip-filter-select').first()).toContainText('Famiglia');
});

test('Ctrl+K porta il focus nella ricerca globale', async ({ page }) => {
    await login(page);

    await page.keyboard.press(process.platform === 'darwin' ? 'Meta+k' : 'Control+k');

    await expect(page.locator('#ip-global-search-input')).toBeFocused();
});

test("l'interruttore del tracciamento email si salva davvero", async ({ page }) => {
    await login(page);
    await page.goto('/email_senders');

    // La casella è dentro il form delle impostazioni, non in una modale: il
    // test la usa come farebbe una persona e ricarica per leggere il valore
    // dal database, non dalla pagina appena inviata.
    const casella = page.locator('input[name="settings[email_tracking_enabled]"][type="checkbox"]');
    await expect(casella).toBeVisible();
    await expect(casella).toBeChecked();

    const salva = page.locator('.ip-email-config-form button[type="submit"]');

    await casella.uncheck();
    await salva.click();
    // L'avviso è la prova che il POST è arrivato e il redirect è stato
    // servito: ricaricare subito, con la navigazione ancora in corso, chiudeva
    // la pagina sotto Playwright ("Not attached to an active page").
    await expect(page.locator('.ip-toast--success')).toContainText('Configurazione email salvata');
    await page.reload();
    await expect(casella).not.toBeChecked();

    // Rimettere tutto com'era: le impostazioni sono globali e gli altri test
    // non devono ereditare un tracciamento spento.
    await casella.check();
    await salva.click();
    await expect(page.locator('.ip-toast--success')).toContainText('Configurazione email salvata');
    await page.reload();
    await expect(casella).toBeChecked();
});

test('la scheda Email inviate compare nella pagina del documento', async ({ page }) => {
    await login(page);
    await page.goto('/invoices/status/all?year=0');

    const primoNumero = page.locator('td[data-cell="number"] a').first();
    await expect(primoNumero).toBeVisible();
    await primoNumero.click();

    const scheda = page.locator('#ip-email-tracks');
    await expect(scheda).toBeVisible();
    await expect(scheda.locator('.ip-preview__empty, .ip-preview__payments--tracks')).toBeVisible();
});

test('il menu utente si apre senza spostarsi', async ({ page }) => {
    await login(page);

    // Popper posiziona il menu con un transform inline: un'animazione che
    // tocca transform lo sovrascrive per qualche decina di millisecondi e il
    // pannello fa un saltino verso l'angolo. Si confronta la posizione appena
    // aperto con quella a riposo: devono coincidere.
    await page.locator('.ip-user-button').click();
    const menu = page.locator('.ip-topbar .dropdown-menu.show');
    await expect(menu).toBeVisible();

    const subito = await menu.boundingBox();
    await page.waitForTimeout(400);
    const aRiposo = await menu.boundingBox();

    expect(subito).not.toBeNull();
    expect(aRiposo).not.toBeNull();
    expect(Math.abs(subito!.x - aRiposo!.x)).toBeLessThan(1);
    expect(Math.abs(subito!.y - aRiposo!.y)).toBeLessThan(1);
});

test('barra dei mesi: istruzioni dietro la «i» e nessuno scroll al cambio mese', async ({ page }) => {
    await login(page);
    await page.goto('/invoices/status/all');

    // Le istruzioni restano chiuse finché non si passa sulla «i».
    const testo = page.locator('#ip-period-hint-text');
    await expect(testo).toBeHidden();
    await page.locator('[data-ip-period-hint-btn]').click();
    await expect(testo).toBeVisible();
    await page.keyboard.press('Escape');

    // Scegliere un mese rinnova la lista ma la pagina resta dov'è: la barra
    // deve restare sotto il puntatore per il clic successivo.
    const prima = await page.evaluate(() => window.scrollY);
    await page.locator('.ip-period-month[data-month="1"]').click();
    await expect(page).toHaveURL(/month/);
    expect(await page.evaluate(() => window.scrollY)).toBe(prima);
});
