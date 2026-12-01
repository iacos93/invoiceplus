<?php

use App\Services\StockService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Giacenze: apertura dal primo movimento, vendite e inventari.
 *
 * @internal
 */
final class StockServiceTest extends CIUnitTestCase
{
    private const SALES = [
        ['date' => '2025-12-20', 'quantity' => 100.0],
        ['date' => '2026-02-10', 'quantity' => 3.0],
        ['date' => '2026-03-10', 'quantity' => -1.0],
    ];

    public function testSalesBeforeTheFirstMovementAreIgnored(): void
    {
        $movements = [['date' => '2026-01-01', 'quantity' => 10.0]];

        $this->assertSame(8.0, StockService::level($movements, self::SALES));
        $this->assertSame(7.0, StockService::level($movements, self::SALES, '2026-02-28'));
        $this->assertSame(0.0, StockService::level([], self::SALES));
    }

    public function testInventoryBringsTheLevelToTheCountedQuantity(): void
    {
        $movements = [['date' => '2026-01-01', 'quantity' => 10.0]];
        $delta     = StockService::signedQuantity(StockService::INVENTORY, 5, $movements, self::SALES, '2026-02-28');

        $this->assertSame(-2.0, $delta);
        $movements[] = ['date' => '2026-02-28', 'quantity' => $delta];
        $this->assertSame(5.0, StockService::level($movements, self::SALES, '2026-02-28'));
    }

    public function testFirstInventoryAccountsForSameDaySales(): void
    {
        $delta = StockService::signedQuantity(StockService::INVENTORY, 20, [], self::SALES, '2026-02-10');

        $this->assertSame(20.0, StockService::level([['date' => '2026-02-10', 'quantity' => $delta]], self::SALES, '2026-02-10'));
    }

    public function testLoadAndUnloadForceTheSign(): void
    {
        $this->assertSame(4.0, StockService::signedQuantity(StockService::LOAD, -4, [], [], '2026-01-01'));
        $this->assertSame(-4.0, StockService::signedQuantity(StockService::UNLOAD, 4, [], [], '2026-01-01'));
    }
}
