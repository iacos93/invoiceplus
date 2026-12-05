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
