<?php

namespace Tests\Unit;

use App\Models\SettingModel;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockCache;

/**
 * Coda delle liste (piede totali, barra esportazioni e paginazione).
 *
 * Con zero righe la pagina ripeteva gli zeri in tre punti — riepilogo in
 * testa, piede della tabella, importi sotto ogni mese — mentre l'empty-state
 * diceva già che non c'era nulla. Il piede, la barra di esportazione e il
 * footer del pager ora spariscono; il pager torna quando la lista supera la
 * misura minima delle righe per pagina, cioè quando c'è davvero una seconda
 * pagina e una misura da scegliere.
 *
 * @internal
 */
final class ListFooterPartialsTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Il footer legge il numero di righe corrente con list_per_page(), che
        // passa da get_setting(): cache vuota, senza database.
        $cache = new MockCache();
        $cache->save('ip_settings_all', []);
        Services::injectMock('cache', $cache);

        $prop = (new \ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        Services::request()->setGlobal('get', []);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function render(string $view, array $options): string
    {
        helper(['ip_helpers', 'url']);

        $renderer = \Config\Services::renderer(null, null, false);
        $html     = $renderer->render($view, $options);

        // In ambiente di test CI4 avvolge ogni view nei commenti DEBUG-VIEW:
        // qui interessa solo il markup prodotto (o il fatto che non ce ne sia).
        return (string) preg_replace('/<!--\s*DEBUG-VIEW.*?-->/s', '', $html);
    }

    public function testTotalsFooterIsNotRenderedForAnEmptyList(): void
    {
        $html = $this->render('layout/list_totals', [
            'totals' => ['count' => 0, 'net' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'balance' => 0.0],
        ]);

        $this->assertSame('', trim($html));
    }

    public function testExportBarIsNotRenderedForAnEmptyList(): void
    {
        $html = $this->render('layout/list_export_bar', [
            'empty' => true,
            'links' => [
                ['url' => '/exports/invoices', 'label' => 'Fatture in XLS', 'icon' => 'fa-solid fa-file-excel'],
            ],
        ]);

        $this->assertSame('', trim($html));
    }

    public function testExportBarIsRenderedWhenTheListHasRows(): void
    {
        $html = $this->render('layout/list_export_bar', [
            'empty' => false,
            'links' => [
                ['url' => '/exports/invoices', 'label' => 'Fatture in XLS', 'icon' => 'fa-solid fa-file-excel'],
            ],
        ]);

        $this->assertStringContainsString('ip-list-export', $html);
        $this->assertStringContainsString('Fatture in XLS', $html);
        $this->assertStringContainsString('exports', $html);
    }

    /**
     * @param int  $total
     * @param int  $pages
     */
    private function renderPagerFooter(int $total, int $pages): string
    {
        $pager = new class ($total, $pages) {
            public function __construct(private int $total, private int $pages)
            {
            }

            public function getTotal(string $group = 'default'): int
            {
                return $this->total;
            }

            public function getPageCount(string $group = 'default'): int
            {
                return $this->pages;
            }

            public function links(string $group = 'default', string $template = 'ip_pager'): string
            {
                return '';
            }
        };

        $renderer = \Config\Services::renderer(null, null, false);
        $renderer->setData(['pager' => $pager]);
        $html = $renderer->render('layout/pager_footer', ['group' => 'ip_clients']);

        return (string) preg_replace('/<!--\s*DEBUG-VIEW.*?-->/s', '', $html);
    }

    public function testPagerFooterIsNotRenderedForAnEmptyList(): void
    {
        $this->assertSame('', trim($this->renderPagerFooter(0, 0)));
    }

    /**
     * Con dodici righe la lista sta in una pagina sola e anche la misura più
     * stretta le contiene tutte: il selettore non sposterebbe niente e il
     * pager non stampa nulla, quindi il piè di card non si disegna.
     */
    public function testPagerFooterIsNotRenderedWhenTheListFitsTheSmallestPage(): void
    {
        $this->assertSame('', trim($this->renderPagerFooter(12, 1)));
    }

    /**
     * Con venti righe il selettore serve: le misure proposte arrivano a quella
     * che mostra tutto l'elenco (25) e non oltre, perché «50» o «100» qui
     * sarebbero la stessa pagina con un numero più grande.
     */
    public function testPagerFooterShowsTheRowCountSelectorWhenTheListNeedsTwoPages(): void
    {
        $html = $this->renderPagerFooter(20, 2);

        $this->assertStringContainsString('Righe per pagina', $html);
        $this->assertStringContainsString('id="ip-per-page-select"', $html);
        $this->assertStringContainsString('value="15" selected', $html);
        $this->assertStringContainsString('value="25"', $html);
        $this->assertStringNotContainsString('value="50"', $html);
        $this->assertStringContainsString('ipNavigate', $html);
    }
}
