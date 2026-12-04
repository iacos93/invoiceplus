<?php

use App\Libraries\ListSort;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Ordinamento e filtro sono due scelte indipendenti sulla stessa lista, e i
 * link dei gruppi devono portarsele dietro tutte e due.
 *
 * Non lo facevano: la colonna e il verso scelti vivevano nella query string,
 * i link dei filtri erano indirizzi senza quella query (o con una query
 * costruita a mano, che il sort non lo includeva), quindi ogni scelta di
 * filtro riportava l'elenco all'ordine predefinito. Chi aveva appena ordinato
 * per importo credeva che l'ordinamento non funzionasse.
 *
 * @internal
 */
final class ListFiltersOrdineTest extends CIUnitTestCase
{
    /**
     * @param array<string, string> $get
     */
    private function richiesta(array $get): void
    {
        service('request')->setGlobal('get', $get);
    }

    public function testIlLinkDelFiltroPortaColonnaEVerso(): void
    {
        $this->richiesta(['sort' => 'amount', 'dir' => 'asc']);

        $this->assertSame(
            '/payments/method/3?sort=amount&dir=asc',
            ListSort::conOrdine('/payments/method/3')
        );
    }

    public function testUnaQueryGiaPresenteNonPerdeIlPrimoParametro(): void
    {
        $this->richiesta(['sort' => 'total', 'dir' => 'desc']);

        $this->assertSame(
            '/invoices/status/paid?year=2026&sort=total&dir=desc',
            ListSort::conOrdine('/invoices/status/paid?year=2026')
        );
    }

    public function testSenzaOrdinamentoLIndirizzoRestaQuelloDelFiltro(): void
    {
        // Colonna assente significa «ordine predefinito della pagina»: un
        // ?sort= vuoto su ogni voce dei menu non direbbe niente.
        $this->richiesta([]);

        $this->assertSame('/clients', ListSort::conOrdine('/clients'));
        $this->assertSame('/clients?status=active', ListSort::conOrdine('/clients?status=active'));
    }

    public function testIlSelettoreDaTelefonoValeComeColonnaEVerso(): void
    {
        // «amount:asc» in un solo parametro: una select non ne imposta due.
        $this->richiesta(['ordine' => 'amount:asc']);

        $this->assertSame(['sort' => 'amount', 'dir' => 'asc'], ListSort::ordineParametri());
    }

    public function testVersoEChiaveNonAmmessiNonFinisconoNellIndirizzo(): void
    {
        // Il verso, se non è asc, è quello predefinito.
        $this->richiesta(['sort' => 'name', 'dir' => 'ASC; DROP TABLE ip_clients']);
        $this->assertSame(['sort' => 'name', 'dir' => 'desc'], ListSort::ordineParametri());

        // La chiave arriva dal browser: passa solo se è un nome di colonna.
        $this->richiesta(['sort' => 'name&admin=1', 'dir' => 'asc']);
        $this->assertSame([], ListSort::ordineParametri());

        $this->richiesta(['sort' => 'Name', 'dir' => 'asc']);
        $this->assertSame([], ListSort::ordineParametri());
    }

    /**
     * Ogni elenco con i filtri compatti passa gli indirizzi dei gruppi da
     * conOrdine. La guardia guarda le viste e non una sola pagina perché il
     * difetto stava in tutte: una lista lasciata indietro non si noterebbe
     * finché qualcuno non prova a filtrare dopo aver ordinato.
     */
    public function testOgniElencoConservaLOrdinamentoNeiLinkDeiFiltri(): void
    {
        $viste = [
            'invoices/index.php'            => 3,
            'quotes/index.php'              => 2,
            'expenses/index.php'            => 2,
            // I pagamenti compongono ogni indirizzo in un solo posto ($urlFor:
            // metodo nel percorso, periodo nella query): un'unica chiamata
            // basta a coprire tutti e tre i menu.
            'payments/index.php'            => 1,
            'layout/anagrafica_filters.php' => 3,
        ];

        foreach ($viste as $vista => $minimo) {
            $sorgente = (string) file_get_contents(APPPATH . 'Views/' . $vista);

            $this->assertGreaterThanOrEqual(
                $minimo,
                substr_count($sorgente, 'ListSort::conOrdine('),
                $vista . ': i link dei filtri perdono l\'ordinamento scelto'
            );
        }
    }

    /**
     * Il partial delle anagrafiche si prova anche da solo, senza la pagina che
     * lo include: colonna e verso li legge dalla richiesta, come le liste.
     */
    public function testLeAnagraficheConservanoLOrdinamento(): void
    {
        $this->richiesta(['sort' => 'balance', 'dir' => 'asc']);

        $html = (string) service('renderer')->include('layout/anagrafica_filters', [
            'entity' => 'suppliers',
            'status' => 'inactive',
        ]);
        $plain = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString(site_url('suppliers') . '?sort=balance&dir=asc', $plain, 'La scheda dei fornitori perde l\'ordinamento');
        $this->assertStringContainsString(site_url('suppliers/status/inactive') . '?sort=balance&dir=asc', $plain, 'Lo stato scelto perde l\'ordinamento');
    }
}
