<?php

namespace Tests\Unit;

use App\Libraries\ListSort;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il link di intestazione conserva i filtri, cambia verso sulla stessa
 * colonna, lascia cadere la paginazione; una colonna nuova parte in crescente.
 *
 * @internal
 */
final class ListSortTest extends CIUnitTestCase
{
    public function testLaStessaColonnaAlternaIlVerso(): void
    {
        $href = ListSort::href('https://app.test/quotes/status/all', ['year' => '2026'], 'total', 'total', 'asc');

        $this->assertStringContainsString('dir=desc', $href);
        $this->assertStringContainsString('sort=total', $href);
        $this->assertStringContainsString('year=2026', $href);
    }

    public function testUnaColonnaNuovaPartoInCrescente(): void
    {
        $href = ListSort::href('https://app.test/quotes/status/all', [], 'client', 'total', 'desc');

        $this->assertStringContainsString('dir=asc', $href);
        $this->assertStringContainsString('sort=client', $href);
    }

    public function testLaPaginazioneNonSopravvive(): void
    {
        $href = ListSort::href('https://app.test/quotes/status/all', ['page' => '3', 'page_ip_quotes' => '3'], 'date', '', 'desc');

        $this->assertStringNotContainsString('page', $href);
    }

    public function testIlValoreDelSelettoreNonSopravviveAlClicSullIntestazione(): void
    {
        $href = ListSort::href('https://app.test/invoices/status/all', ['ordine' => 'total:desc', 'year' => '2026'], 'date', '', 'desc');

        $this->assertStringNotContainsString('ordine', $href);
        $this->assertStringContainsString('sort=date', $href);
        $this->assertStringContainsString('year=2026', $href);
    }

    public function testVersoSqlAmmessiSoloAscODesc(): void
    {
        $this->assertSame('ASC', ListSort::sql('asc'));
        $this->assertSame('DESC', ListSort::sql('qualunque'));
    }
}
