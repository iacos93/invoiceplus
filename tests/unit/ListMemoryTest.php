<?php

use App\Filters\ListMemoryFilter;
use App\Libraries\ListMemory;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Ritorno alla lista dopo un'azione: pagina, filtri e ordinamento che si
 * stavano guardando non devono perdersi nel redirect.
 *
 * @internal
 */
final class ListMemoryTest extends CIUnitTestCase
{
    private function richiesta(string $metodo, string $indirizzo): IncomingRequest
    {
        $request = new IncomingRequest(config('App'), new SiteURI(config('App'), $indirizzo), null, new UserAgent());

        return $request->withMethod($metodo);
    }

    protected function tearDown(): void
    {
        ListMemory::azzera();
        session()->remove(ListMemory::SESSION_KEY);
        parent::tearDown();
    }

    public function testIlRedirectAllaListaNudaRiprendeLaQueryRicordata(): void
    {
        $memoria = ListMemory::ricorda([], 'stock', 'page_stock_pending=2&per_page=25');

        $this->assertSame(
            'http://localhost:8080/stock?page_stock_pending=2&per_page=25',
            ListMemory::destinazione($memoria, 'http://localhost:8080/stock')
        );
    }

    public function testUnRedirectConLaSuaQueryOAUnAltraPaginaRestaComE(): void
    {
        $memoria = ListMemory::ricorda([], 'stock', 'page_stock_pending=2');

        $this->assertSame('http://localhost:8080/stock?stato=low', ListMemory::destinazione($memoria, 'http://localhost:8080/stock?stato=low'));
        $this->assertSame('http://localhost:8080/stock/view/4', ListMemory::destinazione($memoria, 'http://localhost:8080/stock/view/4'));
    }

    public function testLAncoraRestaInFondo(): void
    {
        $memoria = ListMemory::ricorda([], 'invoices/status/all', 'page=3');

        $this->assertSame(
            'http://localhost:8080/invoices/status/all?page=3#righe',
            ListMemory::destinazione($memoria, 'http://localhost:8080/invoices/status/all#righe')
        );
    }

    public function testTornareAllaListaNudaCancellaIlRicordo(): void
    {
        $memoria = ListMemory::ricorda([], 'stock', 'page_stock_pending=2');
        $memoria = ListMemory::ricorda($memoria, '/stock/', '');

        $this->assertSame([], $memoria);
    }

    public function testSiTengonoSoloLeListePiuRecenti(): void
    {
        $memoria = [];
        for ($i = 0; $i < ListMemory::MAX + 5; $i++) {
            $memoria = ListMemory::ricorda($memoria, 'lista' . $i, 'page=2');
        }

        $this->assertCount(ListMemory::MAX, $memoria);
        $this->assertArrayNotHasKey('lista0', $memoria);
        $this->assertArrayHasKey('lista' . (ListMemory::MAX + 4), $memoria);
    }

    public function testIlPercorsoSiLeggeSenzaCartellaDelSitoNeIndexPhp(): void
    {
        $this->assertSame('stock', ListMemory::relativo('/app/index.php/stock', '/app/'));
        $this->assertSame('stock', ListMemory::relativo('/stock', '/'));
        $this->assertNull(ListMemory::relativo('/altro/stock', '/app/'));
    }

    public function testIlFiltroRicordaLaListaEPoiCorreggeIlRedirectDelPost(): void
    {
        $filtro = new ListMemoryFilter();

        // GET della lista a pagina 2: list_page() la segna.
        $get = $this->richiesta('GET', 'stock?page_stock_pending=2');
        $filtro->before($get);
        list_page('stock_pending');
        $filtro->after($get, new Response(config('App')));

        // POST «Non caricare» che rimanda alla lista nuda.
        $post = $this->richiesta('POST', 'stock/receive/7/dismiss');
        $filtro->before($post);
        $redirect = (new RedirectResponse(config('App')))->to(site_url('stock'));
        $risposta = $filtro->after($post, $redirect);

        $this->assertStringEndsWith('/stock?page_stock_pending=2', $risposta->getHeaderLine('Location'));
    }

    public function testUnaPaginaCheNonELaListaNonVieneRicordata(): void
    {
        $filtro = new ListMemoryFilter();

        $get = $this->richiesta('GET', 'stock/view/4?tab=movimenti');
        $filtro->before($get);
        $filtro->after($get, new Response(config('App')));

        $this->assertSame([], (array) (session(ListMemory::SESSION_KEY) ?? []));
    }
}
