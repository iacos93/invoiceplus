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

    public function testAdvanceIsSuggestedAndDeducted(): void
    {
        $previous = VatService::settle(2025, VatService::MONTHLY, [12 => ['debit' => 1000]]);
        $this->assertSame(880.0, VatService::suggestedAdvance($previous[11]));

        $small = VatService::settle(2025, VatService::MONTHLY, [12 => ['debit' => 110]]);
        $this->assertSame(0.0, VatService::suggestedAdvance($small[11]));

        $rows = VatService::settle(2026, VatService::MONTHLY, [12 => ['debit' => 1000]], 0, 880);
        $this->assertSame(120.0, $rows[11]['payable']);
        $this->assertSame(0.0, $rows[10]['advance']);
        // Acconto superiore al dovuto: resta a credito.
        $over = VatService::settle(2026, VatService::QUARTERLY, [4 => ['debit' => 100]], 0, 300);
        $this->assertSame(200.0, $over[3]['credit_carried']);
        // 27 dicembre 2026 è domenica.
        $this->assertSame('2026-12-28', VatService::advanceDeadline(2026));
    }

    public function testCashAccountingFollowsPaymentsAndTheOneYearLimit(): void
    {
        $entries = VatService::cashEntries([[
            'date' => '2026-01-10', 'total' => 122.0, 'tax' => 22.0,
            'payments' => [
                ['date' => '2026-03-01', 'amount' => 61.0],
                ['date' => '2027-06-01', 'amount' => 61.0],
            ],
        ]]);

        $this->assertSame([['date' => '2026-03-01', 'tax' => 11.0], ['date' => '2027-01-10', 'tax' => 11.0]], $entries);

        $credit = VatService::cashEntries([['date' => '2026-02-01', 'total' => -122.0, 'tax' => -22.0, 'payments' => []]]);
        $this->assertSame([['date' => '2026-02-01', 'tax' => -22.0]], $credit);

        $thirds = VatService::cashEntries([[
            'date' => '2026-01-01', 'total' => 3.0, 'tax' => 1.0,
            'payments' => array_fill(0, 3, ['date' => '2026-02-01', 'amount' => 1.0]),
        ]]);
        $this->assertEqualsWithDelta(1.0, array_sum(array_column($thirds, 'tax')), 0.0001);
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
