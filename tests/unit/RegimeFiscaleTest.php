<?php

namespace Tests\Unit;

use App\Libraries\RegimeFiscale;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il codice di <RegimeFiscale> scritto nel file deve essere sempre uno di
 * quelli ammessi dallo schema: un valore fuori elenco fa scartare la fattura.
 *
 * @internal
 */
final class RegimeFiscaleTest extends CIUnitTestCase
{
    public function testGliElementiAmmessiSonoQuelliDellAllegatoA110(): void
    {
        $codici = array_keys(RegimeFiscale::all());

        // RF03 non esiste, RF21 è nuovo dalla 1.10.
        $this->assertNotContains('RF03', $codici);
        $this->assertContains('RF21', $codici);
        $this->assertCount(20, $codici);
        $this->assertSame('RF01', $codici[0]);
        $this->assertSame('RF21', $codici[array_key_last($codici)]);
    }

    public function testLaScelta_DellAziendaVince(): void
    {
        $this->assertSame('RF21', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF21', 'company_form' => 'forfettario'], 'RF18'));
        $this->assertSame('RF20', RegimeFiscale::resolve(['company_regime_fiscale' => ' rf20 '], null));
    }

    public function testSenzaSceltaSiUsaIlCampoPersonalizzatoPoiLaForma(): void
    {
        $this->assertSame('RF18', RegimeFiscale::resolve(['company_form' => 'semplificato'], 'RF18'));
        $this->assertSame('RF19', RegimeFiscale::resolve(['company_form' => 'forfettario'], null));
        $this->assertSame('RF01', RegimeFiscale::resolve(['company_form' => 'societa_capitali'], null));
        $this->assertSame('RF01', RegimeFiscale::resolve([], null));
    }

    public function testUnValoreFuoriElencoNonPassa(): void
    {
        $this->assertSame('RF01', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF03'], 'XX99'));
        $this->assertSame('RF19', RegimeFiscale::resolve(['company_regime_fiscale' => 'ordinario', 'company_form' => 'forfettario'], ''));
    }
}
