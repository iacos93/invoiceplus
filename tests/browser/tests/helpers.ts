import { expect, type Page } from '@playwright/test';

/**
 * Le credenziali arrivano dall'ambiente: in CI il workflow imposta la
 * password dell'utente di prova dopo il seed. In locale, senza variabili, si
 * usano i valori indicati qui sotto (vanno creati su un database di prova).
 */
const EMAIL = process.env.E2E_EMAIL ?? 'admin@example.com';
const PASSWORD = process.env.E2E_PASSWORD ?? 'e2e-password';

export async function login(page: Page): Promise<void> {
    await page.goto('/sessions/login');
    await page.fill('#email', EMAIL);
    await page.fill('#password', PASSWORD);
    await page.click('button[type="submit"]');
    await expect(page).toHaveURL(/\/dashboard$/);

    // L'URL cambia quando la navigazione è confermata, non quando la pagina è
    // pronta: il bundle `ip-app.min.js` è un `<script defer>` in fondo al body e
    // porta con sé scorciatoie e ricerca globale. Premere un tasto subito dopo
    // `toHaveURL` lo consegnava a un documento senza ascoltatori (e l'attesa
    // successiva non ripete il tasto, quindi non poteva che scadere).
    await page.waitForLoadState('load');
}
