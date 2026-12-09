<?php

use App\Libraries\ListScope;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Lettura di scope e filtri per le azioni di gruppo «su tutte le righe
 * filtrate»: gli stessi valori che accetta la lista, e niente di più.
 *
 * Il punto non è la comodità: se questa lettura accettasse un valore che la
 * pagina rifiuta, l'azione di gruppo toccherebbe righe che non si vedono.
 *
 * @internal
 */
final class ListScopeTest extends CIUnitTestCase
{
    public function testWithoutTheFieldTheScopeIsThePage(): void
    {
        $this->assertSame(ListScope::PAGINA, ListScope::da([]));
        $this->assertSame(ListScope::PAGINA, ListScope::da(['scope' => 'page']));
        $this->assertSame(ListScope::PAGINA, ListScope::da(['scope' => 'qualunque']));
    }

    public function testAllIsOnlyTheExactValue(): void
    {
        $this->assertSame(ListScope::TUTTE, ListScope::da(['scope' => 'all']));
        $this->assertSame(ListScope::PAGINA, ListScope::da(['scope' => 'ALL']));
        $this->assertSame(ListScope::PAGINA, ListScope::da(['scope' => ['all']]));
    }

    public function testTheYearFallsBackToTheListContext(): void
    {
        $this->assertSame(2199, ListScope::anno(['year' => '2199'], 2026));
        // Zero vuol dire «tutti gli anni»: è un valore, non un'assenza.
        $this->assertSame(0, ListScope::anno(['year' => '0'], 2026));
        $this->assertSame(2026, ListScope::anno([], 2026));
        $this->assertSame(2026, ListScope::anno(['year' => ''], 2026));
        $this->assertSame(0, ListScope::anno([], 0));
    }

    public function testMonthsAcceptTheFormsOfThePeriodBar(): void
    {
        $this->assertSame([], ListScope::mesi([]));
        $this->assertSame([3], ListScope::mesi(['month' => '3']));
        $this->assertSame([1, 2], ListScope::mesi(['month' => ['1', '2']]));
        // Intervallo scritto a mano in un indirizzo condiviso, nei due versi.
        $this->assertSame([3, 4, 5], ListScope::mesi(['month' => '3-5']));
        $this->assertSame([3, 4, 5], ListScope::mesi(['month' => '5-3']));
        $this->assertSame([1, 2, 3], ListScope::mesi(['month' => '1,2 3']));
        $this->assertSame([], ListScope::mesi(['month' => '13']));
        $this->assertSame([], ListScope::mesi(['month' => '0']));
        $this->assertSame([2], ListScope::mesi(['month' => ['2', '2']]));
    }

    public function testAFilterIdIsAnIdOrTheNoneChoice(): void
    {
        $this->assertSame('7', ListScope::idScelto('7'));
        $this->assertSame('7', ListScope::idScelto(7));
        $this->assertSame('none', ListScope::idScelto('none'));
        // Un id inesistente o un valore inventato non filtrano: la lista
        // resterebbe vuota per un link storpiato, non per una scelta.
        $this->assertSame('', ListScope::idScelto('0'));
        $this->assertSame('', ListScope::idScelto('-3'));
        $this->assertSame('', ListScope::idScelto('abc'));
        $this->assertSame('', ListScope::idScelto(['7']));
        $this->assertSame('', ListScope::idScelto(null));
    }

    public function testAChoiceOnlyPassesTheAllowedValues(): void
    {
        $this->assertSame('credit', ListScope::scelta(['sign' => 'credit'], 'sign', ['invoice', 'credit']));
        $this->assertSame('', ListScope::scelta(['sign' => 'altro'], 'sign', ['invoice', 'credit']));
        $this->assertSame('all', ListScope::scelta([], 'status', ['draft', 'all'], 'all'));
        $this->assertSame('', ListScope::scelta(['sign' => ['credit']], 'sign', ['invoice', 'credit']));
    }
}
