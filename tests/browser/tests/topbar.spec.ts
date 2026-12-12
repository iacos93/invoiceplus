import { expect, test } from '@playwright/test';

import { login } from './helpers';

/**
 * Il menu dell'anno, mentre si preme una voce, non deve lampeggiare nel blu
 * pieno di Bootstrap (--bs-dropdown-link-active-bg): la pressione resta sulla
 * tinta della selezione, come il resto della barra.
 */
test('premendo una voce del menu anno non appare il blu di Bootstrap', async ({ page }) => {
    await login(page);
    await page.locator('.ip-topbar-pair .ip-context__toggle').click();

    const menu = page.locator('.ip-topbar-pair .ip-context__menu');
    const attiva = menu.locator('.dropdown-item.active').first();
    const altra = menu.locator('.dropdown-item:not(.active)').first();
    await expect(attiva).toBeVisible();
    await expect(altra).toBeVisible();

    const sfondoAttiva = await attiva.evaluate((el) => getComputedStyle(el).backgroundColor);

    // Il mouse tenuto giù mantiene lo stato :active: è il momento che il
    // test deve osservare.
    const box = await altra.boundingBox();
    if (!box) throw new Error('La voce del menu anno non ha una posizione.');
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    const sfondoPremuta = await altra.evaluate((el) => getComputedStyle(el).backgroundColor);
    await page.mouse.up();

    expect(sfondoPremuta).not.toBe('rgb(13, 110, 253)');
    expect(sfondoPremuta).toBe(sfondoAttiva);
});

/**
 * La topbar non viene ridisegnata da una navigazione parziale: il campo
 * "back" del menu anno deve seguire l'indirizzo nuovo. Altrimenti cambiare
 * anno riporta alla pagina da cui si era arrivati — quella del documento
 * caricato per intero — invece di restare dove si è.
 */
test('cambiando anno dopo una navigazione parziale si resta sulla pagina', async ({ page }) => {
    await login(page);

    // Dalla Bacheca alla lista Fatture: il link del menu la apre senza
    // ricaricare il documento, quindi la topbar resta quella di prima.
    await page.click('#ip-sidebar .ip-nav-link[href$="/invoices"]');
    await expect(page).toHaveURL(/\/invoices\/status\/all(\?.*)?$/);
    const prima = new URL(page.url());

    // Di partenza l'anno è «Tutti gli anni»: si sceglie quello in corso.
    await page.locator('.ip-topbar-pair .ip-context__toggle').click();
    const anno = page.locator('.ip-topbar-pair .ip-context__menu button[name="year"]:not([value="0"])').first();
    const annoScelto = (await anno.innerText()).trim();
    await anno.click();

    await page.waitForURL((url) => url.pathname === prima.pathname && url.search === prima.search);
    await expect(page.locator('.ip-topbar-pair .ip-context__year')).toHaveText(annoScelto);
});
