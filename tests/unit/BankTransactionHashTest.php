<?php

use App\Models\BankTransactionModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Impronta anti-duplicato dei movimenti bancari.
 *
 * Lo stesso estratto conto, esportato in due formati, scrive la causale con
 * le stesse parole in ordine diverso («Fornitore — Fattura 12» e «Fattura 12
 * — Fornitore»): con l'ordine nell'impronta il secondo import creava una
 * copia di ogni movimento, e le copie tenevano occupati i documenti nella
 * Riconciliazione.
 *
 * @internal
 */
final class BankTransactionHashTest extends CIUnitTestCase
{
    private function hash(string $description, string $date = '2026-01-12', float $amount = -752.85, ?int $account = 1): string
    {
        return (new BankTransactionModel())->hashFor($date, $amount, $description, $account);
    }

    public function testLaStessaCausaleConLeParoleInOrdineDiversoHaLaStessaImpronta(): void
    {
        $prima = 'Preventivo n. 4403 del 11/12/2025 — BATFLEX SRL';
        $dopo  = 'BATFLEX SRL — Preventivo n. 4403 del 11/12/2025';

        $this->assertSame($this->hash($prima), $this->hash($dopo));
    }

    public function testLaPunteggiaturaNonCambiaLImpronta(): void
    {
        $this->assertSame(
            $this->hash('Fattura n. 99 del 09/11/2025 - Servizio'),
            $this->hash('FATTURA N 99 DEL 09 11 2025 SERVIZIO')
        );
    }

    public function testCausaliDiverseRestanoMovimentiDiversi(): void
    {
        $this->assertNotSame(
            $this->hash('Preventivo 4403 BATFLEX'),
            $this->hash('Preventivo 4404 BATFLEX')
        );
    }

    public function testDataImportoEContoFannoParteDellImpronta(): void
    {
        $base = $this->hash('Preventivo 4403 BATFLEX');

        $this->assertNotSame($base, $this->hash('Preventivo 4403 BATFLEX', '2026-01-13'));
        $this->assertNotSame($base, $this->hash('Preventivo 4403 BATFLEX', '2026-01-12', -752.86));
        $this->assertNotSame($base, $this->hash('Preventivo 4403 BATFLEX', '2026-01-12', -752.85, 2));
        $this->assertNotSame($base, $this->hash('Preventivo 4403 BATFLEX', '2026-01-12', -752.85, null));
    }

    public function testUnaCausaleSenzaParoleRestaIlTestoNormalizzato(): void
    {
        $this->assertSame('— / —', BankTransactionModel::descriptionKey(' — / — '));
        $this->assertSame('***', BankTransactionModel::descriptionKey('***'));
    }
}
