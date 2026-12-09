import { expect, test } from '@playwright/test';

import { login } from './helpers';

/**
 * La «i» del titolo dopo una navigazione parziale.
 *
 * `ip-pjax.js` sostituisce `#main-content` senza ricaricare il documento, e lo
 * script dei testi d'aiuto (layout/base.php) li sposta dietro la «i» segnando
 * il paragrafo come già spostato. Se la testata veniva ridisegnata mentre quel
 * segno restava, la «i» non tornava più e il fumetto spariva. Qui si percorre
 * il giro che l'aveva mostrato — Magazzino, una fattura da caricare, indietro —
 * e si controlla che ci sia sempre una «i» sola, con il testo della pagina che
 * si sta guardando.
 */
test('la «i» del titolo resta dopo una navigazione parziale', async ({ page }) => {
    await login(page);

    const titolo = page.locator('#headerbar .headerbar-title');
    const info = page.locator('#headerbar .ip-info-tip');
    const testo = info.locator('.ip-info-tip__text');

    await page.goto('/stock');
    await expect(titolo).toHaveText(/Magazzino/);
    await expect(info).toHaveCount(1);
    await expect(testo).toContainText('Compaiono i prodotti con almeno un movimento');

    // Un segno sulla finestra: se resta dopo il clic, la pagina è arrivata
    // dalla navigazione parziale e non da un caricamento completo (che
    // azzererebbe la finestra e, con essa, il difetto da provare).
    await page.evaluate(() => {
        (window as unknown as { __pjax?: string }).__pjax = 'sì';
    });

    const fattura = page.locator('#main-content table a[href*="/stock/receive/"]').first();
    await expect(fattura, 'dati di prova: serve una spesa con righe da caricare (tests/fixtures/ci_seed.sql)').toBeVisible();
    await fattura.click();

    await expect(page).toHaveURL(/\/stock\/receive\/\d+$/);
    await expect(titolo).toHaveText(/Carica a magazzino/);
    expect(
        await page.evaluate(() => (window as unknown as { __pjax?: string }).__pjax),
        'la pagina è stata ricaricata del tutto: il difetto non è stato provato',
    ).toBe('sì');

    await expect(info).toHaveCount(1);
    await expect(testo).toContainText('Si abbinano le righe di merce');

    // Indietro: la pagina di prima torna con una «i» sola e il suo testo, non
    // con il fumetto della pagina nuova accodato.
    await page.goBack();
    await expect(page).toHaveURL(/\/stock(\?.*)?$/);
    await expect(titolo).toHaveText(/Magazzino/);
    await expect(info).toHaveCount(1);
    await expect(testo).toContainText('Compaiono i prodotti con almeno un movimento');
    await expect(page.locator('.ip-info-tip__more')).toHaveCount(0);
});

/**
 * Il caso interno che la correzione copre: la testata ridisegnata senza la «i»
 * mentre il paragrafo d'aiuto resta segnato come già spostato. La navigazione
 * parziale da sola non lo produce (sostituisce titolo e paragrafo insieme),
 * quindi qui lo stato si mette a mano: senza la guardia la «i» non tornava più.
 */
test('se la testata viene ridisegnata la «i» torna', async ({ page }) => {
    await login(page);
    await page.goto('/stock');

    const info = page.locator('#headerbar .ip-info-tip');
    await expect(info).toHaveCount(1);

    await page.evaluate(() => {
        document.querySelectorAll('#headerbar .ip-info-tip').forEach((nodo) => nodo.remove());
        document.dispatchEvent(new CustomEvent('ip:page-ready', { detail: { url: location.href } }));
    });

    await expect(info).toHaveCount(1);
    await expect(info.locator('.ip-info-tip__text')).toContainText('Compaiono i prodotti con almeno un movimento');
});
