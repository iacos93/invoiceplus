<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il piè di card (pager e «Righe per pagina») prende sfondo, filetto e
 * rientro dal foglio di stile del tema. La regola era scritta solo per
 * .card, e Riconciliazione — l'elenco dei movimenti è una .ip-doc-section —
 * mostrava il selettore incollato al bordo sinistro, senza fondo né linea
 * sopra. Il difetto si vede solo con più movimenti della misura minima.
 *
 * @internal
 */
final class CardFooterStyleTest extends CIUnitTestCase
{
    public function testIlPieDiCardHaLoStileAncheDentroUnaSezioneDocumento(): void
    {
        $css = (string) file_get_contents(FCPATH . 'assets/core/css/custom.css');

        $this->assertSame(1, preg_match('~([^{}]*)\{[^}]*padding:\s*var\(--ip-card-foot-y\)\s+var\(--ip-card-pad-x\)~', $css, $regola), 'Regola del piè di card non trovata');
        $this->assertStringContainsString('.ip-doc-section', $regola[1], 'Il piè di card dentro .ip-doc-section resta senza stile');
    }

    public function testLElencoDeiMovimentiMetteIlPagerDentroLaSezione(): void
    {
        $vista = (string) file_get_contents(APPPATH . 'Views/reconciliation/index.php');

        // Il pager chiude la sezione dei movimenti: la regola qui sopra vale
        // solo se il piè sta davvero dentro una .ip-doc-section.
        $pager   = strpos($vista, 'layout/pager_footer');
        $this->assertNotFalse($pager);
        $prima   = substr($vista, 0, $pager);
        $apertura = strrpos($prima, '<section class="ip-doc-section">');
        $this->assertNotFalse($apertura);
        $this->assertStringNotContainsString('</section>', substr($prima, $apertura));
    }
}
