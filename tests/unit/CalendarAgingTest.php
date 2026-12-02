<?php

namespace Tests\Unit;

use App\Services\CalendarService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * L'elenco delle scadenze divide per distanza da oggi, non per il flag della
 * fonte: una scadenza di oggi non è scaduta, e il confine di sette e di
 * trenta giorni è incluso nella fascia più vicina.
 *
 * @internal
 */
final class CalendarAgingTest extends CIUnitTestCase
{
    private function evento(string $data, ?float $importo = 100.0, string $tipo = 'invoice'): array
    {
        return ['type' => $tipo, 'id' => 1, 'date' => $data, 'title' => 'x', 'amount' => $importo, 'overdue' => false, 'url' => '/x'];
    }

    public function testLeFasceSeguonoLaDistanzaDaOggi(): void
    {
        $fasce = (new CalendarService())->agingBuckets([
            $this->evento('2026-12-01'),            // ieri: scaduta
            $this->evento('2026-12-02'),            // oggi: entro 7 giorni
            $this->evento('2026-12-09'),            // +7: ancora entro 7 giorni
            $this->evento('2026-12-10'),            // +8: entro 30
            $this->evento('2027-01-01'),            // +30: ancora entro 30
            $this->evento('2027-01-02'),            // +31: oltre
        ], '2026-12-02');

        $this->assertSame(['overdue', 'week', 'month', 'later'], array_keys($fasce));
        $this->assertSame([1, 2, 2, 1], array_map(static fn (array $f): int => $f['count'], array_values($fasce)));
        $this->assertSame(-1, $fasce['overdue']['events'][0]['days_left']);
        $this->assertSame(0, $fasce['week']['events'][0]['days_left']);
    }

    public function testIlTotaleDellaFasciaSommaGliImportiEIgnoraQuelliAssenti(): void
    {
        $fasce = (new CalendarService())->agingBuckets([
            $this->evento('2026-12-03', 100.5),
            $this->evento('2026-12-04', 49.5),
            $this->evento('2026-12-05', null, 'task'),
        ], '2026-12-02');

        $this->assertSame(150.0, $fasce['week']['total']);
        $this->assertSame(3, $fasce['week']['count']);
    }

    public function testLeFasceVuoteRestanoNellOrdineFisso(): void
    {
        $fasce = (new CalendarService())->agingBuckets([], '2026-12-02');

        $this->assertSame(['overdue', 'week', 'month', 'later'], array_keys($fasce));
        $this->assertSame(0, array_sum(array_column($fasce, 'count')));
    }

    public function testIlFiltroPerTipoLasciaTuttoSeIlTipoNonEConosciuto(): void
    {
        $eventi = [$this->evento('2026-12-03'), $this->evento('2026-12-04', 10.0, 'f24'), $this->evento('2026-12-05', 5.0, 'task')];
        $servizio = new CalendarService();

        $this->assertCount(1, $servizio->filterByType($eventi, 'f24'));
        $this->assertCount(1, $servizio->filterByType($eventi, 'invoice'));
        $this->assertCount(3, $servizio->filterByType($eventi, ''));
        $this->assertCount(3, $servizio->filterByType($eventi, 'qualcosa'));
    }
}
