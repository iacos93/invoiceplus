<?php

namespace Tests\Unit;

use App\Libraries\MailPreview;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * L'anteprima di un modello email deve mostrare ciò che parte davvero: tag
 * sostituiti, testo semplice convertito in HTML, corpo già HTML lasciato com'è.
 *
 * @internal
 */
final class MailPreviewTest extends CIUnitTestCase
{
    public function testSostituisceITagConDatiDiEsempio(): void
    {
        $subject = MailPreview::subject('Fattura {{invoice_number}} per {{client_fullname}}');

        $this->assertSame('Fattura 2026/001 per Mario Rossi', $subject);
    }

    public function testLOggettoNonEscapaGliAccentiCommerciali(): void
    {
        // L'oggetto non è HTML: un "&" deve restare tale, non diventare "&amp;".
        $this->assertSame('Rossi & Figli - 2026/001', MailPreview::subject('Rossi & Figli - {{invoice_number}}'));
    }

    public function testIlTestoSempliceDiventaHtmlConGliACapo(): void
    {
        $html = MailPreview::body("Gentile {{client_name}},\n\nsaldo {{invoice_balance}} < 100 & ok");

        $this->assertStringContainsString('Gentile Mario,', $html);
        $this->assertStringContainsString('<br', $html);
        $this->assertStringContainsString('&lt; 100 &amp; ok', $html);
    }

    public function testIlCorpoGiaInHtmlRestaInvariato(): void
    {
        $this->assertSame(
            '<p>Ciao Mario, saldo 1.220,00 €</p>',
            MailPreview::body('<p>Ciao {{client_name}}, saldo {{invoice_balance}}</p>')
        );
    }

    public function testITagSconosciutiRestanoVisibili(): void
    {
        // I campi personalizzati dipendono dal cliente: restano scritti invece
        // di sparire, così si vede che nel modello c'è un tag da sostituire.
        $this->assertStringContainsString('{{ip_cf_12}}', MailPreview::body('Campo: {{ip_cf_12}}'));
    }

    public function testIlDocumentoDiAnteprimaVesteIlCorpoSenzaToccarlo(): void
    {
        $documento = MailPreview::document('<p>Ciao Mario</p>');

        $this->assertStringContainsString('<!DOCTYPE html>', $documento);
        $this->assertStringContainsString('<meta charset="utf-8">', $documento);
        $this->assertStringContainsString('color-scheme', $documento);
        $this->assertStringContainsString('font-family:', $documento);
        // Il messaggio resta quello che parte: lo stile sta attorno, non dentro.
        $this->assertStringContainsString('class="ip-mail-body"', $documento);
        $this->assertStringContainsString('<p>Ciao Mario</p>', $documento);
        // L'anteprima mostra lo stesso guscio dell'invio, con i dati di esempio.
        $this->assertStringContainsString('Studio Bianchi S.r.l.', $documento);
        $this->assertStringContainsString('Via Roma 1, 20100 Milano (MI)', $documento);
    }

    public function testIlDocumentoUsaLAziendaCheGliSiPassa(): void
    {
        // La pagina dell'anteprima passa l'azienda attiva: logo e recapiti
        // devono essere i suoi, non quelli dell'esempio.
        $logo = 'https://esempio.test/logo/company/7?v=abc12345';

        $documento = MailPreview::document('<p>Ciao Mario</p>', [
            'name'    => 'Azienda Reale S.r.l.',
            'address' => 'Via Prova 1, 00100 Roma (RM)',
            'details' => ['P. IVA 01234567890'],
            'logo'    => $logo,
        ]);

        $this->assertStringContainsString('Azienda Reale S.r.l.', $documento);
        $this->assertStringContainsString('P. IVA 01234567890', $documento);
        $this->assertStringContainsString(esc($logo, 'attr'), $documento);
        $this->assertStringContainsString('<img', $documento);
        $this->assertStringNotContainsString('Studio Bianchi', $documento);
    }

    public function testUnCorpoGiaDocumentoNonVieneIncapsulato(): void
    {
        $html = '<html><body><p>Già pronto</p></body></html>';

        $this->assertSame($html, MailPreview::document($html));
    }
}
