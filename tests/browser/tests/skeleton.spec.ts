import { readFileSync } from 'node:fs';
import path from 'node:path';

import { expect, test } from '@playwright/test';

/**
 * L'overlay di caricamento compare dopo un po' di attesa, per non lampeggiare
 * sulle pagine veloci. Con la navigazione parziale il documento non si
 * ricarica: il timer del click sopravvive allo scambio di #main-content e,
 * senza annullarlo, mostrava una finta tabella sopra alla pagina già pronta.
 *
 * Il test riproduce solo quella sequenza — submit, ipProgress.done() di
 * ip-pjax, scadere dell'attesa — con la pagina ridotta al minimo, così non
 * dipende dalla velocità del server.
 */
test('la navigazione parziale non lascia l overlay sopra alla pagina nuova', async ({ page }) => {
    // Serve un indirizzo vero: ip-skeleton.js risolve l'action della form
    // rispetto alla pagina, e about:blank non ha un'origine da cui farlo.
    // La pagina è servita dal test, senza il bundle dell'app: caricarlo
    // lascerebbe un secondo listener con il suo timer, e il test
    // cancellerebbe solo quello dello script iniettato.
    await page.route('**/skeleton-test', (route) => route.fulfill({
        contentType: 'text/html',
        body: `
            <div class="ip-topbar"></div>
            <main id="main-content">
                <div id="ip-page-skeleton" hidden></div>
                <form action="/destinazione"><input name="q"></form>
            </main>
        `,
    }));
    await page.goto('/skeleton-test');

    const sorgente = readFileSync(
        path.resolve(__dirname, '../../../public/assets/core/js/ip-skeleton.js'),
        'utf8'
    );
    await page.addScriptTag({ content: sorgente });

    await page.evaluate(() => {
        // Un submit sintetico non naviga: il documento resta questo, come in
        // una navigazione parziale, e l'overlay viene programmato lo stesso.
        document.querySelector('form')!.dispatchEvent(
            new Event('submit', { bubbles: true, cancelable: true })
        );
    });

    // Il listener rimanda la programmazione a un giro a vuoto (per controllare
    // che il click non sia stato annullato): ip-pjax finisce sempre dopo.
    await page.waitForTimeout(50);
    await page.evaluate(() => {
        // È esattamente quello che fa ip-pjax quando ha sostituito il contenuto.
        (window as unknown as { ipProgress: { done: () => void } }).ipProgress.done();
    });

    await page.waitForTimeout(600);

    // Il div della pagina di prova è vuoto: `toBeHidden()` lo direbbe tale
    // anche con l'overlay aperto, perché non ha dimensioni. Qui conta lo
    // stato vero dell'elemento, non la sua visibilità.
    await expect(page.locator('#ip-page-skeleton')).toHaveJSProperty('hidden', true);
});
