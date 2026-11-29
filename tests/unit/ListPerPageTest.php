<?php

namespace Tests\Unit;

use App\Models\SettingModel;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockCache;

/**
 * Righe per pagina delle liste: l'impostazione "Numero di elementi nelle liste"
 * vale per tutte le liste, ma il selettore nel footer può scegliere un valore
 * diverso senza toccare le impostazioni.
 *
 * @internal
 */
final class ListPerPageTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        helper('ip_helpers');

        // get_setting() passa dalla cache: senza database basta una cache vuota,
        // così resta il valore predefinito 15. La cache statica dei settings e'
        // condivisa fra i test dello stesso processo e va azzerata.
        $cache = new MockCache();
        $cache->save('ip_settings_all', []);
        Services::injectMock('cache', $cache);

        $prop = (new \ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);
    }

    public function testSenzaParametroUsaIlValoreConfigurato(): void
    {
        Services::request()->setGlobal('get', []);

        $this->assertSame(15, list_per_page());
    }

    public function testParametroValidoSovrascriveIlValoreConfigurato(): void
    {
        Services::request()->setGlobal('get', ['per_page' => '50']);

        $this->assertSame(50, list_per_page());
    }

    public function testParametroFuoriDallElencoVieneIgnorato(): void
    {
        Services::request()->setGlobal('get', ['per_page' => '999']);

        $this->assertSame(15, list_per_page());
    }

    public function testLeOpzioniIncludonoSempreIlValoreConfigurato(): void
    {
        $this->assertSame([12, 15, 25, 50, 100], list_per_page_options(12));
    }

    public function testIlValoreConfiguratoEPureUnaSceltaValida(): void
    {
        $this->assertSame(12, list_per_page_from(12, 12));
    }
}
