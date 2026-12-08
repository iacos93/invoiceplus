<?php

use App\Services\PrimaNota;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PrimaNotaTest extends CIUnitTestCase
{
    /** @return array{date: string, amount: float, description: string, kind: string} */
    private function riga(string $date, float $amount, string $description = 'Movimento'): array
    {
        return ['date' => $date, 'amount' => $amount, 'description' => $description, 'kind' => $amount >= 0 ? 'payment' : 'expense'];
    }

    public function testIlSaldoProgressivoSegueLeDateENonLOrdineDiLettura(): void
    {
        $nota = PrimaNota::build(1000.0, null, [
            $this->riga('2026-03-10', -200.0, 'Affitto'),
            $this->riga('2026-03-01', 500.0, 'Fattura 1'),
        ]);

        $this->assertSame(['Fattura 1', 'Affitto'], array_column($nota['rows'], 'description'));
        $this->assertSame([1500.0, 1300.0], array_column($nota['rows'], 'balance'));
        $this->assertSame(1000.0, $nota['opening']);
        $this->assertSame(500.0, $nota['in']);
        $this->assertSame(200.0, $nota['out']);
        $this->assertSame(1300.0, $nota['closing']);
    }

    public function testNellaStessaGiornataLeEntratePrecedonoLeUscite(): void
    {
        $nota = PrimaNota::build(0.0, null, [
            $this->riga('2026-03-01', -50.0, 'Uscita'),
            $this->riga('2026-03-01', 80.0, 'Entrata'),
        ]);

        $this->assertSame(['Entrata', 'Uscita'], array_column($nota['rows'], 'description'));
    }

    public function testIMovimentiPrimaDelPeriodoFinisconoNelSaldoDiPartenza(): void
    {
        $nota = PrimaNota::build(100.0, null, [
            $this->riga('2025-12-20', 400.0),
            $this->riga('2026-01-05', -30.0),
            $this->riga('2027-01-02', 999.0),
        ], '2026-01-01', '2026-12-31');

        $this->assertCount(1, $nota['rows']);
        $this->assertSame(500.0, $nota['opening']);
        $this->assertSame(470.0, $nota['closing']);
    }

    public function testIMovimentiPrimaDellAperturaSonoGiaNelSaldoIniziale(): void
    {
        // Come BankAccountModel::balances(): contarli di nuovo li sommerebbe
        // due volte al saldo letto sull'estratto conto il giorno d'apertura.
        $nota = PrimaNota::build(1000.0, '2026-02-01', [
            $this->riga('2026-01-15', 300.0),
            $this->riga('2026-02-01', -100.0),
        ]);

        $this->assertSame(1, $nota['before_opening']);
        $this->assertSame(1000.0, $nota['opening']);
        $this->assertSame(900.0, $nota['closing']);
    }

    public function testIlCsvHaSaldoInizialeEntrateUsciteESaldoFinale(): void
    {
        $rows = PrimaNota::csvRows(PrimaNota::build(10.0, null, [
            $this->riga('2026-03-01', 1234.5, 'Fattura 1'),
            $this->riga('2026-03-02', -4.5, 'Commissione'),
        ]));

        $this->assertSame(['', 'Saldo iniziale', '', '', '10,00'], $rows[0]);
        $this->assertSame(['2026-03-01', 'Fattura 1', '1234,50', '', '1244,50'], $rows[1]);
        $this->assertSame(['2026-03-02', 'Commissione', '', '4,50', '1240,00'], $rows[2]);
        $this->assertSame(['', 'Saldo finale', '', '', '1240,00'], $rows[3]);
    }
}
