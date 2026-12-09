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

    public function testIlRiepilogoContaLeFattureENonAncheQuelloDaVersare(): void
    {
        $servizio = new CalendarService();

        $fasce = $servizio->agingBuckets([
            $this->evento('2026-12-01', 200.0),                // fattura scaduta
            $this->evento('2026-12-01', 80.0, 'f24'),          // F24 scaduto
            $this->evento('2026-12-01', 30.0, 'task'),         // attività scaduta
            $this->evento('2026-12-05', 50.0),                 // fattura entro 7
            $this->evento('2027-02-01', 500.0),                // fattura oltre 30
        ], '2026-12-02');

        $riepilogo = $servizio->agingSummary($fasce);

        $this->assertSame(5, $riepilogo['open']);
        // «Da incassare» e «Scaduto» sono solo fatture (200 + 50 + 500, di cui
        // scadute 200): F24 e attività sono impegni da versare o da fare, non
        // crediti, e restano nelle fasce col loro totale.
        $this->assertSame(750.0, $riepilogo['receivable']);
        $this->assertSame(200.0, $riepilogo['overdue']);
    }

    public function testIlFiltroPerAnnoTieneSoloLeScadenzeDellAnno(): void
    {
        $eventi = [
            $this->evento('2026-12-03'),
            $this->evento('2027-01-02', 10.0, 'f24'),
            $this->evento('2026-01-10', 5.0, 'task'),
        ];
        $servizio = new CalendarService();

        $this->assertSame(
            ['2026-12-03', '2026-01-10'],
            array_column($servizio->filterByYear($eventi, 2026), 'date')
        );
        $this->assertSame(['2027-01-02'], array_column($servizio->filterByYear($eventi, 2027), 'date'));
        // 0 = tutti gli anni, e un anno negativo non deve svuotare la pagina.
        $this->assertCount(3, $servizio->filterByYear($eventi, 0));
        $this->assertCount(3, $servizio->filterByYear($eventi, -1));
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

    /**
     * Fasce da 3, 2, 0 e 4 righe (9 in tutto), con le date che le fanno
     * cadere ciascuna nella sua: oggi è il 2 dicembre 2026.
     */
    private function fasceDiProva(): array
    {
        $eventi = [];
        foreach (['2026-11-01', '2026-11-02', '2026-11-03', '2026-12-03', '2026-12-04',
                  '2027-02-01', '2027-02-02', '2027-02-03', '2027-02-04'] as $i => $data) {
            $eventi[] = ['id' => $i + 1] + $this->evento($data, 10.0);
        }

        return (new CalendarService())->agingBuckets($eventi, '2026-12-02');
    }

    private function idPerFascia(array $fasce): array
    {
        return array_map(static fn (array $f): array => array_column($f['events'], 'id'), $fasce);
    }

    public function testLaPaginaTagliaLeRigheNellOrdineDelleFasce(): void
    {
        $servizio = new CalendarService();
        $fasce    = $this->fasceDiProva();

        // Pagina 1 da 4: tutte le scadute e la prima della settimana.
        $this->assertSame(
            ['overdue' => [1, 2, 3], 'week' => [4], 'month' => [], 'later' => []],
            $this->idPerFascia($servizio->pageBuckets($fasce, 1, 4))
        );
        // Pagina 2: la seconda della settimana, poi salta la fascia vuota.
        $this->assertSame(
            ['overdue' => [], 'week' => [5], 'month' => [], 'later' => [6, 7, 8]],
            $this->idPerFascia($servizio->pageBuckets($fasce, 2, 4))
        );
        // Ultima pagina corta, e oltre la fine nessuna riga.
        $this->assertSame([9], $this->idPerFascia($servizio->pageBuckets($fasce, 3, 4))['later']);
        $this->assertSame([], array_merge(...array_values($this->idPerFascia($servizio->pageBuckets($fasce, 4, 4)))));
    }

    public function testLaPaginaNonCambiaConteggiETotaliDelleFasce(): void
    {
        $fasce  = $this->fasceDiProva();
        $pagina = (new CalendarService())->pageBuckets($fasce, 1, 4);

        // L'intestazione di ogni fascia parla di tutte le sue scadenze, non
        // del pezzo che la pagina mostra.
        $this->assertSame(4, $pagina['later']['count']);
        $this->assertSame(40.0, $pagina['later']['total']);
        $this->assertSame(2, $pagina['week']['count']);
    }

    public function testValoriFuoriScalaNonRomponoLaPagina(): void
    {
        $servizio = new CalendarService();
        $fasce    = $this->fasceDiProva();

        // Pagina 0 o negativa vale la prima; righe per pagina 0 vale una.
        $this->assertSame([1, 2, 3], $this->idPerFascia($servizio->pageBuckets($fasce, 0, 4))['overdue']);
        $this->assertSame([1], $this->idPerFascia($servizio->pageBuckets($fasce, 1, 0))['overdue']);
    }
}
