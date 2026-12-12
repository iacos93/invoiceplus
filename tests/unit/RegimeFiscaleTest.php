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
        $this->assertSame('RF18', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF18', 'company_form' => 'semplificato'], 'RF20'));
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

    public function testIlRegimeDeveValerePerLaForma(): void
    {
        // RF19 è il forfettario: una società di capitali o una ditta in regime
        // ordinario non può dichiararlo, e lo SdI scarterebbe la fattura.
        $this->assertSame('RF01', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF19', 'company_form' => 'societa_capitali']));
        $this->assertSame('RF01', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF19', 'company_form' => 'semplificato']));

        // Il contrario: chi è nel forfettario non è nell'ordinario.
        $this->assertSame('RF19', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF01', 'company_form' => 'forfettario']));

        // I regimi speciali IVA non convivono con il forfettario, ma restano
        // per l'ordinario e per le società: dipendono dall'attività.
        $this->assertSame('RF19', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF13', 'company_form' => 'forfettario']));
        $this->assertSame('RF13', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF13', 'company_form' => 'semplificato']));
        $this->assertSame('RF13', RegimeFiscale::resolve(['company_regime_fiscale' => 'RF13', 'company_form' => 'societa_capitali']));

        // RF02 (vecchi minimi), RF16 (IVA per cassa della P.A.) e RF21
        // (APS e ODV) non valgono per nessuna delle forme previste.
        foreach (['RF02', 'RF16', 'RF21'] as $codice) {
            $this->assertSame('RF01', RegimeFiscale::resolve(['company_regime_fiscale' => $codice, 'company_form' => 'semplificato']), $codice);
            $this->assertSame('RF19', RegimeFiscale::resolve(['company_regime_fiscale' => $codice, 'company_form' => 'forfettario']), $codice);
        }
    }

    public function testLaTendinaOffreSoloICodiciDellaForma(): void
    {
        $forfettario  = RegimeFiscale::forForm('forfettario');
        $semplificato = RegimeFiscale::forForm('semplificato');
        $societa      = RegimeFiscale::forForm('societa_capitali');

        // Il forfettario non ha alternative: RF19 e nessun regime speciale.
        $this->assertSame(['RF19'], array_keys($forfettario));

        // Ordinario e società vedono gli stessi codici: RF01 e i regimi
        // speciali IVA, che dipendono dall'attività e non dalla forma.
        $this->assertSame(array_keys($semplificato), array_keys($societa));
        $this->assertArrayHasKey('RF01', $semplificato);
        $this->assertArrayHasKey('RF13', $semplificato);
        $this->assertArrayHasKey('RF17', $societa);
        $this->assertArrayNotHasKey('RF19', $semplificato);
        $this->assertArrayNotHasKey('RF19', $societa);

        // I tre codici che nessuna forma ammette non entrano nell'elenco.
        foreach (['RF02', 'RF16', 'RF21'] as $codice) {
            $this->assertArrayNotHasKey($codice, $forfettario);
            $this->assertArrayNotHasKey($codice, $semplificato);
            $this->assertArrayNotHasKey($codice, $societa);
        }
    }

    public function testAutomaticoEVuotoPassanoSempre(): void
    {
        $this->assertSame('RF19', RegimeFiscale::automaticForForm('forfettario'));
        $this->assertSame('RF01', RegimeFiscale::automaticForForm('societa_capitali'));
        $this->assertSame('RF01', RegimeFiscale::automaticForForm(null));

        $this->assertTrue(RegimeFiscale::fitsForm('', 'forfettario'));
        $this->assertTrue(RegimeFiscale::fitsForm('RF19', 'forfettario'));
        $this->assertFalse(RegimeFiscale::fitsForm('RF19', 'semplificato'));
        $this->assertFalse(RegimeFiscale::fitsForm('RF13', 'forfettario'));
        $this->assertTrue(RegimeFiscale::fitsForm('RF13', 'semplificato'));
        $this->assertFalse(RegimeFiscale::fitsForm('RF02', 'semplificato'));
        $this->assertFalse(RegimeFiscale::fitsForm('RF16', 'societa_capitali'));
        $this->assertFalse(RegimeFiscale::fitsForm('RF21', 'societa_capitali'));
        $this->assertFalse(RegimeFiscale::fitsForm('RF03', 'semplificato'));
    }

    public function testIlSalvataggioNormalizzaIlRegime(): void
    {
        // «auto» è la voce dell'automatico e si salva vuota.
        $this->assertSame(['', null], RegimeFiscale::normalize('auto', 'forfettario'));
        $this->assertSame(['', null], RegimeFiscale::normalize('', 'societa_capitali'));

        // Un codice che vale per la forma si salva così com'è.
        $this->assertSame(['RF13', null], RegimeFiscale::normalize(' rf13 ', 'semplificato'));

        // Un codice di un'altra forma non si salva, e si dice quale era.
        $this->assertSame(['', 'RF19'], RegimeFiscale::normalize('RF19', 'societa_capitali'));
        $this->assertSame(['', 'RF01'], RegimeFiscale::normalize('RF01', 'forfettario'));
        $this->assertSame(['', 'RF13'], RegimeFiscale::normalize('RF13', 'forfettario'));
        $this->assertSame(['', 'RF21'], RegimeFiscale::normalize('RF21', 'societa_capitali'));
    }
}
