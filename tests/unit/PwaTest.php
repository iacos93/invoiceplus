<?php

use App\Services\PwaManifest;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La PWA è fatta di file statici che nessun altro test apre: un'icona
 * rinominata o un manifest con una virgola di troppo non rompono nulla di
 * visibile, l'app semplicemente smette di essere installabile. Qui si
 * controlla che i pezzi ci siano e si riferiscano l'uno all'altro.
 *
 * @internal
 */
final class PwaTest extends CIUnitTestCase
{
    /**
     * Il manifest non è più un file: lo costruisce PwaManifest e lo serve
     * Manifest. Qui si leggono i pezzi che può sbagliare un umano.
     *
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return PwaManifest::build();
    }

    public function testManifestIsValidAndIconsExist(): void
    {
        $manifest = $this->manifest();

        $this->assertSame('standalone', $manifest['display']);
        // Percorsi relativi: l'app può essere installata in una sottocartella.
        $this->assertSame('./', $manifest['scope']);
        $this->assertStringStartsWith('./', $manifest['start_url']);

        $sizes = [];
        foreach ($manifest['icons'] as $icon) {
            [$path, $query] = explode('?', $icon['src'], 2) + [1 => ''];
            $file = ROOTPATH . 'public/' . $path;

            $this->assertFileExists($file);
            // Il ?v= è l'impronta del contenuto, non un numero scritto a mano
            // né la data di modifica (che ogni deploy riscrive): rigenerata
            // l'icona l'indirizzo cambia da solo, un rilascio che non la tocca
            // no.
            $this->assertSame('v=' . substr((string) md5_file($file), 0, 8), $query, 'Versione non allineata al file: ' . $path);
            $sizes[] = $icon['sizes'];
        }

        // Chrome chiede almeno 192 e 512 per proporre l'installazione.
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
    }

    public function testIlManifestNonEUnFileStatico(): void
    {
        // nginx e Apache servono un file che esiste in public/ prima delle
        // rotte: lasciato lì, il manifest tornerebbe quello con il ?v=
        // scritto a mano, e il versionamento automatico non arriverebbe mai
        // al browser.
        $this->assertFileDoesNotExist(ROOTPATH . 'public/manifest.json');
        $this->assertStringContainsString(
            "\$routes->get('manifest.json', 'Manifest::index');",
            (string) file_get_contents(APPPATH . 'Config/Routes.php')
        );
    }

    public function testShortcutsPointToDeclaredRoutes(): void
    {
        $manifest = $this->manifest();
        $routes   = (string) file_get_contents(APPPATH . 'Config/Routes.php');

        foreach ($manifest['shortcuts'] as $shortcut) {
            $path = ltrim($shortcut['url'], './');
            $this->assertStringContainsString("'" . $path . "'", $routes, 'Scorciatoia verso una rotta che non esiste: ' . $path);
        }
    }

    public function testServiceWorkerNeverCachesPages(): void
    {
        $sw = (string) file_get_contents(ROOTPATH . 'public/sw.js');

        $this->assertFileExists(ROOTPATH . 'public/offline.html');
        // Le pagine sono dati fiscali dietro sessione: in cache finiscono solo
        // i file di /assets. Se qualcuno aggiunge un cache.put fuori da
        // salva(), questo conteggio cambia e il test chiede di ripensarci.
        $this->assertSame(1, substr_count($sw, 'cache.put('));
        $this->assertStringContainsString("'assets/'", $sw);
    }

    public function testLayoutsIncludePwaHead(): void
    {
        foreach (['base', 'auth'] as $layout) {
            $this->assertStringContainsString(
                "layout/pwa_head",
                (string) file_get_contents(APPPATH . 'Views/layout/' . $layout . '.php')
            );
        }

        // Il portale clienti no: vedi il commento in layout/pwa_head.php.
        $this->assertStringNotContainsString(
            'layout/pwa_head',
            (string) file_get_contents(APPPATH . 'Views/layout/guest.php')
        );
    }

    /**
     * Le istruzioni di installazione stanno in una modale: il layout che ha
     * la voce «Installa app» deve includerla, e lo script la apre per id. Se
     * uno dei due capi cambia nome il clic non fa nulla, senza errori.
     */
    public function testLeIstruzioniDiInstallazioneSonoInUnaModale(): void
    {
        $base   = (string) file_get_contents(APPPATH . 'Views/layout/base.php');
        $modale = (string) file_get_contents(APPPATH . 'Views/layout/install_modal.php');
        $script = (string) file_get_contents(APPPATH . 'Views/layout/pwa_head.php');

        $this->assertStringContainsString('data-ip-install', $base);
        $this->assertStringContainsString("layout/install_modal", $base);
        $this->assertStringContainsString('id="ip-install-modal"', $modale);
        $this->assertStringContainsString('id="ip-install-modal-body"', $modale);
        $this->assertStringContainsString("getElementById('ip-install-modal')", $script);
        $this->assertStringContainsString("getElementById('ip-install-modal-body')", $script);
        $this->assertStringNotContainsString('ip-install-help', $script, 'Il vecchio fumetto non deve tornare');
    }

    /**
     * Aggiornare l'app non deve dipendere da quanto dura una copia in cache.
     *
     * Il service worker si registrava all'indirizzo nudo: in produzione quell'
     * URL era servito da un oggetto di CDN con dieci anni di scadenza, quindi
     * un rilascio poteva non arrivare mai. Ora l'indirizzo porta l'impronta del
     * file (un rilascio nuovo è un altro indirizzo) e il browser è tenuto a non
     * riusare la propria copia (updateViaCache: 'none').
     */
    public function testIlServiceWorkerSiRegistraVersionatoESenzaCache(): void
    {
        $sorgente = (string) file_get_contents(APPPATH . 'Views/layout/pwa_head.php');

        $this->assertStringContainsString(
            'updateViaCache: \'none\'',
            $sorgente,
            'La registrazione accetta una copia del service worker dalla cache HTTP'
        );
        $this->assertStringContainsString(
            '?v=<?= $ip_sw_versione ?>',
            $sorgente,
            'Il service worker si registra all\'indirizzo nudo, che dopo un rilascio non cambia'
        );
        $this->assertStringContainsString(
            'md5_file($ip_sw_file)',
            $sorgente,
            'La versione del service worker non viene dal contenuto del file'
        );
    }
}
