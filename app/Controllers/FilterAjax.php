<?php

namespace App\Controllers;

use App\Models\PaymentModel;

/**
 * FilterAjax controller
 *
 * Porting CI4 del controller Ajax (CI3, modulo filter): ricerca per parole
 * chiave (split su spazio, LIKE su CONCAT di campi) sui pagamenti, con la
 * vista parziale in app/Views/filter/.
 *
 * Fatture, preventivi e anagrafiche non hanno più un endpoint qui: la casella
 * «Cerca» dentro la card è sparita da quegli elenchi — era la seconda ricerca
 * della pagina, dopo quella globale in topbar, che li trova già — e nessuna
 * vista li chiamava più. La ricerca per parole chiave resta nei modelli
 * (`*::filterByKeywords()`), che è quello che usano gli strumenti MCP.
 */
class FilterAjax extends BaseController
{
    /**
     * Divide la query in parole (minuscole) e filtra le vuote.
     */
    private function keywords(): array
    {
        // GET e non POST: la ricerca non modifica nulla, e su POST il token
        // CSRF sarebbe irraggiungibile dal JS (il cookie e' httponly), che e'
        // esattamente il motivo per cui ogni ricerca rispondeva 403.
        $query = (string) service('request')->getGet('filter_query');

        return array_values(array_filter(explode(' ', $query), static fn ($word) => $word !== ''));
    }

    public function filterPayments()
    {
        $keywords = $this->keywords();

        $data = [
            'payments' => empty($keywords) ? [] : (new PaymentModel())->filterByKeywords($keywords),
        ];

        return view('filter/partial_payments', $data);
    }
}
