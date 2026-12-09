<?php

use App\Libraries\ListFilters;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Le etichette dei filtri accesi, senza database né HTTP.
 *
 * La riga vuota deve dire perché è vuota. Le parti che si sbagliano
 * facilmente sono due: quale voce conta come filtro (la prima di ogni gruppo è
 * sempre il «Tutte», un commutatore non è un filtro) e quale periodo è stato
 * scelto davvero — l'anno della topbar è il contesto di navigazione, non una
 * scelta della lista, e nominarlo farebbe sembrare filtrato un archivio vuoto.
 *
 * @internal
 */
final class ListFiltersTest extends CIUnitTestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function gruppi(): array
    {
        return [
            [
                'label'   => 'Stato',
                'buttons' => [
                    ['label' => 'Tutte', 'active' => false],
                    ['label' => 'Inviate', 'active' => true],
                    ['label' => 'Pagate', 'active' => false],
                ],
            ],
            [
                'label'   => 'Tipo',
                'buttons' => [
                    ['label' => 'Tutte', 'active' => true],
                    ['label' => 'Note di credito', 'active' => false],
                ],
            ],
            [
                'label'   => 'Preferiti',
                'buttons' => [
                    ['label' => 'Tutte', 'active' => false],
                    ['label' => 'Sì', 'active' => true],
                ],
            ],
            [
                // Commutatore (schede Clienti/Fornitori): una delle due è
                // sempre scelta, quindi non è un filtro acceso.
                'label'  => 'Elenco',
                'filter' => false,
                'buttons' => [
                    ['label' => 'Tutti', 'active' => false],
                    ['label' => 'Fornitori', 'active' => true],
                ],
            ],
        ];
    }

    public function testNominaSoloIFiltriAccesiConIlPeriodoInTesta(): void
    {
        $this->assertSame(
            ['2026', 'Stato: Inviate', 'Preferiti: Sì'],
            ListFilters::etichette($this->gruppi(), 2026, [], 0),
            'Il «Tutte» di ogni gruppo e il commutatore non sono filtri accesi'
        );
    }

    public function testColTuttoAccesoSenzaAltriFiltriNonCEnteDaDire(): void
    {
        $this->assertSame([], ListFilters::etichette([$this->gruppi()[1]], 0, [], 0));
    }

    public function testLAnnoDellaTopbarNonPassaPerUnFiltroScelto(): void
    {
        $this->assertSame(
            [],
            ListFilters::etichette([], 2026, [], 2026),
            'L\'anno del selettore globale è il contesto: con l\'archivio vuoto non è un filtro da spegnere'
        );
    }

    public function testLAnnoSceltoDallaListaSINomina(): void
    {
        $this->assertSame(
            ['2025'],
            ListFilters::etichette([], 2025, [], 2026),
            'Con un anno diverso da quello del contesto è la lista ad averlo scelto'
        );
    }

    public function testUnGruppoPortaTutteELeScelteConIlValoreScelto(): void
    {
        $gruppo = ListFilters::gruppo('Tipo', 'type', ['a' => 'Alfa', 'b' => 'Beta'], 'b', '/units');

        $this->assertSame('Tipo', $gruppo['label']);
        $this->assertSame(['Tutte', 'Alfa', 'Beta'], array_column($gruppo['buttons'], 'label'), 'La prima voce è sempre «Tutte»');
        $this->assertSame([false, false, true], array_column($gruppo['buttons'], 'active'), 'Il valore scelto non è segnato');
        $this->assertStringContainsString('type=b', $gruppo['buttons'][2]['url']);
        $this->assertStringNotContainsString('type=', $gruppo['buttons'][0]['url'], 'Il «Tutte» deve togliere il parametro, non scriverlo vuoto');
    }

    public function testUnFiltroCambiatoNonPerdeGliAltriELOrdineTornaUnaVoltaSola(): void
    {
        $request = service('request');
        $request->setGlobal('get', [
            'type'           => 'a',
            'dove'           => 'ip_invoices',
            'page_ip_units'  => '3',
            'sort'           => 'name',
            'dir'            => 'desc',
        ]);

        $gruppo = ListFilters::gruppo('Tipo', 'type', ['a' => 'Alfa', 'b' => 'Beta'], 'a', '/units');
        $url    = $gruppo['buttons'][2]['url'];

        $this->assertStringContainsString('type=b', $url);
        $this->assertStringContainsString('dove=ip_invoices', $url, 'Il filtro cambiato ha perso le altre scelte');
        $this->assertStringContainsString('sort=name', $url, 'L\'ordinamento scelto è sparito dal link del filtro');
        $this->assertStringContainsString('dir=desc', $url);
        $this->assertSame(1, substr_count($url, 'sort='), 'L\'ordinamento è scritto due volte nello stesso indirizzo');
        $this->assertStringNotContainsString('page_ip_units', $url, 'Cambiando filtro si deve tornare alla prima pagina');

        $request->setGlobal('get', []);
    }

    public function testIlMeseSiNominaConIlSuoAnnoAncheSeLAnnoEQuelloDellaTopbar(): void
    {
        $etichette = ListFilters::etichette([], 2026, [12], 2026);

        $this->assertCount(1, $etichette);
        $this->assertStringContainsString(
            'dic',
            mb_strtolower($etichette[0]),
            'Il mese si sceglie nella barra della lista, quindi è un filtro: deve nominarlo'
        );
        $this->assertStringContainsString('2026', $etichette[0]);
    }
}
