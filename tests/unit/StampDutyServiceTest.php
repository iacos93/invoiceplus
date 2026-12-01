<?php

use App\Services\StampDutyService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Bollo virtuale: quando è dovuto e quando va versato.
 *
 * @internal
 */
final class StampDutyServiceTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper('ip');
    }

    /** @return list<array<string, mixed>> */
    private function items(float $amount, float $rate = 0.0, ?string $natura = 'N2.2'): array
    {
        return [[
            'item_quantity' => 1, 'item_price' => $amount, 'item_subtotal' => $amount,
            'item_discount' => 0, 'item_tax_rate_percent' => $rate, 'item_tax_rate_natura' => $natura,
        ]];
    }

    public function testDueOnlyAboveTheThreshold(): void
    {
        $this->assertSame(0.0, StampDutyService::dueOn([], $this->items(77.47)));
        $this->assertSame(2.0, StampDutyService::dueOn([], $this->items(77.48)));
    }

    public function testTaxableLinesDoNotCount(): void
    {
        $this->assertSame(0.0, StampDutyService::dueOn([], $this->items(1000, 22.0, null)));
    }

    public function testForcedModesWin(): void
    {
        $this->assertSame(0.0, StampDutyService::dueOn(['invoice_stamp_mode' => 'no'], $this->items(1000)));
        $this->assertSame(2.0, StampDutyService::dueOn(['invoice_stamp_mode' => 'si'], $this->items(10, 22.0, null)));
    }

    public function testDocumentDiscountLowersTheExemptAmount(): void
    {
        $this->assertSame(0.0, StampDutyService::dueOn(['invoice_discount_amount' => 30], $this->items(100)));
    }

    public function testCreditNoteCountsAsPositive(): void
    {
        $credit = ['creditinvoice_parent_id' => 5, 'invoice_total' => -100];

        $this->assertSame(2.0, StampDutyService::dueOn($credit, $this->items(-100)));
    }

    public function testCartaDocenteHasNoStamp(): void
    {
        $this->assertSame(0.0, StampDutyService::dueOn(['invoice_carta_docente' => 't'], $this->items(500)));
    }

    public function testDeadlinesSkipWeekends(): void
    {
        // 31 maggio 2026 è domenica.
        $this->assertSame('2026-06-01', StampDutyService::deadline(2026, 1));
        $this->assertSame('2026-09-30', StampDutyService::deadline(2026, 2));
        // 28 febbraio 2027 è domenica.
        $this->assertSame('2027-03-01', StampDutyService::deadline(2026, 4));
    }

    public function testDeferralStopsWhenTheRunningSumPassesTheLimit(): void
    {
        $schedule = StampDutyService::schedule(2026, [
            1 => ['count' => 1500, 'amount' => 3000.0],
            2 => ['count' => 1500, 'amount' => 3000.0],
        ]);

        $this->assertTrue($schedule[1]['deferrable']);
        $this->assertFalse($schedule[2]['deferrable']);
        $this->assertSame('2522', $schedule[2]['tax_code']);
    }

    public function testPeriodLabelFitsTheF24Column(): void
    {
        $this->assertLessThanOrEqual(20, mb_strlen(StampDutyService::periodLabel(2026, 4)));
    }
}
