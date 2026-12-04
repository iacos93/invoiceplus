<?php

use App\Libraries\PeriodFilter;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il periodo di una lista: dalla query string all'indirizzo e ritorno.
 *
 * Il filtro che i pagamenti non avevano. La parte che si sbaglia facilmente
 * non è l'SQL ma l'indirizzo: ogni voce dei menu deve cambiare una scelta sola
 * e lasciare stare il resto, altrimenti scegliere «novembre» cancella il metodo
 * scelto o l'ordinamento.
 *
 * @internal
 */
final class PeriodFilterTest extends CIUnitTestCase
{
    public function testSenzaPeriodoLIndirizzoRestaQuelloDellaLista(): void
    {
        $this->assertSame('/payments', PeriodFilter::url('/payments', 0, []));
        $this->assertSame(['year' => 2026], PeriodFilter::query(2026, []));
        $this->assertSame([], PeriodFilter::query(0, []));
    }

    public function testUnMeseSoloRestaUnNumero(): void
    {
        // Un parametro scalare leggibile vale più di una lista di uno.
        $this->assertSame('/payments?year=2026&month=11', PeriodFilter::url('/payments', 2026, [11]));
    }

    public function testPiuMesiDiventanoUnaListaESiOrdinano(): void
    {
        $url = PeriodFilter::url('/payments/method/3', 2026, [11, 3, 11]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('/payments/method/3?year=2026', $url);
        // La chiave dell'array la scrive http_build_query; quello che conta è
        // che request_months() la rilegga, e la rilegge.
        $this->assertSame(['year' => '2026', 'month' => ['3', '11']], $query);
    }

    public function testTuttiIMesiNonSpargonoDodiciParametri(): void
    {
        // La stessa forma compatta che legge request_months().
        $this->assertSame(['month' => '1-12'], PeriodFilter::query(0, range(1, 12)));
    }

    public function testLIndirizzoConUnaQueryGiaPresenteUsaLaECommerciale(): void
    {
        $this->assertSame('/payments?x=1&year=2026&month=11', PeriodFilter::url('/payments?x=1', 2026, [11]));
    }

    public function testIlPeriodoInParoleAccantoAlTotale(): void
    {
        // Le parole vengono dal file di lingua della richiesta: qui si
        // controlla che ci siano, non come sono scritte.
        $tuttiGliAnni = trans('all_years', '', 'tutti gli anni');

        $this->assertSame('2026', PeriodFilter::etichetta(2026, []));
        $this->assertSame($tuttiGliAnni, PeriodFilter::etichetta(0, []));

        // I nomi dei mesi passano da IntlDateFormatter, quindi la lingua
        // dipende dal locale della richiesta: qui si controlla la forma, non
        // la parola.
        $novembre = PeriodFilter::etichetta(2026, [11]);
        $this->assertStringEndsWith(' 2026', $novembre);
        $this->assertNotSame('2026', $novembre);

        $this->assertStringEndsWith(', ' . $tuttiGliAnni, PeriodFilter::etichetta(0, [11]));
    }
}
