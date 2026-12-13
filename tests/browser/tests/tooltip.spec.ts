import { expect, test } from '@playwright/test';

import { login } from './helpers';

/**
 * I tooltip dei pulsanti: i comandi a sola icona e quelli la cui etichetta
 * non dice tutto mostrano il suggerimento Bootstrap del tema al passaggio
 * del mouse e al focus da tastiera, col testo del title. Il pannello del
 * datepicker e le righe documento nascono dopo il caricamento: lì il
 * tooltip lo accende chi li crea, e queste prove guardano i pulsanti che
 * stanno in pagina dall'inizio, compresi quelli della shell (scheda
 * azienda) che la navigazione parziale non ridisegna.
 */
test('il tooltip della copia nella scheda azienda appare al passaggio e al focus', async ({ page }) => {
    await login(page);

    const copia = page.locator('.ip-company-card__copy');
    await expect(copia).toBeVisible();

    await copia.hover();
    const fumetto = page.locator('body > .tooltip');
    await expect(fumetto).toBeVisible();
    await expect(fumetto).toContainText('Copia');

    // Da tastiera: il focus apre lo stesso suggerimento, non serve il mouse.
    await page.keyboard.press('Escape');
    await copia.focus();
    await expect(fumetto).toBeVisible();
    await expect(fumetto).toContainText('Copia');
});

test('le frecce del calendario dicono il mese che aprono', async ({ page }) => {
    await login(page);
    // La vista predefinita è l'elenco, senza frecce: la griglia è ?vista=mese.
    await page.goto('/calendar?vista=mese');

    const precedente = page.locator('.ip-calendar-nav a[aria-label^="Precedente"]');
    await expect(precedente).toBeVisible();

    await precedente.hover();
    const fumetto = page.locator('body > .tooltip');
    await expect(fumetto).toBeVisible();
    await expect(fumetto).toHaveText(/^[A-Za-zÀ-ÿ]+\s+\d{4}$/);
});

test('espandi e comprimi della dashboard si scambiano nome e tooltip', async ({ page }) => {
    await login(page);

    const personalizza = page.locator('#ip-windows-toggle');
    await personalizza.hover();
    await expect(page.locator('body > .tooltip')).toContainText('Personalizza finestre');

    const espandi = page.locator('.ip-window-expand:visible').first();
    await expect(espandi).toBeVisible();
    await espandi.click();
    await expect(espandi).toHaveAttribute('aria-label', 'Comprimi');

    await espandi.hover();
    await expect(page.locator('body > .tooltip')).toContainText('Comprimi');
});

test('i tooltip delle righe documento e del datepicker si accendono alla nascita', async ({ page }) => {
    await login(page);
    await page.goto('/invoices/form_create');

    // Le righe nascono clonando un <template> in ip-doc-items.js: i pulsanti
    // di spostamento ed eliminazione devono avere il tooltip acceso lì.
    const elimina = page.locator('.ip-item-row__remove').first();
    await expect(elimina).toBeVisible();
    await elimina.hover();
    await expect(page.locator('body > .tooltip')).toContainText('Elimina');

    // Le frecce del calendario a tendina le costruisce ip-components.js,
    // dopo l'inizializzazione della pagina: chi le crea le accende.
    await page.locator('.ip-datepicker-input').first().click();
    const precedente = page.locator('.ip-dp__nav[aria-label="Mese precedente"]');
    await expect(precedente).toBeVisible();
    await precedente.hover();
    await expect(page.locator('body > .tooltip')).toContainText('Mese precedente');
});

test.describe('tema scuro', () => {
    test.use({ colorScheme: 'dark' });

    test('il tooltip non è il nero di default di Bootstrap', async ({ page }) => {
        await login(page);
        await page.evaluate(() => {
            localStorage.setItem('ip-theme', 'dark');
        });
        await page.reload();
        await page.waitForLoadState('load');

        const copia = page.locator('.ip-company-card__copy');
        await copia.hover();

        const fumetto = page.locator('body > .tooltip');
        await expect(fumetto).toBeVisible();
        const sfondo = await fumetto.evaluate((el) => getComputedStyle(el.querySelector('.tooltip-inner') ?? el).backgroundColor);
        expect(sfondo).not.toBe('rgb(0, 0, 0)');
    });
});
