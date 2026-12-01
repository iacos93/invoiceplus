import { createHmac } from 'node:crypto';

import { expect, test, type Page } from '@playwright/test';

import { login } from './helpers';

/**
 * Sicurezza account, dall'inizio alla fine.
 *
 * La parte che conta succede nel browser: la passkey nasce da
 * navigator.credentials, i codici di recupero si copiano da lì e l'eliminazione
 * passa da una finestra di conferma. L'autenticatore è quello virtuale di
 * Chromium (protocollo DevTools): non sostituisce una prova su Touch ID, ma
 * percorre lo stesso scambio con il server.
 */
const NOME = 'Passkey dei test automatici';

/** Il codice che mostrerebbe l'app authenticator (RFC 6238, SHA-1, 30 s). */
function totp(segreto: string): string {
    const alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bit = [...segreto.replace(/[\s=]/g, '')]
        .map((c) => alfabeto.indexOf(c).toString(2).padStart(5, '0'))
        .join('');
    const chiave = Buffer.from((bit.match(/.{8}/g) ?? []).map((b) => parseInt(b, 2)));
    const contatore = Buffer.alloc(8);
    contatore.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)));
    const firma = createHmac('sha1', chiave).update(contatore).digest();
    const inizio = firma[firma.length - 1] & 0x0f;

    return String((firma.readUInt32BE(inizio) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

const attiva = (page: Page) => page.locator('form[action$="security/totp/setup"] button');
const disattiva = (page: Page) => page.locator('details.ip-factor-danger');
const passkey = (page: Page) => page.locator('.ip-passkey-item', { hasText: NOME });

async function spegni(page: Page, codice: string): Promise<void> {
    await disattiva(page).locator('summary').click();
    await page.fill('#mfa_disable_code', codice);
    await disattiva(page).locator('button[type="submit"]').click();
}

async function eliminaPasskey(page: Page): Promise<void> {
    await passkey(page).first().locator('button[type="submit"]').click();
    await page.locator('.modal.show .modal-footer .btn-danger').click();
}

test.use({ serviceWorkers: 'block' });

test('verifica in due passaggi e passkey: attivazione, accesso e rimozione', async ({ page, context }) => {
    test.setTimeout(90_000);

    const cdp = await context.newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport: 'internal',
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
        },
    });

    await login(page);
    await page.goto('/security');
    // Non si tocca un secondo fattore che il test non ha creato.
    test.skip((await attiva(page).count()) === 0, 'L\'utente di prova ha già la verifica in due passaggi attiva.');

    let codici: string[] = [];

    try {
        // Un'attivazione annullata non lascia traccia.
        await attiva(page).click();
        await expect(page.locator('#totp_secret')).toBeVisible();
        await page.click('button[form="ip-totp-cancel"]');
        await expect(attiva(page)).toBeVisible();

        await attiva(page).click();
        const segreto = (await page.locator('#totp_secret').innerText()).trim();

        // Si sceglie un codice sbagliato di sicuro: "000000" una volta su un
        // milione sarebbe quello giusto.
        const sbagliato = totp(segreto) === '000000' ? '111111' : '000000';
        await page.fill('#mfa_code', sbagliato);
        await page.press('#mfa_code', 'Enter');
        await expect(page.locator('.ip-toast--danger')).toBeVisible();
        await expect(page.locator('#totp_secret')).toHaveText(segreto);

        await page.fill('#mfa_code', totp(segreto));
        await page.press('#mfa_code', 'Enter');
        await expect(page.locator('[data-code]')).toHaveCount(10);
        codici = await page.locator('[data-code]').evaluateAll((e) => e.map((c) => (c as HTMLElement).dataset.code!));

        const scaricato = page.waitForEvent('download');
        await page.click('#ip-backup-download');
        expect((await scaricato).suggestedFilename()).toMatch(/codici-recupero.*\.txt$/);

        await page.locator('form[action$="security/backup/ack"] button').click();
        await expect(page.locator('.ip-backup-card')).toHaveCount(0);

        // Invio dal campo del nome: stesso comando del pulsante.
        await page.fill('#passkey_name', NOME);
        await page.press('#passkey_name', 'Enter');
        await expect(passkey(page)).toHaveCount(1);

        // La passkey appena registrata fa entrare da sola, senza password.
        await page.evaluate(() => {
            [...document.forms].find((f) => f.action.includes('sessions/logout'))!.submit();
        });
        await expect(page).toHaveURL(/sessions\/login/);
        await page.click('[data-webauthn="login"]');
        await expect(page).toHaveURL(/\/dashboard$/);
        await page.goto('/security');

        // Un codice sbagliato non spegne la protezione; uno di recupero sì.
        await spegni(page, 'XXXXXXXXXX');
        await expect(page.locator('.ip-toast--danger')).toBeVisible();
        await expect(disattiva(page)).toBeVisible();
        await spegni(page, codici[0]);
        await expect(attiva(page)).toBeVisible();

        await eliminaPasskey(page);
        await expect(passkey(page)).toHaveCount(0);

        // Seconda attivazione, spenta questa volta con il codice dell'app.
        await attiva(page).click();
        const secondo = (await page.locator('#totp_secret').innerText()).trim();
        await page.fill('#mfa_code', totp(secondo));
        await page.press('#mfa_code', 'Enter');
        codici = await page.locator('[data-code]').evaluateAll((e) => e.map((c) => (c as HTMLElement).dataset.code!));
        await expect(page.locator('[data-code]')).toHaveCount(10);
        await page.locator('form[action$="security/backup/ack"] button').click();
        await spegni(page, totp(secondo));
        await expect(attiva(page)).toBeVisible();
        codici = [];
    } finally {
        // L'utente serve agli altri test: se qualcosa è fallito a metà, qui
        // tornano via secondo fattore e passkey.
        await page.goto('/security');

        if (codici.length > 1 && (await disattiva(page).count()) > 0) {
            await spegni(page, codici[1]);
        }

        while ((await passkey(page).count()) > 0) {
            await eliminaPasskey(page);
            await page.waitForLoadState('load');
        }
    }
});
