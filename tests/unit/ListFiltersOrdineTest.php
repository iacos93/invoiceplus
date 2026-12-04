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
    public function testIlLinkDelFiltroPortaColonnaEVerso(): void
    {
        $this->assertSame(
            '/payments/method/3?sort=amount&dir=asc',
            ListSort::conOrdine('/payments/method/3', ['sort' => 'amount', 'dir' => 'asc'])
        );
    }

    public function testUnaQueryGiaPresenteNonPerdeIlPrimoParametro(): void
    {
        $this->assertSame(
            '/invoices/status/paid?year=2026&sort=total&dir=desc',
            ListSort::conOrdine('/invoices/status/paid?year=2026', ['sort' => 'total', 'dir' => 'desc'])
        );
    }

    public function testSenzaOrdinamentoLIndirizzoRestaQuelloDelFiltro(): void
    {
        // Colonna vuota significa «ordine predefinito della pagina»: un
        // ?sort= vuoto su ogni voce dei menu non direbbe niente.
        $this->assertSame('/clients', ListSort::conOrdine('/clients', ['sort' => '', 'dir' => 'desc']));
        $this->assertSame('/clients?status=active', ListSort::conOrdine('/clients?status=active', ['sort' => '', 'dir' => '']));
    }

    public function testUnVersoDiversoDaAscEDiscendente(): void
    {
        // Il verso arriva dal browser: nell'indirizzo torna solo asc o desc.
        $this->assertSame(
            '/clients?sort=name&dir=desc',
            ListSort::conOrdine('/clients', ['sort' => 'name', 'dir' => 'ASC; DROP TABLE ip_clients'])
        );
    }

    public function testUnaChiaveCheNonENomeDiColonnaNonFinisceNellIndirizzo(): void
    {
        $this->assertSame('/clients', ListSort::conOrdine('/clients', ['sort' => 'name&admin=1', 'dir' => 'asc']));
        $this->assertSame('/clients', ListSort::conOrdine('/clients', ['sort' => 'Name', 'dir' => 'asc']));
    }

    public function testSenzaOrdinamentoLettoSiLeggeLaRichiesta(): void
    {
        // Le viste che non hanno l'ordinamento in mano possono lasciarlo
        // leggere da qui: è la stessa lettura di ListSort::leggi().
        $request = service('request');

        // Il selettore da telefono manda colonna e verso in un solo parametro.
        $request->setGlobal('get', ['ordine' => 'amount:asc']);
        $this->assertSame('/payments?sort=amount&dir=asc', ListSort::conOrdine('/payments'));

        $request->setGlobal('get', ['sort' => 'client', 'dir' => 'asc']);
        $this->assertSame('/payments?sort=client&dir=asc', ListSort::conOrdine('/payments'));

        $request->setGlobal('get', []);
        $this->assertSame('/payments', ListSort::conOrdine('/payments'));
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
            'payments/index.php'            => 2,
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
     * lo include: colonna e verso arrivano nei parametri e devono finire nei
     * due gruppi (schede e stato).
     */
    public function testLeAnagraficheConservanoLOrdinamento(): void
    {
        // include() e non view(): è la strada con cui la pagina passa i
        // parametri (renderVars['options']), ed è quella che il partial legge.
        $html  = (string) service('renderer')->include('layout/anagrafica_filters', [
            'entity' => 'suppliers',
            'status' => 'inactive',
            'sort'   => 'balance',
            'dir'    => 'asc',
        ]);
        $plain = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString(site_url('suppliers') . '?sort=balance&dir=asc', $plain, 'La scheda dei fornitori perde l\'ordinamento');
        $this->assertStringContainsString(site_url('suppliers/status/inactive') . '?sort=balance&dir=asc', $plain, 'Lo stato scelto perde l\'ordinamento');
    }
}
