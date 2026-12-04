<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Le regole del service worker che riguardano gli aggiornamenti degli asset.
 *
 * Il service worker non gira né in CI né sotto `php spark serve`: un errore qui
 * si vede solo in produzione, settimane dopo, quando il CSS è cambiato e agli
 * utenti arriva ancora quello di prima. Per questo si legge il file, come per
 * `public/.htaccess` in HtaccessAssetRulesTest.
 *
 * @internal
 */
final class ServiceWorkerVersioniTest extends CIUnitTestCase
{
    private function sw(): string
    {
        $path = ROOTPATH . 'public/sw.js';

        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    public function testIlPrecacheNonSalvaAssetSenzaVersione(): void
    {
        $this->assertSame(1, preg_match('/const PRECACHE = \[(.*?)\];/s', $this->sw(), $m));

        // Un asset in precache ha l'indirizzo nudo: quella copia resta finché
        // non si butta la cache, anche se nel frattempo il file cambia.
        $this->assertStringNotContainsString(
            'assets/',
            $m[1],
            'Il precache deve contenere solo file che non hanno una versione da mettere nell\'indirizzo'
        );
        $this->assertStringContainsString('OFFLINE', $m[1]);
    }

    public function testSenzaVersioneSiChiedeAlServerPrimaDiUsareLaCache(): void
    {
        $sw = $this->sw();

        // Senza ?v= la richiesta deve saltare la cache HTTP, che per
        // quell'indirizzo può tenere una copia vecchia: servire subito quella
        // in cache e aggiornarla in sottofondo era il modo per non uscirne più.
        $this->assertStringContainsString("cache: versionato ? 'default' : 'reload'", $sw);
        $this->assertStringNotContainsString('rete.catch(() => {});', $sw);
    }
}
