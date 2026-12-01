<?php

use App\Services\VatService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Liquidazione IVA: riporti, minimo di versamento, interessi e scadenze.
 *
 * @internal
 */
final class VatServiceTest extends CIUnitTestCase
{
    public function testCreditIsCarriedToTheNextPeriod(): void
    {
        $rows = VatService::settle(2026, VatService::MONTHLY, [
            1 => ['debit' => 100, 'credit' => 400],
            2 => ['debit' => 1000, 'credit' => 0],
        ]);

        $this->assertSame(0.0, $rows[0]['payable']);
        $this->assertSame(300.0, $rows[0]['credit_carried']);
        $this->assertSame(700.0, $rows[1]['payable']);
    }

    public function testOpeningCreditReducesTheFirstPeriod(): void
    {
        $rows = VatService::settle(2026, VatService::MONTHLY, [1 => ['debit' => 500]], 200);

        $this->assertSame(300.0, $rows[0]['payable']);
    }

    public function testQuarterlyAddsOnePercent(): void
    {
        $rows = VatService::settle(2026, VatService::QUARTERLY, [1 => ['debit' => 1000]]);

        $this->assertSame(10.0, $rows[0]['interest']);
        $this->assertSame(1010.0, $rows[0]['payable']);
        $this->assertSame('6031', $rows[0]['tax_code']);
    }

    public function testSmallDebtMovesForwardButNotPastDecember(): void
    {
        $rows = VatService::settle(2026, VatService::MONTHLY, [
            1  => ['debit' => 60],
            2  => ['debit' => 60],
            11 => ['debit' => 50],
        ]);

        $this->assertSame(0.0, $rows[0]['payable']);
        $this->assertSame(60.0, $rows[0]['debt_carried']);
        $this->assertSame(120.0, $rows[1]['payable']);
        // Novembre scade il 16 dicembre: si versa anche sotto il minimo.
        $this->assertSame(50.0, $rows[10]['payable']);
    }

    public function testPeriodsCoverTheWholeYear(): void
    {
        $quarters = VatService::periods(2028, VatService::QUARTERLY);

        $this->assertCount(4, $quarters);
        $this->assertSame('2028-03-31', $quarters[0]['to']);
        $this->assertSame('2028-02-29', VatService::periods(2028, VatService::MONTHLY)[1]['to']);
    }

    public function testDeadlines(): void
    {
        // 16 maggio 2026 è sabato.
        $this->assertSame('2026-05-18', VatService::deadline(2026, 1, VatService::QUARTERLY));
        $this->assertSame('2026-08-20', VatService::deadline(2026, 7, VatService::MONTHLY));
        // 16 gennaio 2027 è sabato.
        $this->assertSame('2027-01-18', VatService::deadline(2026, 12, VatService::MONTHLY));
        $this->assertSame('6012', VatService::taxCode(12, VatService::MONTHLY));
    }
}
