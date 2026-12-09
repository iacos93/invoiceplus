<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\UnitTypeCatalog;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Regole delle tipologie di unità: etichette, codici e gruppi.
 *
 * Il codice nasce da un nome scritto a mano e non deve mai ripetersi, perché
 * ogni unità lo cita in ip_units.unit_type: un doppione farebbe sparire la
 * tipologia di una delle due, non un errore visibile. "Altro" è l'unico gruppo
 * che c'è anche quando nessuno l'ha creato.
 *
 * @internal
 */
#[CoversClass(UnitTypeCatalog::class)]
final class UnitTypeCatalogTest extends CIUnitTestCase
{
    public function testAltroChiudeSempreLElenco(): void
    {
        $labels = UnitTypeCatalog::labels([
            ['unit_type_code' => 'altro', 'unit_type_name' => 'Altro'],
            ['unit_type_code' => 'peso', 'unit_type_name' => 'Peso'],
        ]);

        $this->assertSame(['peso' => 'Peso', 'altro' => 'Altro'], $labels);
        $this->assertSame(UnitTypeCatalog::ALTRO, array_key_last($labels));
    }

    public function testAltroCompareAncheSenzaRiga(): void
    {
        $labels = UnitTypeCatalog::labels([['unit_type_code' => 'tempo', 'unit_type_name' => 'Tempo']]);

        $this->assertSame(['tempo', 'altro'], array_keys($labels));
    }

    public function testRigaSenzaNomeUsaIlCodice(): void
    {
        $labels = UnitTypeCatalog::labels([['unit_type_code' => 'peso', 'unit_type_name' => '']]);

        $this->assertSame('peso', $labels['peso']);
    }

    public function testCodiceDalNomeSuperaAccentiSpaziEDoppioni(): void
    {
        $this->assertSame('superficie-lorda', UnitTypeCatalog::codeFromName('Superficie lorda', []));
        $this->assertSame('unita-peso', UnitTypeCatalog::codeFromName('Unità peso', []));
        $this->assertSame('peso-2', UnitTypeCatalog::codeFromName('Peso', ['peso']));
        $this->assertSame('peso-3', UnitTypeCatalog::codeFromName('Peso', ['peso', 'peso-2']));
        $this->assertSame('tipo', UnitTypeCatalog::codeFromName('***', []));
    }

    public function testCodiceNonSuperaLarghezzaDellaColonna(): void
    {
        $codice = UnitTypeCatalog::codeFromName(str_repeat('misura ', 10), []);

        $this->assertLessThanOrEqual(32, strlen($codice));
        $this->assertSame(trim($codice, '-'), $codice);
    }

    public function testGruppiSeguonoLEtichetteEAltroRaccoglieGliSconosciuti(): void
    {
        $gruppi = UnitTypeCatalog::group([
            ['unit_id' => 1, 'unit_name' => 'kg', 'unit_type' => 'peso'],
            ['unit_id' => 2, 'unit_name' => 'x', 'unit_type' => ''],
            ['unit_id' => 3, 'unit_name' => 'y', 'unit_type' => 'sparito'],
            ['unit_id' => 4, 'unit_name' => 'ora', 'unit_type' => 'tempo'],
            ['unit_id' => 5, 'unit_name' => 'z', 'unit_type' => null],
        ], ['peso' => 'Peso', 'tempo' => 'Tempo', 'altro' => 'Altro']);

        $this->assertSame(['peso', 'tempo', 'altro'], array_keys($gruppi));
        $this->assertSame([1], array_column($gruppi['peso']['units'], 'unit_id'));
        $this->assertSame([4], array_column($gruppi['tempo']['units'], 'unit_id'));
        $this->assertSame([2, 3, 5], array_column($gruppi['altro']['units'], 'unit_id'));
    }
}
