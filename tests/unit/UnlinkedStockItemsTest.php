<?php

namespace Tests\Unit;

use App\Services\UnlinkedStockItems;
use CodeIgniter\Test\CIUnitTestCase;

final class UnlinkedStockItemsTest extends CIUnitTestCase
{
    private const PRODOTTI = [
        ['product_name' => 'Toner nero', 'product_sku' => 'TN-1'],
        ['product_name' => 'Carta A4', 'product_sku' => ''],
    ];

    public function testSegnalaLeRigheAManoConNomeOCodiceDiUnProdotto(): void
    {
        $righe = [
            ['item_name' => 'toner  NERO', 'item_code' => '', 'item_product_id' => null],
            ['item_name' => 'Ricarica speciale', 'item_code' => 'tn-1', 'item_product_id' => ''],
            ['item_name' => 'Carta A4', 'item_code' => '', 'item_product_id' => 4],
            ['item_name' => 'Assistenza', 'item_code' => '', 'item_product_id' => null],
        ];

        $this->assertSame(['toner  NERO', 'Ricarica speciale'], UnlinkedStockItems::match($righe, self::PRODOTTI));
    }

    public function testNessunAvvisoSenzaRigheDaCollegare(): void
    {
        $this->assertNull(UnlinkedStockItems::warning([]));
        $this->assertStringContainsString('Toner nero', (string) UnlinkedStockItems::warning(['Toner nero']));
    }
}
