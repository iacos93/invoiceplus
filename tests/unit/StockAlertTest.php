<?php

namespace Tests\Unit;

use App\Services\StockAlert;
use CodeIgniter\Test\CIUnitTestCase;

final class StockAlertTest extends CIUnitTestCase
{
    private function prodotto(int $id, ?string $min, ?string $since = null): array
    {
        return ['product_id' => $id, 'product_sku' => 'P' . $id, 'product_name' => 'Prodotto ' . $id, 'product_min_stock' => $min, 'product_low_since' => $since];
    }

    public function testAvvisaSoloChiScendeAdesso(): void
    {
        $prodotti = [
            $this->prodotto(1, '5'),                 // appena sceso
            $this->prodotto(2, '5', '2026-12-01'),   // già sotto: niente nuovo avviso
            $this->prodotto(3, '5', '2026-12-01'),   // risalito
            $this->prodotto(4, '5'),                 // sopra
            $this->prodotto(5, '5'),                 // a magazzino senza movimenti
        ];
        $livelli = [
            1 => ['level' => 5.0, 'movements' => 2],
            2 => ['level' => 1.0, 'movements' => 1],
            3 => ['level' => 9.0, 'movements' => 3],
            4 => ['level' => 6.0, 'movements' => 1],
            5 => ['level' => 0.0, 'movements' => 0],
        ];

        $r = StockAlert::classify($prodotti, $livelli);

        $this->assertSame([1, 2], array_column($r['low'], 'product_id'), 'uguale alla scorta conta come sotto');
        $this->assertSame([1], array_column($r['new'], 'product_id'));
        $this->assertSame([3], $r['recovered']);
    }

    public function testSenzaScortaMinimaNessunAvviso(): void
    {
        $r = StockAlert::classify([$this->prodotto(1, null)], [1 => ['level' => -3.0, 'movements' => 1]]);

        $this->assertSame([], $r['low']);
    }

    public function testEmailSegnaINuovi(): void
    {
        helper('ip_helpers');
        $riga  = $this->prodotto(1, '5') + ['level' => 2.0];
        $testo = StockAlert::emailBody(['low' => [$riga, $this->prodotto(2, '3') + ['level' => 0.0]], 'new' => [$riga]], 'Azienda Esempio', 'https://example.test/stock');

        $this->assertStringContainsString('* NUOVO P1 Prodotto 1', $testo);
        $this->assertStringContainsString('- P2 Prodotto 2', $testo);
        $this->assertStringContainsString('https://example.test/stock', $testo);
    }
}
