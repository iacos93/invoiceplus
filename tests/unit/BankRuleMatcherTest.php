<?php

use App\Services\BankRuleMatcher;
use App\Services\ReconciliationService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Regole dei movimenti senza documento e ripartizione di un bonifico su più
 * documenti: entrambe decidono da sole, quindi devono sbagliare per eccesso
 * di prudenza, mai il contrario.
 *
 * @internal
 */
final class BankRuleMatcherTest extends CIUnitTestCase
{
    private static function regola(int $id, string $parola, string $verso, string $etichetta): array
    {
        return ['rule_id' => $id, 'rule_pattern' => $parola, 'rule_direction' => $verso, 'rule_label' => $etichetta];
    }

    private static function movimento(float $importo, string $causale): array
    {
        return ['transaction_amount' => $importo, 'transaction_description' => $causale];
    }

    public function testParolaInteraNonPezzoDiParola(): void
    {
        $regole = [self::regola(1, 'comm', 'any', 'Commissioni')];

        $this->assertNull(BankRuleMatcher::match($regole, self::movimento(-5, 'BONIFICO COMMERCIALE ESEMPIO')));
        $this->assertSame(1, BankRuleMatcher::match($regole, self::movimento(-5, 'Comm. bonifico'))['rule_id']);
    }

    public function testVerso(): void
    {
        $regole = [self::regola(1, 'F24', 'out', 'Imposte')];

        $this->assertNull(BankRuleMatcher::match($regole, self::movimento(100, 'RIMBORSO F24')), 'Un\'entrata non è un pagamento F24');
        $this->assertNotNull(BankRuleMatcher::match($regole, self::movimento(-100, 'DELEGA F24 TELEMATICA')));
    }

    public function testVinceLaRegolaPiuSpecifica(): void
    {
        $regole = [
            self::regola(1, 'F24', 'any', 'Imposte'),
            self::regola(2, 'F24 INPS', 'any', 'Contributi'),
        ];

        $this->assertSame('Contributi', BankRuleMatcher::match($regole, self::movimento(-1, 'PAGAMENTO F24 INPS'))['rule_label']);
        $this->assertSame('Imposte', BankRuleMatcher::match($regole, self::movimento(-1, 'PAGAMENTO F24 ERARIO'))['rule_label']);
    }

    public function testParolaVuotaNonClassificaTutto(): void
    {
        $this->assertNull(BankRuleMatcher::match([self::regola(1, ' - ', 'any', 'X')], self::movimento(-1, 'QUALUNQUE')));
    }

    /* ----------------------------------------------------- ripartizione */

    public function testUnSoloDocumentoRiceveTutto(): void
    {
        $this->assertSame([150.0], ReconciliationService::allocate(150.0, [100.0]));
    }

    public function testPiuDocumentiSuiResidui(): void
    {
        $this->assertSame([122.0, 244.0], ReconciliationService::allocate(366.0, [122.0, 244.0]));
    }

    public function testLUltimoPrendeQuelloCheResta(): void
    {
        $this->assertSame([122.0, 78.0], ReconciliationService::allocate(200.0, [122.0, 244.0]), 'Pagamento parziale della seconda');
        $this->assertSame([100.0, 50.0], ReconciliationService::allocate(150.0, [100.0, 20.0]), 'L\'eccedenza resta sull\'ultimo, come con un solo documento');
    }

    public function testResiduoAZeroNonRiceveNiente(): void
    {
        $this->assertSame([0.0, 50.0], ReconciliationService::allocate(50.0, [0.0, 50.0]));
    }
}
