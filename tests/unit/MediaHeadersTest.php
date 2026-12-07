<?php

use App\Controllers\Media;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il logo si serve a un indirizzo pubblico dello stesso dominio dell'app: un
 * SVG aperto da solo lì è un documento, e senza queste intestazioni un suo
 * script girerebbe con i permessi dell'app.
 *
 * @internal
 */
final class MediaHeadersTest extends CIUnitTestCase
{
    public function testUnSvgEsceSenzaPoterEseguireNulla(): void
    {
        $headers = Media::headersFor('svg');

        $this->assertSame('image/svg+xml', $headers['Content-Type']);
        $this->assertStringContainsString('sandbox', $headers['Content-Security-Policy'] ?? '');
        $this->assertStringContainsString("default-src 'none'", $headers['Content-Security-Policy'] ?? '');
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
    }

    public function testLeImmaginiRasterNonCambiano(): void
    {
        $headers = Media::headersFor('png');

        $this->assertSame('image/png', $headers['Content-Type']);
        $this->assertArrayNotHasKey('Content-Security-Policy', $headers);
    }
}
