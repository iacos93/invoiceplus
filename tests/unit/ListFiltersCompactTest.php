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
}
