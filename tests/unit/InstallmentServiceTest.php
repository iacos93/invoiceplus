<?php

use App\Services\InstallmentService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Piano delle rate: somme al centesimo, date a fine mese, incassi in ordine.
 *
 * @internal
 */
final class InstallmentServiceTest extends CIUnitTestCase
{
    public function testRoundingGoesToTheLastInstallment(): void
    {
        $rows = InstallmentService::generate(100, 3, '2026-01-15');

        $this->assertSame([33.33, 33.33, 33.34], array_column($rows, 'amount'));
        $this->assertSame(['2026-01-15', '2026-02-15', '2026-03-15'], array_column($rows, 'date'));
    }

    public function testMonthShiftDoesNotOverflow(): void
    {
        $rows = InstallmentService::generate(90, 3, '2026-01-31');

        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], array_column($rows, 'date'));
    }

    public function testEndOfMonth(): void
    {
        $rows = InstallmentService::generate(60, 2, '2026-04-10', 2, true);

        $this->assertSame(['2026-04-30', '2026-06-30'], array_column($rows, 'date'));
    }

    public function testRescaleKeepsProportionsAndSum(): void
    {
        $rows = InstallmentService::rescale([
            ['date' => '2026-01-01', 'amount' => 25.0],
            ['date' => '2026-02-01', 'amount' => 75.0],
        ], 200.01);

        $this->assertSame([50.0, 150.01], array_map('floatval', array_column($rows, 'amount')));
    }

    public function testScheduleShowsOneRowPerOpenInstallment(): void
    {
        $rows = InstallmentService::expand(
            [
                ['invoice_id' => 1, 'invoice_date_due' => '2026-02-10', 'invoice_balance' => 150.0],
                ['invoice_id' => 2, 'invoice_date_due' => '2026-02-20', 'invoice_balance' => 10.0],
            ],
            [1 => InstallmentService::generate(300, 3, '2026-01-10')],
            '2026-02-15'
        );

        $this->assertSame(['2026-02-10', '2026-02-20', '2026-03-10'], array_column($rows, 'invoice_date_due'));
        $this->assertSame([50.0, 10.0, 100.0], array_map('floatval', array_column($rows, 'invoice_balance')));
        $this->assertSame(5, $rows[0]['days_overdue']);
        $this->assertSame(-23, $rows[2]['days_overdue']);
    }

    public function testAgingPutsEachInstallmentInItsOwnRange(): void
    {
        $row = ['client_id' => 7, 'client_name' => 'Zeta', 'client_surname' => ''];
        $out = InstallmentService::addToAging(
            [['client_id' => 3, 'client_namesurname' => 'Alfa', 'range_1' => '10.00', 'total_balance' => '10.00']],
            [
                $row + ['days_overdue' => 45, 'invoice_balance' => 100.0],
                $row + ['days_overdue' => 15, 'invoice_balance' => 50.0],
                $row + ['days_overdue' => -15, 'invoice_balance' => 50.0],
            ]
        );

        $this->assertSame(['Alfa', 'Zeta'], array_column($out, 'client_namesurname'));
        $this->assertSame(50.0, $out[1]['range_1']);
        $this->assertSame(100.0, $out[1]['range_2']);
        $this->assertSame(150.0, $out[1]['total_balance']);
    }

    public function testPaymentsCoverTheOldestFirst(): void
    {
        $plan = InstallmentService::generate(300, 3, '2026-01-10');
        $open = InstallmentService::allocate($plan, 150);

        $this->assertSame([0.0, 50.0, 100.0], array_map('floatval', array_column($open, 'open')));
        $this->assertSame('2026-02-10', InstallmentService::nextDue($plan, 150));
        $this->assertSame('2026-03-10', InstallmentService::nextDue($plan, 300));
        $this->assertNull(InstallmentService::nextDue([], 0));
    }
}
