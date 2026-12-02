<?php

namespace App\Controllers;

/**
 * Scadenzario — rimandato alla pagina Scadenze.
 *
 * Era un registro delle sole fatture emesse con saldo aperto, con una query
 * sua; il Calendario aggregava le stesse scadenze più F24 e attività con
 * un'altra definizione. Ora c'è una pagina sola (Calendar), con l'elenco per
 * fascia di ritardo e la griglia del mese, e CalendarService come unica
 * definizione di «scadenza». Questa rotta resta perché i segnalibri e i link
 * salvati continuino ad aprire il posto giusto.
 */
class Schedule extends BaseController
{
    public function index()
    {
        return redirect()->to(site_url('calendar') . '?vista=elenco');
    }
}
