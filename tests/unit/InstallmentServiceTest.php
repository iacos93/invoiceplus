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
