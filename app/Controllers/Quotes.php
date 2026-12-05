<?php

namespace App\Controllers;

use App\Models\QuoteModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteTaxRateModel;
use App\Models\QuoteCustomModel;
use App\Models\TaxRateModel;
use App\Models\UnitModel;
use App\Models\ClientModel;
use App\Models\InvoiceGroupModel;
use App\Models\QuoteAmountModel;
use App\Services\DocumentPdfBuilder;

/**
 * Quotes controller
 *
 * Porting CI4 del controller Quotes (CI3).
 * Stessa logica applicativa: index (redirect a status/all), status
 * (lista filtrata), view (dettaglio con righe, tasse e status),
 * delete, generate_pdf / preview_pdf, delete_quote_tax,
 * recalculate_all_quotes.
 */
class Quotes extends BaseController
{
    protected QuoteModel $quoteModel;

    public function __construct()
    {
        $this->quoteModel = new QuoteModel();
    }

    public function index()
    {
        // Filtri e ordinamento della lista (?sort=&dir=&year=…) arrivano qui
        // dai link dell'elenco: vanno conservati nel passaggio.
        $query = (string) service('request')->getUri()->getQuery();

        return redirect()->to('/quotes/status/all' . ($query !== '' ? '?' . $query : ''));
    }

    public function status(string $status = 'all')
    {
        // Periodo dalla query string, come per le fatture (?year=&month=).
        // year assente in URL → filtro anno globale della topbar come default.
        $request = service('request');

        // Periodo e preferiti: la stessa lettura per la pagina e per l'azione
        // di gruppo «su tutte le righe filtrate» (filtriLista).
        $filtri    = $this->filtriLista($request->getGet());
        $year      = $filtri['year'];
        $months    = $filtri['months'];
        $favourite = $filtri['favourite'];

        // L'anno degli importi sotto i mesi della barra periodo: uno solo,
        // quello scelto o l'anno in corso con «Tutti gli anni».
        $monthYear = period_month_year($year);

        // Paginata come le fatture: con "Tutti gli anni" la lista leggeva
        // ogni preventivo dell'archivio con tutti i join, ignorando "Numero di
        // elementi nelle liste". I totali della barra periodo non ne
        // risentono: arrivano da getPeriodTotals(), aggregato a parte.
        $ordine = \App\Libraries\ListSort::leggi(['number', 'date', 'expires', 'client', 'status', 'total']);

        $quotes = $this->quoteModel->getAllWithStatus(
            $status, $year, $months, $favourite, list_per_page(), list_page('ip_quotes'),
            $ordine['sort'], $ordine['dir']
        );

        $data = [
            'quotes'         => $quotes,
            'pager'          => $this->quoteModel->pager,
            'status'         => $status,
            'sort'           => $ordine['sort'],
            'dir'            => $ordine['dir'],
            'quote_statuses' => $this->quoteModel->statuses(),
            'years'          => $this->quoteModel->getAvailableYears(),
            'year'           => $year,
            'months'         => $months,
            'favourite'      => $favourite,
            // I preventivi non hanno saldo: conteggio, imponibile, IVA e totale.
            // Aggregati in SQL come per fatture e spese, così la barra periodo
            // parla dello stesso perimetro della lista.
            'period_totals'  => $this->quoteModel->getPeriodTotals($status, $year, $months, $favourite),
            // Un anno solo per i dodici importi: quello scelto, altrimenti
            // l'anno in corso (vedi period_month_year()).
            'month_totals'   => $this->quoteModel->getMonthlyTotals($status, $monthYear, $favourite),
            'month_year'     => $monthYear,
            // Ultimo invio per riga: la lista dice se l'email è stata aperta,
            // con una sola query per pagina (vedi email_track_note()).
            'email_map'      => (new \App\Models\EmailTrackModel())
                ->latestMap('quote', array_column($quotes, 'quote_id')),
        ];

        return view('quotes/index', $data);
    }

    /**
     * Segna/desegna il preventivo come preferito e torna da dove si è arrivati.
     */
    public function toggleFavourite(int $quoteId)
    {
        if ($this->request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $quote = $this->quoteModel->findScoped($quoteId);

        if (!$quote) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Postgre restituisce il booleano come stringa "t"/"f": empty("f") è
        // false, quindi il flag non si invertiva mai.
        $isFavourite = db_bool($quote['quote_is_favourite'] ?? false);

        $this->quoteModel->update($quoteId, [
            'quote_is_favourite' => !$isFavourite,
        ]);

        $back = $this->request->getPost('back');

        return redirect()->to(ip_back_url('quotes', $back));
    }

    /**
     * Form di creazione preventivo (POST a /quotes/ajax/create).
     */
    public function formCreate()
    {
        $igModel = new InvoiceGroupModel();
        $allGroups = $igModel->getAllOrdered();
        $quoteGroupId      = (int) company_setting('default_quote_group', 0);
        $draftQuoteGroupId = (int) company_setting('draft_quote_group', 0);
        $quoteGroups = array_filter($allGroups, fn ($g) => in_array((int) $g['invoice_group_id'], [$quoteGroupId, $draftQuoteGroupId], true));

        $data = [
            'clients'         => (new ClientModel())->getAllOrdered(),
            'invoice_groups'  => $quoteGroups ?: $allGroups,
            // Aliquote per il select IVA delle righe del documento.
            'tax_rates'       => (new TaxRateModel())->getAllOrdered(),
            // Unità di misura selezionabili sulla riga (dopo la quantità).
            'unit_groups'     => (new UnitModel())->getGroupedByType(),
            // Preselezione cliente da ?client_id=, usata dal bottone
            // "Nuova fattura"/"Nuovo preventivo" nella scheda cliente.
            'selected_client' => (int) (service('request')->getGet('client_id') ?? 0),
        ];

        return view('quotes/form_create', $data);
    }

    /**
     * Vista principale del preventivo: anteprima del foglio, come verrà
     * scaricato o inviato. La modifica sta su /quotes/edit.
     */
    public function view(int $quoteId)
    {
        $quote = $this->quoteModel->getByIdScoped($quoteId);

        if (!$quote) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('quotes/preview', [
            'quote'          => $quote,
            'quote_id'       => $quoteId,
            'quote_statuses' => $this->quoteModel->statuses(),
            'email_tracks'   => (new \App\Models\EmailTrackModel())->latestFor('quote', $quoteId),
        ]);
    }

    public function edit(int $quoteId)
    {
        $quote = $this->quoteModel->getByIdScoped($quoteId);

        if (!$quote) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $data = [
            'quote'           => $quote,
            'quote_id'        => $quoteId,
            'items'           => (new QuoteItemModel())->getByQuote($quoteId),
            'tax_rates'       => (new TaxRateModel())->getAllOrdered(),
            'unit_groups'     => (new UnitModel())->getGroupedByType(),
            'quote_tax_rates' => (new QuoteTaxRateModel())->getByQuote($quoteId),
            'quote_statuses'  => $this->quoteModel->statuses(),
            'clients'         => (new ClientModel())->getAllOrdered(),
            'custom_fields'   => (new QuoteCustomModel())->getValues($quoteId),
        ];

        return view('quotes/edit', $data);
    }

    public function delete(int $quoteId)
    {
        if ($this->request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Il gemello Invoices::delete() legge la fattura prima di cancellarla;
        // qui la lettura mancava del tutto e l'id dell'URL andava dritto alla
        // delete, cancellando il preventivo di qualunque azienda.
        if (!$this->quoteModel->findScoped($quoteId)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $this->quoteModel->delete($quoteId);
        session()->setFlashdata('alert_success', 'Preventivo eliminato correttamente');

        return redirect()->to('/quotes');
    }

    /**
     * Azioni di gruppo dalla lista (preferiti, segna come inviato, elimina).
     *
     * La barra era gia' nella vista, ma la rotta e il metodo mancavano: ogni
     * pulsante di gruppo rispondeva 404. Stesso schema di Invoices::bulk() —
     * il modulo contiene solo la barra, le caselle di riga gli appartengono con
     * l'attributo HTML5 "form".
     */
    /** Stati della lista: quelli del menu, più «tutti». */
    private const STATI_LISTA = ['draft', 'sent', 'viewed', 'approved', 'rejected', 'canceled', 'open', 'all'];

    /**
     * I filtri della lista preventivi, da un elenco di parametri: quelli
     * dell'indirizzo per la pagina, quelli del modulo per l'azione di gruppo
     * «su tutte le righe filtrate».
     *
     * @param array<string, mixed> $input
     *
     * @return array{year: int, months: list<int>, favourite: string}
     */
    private function filtriLista(array $input): array
    {
        return [
            'year'      => \App\Libraries\ListScope::anno($input, (int) selected_year()),
            'months'    => \App\Libraries\ListScope::mesi($input),
            'favourite' => \App\Libraries\ListScope::scelta($input, 'fav', ['0', '1']),
        ];
    }

    public function bulk()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $action = (string) $request->getPost('bulk_action');
        $back   = (string) ($request->getPost('back') ?? '');
        $post   = (array) $request->getPost();

        // Con «tutte» la selezione non si ferma alla pagina: gli id sono
        // quelli che i filtri della lista lasciano vedere, riletti con la sua
        // query (idsForList). Lo stato viaggia come campo, perché nella lista
        // è un segmento dell'indirizzo.
        if (\App\Libraries\ListScope::da($post) === \App\Libraries\ListScope::TUTTE) {
            $filtri = $this->filtriLista($post);
            $ids    = $this->quoteModel->idsForList(
                \App\Libraries\ListScope::scelta($post, 'status', self::STATI_LISTA, 'all'),
                $filtri['year'],
                $filtri['months'],
                $filtri['favourite']
            );
        } else {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($post['ids'] ?? [])))));
        }

        if (!in_array($action, ['favourite_on', 'favourite_off', 'mark_sent', 'delete'], true) || $ids === []) {
            session()->setFlashdata('alert_error', trans('bulk_nothing_selected_quote', '', 'Nessun preventivo selezionato.'));

            return redirect()->to(ip_back_url('quotes', $back));
        }

        $done    = 0;
        $skipped = 0;

        foreach ($ids as $quoteId) {
            // Perimetro azienda prima di toccare la riga: gli id arrivano da un
            // POST, e senza findScoped() si modificherebbe il preventivo di un
            // altro soggetto giuridico.
            $quote = $this->quoteModel->findScoped($quoteId);

            if (!$quote) {
                $skipped++;
                continue;
            }

            switch ($action) {
                case 'favourite_on':
                case 'favourite_off':
                    $this->quoteModel->update($quoteId, [
                        'quote_is_favourite' => $action === 'favourite_on',
                    ]);
                    $done++;
                    break;

                case 'mark_sent':
                    // Solo bozze: markSent() non fa nulla sugli altri stati, e
                    // contarli come fatti sarebbe una bugia nel riepilogo.
                    if ((int) $quote['quote_status_id'] !== 1) {
                        $skipped++;
                        break;
                    }

                    // Le stesse due chiamate del PDF (generatePdf): prima il
                    // numero definitivo, poi il passaggio a "inviato".
                    $this->quoteModel->generateQuoteNumberIfApplicable($quoteId);
                    $this->quoteModel->markSent($quoteId);
                    $done++;
                    break;

                case 'delete':
                    // QuoteModel::delete() elimina anche righe, importi, tasse e
                    // campi custom: non serve altro da qui.
                    $this->quoteModel->delete($quoteId);
                    $done++;
                    break;
            }
        }

        // Il riepilogo dice sempre quante righe sono state saltate: in
        // un'azione di massa il silenzio su cio' che non e' stato fatto e' il
        // modo piu' rapido per convincersi che sia stato fatto tutto.
        $labels = [
            'favourite_on'  => trans('bulk_done_favourite_on_quote', '', 'aggiunti ai preferiti'),
            'favourite_off' => trans('bulk_done_favourite_off_quote', '', 'tolti dai preferiti'),
            'mark_sent'     => trans('bulk_done_mark_sent_quote', '', 'segnati come inviati'),
            'delete'        => trans('bulk_done_delete_quote', '', 'eliminati'),
        ];

        if ($done > 0) {
            $msg = $done . ' ' . trans('quotes', '', 'preventivi') . ' ' . $labels[$action];

            if ($skipped > 0) {
                $msg .= ' — ' . $skipped . ' ' . trans('bulk_skipped', '', 'saltate perché non ammesse per questa azione');
            }

            session()->setFlashdata('alert_success', $msg);
        } else {
            session()->setFlashdata('alert_error',
                trans('bulk_none_eligible_quote', '', 'Nessuno dei preventivi selezionati era ammesso per questa azione.'));
        }

        return redirect()->to(ip_back_url('quotes', $back));
    }

    /**
     * Genera il PDF del preventivo (equivalente di generate_pdf() CI3).
     *
     * Solo lettura: la marcatura "inviato" (impostazione
     * mark_quotes_sent_pdf) e' passata a Quotes::markSent(), perche' una GET
     * non deve cambiare lo stato del documento.
     */
    public function generatePdf(int $quoteId, bool $stream = true, ?string $template = null)
    {
        return $this->renderQuotePdf($quoteId, $stream, $template);
    }

    /**
     * PDF proforma del preventivo. È un POST perché la prima volta assegna il
     * numero della serie proforma.
     */
    public function proforma(int $quoteId)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $quote = $this->quoteModel->getByIdScoped($quoteId);

        if (!$quote) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $proforma = $this->quoteModel->assignProforma($quote);

        return pdf_create(
            (new DocumentPdfBuilder())->proforma($quote, $proforma),
            'Proforma_' . str_replace('/', '_', $proforma['number']) . '.pdf',
            true
        );
    }

    /**
     * "Segna come inviato" dopo aver scaricato il PDF.
     *
     * Vedi Invoices::markSent(): generare il PDF non e' inviare, e il
     * passaggio di stato deve essere una scelta esplicita (POST con CSRF).
     */
    public function markSent(int $quoteId)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if (!$this->quoteModel->getByIdScoped($quoteId)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $this->quoteModel->generateQuoteNumberIfApplicable($quoteId);
        $this->quoteModel->markSent($quoteId);

        log_message('info', 'Preventivo {quote} segnato come inviato da utente {user}', [
            'quote' => $quoteId,
            'user'  => (int) session('user_id'),
        ]);

        session()->setFlashdata('alert_success', trans('quote_marked_sent', '',
            'Preventivo segnato come inviato.'));

        return redirect()->to('/quotes/view/' . $quoteId);
    }

    /**
     * Anteprima HTML del preventivo (custom IT): come generatePdf ma senza
     * marcare come inviato e senza generare il PDF.
     */
    public function previewPdf(int $quoteId)
    {
        // Anteprima a schermo: il logo va referenziato via http (vedi
        // invoice_logo_tag), altrimenti il browser mostra un'immagine rotta.
        $GLOBALS['pdf_preview'] = true;

        $html = $this->renderQuotePdf($quoteId, false, null, true);

        // Anteprima nell'iframe, non PDF: la classe tiene il foglio un A4 vero
        // e layout/preview_sheet.php lo divide in fogli e lo scala alla
        // larghezza del riquadro (vedi html.ip-sheet-embedded in
        // layout/pdf_styles.php). Il percorso PDF (renderQuotePdf con
        // $preview = false) non passa di qui.
        return str_replace('<html ', '<html class="ip-sheet-embedded" ', $html);
    }

    /**
     * Raccoglie i dati e renderizza il template PDF del preventivo.
     */
    private function renderQuotePdf(int $quoteId, bool $stream, ?string $template, bool $preview = false)
    {
        // getByIdScoped() invece di find(): serve il join con ip_companies per
        // i dati dell'emittente (vedi QuoteModel::pdfUser()).
        $quote = $this->quoteModel->getByIdScoped($quoteId);

        if (!$quote) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Composizione condivisa con portale cliente, link pubblico e Mailer
        // (vedi DocumentPdfBuilder): l'allegato email non puo' divergere dal PDF
        // scaricato.
        $html = (new DocumentPdfBuilder())->quote($quote, $template);

        if ($preview) {
            return $html;
        }

        // La bozza puo' non avere ancora un numero: senza il ripiego sull'id
        // str_replace() riceveva null (deprecazione PHP 8.1+) e il file si
        // chiamava solo "Preventivo_".
        $filename = (new DocumentPdfBuilder())->quoteFilename($quote);

        return pdf_create($html, $filename, $stream);
    }
    /**
     * Elimina una tassa preventivo e ricalcola gli importi
     * (equivalente di delete_quote_tax() CI3).
     */
    public function deleteQuoteTax(int $quoteId, int $quoteTaxRateId)
    {
        // Stessa ragione di Invoices::deleteInvoiceTax(): deleteTaxRate()
        // cancella per id, quindi il quote_id dell'URL da solo non verifica
        // nulla. Perimetro azienda e appartenenza dell'imposta al preventivo.
        $taxRateModel = new QuoteTaxRateModel();
        $taxRate      = $taxRateModel->find($quoteTaxRateId);

        if (!$taxRate
            || (int) $taxRate['quote_id'] !== $quoteId
            || !$this->quoteModel->findScoped($quoteId)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $taxRateModel->deleteTaxRate($quoteTaxRateId, $quoteId);

        session()->setFlashdata('alert_success', 'Tassa eliminata correttamente');

        return redirect()->to('/quotes/view/' . $quoteId);
    }

    /**
     * Ricalcola gli importi di tutti i preventivi
     * (equivalente di recalculate_all_quotes() CI3).
     */
    public function recalculateAllQuotes()
    {
        $quoteIds = scope_builder_to_company(\Config\Database::connect()->table('ip_quotes'), 'ip_quotes')
            ->select('quote_id')->get()->getResultArray();

        // Stesso ragionamento del ricalcolo delle fatture: un solo model e una
        // sola transazione invece di un commit per ogni preventivo.
        $amountModel = new QuoteAmountModel();
        $db          = \Config\Database::connect();
        $db->transStart();

        foreach ($quoteIds as $quoteId) {
            $amountModel->calculate((int) $quoteId['quote_id']);
        }

        $db->transComplete();

        session()->setFlashdata('alert_success', 'Importi dei preventivi ricalcolati correttamente');

        // Come in Invoices::recalculateAllInvoices(): /quotes rimanda a
        // /quotes/status/all e il salto intermedio consumava il flashdata,
        // quindi il messaggio di esito non arrivava mai a schermo.
        return redirect()->to('/quotes/status/all');
    }
}