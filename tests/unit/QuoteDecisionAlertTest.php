<?php

use App\Libraries\QuoteDecisionAlert;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La mail al titolare quando un cliente decide su un preventivo: dice chi ha
 * risposto, cosa è successo e cosa fare, e porta al preventivo.
 *
 * @internal
 */
final class QuoteDecisionAlertTest extends CIUnitTestCase
{
    public function testLApprovazioneDiceCliente_Totale_E_CosaFare(): void
    {
        $mail = QuoteDecisionAlert::compose(true, '2026/0012', 'Cliente Uno S.p.A.', '1.220,00 €', 'Esempio Srl', 'https://esempio.test/quotes/view/12');

        $this->assertSame('Preventivo 2026/0012 approvato — Esempio Srl', $mail['subject']);

        foreach (['APPROVATO', 'Cliente Uno S.p.A.', '1.220,00 €', 'trasformarlo in fattura', 'https://esempio.test/quotes/view/12'] as $atteso) {
            $this->assertStringContainsString($atteso, $mail['body']);
        }
    }

    public function testIlRifiutoNonPromettePiuUnaFattura(): void
    {
        $mail = QuoteDecisionAlert::compose(false, '2026/0012', 'Cliente Uno S.p.A.', '1.220,00 €', 'Esempio Srl', 'https://esempio.test/q');

        $this->assertStringContainsString('rifiutato', $mail['subject']);
        $this->assertStringContainsString('RIFIUTATO', $mail['body']);
        $this->assertStringNotContainsString('fattura', $mail['body']);
        $this->assertStringNotContainsString('1.220,00', $mail['body'], 'Il totale interessa solo se approvato');
    }

    public function testSenzaClienteNeTotaleLaFraseResta(): void
    {
        $mail = QuoteDecisionAlert::compose(true, '#7', '', '', 'Esempio Srl', 'https://esempio.test/q');

        $this->assertStringContainsString('Il preventivo #7 è stato APPROVATO dal cliente.', $mail['body']);
        $this->assertStringNotContainsString('()', $mail['body']);
    }
}
