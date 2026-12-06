<?php

namespace Tests\Unit;

use App\Libraries\SvgRasterizer;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La conversione del logo SVG in PNG per la testata delle email.
 *
 * Il convertitore vero (Imagick o rsvg-convert) dipende dalla macchina: qui se
 * ne inietta uno finto, così la prova riguarda la cache, il rifiuto dei
 * riferimenti esterni e la scrittura atomica, non cosa è installato.
 *
 * @internal
 */
final class SvgRasterizerTest extends CIUnitTestCase
{
    private string $dir = '';

    private string $svg = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = WRITEPATH . 'cache/svg-raster-' . uniqid('', true);
        $this->svg = WRITEPATH . 'cache/svg-raster-src-' . uniqid('', true) . '.svg';
    }

    protected function tearDown(): void
    {
        if (is_file($this->svg)) {
            unlink($this->svg);
        }

        if (is_dir($this->dir)) {
            foreach (glob($this->dir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function testConverteUnaVoltaEPoiUsaLaCache(): void
    {
        $this->scrivi('<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>');

        $chiamate = 0;
        $raster   = new SvgRasterizer(function (string $svg) use (&$chiamate): string {
            $chiamate++;

            return $this->png();
        }, $this->dir);

        $primo   = $raster->pngFor($this->svg);
        $secondo = $raster->pngFor($this->svg);

        $this->assertNotNull($primo);
        $this->assertSame($primo, $secondo, 'Lo stesso disegno deve riusare lo stesso PNG');
        $this->assertSame(1, $chiamate, 'La seconda richiesta non deve riconvertire');
        $this->assertSame($this->png(), file_get_contents($primo));
    }

    public function testUnDisegnoDiversoHaUnAltroFile(): void
    {
        $raster = new SvgRasterizer(fn (string $svg): string => $this->png(), $this->dir);

        $this->scrivi('<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>');
        $primo = $raster->pngFor($this->svg);

        $this->scrivi('<svg xmlns="http://www.w3.org/2000/svg"><rect width="20" height="20"/></svg>');
        $secondo = $raster->pngFor($this->svg);

        $this->assertNotSame($primo, $secondo);
        $this->assertFileExists($secondo);
    }

    public function testUnConvertitoreCheFallisceNonLasciaFile(): void
    {
        $this->scrivi('<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $raster = new SvgRasterizer(static fn (string $svg): ?string => null, $this->dir);

        $this->assertNull($raster->pngFor($this->svg));
        $this->assertSame([], glob($this->dir . '/*') ?: []);
    }

    public function testUnRiferimentoEsternoNonVieneConvertito(): void
    {
        // Durante la conversione il server andrebbe a prendere quell'indirizzo:
        // un logo incollato non deve poterlo far leggere o scaricare.
        $this->scrivi(
            '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://esempio.test/x.png"/></svg>'
        );

        $chiamate = 0;
        $raster   = new SvgRasterizer(function (string $svg) use (&$chiamate): string {
            $chiamate++;

            return $this->png();
        }, $this->dir);

        $this->assertNull($raster->pngFor($this->svg));
        $this->assertSame(0, $chiamate, 'Il convertitore non deve nemmeno partire');
    }

    public function testUnRiferimentoInternoOIncorporatoVaBene(): void
    {
        $this->scrivi(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
            . '<defs><linearGradient id="g"/></defs>'
            . '<rect fill="url(#g)"/>'
            . '<image xlink:href="data:image/png;base64,AAAA"/>'
            . '</svg>'
        );

        $raster = new SvgRasterizer(fn (string $svg): string => $this->png(), $this->dir);

        $this->assertNotNull($raster->pngFor($this->svg));
    }

    public function testUnFileInesistenteNonProduceNiente(): void
    {
        $raster = new SvgRasterizer(fn (string $svg): string => $this->png(), $this->dir);

        $this->assertNull($raster->pngFor($this->svg));
    }

    private function scrivi(string $contenuto): void
    {
        file_put_contents($this->svg, $contenuto);
    }

    private function png(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
    }
}
