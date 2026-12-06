<?php

namespace Tests\Unit;

use App\Libraries\MailLayout;
use App\Libraries\SvgRasterizer;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il guscio grafico delle email in uscita.
 *
 * Il corpo del modello deve arrivare intatto (è il messaggio che l'utente ha
 * scritto), mentre testata e piè di pagina portano i dati dell'azienda: quelli
 * sì vanno escapati, perché sono dati e non markup. Un modello già scritto
 * come documento HTML intero non deve essere incapsulato una seconda volta.
 *
 * @internal
 */
final class MailLayoutTest extends CIUnitTestCase
{
    private string $file = '';

    private string $cacheDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        helper('ip');

        $this->cacheDir = WRITEPATH . 'cache/mail-layout-' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        if ($this->file !== '' && is_file(WRITEPATH . 'uploads/' . $this->file)) {
            unlink(WRITEPATH . 'uploads/' . $this->file);
        }

        if (is_dir($this->cacheDir)) {
            foreach (glob($this->cacheDir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->cacheDir);
        }

        parent::tearDown();
    }

    public function testIlCorpoRestaIntattoDentroIlGuscio(): void
    {
        $html = MailLayout::wrap('<p>Ciao <strong>Mario</strong>, saldo 1.220,00 €</p>', ['name' => 'Studio Bianchi']);

        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('<meta charset="utf-8">', $html);
        $this->assertStringContainsString('name="color-scheme" content="light only"', $html);
        $this->assertStringContainsString('class="ip-mail-body"', $html);
        $this->assertStringContainsString('<p>Ciao <strong>Mario</strong>, saldo 1.220,00 €</p>', $html);
    }

    public function testUnCorpoGiaDocumentoNonVieneIncapsulato(): void
    {
        $documento = '<html><body><p>Già pronto</p></body></html>';

        $this->assertSame($documento, MailLayout::wrap($documento, ['name' => 'Studio Bianchi']));
    }

    public function testTestataEPiePortanoIAzienda(): void
    {
        $html = MailLayout::wrap('<p>Corpo</p>', [
            'name'    => 'Studio Bianchi S.r.l.',
            'address' => 'Via Roma 1, 20100 Milano (MI)',
            'details' => ['P. IVA 01234567890', 'info@studio-bianchi.example.test'],
        ]);

        $this->assertStringContainsString('Studio Bianchi S.r.l.', $html);
        $this->assertStringContainsString('Via Roma 1, 20100 Milano (MI)', $html);
        $this->assertStringContainsString('P. IVA 01234567890', $html);
        $this->assertStringContainsString('info@studio-bianchi.example.test', $html);
    }

    public function testLInformativaPrivacyStaNelPieSoloQuandoServe(): void
    {
        $nota = 'Questa email può contenere un pixel: IP anonimizzato, dati conservati un anno.';

        $html = MailLayout::wrap('<p>Corpo</p>', ['name' => 'Studio Bianchi'], $nota);
        $senza = MailLayout::wrap('<p>Corpo</p>', ['name' => 'Studio Bianchi']);

        $this->assertStringContainsString($nota, $html);
        $this->assertStringNotContainsString('pixel', $senza);
        // È un testo, non markup: quello che arriva dall'informativa va escapato.
        $this->assertStringContainsString('&lt;b&gt;', MailLayout::wrap('<p>Corpo</p>', [], '<b>nota</b>'));
    }

    public function testIDatiDellAziendaSonoEscapati(): void
    {
        // La ragione sociale è un dato, non markup: un "<b>" scritto nella
        // scheda azienda non deve diventare grassetto nel messaggio.
        $html = MailLayout::wrap('<p>Corpo</p>', [
            'name'    => '<b>Rossi & Figli</b>',
            'address' => 'Via <Roma> 1',
            'details' => ['P. IVA 01234567890'],
        ]);

        $this->assertStringContainsString('&lt;b&gt;Rossi &amp; Figli&lt;/b&gt;', $html);
        $this->assertStringContainsString('Via &lt;Roma&gt; 1', $html);
        $this->assertStringNotContainsString('<b>Rossi', $html);
    }

    public function testSenzaLogoNonRestaUnImmagineRotta(): void
    {
        $html = MailLayout::wrap('<p>Corpo</p>', ['name' => 'Studio Bianchi', 'logo' => '']);

        $this->assertStringNotContainsString('<img', $html);
    }

    public function testIlLogoHaUnIndirizzoPubblico(): void
    {
        $this->file = 'logo-layout-' . uniqid('', true) . '.png';
        file_put_contents(WRITEPATH . 'uploads/' . $this->file, 'contenuto');

        $context = MailLayout::fromCompany([
            'company_id'      => 42,
            'company_name'    => 'Studio Bianchi S.r.l.',
            'company_address_1' => 'Via Roma 1',
            'company_zip'     => '20100',
            'company_city'    => 'Milano',
            'company_state'   => 'MI',
            'company_country' => 'IT',
            'company_vat_id'  => '01234567890',
            'company_tax_code' => '01234567890',
            'invoice_logo'    => $this->file,
        ]);

        $this->assertSame('Via Roma 1, 20100 Milano (MI)', $context['address']);
        $this->assertSame(['P. IVA 01234567890'], $context['details'], 'Il codice fiscale uguale alla P. IVA non si ripete');
        $this->assertStringContainsString('logo/company/42', $context['logo']);
        $this->assertMatchesRegularExpression('/\?v=[0-9a-f]{8}$/', $context['logo']);

        $html = MailLayout::wrap('<p>Corpo</p>', $context);
        $this->assertStringContainsString('<img src="' . esc($context['logo'], 'attr') . '"', $html);
    }

    public function testUnLogoVettorialeEntraNellEmailQuandoSaConvertirlo(): void
    {
        $this->file = 'logo-layout-' . uniqid('', true) . '.svg';
        file_put_contents(WRITEPATH . 'uploads/' . $this->file, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $context = MailLayout::fromCompany([
            'company_id'   => 42,
            'company_name' => 'Studio Bianchi S.r.l.',
            'invoice_logo' => $this->file,
        ], '', new SvgRasterizer(fn (string $svg): string => $this->png(), $this->cacheDir));

        // L'indirizzo resta lo stesso: è la rotta a servire il PNG, così il
        // client di posta riceve un formato che sa disegnare.
        $this->assertStringContainsString('logo/company/42', $context['logo']);
        $this->assertStringContainsString('<img', MailLayout::wrap('<p>Corpo</p>', $context));
    }

    public function testUnLogoVettorialeCheNonSiConverteLasciaIlSoloNome(): void
    {
        $this->file = 'logo-layout-' . uniqid('', true) . '.svg';
        file_put_contents(WRITEPATH . 'uploads/' . $this->file, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $context = MailLayout::fromCompany([
            'company_id'   => 42,
            'company_name' => 'Studio Bianchi S.r.l.',
            'invoice_logo' => $this->file,
        ], '', new SvgRasterizer(static fn (string $svg): ?string => null, $this->cacheDir));

        $this->assertSame('', $context['logo']);
        $this->assertStringNotContainsString('<img', MailLayout::wrap('<p>Corpo</p>', $context));
    }

    public function testUnLogoVettorialeRestaFuoriSenzaConvertitore(): void
    {
        // Nessuno dei due convertitori installato: meglio la sola ragione
        // sociale che un riquadro rotto al posto del marchio.
        $this->file = 'logo-layout-' . uniqid('', true) . '.svg';
        file_put_contents(WRITEPATH . 'uploads/' . $this->file, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $context = MailLayout::fromCompany([
            'company_id'   => 42,
            'company_name' => 'Studio Bianchi S.r.l.',
            'invoice_logo' => $this->file,
        ], '', new class extends SvgRasterizer {
            public function available(): bool
            {
                return false;
            }
        });

        $this->assertSame('', $context['logo']);
        $this->assertStringNotContainsString('<img', MailLayout::wrap('<p>Corpo</p>', $context));
    }

    public function testSenzaDatiIlGuscioRestaValido(): void
    {
        $html = MailLayout::wrap('<p>Corpo</p>');

        $this->assertStringContainsString('class="ip-mail-body"', $html);
        $this->assertStringContainsString('<p>Corpo</p>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringEndsWith('</body>' . "\n" . '</html>', $html);
    }

    private function png(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
    }
}
