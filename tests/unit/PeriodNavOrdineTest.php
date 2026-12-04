<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * La barra dei mesi è un filtro come gli altri: cambiando mese l'elenco deve
 * restare ordinato come lo si era lasciato.
 *
 * I suoi link erano composti a mano (anno, filtri, mesi) e l'ordinamento non
 * c'era: chi ordinava per importo e poi sceglieva un mese si ritrovava
 * l'ordine per data. Lo stesso valeva per la selezione multipla, che
 * ricostruisce l'indirizzo nello script: lì l'ordinamento arriva fra i
 * parametri conservati (data-extra), insieme agli altri filtri.
 *
 * @internal
 */
final class PeriodNavOrdineTest extends CIUnitTestCase
{
    /**
     * @param array<string, mixed> $extra filtri già in forma di query (fav, sign…)
     */
    private function render(string $query, array $extra = []): string
    {
        parse_str($query, $get);
        service('request')->setGlobal('get', $get);

        return (string) view('layout/period_nav', [
            'base_url'     => 'invoices/status/all',
            'year'         => 2026,
            'months'       => [3],
            'totals'       => [],
            'month_totals' => [],
            'extra_query'  => $extra,
        ]);
    }

    private function plain(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function testAnnoEMesiPortanoConSeLOrdinamento(): void
    {
        $html  = $this->render('year=2026&sort=total&dir=asc');
        $plain = $this->plain($html);

        // «Anno intero» più i dodici mesi: tredici indirizzi, tutti con la
        // stessa colonna e lo stesso verso.
        $this->assertGreaterThanOrEqual(
            13,
            substr_count($plain, 'sort=total&dir=asc'),
            'I link dei mesi perdono l\'ordinamento scelto'
        );

        $this->assertMatchesRegularExpression(
            '/class="ip-period-month ip-period-month--all[^"]*"\s+data-month="0"\s+href="[^"]*year=2026&amp;[^"]*sort=total&amp;dir=asc&amp;month=1-12"/',
            $html,
            'La voce «Anno intero» perde l\'ordinamento'
        );
        $this->assertStringContainsString('fav=1', $this->plain($this->render('year=2026&sort=total&dir=asc', ['fav' => '1'])), 'La voce «Anno intero» perde i filtri');
    }

    public function testAncheIlSelettoreDaTelefonoArrivaAIlink(): void
    {
        // Il selettore «Ordina per» manda colonna e verso in un solo parametro.
        $html = $this->render('year=2026&ordine=total:asc');

        $this->assertGreaterThanOrEqual(13, substr_count($this->plain($html), 'sort=total&dir=asc'));
    }

    public function testLaSelezioneMultiplaRiceveLOrdinamentoTraIParametri(): void
    {
        // Lo script compone lui l'indirizzo dai parametri in data-extra: se
        // l'ordinamento non è lì, shift/clic e ctrl/clic lo perdono anche
        // quando i link lo portano.
        $plain = $this->plain($this->render('year=2026&sort=amount&dir=asc', ['fav' => '1']));

        $this->assertStringContainsString('"sort":"amount"', $plain, 'Lo script della selezione multipla non riceve la colonna');
        $this->assertStringContainsString('"dir":"asc"', $plain, 'Lo script della selezione multipla non riceve il verso');
        $this->assertStringContainsString('"fav":"1"', $plain, 'La selezione multipla perde gli altri filtri');
    }

    public function testSenzaOrdinamentoNonSiAggiungonoParametriVUoti(): void
    {
        $html = $this->render('year=2026');

        $this->assertStringNotContainsString('sort=', $this->plain($html), 'Compare un sort= vuoto nei link dei mesi');
    }
}
