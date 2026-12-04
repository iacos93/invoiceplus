<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Il manifest è la porta d'ingresso dell'app installata: se una cache lo
 * tiene, le icone e gli indirizzi che contiene restano quelli di un rilascio
 * precedente.
 *
 * Non lo dichiara la rotta: lo manda ogni risposta non asset dell'app, ed è
 * per questo che qui si guarda la risposta vera invece del codice del
 * controller. In produzione l'ho visto uscire come `no-store, max-age=0,
 * no-cache` con Cloudflare che non lo mette in cache (cf-cache-status
 * DYNAMIC): è il comportamento su cui contare quando si cambiano le icone.
 *
 * @internal
 */
final class ManifestHeadersTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testIlManifestNonSiPuoTenereInCache(): void
    {
        $result = $this->get('manifest.json');

        $result->assertStatus(200);
        $result->assertHeader('Content-Type', 'application/manifest+json');

        $cache = $result->response()->getHeaderLine('Cache-Control');

        $this->assertStringContainsString('no-store', $cache, 'Il manifest può essere salvato in cache');
        $this->assertStringContainsString('no-cache', $cache, 'Il manifest non viene ricontrollato');
    }
}
