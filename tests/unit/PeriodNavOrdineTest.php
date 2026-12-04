<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * La barra dei mesi è un filtro come gli altri: cambiando mese l'elenco deve
 * restare ordinato come lo si era lasciato.
 *
 * I suoi link erano composti a mano (anno, filtri, mesi) e l'ordinamento non
 * c'era: chi ordinava per importo e poi sceglieva un mese si ritrovava
 * l'ordine per data. Lo stesso valeva per la selezione multipla, che
 * ricostruisce l'indirizzo nello script e quindi ha bisogno dei parametri a
 * parte (data-order).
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

    public function testOgniMesePortaConSeLOrdinamento(): void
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
            '/href="[^"]*invoices\/status\/all\?year=2026&amp;[^"]*sort=total&amp;dir=asc"/',
            $html,
            'L\'indirizzo del mese non tiene anno e ordinamento insieme'
        );
    }

    public function testLaVoceAnnoInteroConservaOrdinamentoEFiltri(): void
    {
        $html  = $this->render('year=2026&sort=client&dir=desc', ['fav' => '1']);
        $plain = $this->plain($html);

        $this->assertMatchesRegularExpression(
            '/class="ip-period-month ip-period-month--all[^"]*"\s+data-month="0"\s+href="[^"]*sort=client&amp;dir=desc"/',
            $html,
            'La voce «Anno intero» perde l\'ordinamento'
        );
        $this->assertStringContainsString('fav=1', $plain, 'La voce «Anno intero» perde i filtri');
    }

    public function testAncheIlSelettoreDaTelefonoArrivaAIlink(): void
    {
        // Il selettore «Ordina per» manda colonna e verso in un solo parametro.
        $html = $this->render('year=2026&ordine=total:asc');

        $this->assertGreaterThanOrEqual(13, substr_count($this->plain($html), 'sort=total&dir=asc'));
    }

    public function testLaSelezioneMultiplaRiceveLOrdinamentoAParte(): void
    {
        // Lo script compone lui l'indirizzo: se l'ordinamento non gli arriva in
        // data-order, shift/clic e ctrl/clic lo perdono anche se i link no.
        $html = $this->render('year=2026&sort=amount&dir=asc', ['fav' => '1']);

        // esc(..., 'attr') scrive anche l'uguale come entità: si confronta il
        // testo decodificato, che è quello che lo script legge dal DOM.
        $this->assertStringContainsString(
            'data-order="sort=amount&dir=asc"',
            $this->plain($html),
            'Lo script della selezione multipla non conosce l\'ordinamento'
        );
        $this->assertStringContainsString('nav.dataset.order', $html, 'Lo script non riaccoda l\'ordinamento');
    }

    public function testSenzaOrdinamentoNonSiAggiungonoParametriVUoti(): void
    {
        $html = $this->render('year=2026');

        $this->assertStringNotContainsString('sort=', $this->plain($html), 'Compare un sort= vuoto nei link dei mesi');
        $this->assertStringContainsString('data-order=""', $html);
    }
}
