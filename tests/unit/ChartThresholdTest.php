<?php

use App\Services\ChartThreshold;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Un andamento si disegna solo con almeno tre periodi pieni: sotto, le barre
 * ripetono la cifra accanto senza mostrare niente.
 *
 * @internal
 */
final class ChartThresholdTest extends CIUnitTestCase
{
    public function testUnSoloMesePienoNonEUnAndamento(): void
    {
        $this->assertFalse(ChartThreshold::hasTrend([0, 0, 0, 244.0, 0, 0, 0, 0, 0, 0, 0, 0]));
    }

    public function testDueMesiPieniNonBastano(): void
    {
        $this->assertFalse(ChartThreshold::hasTrend([0, 120.5, 0, 0, 80, 0]));
    }

    public function testTreMesiPieniSiDisegnano(): void
    {
        $this->assertTrue(ChartThreshold::hasTrend([0, 120.5, 0, 0, 80, 10]));
    }

    public function testValoriNegativiContanoComePieni(): void
    {
        // Il saldo IVA e l'utile possono essere negativi: è un andamento.
        $this->assertTrue(ChartThreshold::hasTrend([-50, 30, -10]));
    }

    public function testStringheECentesimiArrotondatiAZero(): void
    {
        $this->assertFalse(ChartThreshold::hasTrend(['0.00', '0.001', null, '12.50']));
    }

    public function testBarreTroppoBassePerVedersiNonContano(): void
    {
        // Tre mesi pieni sulla carta, ma due sono sotto il 5% del massimo:
        // a video si vede una barra sola.
        $this->assertFalse(ChartThreshold::hasTrend([10000, 120, 0, 300, 0, 0]));
        $this->assertTrue(ChartThreshold::hasTrend([10000, 800, 0, 600, 0, 0]));
    }

    public function testSerieVuota(): void
    {
        $this->assertFalse(ChartThreshold::hasTrend([]));
    }
}
