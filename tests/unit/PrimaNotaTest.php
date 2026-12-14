<?php

use App\Services\PrimaNota;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PrimaNotaTest extends CIUnitTestCase
{
    /** @return array{date: string, amount: float, description: string, kind: string, account_id: int, account_name: string} */
    private function riga(string $date, float $amount, string $description = 'Movimento', int $account = 1): array
    {
        return [
            'date'         => $date,
            'amount'       => $amount,
            'description'  => $description,
            'kind'         => $amount >= 0 ? 'payment' : 'expense',
            'account_id'   => $account,
            'account_name' => 'Conto ' . $account,
        ];
    }

    /**
     * @return array{
     *     0: list<array{id: int, name: string, opening: float, opening_date: ?string}>,
     *     1: list<array{date: string, amount: float, description: string, kind: string, account_id: int, account_name: string}>
     * }
     */
    private function dueConti(): array
    {
        return [
            [
                ['id' => 1, 'name' => 'Contanti', 'opening' => 100.0, 'opening_date' => null],
                ['id' => 2, 'name' => 'Banca', 'opening' => 200.0, 'opening_date' => '2026-02-01'],
            ],
            [
                $this->riga('2026-03-02', -50.0, 'Spesa banca', 2),
                $this->riga('2026-03-01', 30.0, 'Incasso contanti', 1),
                // Precede l'apertura del conto 2: è già nel suo saldo iniziale.
                $this->riga('2026-01-15', 40.0, 'Prima dell apertura', 2),
            ],
        ];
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

    public function testIlFiltroPerSegnoNonCambiaItotaliNeIlSaldo(): void
    {
        $righe = [
            $this->riga('2026-03-01', 50.0, 'Entrata'),
            $this->riga('2026-03-02', -30.0, 'Uscita'),
        ];

        $entrate = PrimaNota::build(100.0, null, $righe, null, null, 'in');
        $uscite  = PrimaNota::build(100.0, null, $righe, null, null, 'out');

        $this->assertSame(['Entrata'], array_column($entrate['rows'], 'description'));
        $this->assertSame(['Uscita'], array_column($uscite['rows'], 'description'));
        $this->assertSame(50.0, $entrate['in']);
        $this->assertSame(30.0, $entrate['out']);
        $this->assertSame(120.0, $entrate['closing']);
        $this->assertSame(120.0, $uscite['closing']);
    }

    public function testLaVistaTuttiIContiHaUnSaldoUnicoERispettaLeAperture(): void
    {
        [$accounts, $entries] = $this->dueConti();
        $nota = PrimaNota::buildAll($accounts, $entries);

        $this->assertSame(['Incasso contanti', 'Spesa banca'], array_column($nota['rows'], 'description'));
        $this->assertSame(['Contanti', 'Banca'], array_column($nota['rows'], 'account_name'));
        $this->assertSame([330.0, 280.0], array_column($nota['rows'], 'balance'));
        $this->assertSame(300.0, $nota['opening']);
        $this->assertSame(30.0, $nota['in']);
        $this->assertSame(50.0, $nota['out']);
        $this->assertSame(280.0, $nota['closing']);
        $this->assertSame(1, $nota['before_opening']);
        $this->assertSame(['Contanti', 'Banca'], array_column($nota['accounts'], 'name'));
        $this->assertSame([130.0, 150.0], array_column($nota['accounts'], 'balance'));
        $this->assertSame([1, 1], array_column($nota['accounts'], 'count'));
    }

    public function testTuttiIContiConIlFiltroPerSegnoTieneIlSaldoVero(): void
    {
        // Il saldo progressivo di «Tutti i conti» si ricalcolava sulle sole
        // righe mostrate: con «Uscite» il saldo finale perdeva le entrate
        // (250 invece di 280) e con «Entrate» le uscite (330 invece di 280),
        // mentre sul conto singolo il filtro non toccava il saldo.
        [$accounts, $entries] = $this->dueConti();

        $uscite  = PrimaNota::buildAll($accounts, $entries, null, null, 'out');
        $entrate = PrimaNota::buildAll($accounts, $entries, null, null, 'in');

        $this->assertSame(['Spesa banca'], array_column($uscite['rows'], 'description'));
        $this->assertSame([280.0], array_column($uscite['rows'], 'balance'));
        $this->assertSame(280.0, $uscite['closing']);
        $this->assertSame(['Incasso contanti'], array_column($entrate['rows'], 'description'));
        $this->assertSame([330.0], array_column($entrate['rows'], 'balance'));
        $this->assertSame(280.0, $entrate['closing']);
        $this->assertSame(300.0, $entrate['opening']);
        $this->assertSame([1, 0], array_column($entrate['accounts'], 'count'));
    }

    public function testUnContoSceltoMostraLeSueRigheETieneIlRiepilogoDegliAltri(): void
    {
        [$accounts, $entries] = $this->dueConti();
        $nota = PrimaNota::buildAll($accounts, $entries, null, null, null, 2);

        $this->assertSame(['Spesa banca'], array_column($nota['rows'], 'description'));
        $this->assertSame('Banca', $nota['rows'][0]['account_name']);
        $this->assertSame(200.0, $nota['opening']);
        $this->assertSame(150.0, $nota['closing']);
        $this->assertSame([130.0, 150.0], array_column($nota['accounts'], 'balance'));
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

    public function testIlCsvDiTuttiIContiPortaIlConto(): void
    {
        [$accounts, $entries] = $this->dueConti();
        $rows = PrimaNota::csvRows(PrimaNota::buildAll($accounts, $entries), true);

        $this->assertSame(['Conto', 'Data', 'Descrizione', 'Entrate', 'Uscite', 'Saldo'], PrimaNota::csvHeader(true));
        $this->assertSame(['', '', 'Saldo iniziale', '', '', '300,00'], $rows[0]);
        $this->assertSame(['Contanti', '2026-03-01', 'Incasso contanti', '30,00', '', '330,00'], $rows[1]);
        $this->assertSame(['Banca', '2026-03-02', 'Spesa banca', '', '50,00', '280,00'], $rows[2]);
        $this->assertSame(['', '', 'Saldo finale', '', '', '280,00'], $rows[3]);
    }
}
