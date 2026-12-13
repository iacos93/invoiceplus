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

    /**
     * Imponibile, IVA, lordo e saldo stanno su una riga sola, ognuno sotto la
     * sua colonna: su tre righe le cifre scendevano a scaletta e l'etichetta
     * di ognuna restava lontana dalla sua cifra. Su telefono il piede è a
     * blocchi e ogni cifra si presenta con il proprio nome.
     */
    public function testTotalsFooterIsASingleRowWithANamedFigurePerColumn(): void
    {
        $html = $this->render('layout/list_totals', [
            'totals'        => ['count' => 3, 'net' => 100.0, 'tax' => 22.0, 'total' => 122.0, 'balance' => 50.0],
            'label_colspan' => 6,
        ]);

        $this->assertSame(1, substr_count($html, '<tr'));
        $this->assertSame(4, preg_match_all('/ip-list-totals__value[ "]/', $html));
        $this->assertStringContainsString('Totali del periodo', $html);
        foreach (['Imponibile', 'IVA', 'Totale', 'Saldo'] as $label) {
            $this->assertStringContainsString('data-label="' . $label . '"', $html);
        }
    }

    /**
     * Il nome della voce balance lo decide la lista: nelle fatture è il
     * residuo «Da incassare», nelle spese quello «Da pagare». Sul telefono il
     * piede è a blocchi e ogni cifra si presenta con quel nome, quindi deve
     * seguire la stessa voce del riepilogo in testa e dell'intestazione.
     */
    public function testTotalsFooterUsesTheBalanceLabelPassedByTheList(): void
    {
        $html = $this->render('layout/list_totals', [
            'totals'        => ['count' => 3, 'net' => 100.0, 'tax' => 22.0, 'total' => 122.0, 'balance' => 50.0],
            'label_colspan' => 6,
            'balance_label' => 'Da incassare',
        ]);

        // esc(..., 'attr') codifica anche lo spazio: nel markup è &#x20;.
        $this->assertStringContainsString('data-label="Da&#x20;incassare"', $html);
        $this->assertStringNotContainsString('data-label="Saldo"', $html);
    }

    /**
    /**
     * @param list<array<string, string>> $export
     */
    private function renderPagerFooter(int $total, int $pages, array $export = []): string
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
        $html = $renderer->render('layout/pager_footer', ['group' => 'ip_clients', 'export' => $export]);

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

    /**
     * Le esportazioni stanno nel piè di card con righe per pagina e pager:
     * una fascia sola sotto i totali invece di due di fondo diverso.
     */
    public function testPagerFooterHoldsTheExportLinksNextToThePager(): void
    {
        $html = $this->renderPagerFooter(20, 2, self::exportLinks());

        $this->assertSame(1, substr_count($html, 'ip-table-card-footer'));
        $this->assertStringContainsString('ip-list-export', $html);
        $this->assertStringContainsString('Fatture in XLS', $html);
        $this->assertLessThan(strpos($html, 'ip-list-export'), strpos($html, 'ip-per-page'));
    }

    /**
     * Una lista che sta in una pagina non ha selettore né pager, ma si
     * esporta lo stesso: il footer resta, con le sole esportazioni.
     */
    public function testPagerFooterKeepsTheExportLinksWhenTheListFitsOnePage(): void
    {
        $html = $this->renderPagerFooter(12, 1, self::exportLinks());

        $this->assertStringContainsString('Fatture in XLS', $html);
        $this->assertStringNotContainsString('ip-per-page-select', $html);
    }

    /**
     * Con la lista vuota non c'è niente da esportare: niente footer.
     */
    public function testPagerFooterIsNotRenderedForAnEmptyListEvenWithExportLinks(): void
    {
        $this->assertSame('', trim($this->renderPagerFooter(0, 0, self::exportLinks())));
    }

    /**
     * @return list<array<string, string>>
     */
    private static function exportLinks(): array
    {
        return [
            ['url' => '/exports/invoices', 'label' => 'Fatture in XLS', 'icon' => 'fa-solid fa-file-excel'],
        ];
    }
}
