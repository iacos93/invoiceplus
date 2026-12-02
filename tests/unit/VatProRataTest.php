<?php

namespace Tests\Unit;

use App\Services\VatService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Pro rata definitivo come lo descrive l'art. 19-bis, c. 1, DPR 633/1972:
 * operazioni con diritto a detrazione su quelle stesse più le esenti,
 * arrotondato all'unità «superiore o inferiore a seconda che la parte
 * decimale superi o meno i cinque decimi».
 *
 * @internal
 */
final class VatProRataTest extends CIUnitTestCase
{
    public function testSenzaOperazioniNonCeUnaPercentuale(): void
    {
        $this->assertNull(VatService::definitiveProRata(0.0, 0.0));
    }

    public function testSoloOperazioniConDirittoDa100(): void
    {
        $this->assertSame(100, VatService::definitiveProRata(5000.0, 0.0));
    }

    public function testSoloEsenteDaZero(): void
    {
        $this->assertSame(0, VatService::definitiveProRata(0.0, 800.0));
    }

    public function testArrotondaAllUnitaSuperioreSoloOltreICinqueDecimi(): void
    {
        // 86,5% esatto: la parte decimale non supera cinque decimi, resta 86.
        $this->assertSame(86, VatService::definitiveProRata(173.0, 27.0));
        // 86,51%: la supera, sale a 87.
        $this->assertSame(87, VatService::definitiveProRata(8651.0, 1349.0));
        // 86,49%: scende.
        $this->assertSame(86, VatService::definitiveProRata(8649.0, 1351.0));
    }

    public function testLeVenditeSiClassificanoPerNatura(): void
    {
        // Imponibili e non imponibili (N3.x) e inversione contabile (N6.x)
        // danno diritto a detrazione; N4 è esente; N1, N2 e il resto no.
        $this->assertSame('right', VatService::proRataBucket(22.0, null));
        $this->assertSame('right', VatService::proRataBucket(0.0, 'N3.1'));
        $this->assertSame('right', VatService::proRataBucket(0.0, 'N6.3'));
        $this->assertSame('exempt', VatService::proRataBucket(0.0, 'N4'));
        $this->assertSame('none', VatService::proRataBucket(0.0, 'N2.2'));
        $this->assertSame('none', VatService::proRataBucket(0.0, 'N1'));
        $this->assertSame('none', VatService::proRataBucket(null, null));
    }

    public function testIlConguaglioHaIlSegnoGiusto(): void
    {
        // Provvisorio 100, definitivo 90: su 1.000 € detraibili al 100% se
        // ne devono restituire 100.
        $this->assertSame(-100.0, VatService::proRataAdjustment(1000.0, 100.0, 90));
        // Provvisorio 80, definitivo 90: altri 100 € da detrarre.
        $this->assertSame(100.0, VatService::proRataAdjustment(1000.0, 80.0, 90));
        $this->assertSame(0.0, VatService::proRataAdjustment(1000.0, 90.0, 90));
    }
}
