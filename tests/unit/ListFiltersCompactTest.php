<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * I filtri dell'elenco fatture stanno nella testata della tabella come menu a
 * tendina, uno per gruppo, con il valore scelto scritto sul pulsante.
 *
 * Il partial è condiviso: qui si verifica che la modalità compatta dica a che
 * punto è ogni filtro e che, senza di essa, la barra a gruppi resti quella di
 * sempre per le altre liste.
 *
 * @internal
 */
final class ListFiltersCompactTest extends CIUnitTestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function filterGroups(): array
    {
        return [
            [
                'label'   => 'Stato',
                'buttons' => [
                    ['url' => '/invoices/status/all', 'label' => 'Tutto', 'active' => false],
                    ['url' => '/invoices/status/overdue', 'label' => 'Scaduto', 'active' => true],
                ],
            ],
            [
                'label'   => 'Tipo',
                'buttons' => [
                    ['url' => '/invoices/status/overdue', 'label' => 'Tutto', 'active' => true],
                    ['url' => '/invoices/status/overdue&sign=credit', 'label' => 'Note di credito', 'active' => false],
                ],
            ],
            [
                'label'   => 'Preferite',
                'buttons' => [
                    ['url' => '/invoices/status/overdue', 'label' => 'Tutto', 'active' => true],
                    ['url' => '/invoices/status/overdue&fav=1', 'label' => 'Sì', 'active' => false, 'icon' => 'fa-solid fa-star'],
                ],
            ],
        ];
    }

    public function testIlPulsantePortaEtichettaEValoreScelto(): void
    {
        $html = (string) view('layout/list_filters', ['groups' => $this->filterGroups(), 'compact' => true]);
        // esc(..., 'attr') scrive i due punti come entità: il nome accessibile
        // si controlla sul testo decodificato, che è quello che legge il
        // browser.
        $plain = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString('aria-label="Stato: Scaduto"', $plain, 'Il pulsante non dice quale stato è scelto');
        $this->assertStringContainsString('aria-label="Tipo: Tutto"', $plain, 'Il pulsante non dice il valore del gruppo tipo');
        $this->assertStringContainsString(
            '<span class="ip-filter-select__value">Scaduto</span>',
            $html,
            'Il valore scelto non è visibile sul pulsante'
        );

        // La voce attiva porta la spunta: il colore da solo non basta a dire
        // quale delle voci è quella in vigore.
        $this->assertMatchesRegularExpression(
            '/class="dropdown-item active"[^>]*aria-current="true">\s*<span class="ip-filter-select__check" aria-hidden="true"><i class="fa fa-solid fa-check"><\/i>/s',
            $html,
            'La voce attiva non ha la spunta'
        );
    }

    public function testSulTelefonoIFiltriStannoDietroUnPulsanteColConteggio(): void
    {
        $html = (string) view('layout/list_filters', ['groups' => $this->filterGroups(), 'compact' => true]);

        // Un solo pulsante, nascosto da 576px in su (dove i menu sono sempre
        // aperti), che apre il contenitore dei tre menu.
        $this->assertStringContainsString('class="btn btn-sm btn-secondary ip-filter-toggle d-sm-none"', $html);
        $this->assertStringContainsString('data-bs-target="#ip-table-filters"', $html);
        // d-sm-flex è ciò che tiene aperti i menu da 576px in su, battendo la
        // regola del collapse: senza, il contenitore resterebbe chiuso e il
        // pulsante che lo apre non c'è più a quelle larghezze.
        $this->assertStringContainsString('class="ip-table-filters collapse d-sm-flex" id="ip-table-filters"', $html);

        // Nel fixture solo «Stato» ha un filtro acceso oltre il «Tutto»: il
        // numero conta i gruppi filtrati, non le voci di ogni gruppo.
        $this->assertStringContainsString('<span class="ip-btn-count">1</span>', $html);
    }

    public function testSenzaFiltriAccesiIlPulsanteNonPortaNumeri(): void
    {
        $groups = $this->filterGroups();

        // Tutti i gruppi sul loro «Tutto»: nessun filtro, nessun numero (uno
        // zero sul pulsante direbbe che qualcosa è filtrato).
        foreach ($groups as $i => $group) {
            foreach ($group['buttons'] as $j => $button) {
                $groups[$i]['buttons'][$j]['active'] = $j === 0;
            }
        }

        $html = (string) view('layout/list_filters', ['groups' => $groups, 'compact' => true]);

        $this->assertStringContainsString('ip-filter-toggle', $html, 'Il pulsante deve esserci anche senza filtri accesi');
        $this->assertStringNotContainsString('ip-btn-count', $html);
    }

    public function testSoloIlGruppoConUnFiltroAccesoPortaIlSegno(): void
    {
        $html = (string) view('layout/list_filters', ['groups' => $this->filterGroups(), 'compact' => true]);

        $this->assertSame(
            1,
            substr_count($html, 'dropdown-toggle has-filter'),
            'Il segno del filtro acceso deve stare solo sul gruppo filtrato (Stato)'
        );
    }

    public function testIlMenuNonPerdeIndirizziEOpzioni(): void
    {
        $html = (string) view('layout/list_filters', ['groups' => $this->filterGroups(), 'compact' => true]);

        // Le voci restano link: cambiare filtro è un indirizzo, e la selezione
        // multipla di mesi/stato non passa da un POST. Gli attributi sono
        // scritti con esc(..., 'attr'), che protegge anche le barre: si
        // confronta il testo decodificato, non l'entità HTML.
        $plain = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('href="/invoices/status/overdue"', $plain);
        $this->assertStringContainsString('href="/invoices/status/overdue&sign=credit"', $plain);
        $this->assertStringContainsString('fa-solid fa-star', $html, 'L\'icona del gruppo preferiti è sparita dal menu');
    }

    public function testSenzaModalitaCompattaRestaLaBarraAGruppi(): void
    {
        // Il flag esplicito: il renderer di CI4 conserva i dati fra una
        // view() e l'altra nello stesso processo, quindi senza dichiararlo qui
        // resterebbe il true del test precedente.
        $html = (string) view('layout/list_filters', ['groups' => $this->filterGroups(), 'compact' => false]);

        $this->assertStringContainsString('class="ip-filter-bar"', $html, 'Le altre liste devono avere ancora la barra a gruppi');
        $this->assertStringNotContainsString('ip-table-filters', $html);
    }

    /**
     * Ogni elenco con i filtri li tiene nella testata della card: menu compatti
     * al posto della fascia a due righe che stava sopra la barra dei mesi
     * (circa 100px di comandi prima del primo documento) e una sola ricerca per
     * pagina, quella globale in topbar. La verifica guarda le viste perché il
     * difetto vero era la copia: le stesse voci scritte due volte, che nel tempo
     * avevano già iniziato a divergere.
     */
    public function testOgniElencoConIFiltriLiTieneNellaTestataDellaCard(): void
    {
        // I filtri arrivano al componente in due modi: la view passa lei
        // 'compact' => true, oppure delega al partial delle anagrafiche, che
        // lo accende al posto suo.
        $viste = [
            'invoices/index.php'  => true,
            'quotes/index.php'    => true,
            'expenses/index.php'  => true,
            'clients/index.php'   => false,
            'suppliers/index.php' => false,
            'payments/index.php'  => true,
            'products/index.php'  => true,
            'units/index.php'     => true,
            'tax_rates/index.php' => true,
            'users/index.php'     => true,
            'payment_methods/index.php' => true,
            'custom_fields/index.php'   => true,
            'custom_values/index.php'   => true,
        ];

        foreach ($viste as $vista => $diretto) {
            $sorgente = (string) file_get_contents(APPPATH . 'Views/' . $vista);
            $atteso   = $diretto ? "'compact' => true" : "include('layout/anagrafica_filters'";

            $this->assertStringContainsString(
                $atteso,
                $sorgente,
                $vista . ': i filtri non sono nella testata della card'
            );
            $this->assertStringNotContainsString('id="submenu"', $sorgente, $vista . ': la fascia dei filtri è rimasta');
            $this->assertStringNotContainsString('submenu-toggle', $sorgente, $vista . ': resta il vecchio pulsante «Filtra»');
            $this->assertStringNotContainsString('ip-live-search', $sorgente, $vista . ': resta la seconda ricerca in lista');
        }
    }

    /**
     * Le liste di configurazione senza un taglio naturale (famiglie, serie dei
     * documenti, conti, modelli email) non hanno una seconda casella «Cerca»:
     * la ricerca è quella globale in topbar, e la testata della card dice solo
     * cosa si sta guardando.
     */
    public function testLeListeSenzaFiltriNonHannoLaSecondaRicerca(): void
    {
        $viste = [
            'families/index.php',
            'invoice_groups/index.php',
            'bank_accounts/index.php',
            'email_templates/index.php',
        ];

        foreach ($viste as $vista) {
            $sorgente = (string) file_get_contents(APPPATH . 'Views/' . $vista);

            $this->assertStringNotContainsString('ip-live-search', $sorgente, $vista . ': resta la seconda ricerca in lista');
        }
    }

    /**
     * Le anagrafiche non hanno una copia dei menu: le costruisce lo stesso
     * componente compatto, quindi schede Clienti/Fornitori e stato si leggono
     * come i filtri di fatture, preventivi e spese.
     */
    public function testLeAnagraficheUsanoLoStessoComponenteCompatto(): void
    {
        $html  = (string) view('layout/anagrafica_filters', ['entity' => 'suppliers', 'status' => 'inactive']);
        $plain = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertSame(2, substr_count($html, 'class="ip-filter-select dropdown"'), 'Le anagrafiche non hanno due menu');
        $this->assertStringContainsString('ip-filter-toggle d-sm-none', $html, 'Manca il pulsante «Filtra» del telefono');
        $this->assertStringContainsString('href="' . site_url('suppliers') . '"', $plain, 'Manca la scheda dei fornitori');
        $this->assertStringContainsString('aria-label="Anagrafiche: Fornitori"', $plain, 'La scheda attiva non è sul pulsante');
        $this->assertStringContainsString('has-filter', $html, 'Lo stato scelto non è segnalato come filtro acceso');
        // La scheda scelta è un commutatore: il segno del filtro acceso va
        // solo allo stato, altrimenti sembra che l'elenco sia ristretto.
        $this->assertSame(1, substr_count($html, 'has-filter'), 'Il commutatore delle anagrafiche porta il segno del filtro');
    }


    /**
     * Le pagine includono il partial con $this->include(), che consegna i
     * parametri in renderVars['options'] e non come variabili locali: con la
     * sola lettura delle variabili la pagina fornitori disegnava le schede dei
     * clienti. Qui si prova la stessa strada dell'include, non view().
     */
    public function testLeAnagraficheLeggonoIParametriAncheDallInclude(): void
    {
        $html  = service('renderer')->include('layout/anagrafica_filters', ['entity' => 'suppliers', 'status' => 'inactive']);
        $plain = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString('aria-label="Anagrafiche: Fornitori"', $plain, 'L\'include non passa l\'anagrafica');
        $this->assertStringContainsString('aria-label="Stato: Non attivo"', $plain, 'L\'include non passa lo stato');
    }


    /**
     * Il «Filtra» del telefono conta i filtri accesi: le schede Clienti/Fornitori
     * non sono un filtro, una delle due è sempre scelta, quindi da sole non
     * devono produrre un «Filtra 1» che direbbe un elenco ristretto che non c'è.
     */
    public function testIlCommutatoreDelleAnagraficheNonContaComeFiltroAcceso(): void
    {
        $attive = (string) view('layout/anagrafica_filters', ['entity' => 'suppliers', 'status' => 'active']);
        $this->assertStringNotContainsString('ip-btn-count', $attive, 'La scheda scelta non è un filtro acceso');

        $filtrate = (string) view('layout/anagrafica_filters', ['entity' => 'suppliers', 'status' => 'inactive']);
        $this->assertStringContainsString('<span class="ip-btn-count">1</span>', $filtrate, 'Lo stato scelto non è contato');
    }

}
