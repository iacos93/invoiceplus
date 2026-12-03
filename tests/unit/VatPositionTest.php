<?php

use App\Libraries\VatReport;
use App\Services\VatService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La card IVA della Bacheca: le righe di dettaglio devono sommare al saldo
 * della liquidazione anche con credito dall'anno prima, acconto versato e
 * interessi trimestrali, e l'IVA in split payment deve uscire dalla stessa
 * regola che la toglie dal debito.
 *
 * @internal
 */
final class VatPositionTest extends CIUnitTestCase
{
    /**
     * Il saldo come lo calcolava la card prima delle componenti: quanto si
     * versa nell'anno meno il credito che resta a dicembre. È il termine di
     * paragone delle righe.
     *
     * @param list<array<string, mixed>> $periodi
     */
    private function saldoVersato(array $periodi): float
    {
        $versato = 0.0;

        foreach ($periodi as $periodo) {
            $versato += (float) $periodo['payable'];
        }

        return round($versato - (float) $periodi[array_key_last($periodi)]['credit_carried'], 2);
    }

    public function testLeRigheSpieganoIlCreditoDallAnnoPrima(): void
    {
        $periodi   = VatService::settle(2026, VatService::QUARTERLY, [1 => ['debit' => 1000]], 500);
        $posizione = VatService::position($periodi);

        $this->assertSame(500.0, $posizione['opening']);
        $this->assertSame(5.0, $posizione['interest']);
        // IVA a debito meno detraibile direbbe 1.000: il credito spiega il resto.
        $this->assertSame(1000.0, $posizione['debit'] - $posizione['credit']);
        $this->assertSame(505.0, $posizione['net']);
        $this->assertSame($this->saldoVersato($periodi), $posizione['net']);
    }

    public function testLeRigheSpieganoLAccontoVersato(): void
    {
        $periodi   = VatService::settle(2026, VatService::QUARTERLY, [1 => ['debit' => 1000]], 0, 300);
        $posizione = VatService::position($periodi);

        $this->assertSame(300.0, $posizione['advance']);
        $this->assertSame(710.0, $posizione['net']);
        $this->assertSame(
            round($posizione['debit'] - $posizione['credit'] - $posizione['opening'] + $posizione['interest'] - $posizione['advance'], 2),
            $posizione['net']
        );
        $this->assertSame($this->saldoVersato($periodi), $posizione['net']);
    }

    public function testLeRigheSpieganoGliInteressiTrimestrali(): void
    {
        $periodi   = VatService::settle(2026, VatService::QUARTERLY, [1 => ['debit' => 1000]]);
        $posizione = VatService::position($periodi);

        $this->assertSame(10.0, $posizione['interest']);
        $this->assertSame(1000.0, $posizione['debit'] - $posizione['credit']);
        $this->assertSame(1010.0, $posizione['net']);
        $this->assertSame($this->saldoVersato($periodi), $posizione['net']);
    }

    public function testIlSaldoRestaQuelloDeiVersamentiAncheNegliAltriCasi(): void
    {
        $casi = [
            'credito consumato in parte'       => VatService::settle(2026, VatService::QUARTERLY, [
                1 => ['credit' => 1000.0],
                2 => ['debit' => 200.0],
            ]),
            'debito rinviato sotto il minimo'  => VatService::settle(2026, VatService::MONTHLY, [
                1 => ['debit' => 60.0],
                2 => ['debit' => 60.0],
            ]),
            'acconto superiore al dovuto'      => VatService::settle(2026, VatService::QUARTERLY, [4 => ['debit' => 100.0]], 0, 300),
        ];

        foreach ($casi as $nome => $periodi) {
            $posizione = VatService::position($periodi);

            $this->assertSame($this->saldoVersato($periodi), $posizione['net'], $nome);
            $this->assertSame(
                round($posizione['debit'] - $posizione['credit'] - $posizione['opening'] + $posizione['interest'] - $posizione['advance'], 2),
                $posizione['net'],
                $nome
            );
        }
    }

    public function testLoSpezzatinoUsaLaRegolaDellaLiquidazione(): void
    {
        // L'esigibilità «S» scelta in fattura è split anche con un cliente
        // normale: è la regola con cui settlement() toglie l'imposta dal
        // debito, quindi la card non può contarla diversamente.
        $this->assertSame('split', VatService::regime('S', '', 'company'));
        $this->assertSame('split', VatService::regime('', 'yes', 'company'));
        $this->assertSame('split', VatService::regime('', 'auto', 'pa'));
        $this->assertSame('ordinaria', VatService::regime('', 'auto', 'company'));
        $this->assertSame('differita', VatService::regime('D', '', 'company'));

        $vendite = [
            ['regime' => 'ordinaria', 'tax' => 100.0],
            ['regime' => 'split', 'tax' => 22.0],
            ['regime' => 'split', 'tax' => 10.0],
            ['regime' => 'differita', 'tax' => 5.0],
        ];

        $this->assertSame(32.0, (new VatReport())->splitVat($vendite));
    }
}
