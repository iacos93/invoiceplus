<?php

namespace Tests\Unit;

use App\Models\ItemModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La casella «Non nelle fatture ricorrenti» arriva dal modulo come «1» (o
 * vuoto): solo un valore affermativo la accende, tutto il resto è «no», così
 * una riga non esce dalle ricorrenti per un campo mancante o sporco.
 *
 * @internal
 */
final class ItemSkipRecurringTest extends CIUnitTestCase
{
    public function testSoloUnValoreAffermativoAccendeLaCasella(): void
    {
        $model = new ItemModel();

        foreach ([1, '1', true, 'on'] as $valore) {
            $this->assertSame(1, $model->dbArrayFromItem(['item_skip_recurring' => $valore])['item_skip_recurring']);
        }

        foreach ([0, '0', '', null, false, 'no', 'x'] as $valore) {
            $this->assertSame(0, $model->dbArrayFromItem(['item_skip_recurring' => $valore])['item_skip_recurring']);
        }

        $this->assertSame(0, $model->dbArrayFromItem([])['item_skip_recurring']);
    }
}
