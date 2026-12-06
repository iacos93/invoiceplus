<?php

namespace Tests\Unit;

use App\Libraries\ListPagination;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Righe per pagina: quando il selettore ha senso e quali misure propone.
 *
 * Il criterio è tutto qui, quindi si prova senza database né richiesta: la
 * tendina compare solo se esiste almeno una seconda pagina, e le misure si
 * fermano alla prima che contiene tutta la lista.
 *
 * @internal
 */
final class ListPaginationTest extends CIUnitTestCase
{
    public function testLaScalaIncludeSempreIlValoreConfigurato(): void
    {
        $this->assertSame([12, 15, 25, 50, 100], ListPagination::scala(12));
        $this->assertSame([15, 25, 50, 100], ListPagination::scala());
        $this->assertSame([15, 25, 50, 100], ListPagination::scala(0));
    }

    public function testNonSiProponeNullaQuandoLaListaStaNellaMisuraMinima(): void
    {
        $this->assertSame([], ListPagination::perTotale(0));
        $this->assertSame([], ListPagination::perTotale(12));
        $this->assertSame([], ListPagination::perTotale(15));
    }

    public function testLeMisureSiFermanoAllaPrimaCheContieneTuttaLaLista(): void
    {
        $this->assertSame([15, 25], ListPagination::perTotale(16));
        $this->assertSame([15, 25], ListPagination::perTotale(20));
        $this->assertSame([15, 25, 50], ListPagination::perTotale(40));
        $this->assertSame([15, 25, 50, 100], ListPagination::perTotale(100));
        // Oltre la scala: la misura più larga è l'ultima disponibile.
        $this->assertSame([15, 25, 50, 100], ListPagination::perTotale(1000));
    }

    public function testLaMisuraInUsoRestaFraLeScelte(): void
    {
        $this->assertSame([15, 25, 50], ListPagination::perTotale(20, 15, 50));
        $this->assertSame([12, 15, 25], ListPagination::perTotale(20, 12, 12));
    }
}
