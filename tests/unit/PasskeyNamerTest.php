<?php

use App\Services\PasskeyNamer;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Il nome automatico di una passkey: browser e sistema dallo user agent, più
 * la data. Gli user agent qui sotto sono quelli pubblicati dai browser, non
 * stringhe copiate da una richiesta reale.
 *
 * @internal
 */
final class PasskeyNamerTest extends CIUnitTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function agenti(): iterable
    {
        yield 'Safari su Mac' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
            'Safari su Mac · 07/12/2026',
        ];
        yield 'Chrome su Windows' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            'Chrome su Windows · 07/12/2026',
        ];
        yield 'Edge dichiara anche Chrome' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36 Edg/126.0.0.0',
            'Edge su Windows · 07/12/2026',
        ];
        yield 'Firefox su Linux' => [
            'Mozilla/5.0 (X11; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0',
            'Firefox su Linux · 07/12/2026',
        ];
        yield 'Safari su iPhone' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
            'Safari su iPhone · 07/12/2026',
        ];
        yield 'Chrome su Android' => [
            'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36',
            'Chrome su Android · 07/12/2026',
        ];
        yield 'user agent vuoto' => ['', 'Passkey · 07/12/2026'];
    }

    #[DataProvider('agenti')]
    public function testComponeIlNomeDaBrowserSistemaEData(string $userAgent, string $atteso): void
    {
        $this->assertSame($atteso, PasskeyNamer::name($userAgent, '07/12/2026'));
    }

    public function testUnNomeGiaPresenteRiceveUnNumero(): void
    {
        $ua = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15';

        $primo   = PasskeyNamer::name($ua, '07/12/2026');
        $secondo = PasskeyNamer::name($ua, '07/12/2026', [$primo]);
        $terzo   = PasskeyNamer::name($ua, '07/12/2026', [$primo, $secondo]);

        $this->assertSame('Safari su Mac · 07/12/2026 (2)', $secondo);
        $this->assertSame('Safari su Mac · 07/12/2026 (3)', $terzo);
    }
}
