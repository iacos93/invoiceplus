<?php

namespace Tests\Unit;

use App\Services\StockReceiving;
use CodeIgniter\Test\CIUnitTestCase;

final class StockReceivingTest extends CIUnitTestCase
{
    private function riga(string $descrizione, float $quantita = 1, array $codici = [], ?string $tipo = null): array
    {
        return ['description' => $descrizione, 'quantity' => $quantita, 'price' => 10.0, 'codes' => $codici, 'type' => $tipo];
    }

    public function testIlCodiceArticoloVinceSullaDescrizione(): void
    {
        $a = StockReceiving::lineKey($this->riga('Toner nero 2000 pagine', 1, ['COD. FORNITORE' => 'tn-100']));
        $b = StockReceiving::lineKey($this->riga('TONER NERO (nuova confezione)', 1, ['COD. FORNITORE' => 'TN-100']));

        $this->assertSame($a, $b);
    }

    public function testSenzaCodiceContaLaDescrizioneNormalizzata(): void
    {
        $this->assertSame(
            StockReceiving::lineKey($this->riga('Carta  A4 80g')),
            StockReceiving::lineKey($this->riga(' carta a4 80g'))
        );
    }

    public function testPianoDistingueLeRighe(): void
    {
        $righe = [
            $this->riga('Carta A4', 10),
            $this->riga('Toner', 2, ['SKU' => 'T1']),
            $this->riga('Sconto merce', 1, [], 'SC'),
            $this->riga('Penne', 0),
            $this->riga('Cartucce', 3),
            $this->riga('Canone assistenza', 1),
        ];
        $links = [
            StockReceiving::lineKey($righe[0]) => ['product_id' => 7, 'factor' => 12.0],
            StockReceiving::lineKey($righe[1]) => ['product_id' => 8, 'factor' => 1.0],
            StockReceiving::lineKey($righe[5]) => ['product_id' => 0, 'factor' => 1.0],
        ];

        $piano = StockReceiving::plan($righe, $links, [1]);

        $this->assertSame(StockReceiving::STATUS_LINKED, $piano[0]['status']);
        $this->assertSame(7, $piano[0]['product_id']);
        $this->assertSame(10.0, $piano[0]['quantity']);
        $this->assertSame(120.0, $piano[0]['load'], '10 confezioni da 12 caricano 120 pezzi');
        $this->assertSame(StockReceiving::STATUS_LOADED, $piano[1]['status'], 'una riga già caricata non si ricarica');
        $this->assertSame(StockReceiving::STATUS_SKIP, $piano[2]['status']);
        $this->assertSame(StockReceiving::STATUS_SKIP, $piano[3]['status']);
        $this->assertSame(StockReceiving::STATUS_UNKNOWN, $piano[4]['status']);
        $this->assertSame(StockReceiving::STATUS_IGNORED, $piano[5]['status'], '«Non caricare» non si ripropone');
        $this->assertNull($piano[5]['product_id']);
        $this->assertSame(1, StockReceiving::pending($piano), 'solo la riga sconosciuta resta da segnalare');
    }

    public function testUnaRigaInNegativoContaPerQuanto(): void
    {
        $riga  = $this->riga('Toner', -3, ['SKU' => 'T1']);
        $piano = StockReceiving::plan([$riga], [StockReceiving::lineKey($riga) => ['product_id' => 8, 'factor' => 1.0]], []);

        $this->assertSame(StockReceiving::STATUS_LINKED, $piano[0]['status']);
        $this->assertSame(3.0, $piano[0]['load']);
    }

    public function testProdottoDallaRigaHaIlCostoScontato(): void
    {
        $riga = ['description' => 'Toner nero', 'price' => 50.0, 'discount_percent' => 10.0, 'discount_amount' => 5.0, 'codes' => ['SKU' => 'T1']];

        $prodotto = StockReceiving::productFromLine($riga, 'Fornitore di prova');

        $this->assertSame('Toner nero', $prodotto['product_name']);
        $this->assertSame('T1', $prodotto['product_sku']);
        $this->assertSame('40.0000', $prodotto['purchase_price']);
        $this->assertSame('Fornitore di prova', $prodotto['provider_name']);
        $this->assertSame('10.0000', StockReceiving::productFromLine($riga, 'F', 4.0)['purchase_price'], 'il costo è del pezzo, non della confezione');
    }
}
