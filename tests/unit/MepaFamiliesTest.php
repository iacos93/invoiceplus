<?php

namespace Tests\Unit;

use App\Services\MepaFamilies;
use CodeIgniter\Test\CIUnitTestCase;
use Config\MepaCategories;

final class MepaFamiliesTest extends CIUnitTestCase
{
    private const CATALOGO = [
        'Beni'    => ['Cancelleria', 'Carta'],
        'Servizi' => ['Servizi di formazione'],
    ];

    public function testCreaSoloLeVociNuove(): void
    {
        $piano = MepaFamilies::plan(['Cancelleria', 'Carta', 'Servizi di formazione'], ['carta '], self::CATALOGO);

        $this->assertSame(['Cancelleria', 'Servizi di formazione'], $piano['create']);
        $this->assertSame(['Carta'], $piano['existing']);
        $this->assertSame([], $piano['unknown']);
    }

    public function testScartaNomiFuoriCatalogo(): void
    {
        $piano = MepaFamilies::plan(['Voce inventata', 'Carta'], [], self::CATALOGO);

        $this->assertSame(['Carta'], $piano['create']);
        $this->assertSame(['Voce inventata'], $piano['unknown']);
    }

    public function testUnaVoceRipetutaSiCreaUnaVolta(): void
    {
        $piano = MepaFamilies::plan(['Carta', ' carta'], [], self::CATALOGO);

        $this->assertSame(['Carta'], $piano['create']);
        $this->assertSame(['Carta'], $piano['existing']);
    }

    public function testNessunDoppioneDentroUnBando(): void
    {
        // Fra bandi diversi lo stesso nome capita («Assistenza e
        // manutenzione» è in Beni e in Servizi) e diventa una famiglia sola.
        foreach (MepaCategories::BANDI as $bando => $voci) {
            $this->assertCount(count($voci), array_unique(array_map('mb_strtolower', $voci)), $bando);
        }
    }

    public function testLaVoceComuneAiDueBandiSiCreaUnaVolta(): void
    {
        $piano = MepaFamilies::plan(['Assistenza e manutenzione', 'Assistenza e manutenzione'], []);

        $this->assertSame(['Assistenza e manutenzione'], $piano['create']);
    }
}
