<?php

namespace Tests\Unit;

use App\Services\MepaCatalog;
use CodeIgniter\Test\CIUnitTestCase;

final class MepaCatalogTest extends CIUnitTestCase
{
    /** Pagina finta con la stessa struttura della fonte. */
    private function pagina(int $voci, string $extra = ''): string
    {
        $li = static fn(string $p, int $n): string => implode('', array_map(static fn(int $i): string => "<li>{$p} {$i}</li>", range(1, $n)));

        return '<h2>Elenco delle categorie del Mercato Elettronico</h2>'
            . '<details class="catg"><summary>Servizi <span class="n">tot</span></summary><ul>' . $li('Servizio', $voci) . $extra . '</ul></details>'
            . '<details class="catg"><summary>Beni <span class="n">tot</span></summary><ul><li>Enterprise &amp; Storage</li></ul></details>'
            . '<h2>Elenco delle categorie del Sistema Dinamico</h2>'
            . '<details class="catg"><summary>SDA</summary><ul><li>Non deve entrare</li></ul></details>';
    }

    public function testLeggeSoloIlMercatoElettronico(): void
    {
        $c = MepaCatalog::parse($this->pagina(200));

        $this->assertSame(['Servizi', 'Beni'], array_keys($c));
        $this->assertCount(200, $c['Servizi']);
        $this->assertSame(['Enterprise & Storage'], $c['Beni']);
    }

    public function testUnaPaginaMoncaNonSostituisceLElenco(): void
    {
        $this->assertNull(MepaCatalog::parse($this->pagina(10)));
        $this->assertNull(MepaCatalog::parse('<html>manutenzione</html>'));
    }

    public function testDifferenzeERinomineSicure(): void
    {
        $diff = MepaCatalog::diff(
            ['Beni' => ['Cancelleria', 'Server ed accessori-Mepa Beni', 'Carta']],
            ['Beni' => ['Cancelleria', 'Server e accessori-Mepa Beni', 'Toner']]
        );

        $this->assertSame(['Server e accessori-Mepa Beni', 'Toner'], $diff['added']);
        $this->assertSame(['Server ed accessori-Mepa Beni', 'Carta'], $diff['removed']);
        $this->assertSame(['Server ed accessori-Mepa Beni' => 'Server e accessori-Mepa Beni'], MepaCatalog::renames($diff['removed'], $diff['added']));
    }

    public function testNessunaRinominaSeLaCandidataNonEUnica(): void
    {
        $this->assertSame([], MepaCatalog::renames(
            ['Arredi-Mepa Beni'],
            ['Arredi A-Mepa Beni', 'Arredi B-Mepa Beni']
        ));
    }

    public function testIlCatalogoIncluso(): void
    {
        // La fonte reale ha la stessa struttura: il catalogo incluso deve
        // superare la soglia di pagina completa con cui si giudica la fonte.
        $tot = array_sum(array_map('count', \Config\MepaCategories::BANDI));
        $this->assertGreaterThanOrEqual(150, $tot);
    }
}
