<?php $this->setVar('pageTitle', trans('invoices')); ?>
<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>

<?php
// Mappa classi Bootstrap 3 per i badge di stato (stile CI3)
$status_label_class = [
    'draft' => 'text-bg-secondary',
    'sent' => 'text-bg-info',
    'viewed' => 'text-bg-warning',
    'paid' => 'text-bg-success',
    'approved' => 'text-bg-success',
    'rejected' => 'text-bg-danger',
    'canceled' => 'text-bg-dark',
    'overdue' => 'text-bg-danger',
];

// Il periodo selezionato va propagato ai link di stato, altrimenti cambiando
// stato si perderebbe il mese/anno su cui si sta lavorando.
// year sempre esplicito (anche 0 = "Tutti"): senza, i link di stato
// perderebbero la scelta "Tutti" fatta nella barra periodo e ricadrebbero
// sul filtro anno globale della topbar al click successivo.
$favourite   = (string) ($favourite ?? '');
$sign        = (string) ($sign ?? '');
$sdi         = (string) ($sdi ?? '');
$due         = (string) ($due ?? '');
$paid        = (string) ($paid ?? '');
$months      = is_array($months ?? null) ? $months : [];
$monthQuery  = ip_month_query($months);

// Un indirizzo di filtro nasce da un solo posto. Prima erano tre variabili
// accavallate ($filterBase, $periodBase, $periodQuery), ognuna la precedente
// più un pezzo: col filtro SdI sarebbe servita la quarta variante di ogni
// concatenazione, e basta dimenticarne una perché un clic perda un filtro.
// Chi cambia un filtro passa il proprio valore e lascia gli altri com'erano.
$queryFor = static function (array $state) use ($year, $monthQuery): string {
    $query = array_merge(
        ['year' => (int) ($year ?? 0)],
        $monthQuery,
        array_filter([
            'sign' => (string) ($state['sign'] ?? ''),
            'fav'  => (string) ($state['fav'] ?? ''),
            'sdi'  => (string) ($state['sdi'] ?? ''),
            'due'  => (string) ($state['due'] ?? ''),
            'paid' => (string) ($state['paid'] ?? ''),
        ], static fn ($v): bool => $v !== '')
    );

    return '?' . http_build_query($query);
};

$current = ['sign' => $sign, 'fav' => $favourite, 'sdi' => $sdi, 'due' => $due, 'paid' => $paid];

// Ogni filtro produce un descrittore, non markup: la barra lo disegna una
// volta sola (layout/list_filters) e resta identica su desktop e telefono.
// Prima le stesse voci erano scritte due volte, una nell'headerbar e una nel
// sottomenu mobile, e le due copie divergevano — "Preferiti" non esisteva su
// telefono.
// L'ordinamento scelto viaggia con i link dei filtri (vedi ListSort::conOrdine):
// cambiando stato, tipo o preferiti la lista resta ordinata come la si è
// lasciata.
$btn = function ($key, $label) use ($status, $queryFor, $current) {
    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('invoices/status/' . $key) . $queryFor($current)),
        'label'  => $label,
        'active' => $status === $key,
    ];
};

// Il filtro preferiti conserva lo stato selezionato: sono tagli diversi
// dello stesso elenco, non alternativi.
//
// Il gruppo porta un'etichetta visibile ("Preferiti") perché senza di essa
// erano due controlli segmentati identici affiancati, ciascuno con la propria
// voce "Tutte" attiva: non si capiva quale dei due filtri si stesse togliendo.
// La voce "Tutte" è esplicita e in testa, come nel gruppo stati: il ritorno
// all'elenco completo non deve dipendere dal ricordarsi che un filtro si
// spegne ricliccandolo.
$favBtn = function ($value, $label, $icon) use ($status, $queryFor, $current, $favourite) {
    // Ogni voce punta a se stessa; '' ("Tutte") omette del tutto &fav.
    $query = $queryFor(['fav' => $value] + $current);

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('invoices/status/' . $status) . $query),
        'label'  => $label,
        'icon'   => $icon,
        'active' => $favourite === $value,
    ];
};

// Tipo documento: le note di credito sono fatture con invoice_sign = -1, non
// uno stato. Il gruppo resta separato da quello degli stati perché i due
// filtri si combinano (una nota di credito può essere bozza o inviata).
$signBtn = function ($value, $label) use ($status, $queryFor, $current, $sign) {
    $query = $queryFor(['sign' => $value] + $current);

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('invoices/status/' . $status) . $query),
        'label'  => $label,
        'active' => $sign === $value,
    ];
};

// Stato allo SdI: si filtra per esito dell'ultima trasmissione. Non c'è un
// invio di gruppo perché l'invio ha il suo flusso (progressivo, file, XSD) e
// una conferma per riga: qui serve solo trovare in un colpo quello che non è
// ancora partito o che è tornato indietro.
$sdiBtn = function ($value, $label) use ($status, $queryFor, $current, $sdi) {
    $query = $queryFor(['sdi' => $value] + $current);

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('invoices/status/' . $status) . $query),
        'label'  => $label,
        'active' => $sdi === $value,
    ];
};

// Scadenze vicine e pagate in parte: due tagli sugli incassi, non sui
// documenti. Il primo guarda le date entro i prossimi giorni — i ritardi
// compresi, perché chi è in arretrato va inseguito per primo — e che hanno
// ancora un residuo; il secondo gli acconti, cioè le fatture che qualcuno ha
// iniziato a pagare. Si combinano con periodo, stato e gli altri filtri, e i
// totali del periodo seguono la stessa selezione.
$dueBtn = function ($value, $label) use ($status, $queryFor, $current, $due) {
    $query = $queryFor(['due' => $value] + $current);

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('invoices/status/' . $status) . $query),
        'label'  => $label,
        'active' => $due === $value,
    ];
};

$paidBtn = function ($value, $label) use ($status, $queryFor, $current, $paid) {
    $query = $queryFor(['paid' => $value] + $current);

    return [
        'url'    => \App\Libraries\ListSort::conOrdine(site_url('invoices/status/' . $status) . $query),
        'label'  => $label,
        'active' => $paid === $value,
    ];
};

$filterGroups = [
    [
        'label'   => trans('status', '', 'Stato'),
        'buttons' => [
            $btn('all', trans('all', '', 'Tutte')),
            $btn('draft', trans('draft', '', 'Bozze')),
            $btn('sent', trans('sent', '', 'Inviate')),
            $btn('viewed', trans('viewed', '', 'Viste')),
            $btn('paid', trans('paid', '', 'Pagate')),
            $btn('overdue', trans('overdue', '', 'Scadute')),
        ],
    ],
    [
        'label'   => trans('due_date', '', 'Scadenza'),
        'buttons' => [
            $dueBtn('', trans('all', '', 'Tutte')),
            $dueBtn('7', trans('due_filter_within_7', '', 'Entro 7 giorni')),
            $dueBtn('30', trans('due_filter_within_30', '', 'Entro 30 giorni')),
        ],
    ],
    [
        'label'   => trans('payment_filter', '', 'Pagamento'),
        'buttons' => [
            $paidBtn('', trans('all', '', 'Tutte')),
            $paidBtn('partial', trans('paid_filter_partial', '', 'Pagate in parte')),
        ],
    ],
    [
        'label'   => trans('type', '', 'Tipo'),
        'buttons' => [
            $signBtn('', trans('all', '', 'Tutte')),
            $signBtn('invoice', trans('invoices', '', 'Fatture')),
            $signBtn('credit', trans('credit_notes', '', 'Note di credito')),
        ],
    ],
    [
        'label'   => trans('sdi', '', 'SdI'),
        'buttons' => [
            $sdiBtn('', trans('all', '', 'Tutte')),
            $sdiBtn('none', trans('sdi_filter_to_send', '', 'Da inviare')),
            $sdiBtn('pending', trans('sdi_filter_pending', '', 'In attesa')),
            $sdiBtn('ns', trans('sdi_filter_rejected', '', 'Scartate')),
        ],
    ],
    [
        'label'   => trans('favourites', '', 'Preferiti'),
        'buttons' => [
            $favBtn('', trans('all', '', 'Tutte'), ''),
            $favBtn('1', trans('yes', '', 'Sì'), 'fa-solid fa-star'),
            $favBtn('0', trans('no', '', 'No'), 'fa-regular fa-star'),
        ],
    ],
];

// Cosa dire quando l'elenco è vuoto: le etichette dei filtri accesi (periodo,
// stato, tipo, SdI, preferiti) e l'indirizzo che li spegne tutti (ListFilters
// decide quali contano come scelti). L'anno deve tornare a zero in modo
// esplicito: senza ?year= il controller ricadrebbe su quello della topbar.
$filtriAttivi = \App\Libraries\ListFilters::etichette($filterGroups, (int) ($year ?? 0), $months, selected_year());
$azzeraFiltri = \App\Libraries\ListSort::conOrdine(site_url('invoices/status/all') . '?year=0');

// Niente "Importa XML" nella barra della lista: l'importazione delle fatture
// emesse ha già la sua voce sotto Fatture nella sidebar, e l'ingresso dei dati
// sta nell'hub Importa / Esporta. Un terzo pulsante in testa alla lista
// spingeva "Nuova fattura" — l'azione che si cerca davvero qui — più a destra,
// senza aprire una strada che non fosse già a un clic di distanza.
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('invoices/form_create') . '">'
         . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('new_invoice', '', 'Nuova fattura') . '</a>';
?>
<?= $this->include('layout/headerbar', [
    'title'   => trans('invoices'),
    'actions' => $actions,
]) ?>

<?= $this->include('layout/period_nav', [
    'base_url'          => 'invoices/status/' . $status,
    'year'              => $year ?? 0,
    'months'            => $months,
    'totals'            => $period_totals ?? [],
    'month_totals'      => $month_totals ?? [],
    // L'anno a cui si riferiscono gli importi dei mesi (scelto, o quello in
    // corso con «Tutti gli anni»): il clic su un mese porta con sé quest'anno.
    'month_year'        => $month_year ?? 0,
    'month_total_label' => trans('invoiced', '', 'Fatturato'),
    // La voce del riepilogo è il residuo ancora aperto, non un saldo contabile.
    'balance_label'     => trans('balance_to_collect', '', 'Da incassare'),
    // La barra periodo ricostruisce l'URL da zero: ogni filtro che non
    // viaggia in extra_query sparisce al primo clic su un mese. Tipo
    // documento e preferiti devono quindi passare di qui.
    'extra_query'       => array_filter([
        'sign' => $sign,
        'fav'  => $favourite,
        'sdi'  => $sdi,
        'due'  => $due,
        'paid' => $paid,
    ], static fn ($v) => $v !== '' && $v !== null),
]) ?>

<?php
/* Azioni di gruppo. Il modulo contiene solo la barra e si chiude subito:
   le caselle di selezione gli appartengono tramite l'attributo HTML5 "form",
   lo stesso schema della tabella righe dei documenti. Avvolgere la tabella
   avrebbe annidato i moduli di riga già presenti (preferito, elimina, invio
   a SdI) — moduli annidati non sono HTML valido e il browser scarta quelli
   interni, quindi le azioni di riga avrebbero smesso di funzionare.

   Le azioni offerte sono le sole che esistono già su una riga singola —
   preferiti ed elimina — più "segna come inviata", che è la transizione che
   il menu Opzioni non copriva e che obbligava a entrare in ogni documento.
   Non c'è un "segna come pagata" che scrive lo stato: sarebbe scollegato dal
   saldo. C'è invece "segna come pagate", che registra un incasso del residuo
   (lo stato segue i pagamenti) e lascia fuori le RiBa non ancora scadute, che
   la banca presenterà alla scadenza. */
?>
<div id="content" class="table-content">
    <form method="POST" action="<?= site_url('invoices/bulk') ?>" id="ip-bulk-form" class="ip-bulk">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= esc(current_url(true), 'attr') ?>">

        <div class="ip-bulk-bar" id="ip-bulk-bar" hidden>
            <span class="ip-bulk-bar__count" id="ip-bulk-count"
                  data-template="<?= esc(trans('bulk_selected', '', '%s selezionate'), 'attr') ?>"></span>
            <?= $this->include('layout/bulk_total') ?>

            <?php
            /* Dentro la barra, non accanto al modulo: compare con la prima
               casella e sparisce con l'ultima. I campi nascosti del partial
               restano nel modulo che sta attorno, quindi viaggiano lo stesso. */
            ?>
            <?= $this->include('layout/bulk_scope', [
                // Righe dell'elenco filtrato, non della pagina: è quello che
                // un'azione «su tutte» tocca davvero.
                'total'    => isset($pager) ? (int) $pager->getTotal('ip_invoices') : count($invoices),
                'visibili' => count($invoices),
                'filtri'   => [
                    'status' => $status,
                    'year'   => (int) ($year ?? 0),
                    'month'  => $months,
                    'fav'    => $favourite,
                    'sign'   => $sign,
                    'sdi'    => $sdi,
                    'due'    => $due,
                    'paid'   => $paid,
                ],
            ]) ?>
            <div class="ip-bulk-bar__actions">
                <button type="submit" name="bulk_action" value="favourite_on" class="btn btn-sm btn-secondary">
                    <i class="fa fa-solid fa-star" aria-hidden="true"></i> <?= trans('bulk_favourite_on', '', 'Aggiungi ai preferiti') ?>
                </button>
                <button type="submit" name="bulk_action" value="favourite_off" class="btn btn-sm btn-secondary">
                    <i class="fa fa-regular fa-star" aria-hidden="true"></i> <?= trans('bulk_favourite_off', '', 'Togli dai preferiti') ?>
                </button>
                <button type="submit" name="bulk_action" value="mark_sent" class="btn btn-sm btn-secondary"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_mark_sent_confirm', '', 'Le bozze selezionate passano a "inviata" e ricevono il numero definitivo.'), 'attr') ?>"
                        data-confirm-ok="<?= esc(trans('bulk_mark_sent', '', 'Segna come inviata'), 'attr') ?>">
                    <i class="fa fa-regular fa-paper-plane" aria-hidden="true"></i> <?= trans('bulk_mark_sent', '', 'Segna come inviata') ?>
                </button>
                <button type="submit" name="bulk_action" value="mark_paid" class="btn btn-sm btn-secondary"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_mark_paid_invoice_confirm', '', 'Le fatture selezionate ricevono un incasso pari al residuo, con la data di oggi e il metodo di pagamento della fattura: lo stato passa a «Pagato» di conseguenza. Restano fuori le bozze, le fatture già saldate e le RiBa non ancora scadute.'), 'attr') ?>"
                        data-confirm-ok="<?= esc(trans('bulk_mark_paid', '', 'Segna come pagate'), 'attr') ?>">
                    <i class="fa fa-solid fa-money-bill" aria-hidden="true"></i> <?= trans('bulk_mark_paid', '', 'Segna come pagate') ?>
                </button>
                <button type="submit" name="bulk_action" value="delete" class="btn btn-sm btn-secondary ip-bulk-bar__danger"
                        data-bs-toggle="confirm"
                        data-confirm-title="<?= esc(trans('confirm', '', 'Conferma'), 'attr') ?>"
                        data-confirm-body="<?= esc(trans('bulk_delete_confirm', '', 'Eliminare le fatture selezionate?'), 'attr') ?>"
                        data-confirm-ok="<?= esc(trans('delete', '', 'Elimina'), 'attr') ?>" data-confirm-danger="1">
                    <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?>
                </button>
                <button type="button" class="btn btn-sm btn-secondary" id="ip-bulk-clear">
                    <?= trans('bulk_clear', '', 'Annulla selezione') ?>
                </button>
            </div>
        </div>
    </form>

    <div class="card ip-table-card">
        <div class="card-header ip-table-card-header">
            <div class="ip-table-card-title">
                <h2 class="ip-table-card-label"><?= esc(trans('invoices')) ?></h2>
                <span class="badge text-bg-secondary"><?= isset($pager) ? $pager->getTotal('ip_invoices') : count($invoices) ?></span>
            </div>
            <?php
            /* Filtri nella testata della card, dove il loro effetto si vede
               subito: prima erano una fascia a due righe sopra la barra dei
               mesi e spostavano la prima fattura di ~100px, senza dire cosa
               filtrassero i pulsanti fino a leggerne l'etichetta. Ogni gruppo
               è un menu con il valore scelto sul pulsante (Stato: Tutte).
               Sul telefono i tre menu stanno chiusi dietro un «Filtra» con il
               numero dei filtri accesi: aperti facevano ricrescere la testata
               di tre righe.

               La ricerca della card non c'è più: era la seconda casella della
               pagina, dopo quella globale in topbar — stessa parola «Cerca»,
               due risultati diversi. Resta la ricerca globale, che le fatture
               le trova già, e questa testata dice solo «come è filtrato». */
            ?>
            <?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
        </div>
        <div id="filter_results">
        <?= \App\Libraries\ListSort::select(['number' => trans('invoice', '', 'Fattura'), 'date' => trans('created', '', 'Creata'), 'due' => trans('due_date', '', 'Scadenza'), 'client' => trans('client_name', '', 'Cliente'), 'status' => trans('status', '', 'Stato'), 'total' => trans('total', '', 'Totale'), 'balance' => trans('balance_to_collect', '', 'Da incassare')], $sort, $dir, current_url()) ?>
        <div class="table-responsive">
            <table class="table table-hover ip-table-card-collapse">

                <thead>
                <tr>
                    <th class="ip-bulk-col ip-hide-on-mobile" scope="col">
                        <?php /* La casella sta dentro una <label>: da sola è 16x16,
                                 sotto il minimo di 24px per un bersaglio (WCAG 2.5.8).
                                 L'etichetta porta l'area cliccabile a 24x24 senza
                                 ingrandire il quadratino. */ ?>
                        <label class="ip-bulk-hit">
                            <input type="checkbox" class="form-check-input" id="ip-bulk-all"
                                   aria-label="<?= esc(trans('bulk_select_all', '', 'Seleziona tutte le fatture in pagina'), 'attr') ?>">
                        </label>
                    </th>
                    <th class="ip-fav-col ip-hide-on-mobile" scope="col"><span class="visually-hidden"><?= trans('favourite', '', 'Preferito') ?></span></th>
                    <?= \App\Libraries\ListSort::th('status', trans('status', '', 'Stato'), $sort, $dir, current_url()) ?>
                    <?= \App\Libraries\ListSort::th('number', trans('invoice', '', 'Fattura'), $sort, $dir, current_url()) ?>
                    <?= \App\Libraries\ListSort::th('date', trans('created', '', 'Creata'), $sort, $dir, current_url(), 'ip-hide-on-mobile ip-col-secondary') ?>
                    <?= \App\Libraries\ListSort::th('due', trans('due_date', '', 'Scadenza'), $sort, $dir, current_url()) ?>
                    <?= \App\Libraries\ListSort::th('client', trans('client_name', '', 'Cliente'), $sort, $dir, current_url()) ?>
                    <?php
                    // Imponibile e IVA restano colonne proprie, come nella
                    // lista spese: senza, il piede totale non aveva una colonna
                    // su cui allinearsi e finiva sotto l'importo lordo.
                    // L'IVA compare solo sugli schermi larghi (>= 1400 px).
                    ?>
                    <th class="amount ip-hide-on-mobile ip-col-secondary" scope="col"><?= trans('subtotal', '', 'Imponibile') ?></th>
                    <th class="amount d-none d-xxl-table-cell" scope="col"><?= trans('vat', '', 'IVA') ?></th>
                    <?= \App\Libraries\ListSort::th('total', trans('total', '', 'Totale'), $sort, $dir, current_url(), 'amount') ?>
                    <?= \App\Libraries\ListSort::th('balance', trans('balance_to_collect', '', 'Da incassare'), $sort, $dir, current_url(), 'amount') ?>
                    <th class="ip-hide-on-mobile" scope="col"><?= trans('options', '', 'Opzioni') ?></th>
                </tr>
                </thead>

                <tbody>
                <?php foreach ($invoices as $invoice): ?>
                    <?php
                    $invoice_status_class = $invoice_statuses[$invoice['invoice_status_id']]['class'] ?? 'draft';
                    // db_bool e non !empty: il driver Postgre restituisce i
                    // booleani come stringa "t"/"f", e !empty("f") è true —
                    // la stella risultava accesa su ogni riga.
                    $isFavourite          = db_bool($invoice['invoice_is_favourite'] ?? false);
                    // Nome accessibile esplicito: il solo title non è affidabile
                    // come etichetta per i lettori di schermo.
                    $favAction = $isFavourite
                        ? trans('remove_favourite', '', 'Togli dai preferiti')
                        : trans('add_favourite', '', 'Aggiungi ai preferiti');
                    // Scissione dei pagamenti: l'IVA la versa l'ente all'Erario
                    // e non passa mai dal conto, quindi il saldo è l'imponibile
                    // e non il totale lordo. Accanto agli altri saldi la
                    // differenza di un'IVA sembra un errore di calcolo: il
                    // segno la spiega senza aprire il documento. Solo sulle
                    // fatture ancora da incassare — su una saldata il saldo è
                    // zero comunque, e il segno sarebbe una riga di rumore
                    // ripetuta per tutte le fatture PA dell'elenco.
                    $splitVat  = strtoupper((string) ($invoice['invoice_vat_exigibility'] ?? '')) === 'S'
                              && (float) ($invoice['invoice_balance'] ?? 0) > 0.004;
                    $splitHint = trans('split_payment', '', 'Scissione dei pagamenti') . ' — '
                               . trans('split_payment_vat', '', 'IVA in scissione (versata dalla PA)');
                    ?>
                    <tr>
                        <td class="ip-bulk-col ip-hide-on-mobile">
                            <label class="ip-bulk-hit">
                                <input type="checkbox" class="form-check-input ip-bulk-check" form="ip-bulk-form"
                                       name="ids[]" value="<?= (int) $invoice['invoice_id'] ?>"
                                       data-amount="<?= esc(number_format((float) $invoice['invoice_total'], 2, '.', ''), 'attr') ?>"
                                       data-balance="<?= esc(number_format((float) $invoice['invoice_balance'], 2, '.', ''), 'attr') ?>"
                                       aria-label="<?= esc(trans('bulk_select_row', '', 'Seleziona la fattura') . ' ' . invoice_number_label($invoice), 'attr') ?>">
                            </label>
                        </td>
                        <td class="ip-fav-col ip-hide-on-mobile" data-label="<?= esc(trans('favourite', '', 'Preferito')) ?>">
                            <?php /* Nessuna <form> qui: il bottone invia quella della riga
                                     (ip-row-form-<id>, nella colonna delle azioni), che
                                     porta già il token e l'indirizzo di ritorno. Una
                                     sola form per riga invece di tre. */ ?>
                            <button type="submit" form="ip-row-form-<?= (int) $invoice['invoice_id'] ?>"
                                    class="ip-fav-toggle <?= $isFavourite ? 'is-on' : '' ?>"
                                    data-bs-toggle="tooltip" title="<?= esc($favAction, 'attr') ?>"
                                    aria-label="<?= esc($favAction, 'attr') ?>"
                                    aria-pressed="<?= $isFavourite ? 'true' : 'false' ?>">
                                <i class="fa <?= $isFavourite ? 'fa-solid fa-star' : 'fa-regular fa-star' ?>" aria-hidden="true"></i>
                            </button>
                        </td>
                        <td data-cell="status" data-label="<?= esc(trans('status', '', 'Stato')) ?>">
                            <span class="badge ip-status <?= $status_label_class[$invoice_status_class] ?? 'text-bg-secondary' ?>">
                                <?= esc($invoice_statuses[$invoice['invoice_status_id']]['label'] ?? trans('draft')) ?>
                                <?php /* Icone portatrici di significato (informazione
                                         non presente nel testo del badge): role="img" +
                                         aria-label, non aria-hidden che le renderebbe
                                         mute per chi usa screen reader. */ ?>
                                <?php if (!empty($invoice['invoice_is_recurring'])): ?>
                                    &nbsp;<i class="fa fa-solid fa-refresh" role="img"
                                             title="<?= trans('recurring', '', 'Ricorrente') ?>"
                                             aria-label="<?= trans('recurring', '', 'Ricorrente') ?>"></i>
                                <?php endif; ?>
                            </span>
                        </td>

                        <td data-cell="number" data-label="<?= esc(trans('invoice', '', 'Fattura')) ?>">
                            <a href="<?= site_url('invoices/view/' . (int) $invoice['invoice_id']) ?>"
                               title="<?= trans('edit', '', 'Modifica') ?>">
                                <span class="ip-num"><?= esc(invoice_number_label($invoice)) ?></span>
                            </a>
                            <?php if ($invoice['invoice_sign'] == '-1'): ?>
                                <?php /* Prima era un «−» dentro il badge dello stato: non si capiva
                                         che cosa fosse. Ora la sigla NC sta accanto al numero (il
                                         testo intero, «Nota di credito», allargava la colonna a
                                         tutte le righe) e il nome completo è nel suggerimento. */ ?>
                                <span class="ip-credit-tag" role="img" title="<?= esc(trans('credit_invoice', '', 'Nota di credito'), 'attr') ?>"
                                      aria-label="<?= esc(trans('credit_invoice', '', 'Nota di credito'), 'attr') ?>"><?= esc(trans('credit_invoice_short', '', 'NC')) ?></span>
                            <?php endif; ?>
                            <?php if (isset($sdi_map[$invoice['invoice_id']])): ?>
                                <?php $sdi = $sdi_map[$invoice['invoice_id']]; ?>
                                <?php if ($sdi['esito'] === 'IMP'): ?>
                                    <?php
                                    // Fattura importata da un altro gestionale: è uno stato
                                    // informativo, uguale su decine di righe. Come badge in
                                    // maiuscolo allargava la colonna Fattura a 230 px e la
                                    // tabella usciva dal contenitore; come riga di testo sotto
                                    // il numero raddoppiava l'altezza di ogni riga importata,
                                    // spostando più in basso il numero — la sola informazione
                                    // che distingue una riga dall'altra. Resta l'icona in linea
                                    // col numero, con il testo nel suggerimento; role="img" e
                                    // aria-label perché un title non arriva a chi usa uno
                                    // screen reader.
                                    $importNote = \App\Libraries\Sdi\SdiSender::esitoLabel($sdi['esito'])
                                                . (!empty($sdi['messaggio']) ? ' — ' . $sdi['messaggio'] : '');
                                    ?>
                                    <span class="ip-sdi-note" role="img"
                                          title="<?= esc($importNote, 'attr') ?>"
                                          aria-label="<?= esc($importNote, 'attr') ?>">
                                        <i class="fa fa-solid fa-download" aria-hidden="true"></i>
                                    </span>
                                <?php else: ?>
                                <span class="badge ip-sdi-badge text-bg-<?= esc(\App\Libraries\Sdi\SdiSender::esitoClass($sdi['esito'])) ?>"
                                      title="<?= esc($sdi['filename'], 'attr') ?><?= !empty($sdi['messaggio']) ? ' — ' . esc($sdi['messaggio'], 'attr') : '' ?>">
                                    <?= esc(\App\Libraries\Sdi\SdiSender::esitoLabel($sdi['esito'])) ?>
                                </span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?= email_track_note($email_map[$invoice['invoice_id']] ?? null) ?>
                        </td>

                        <td class="ip-hide-on-mobile ip-col-secondary" data-label="<?= esc(trans('created', '', 'Creata')) ?>">
                            <?= date_from_mysql($invoice['invoice_date_created']) ?>
                        </td>

                        <td data-cell="due" data-label="<?= esc(trans('due_date', '', 'Scadenza')) ?>">
                            <span class="<?= !empty($invoice['is_overdue']) ? 'text-danger fw-semibold' : '' ?>">
                                <?= date_from_mysql($invoice['invoice_date_due']) ?>
                            </span>
                        </td>

                        <td class="ip-col-client" data-cell="client" data-label="<?= esc(trans('client_name', '', 'Cliente')) ?>">
                            <a href="<?= site_url('clients/view/' . (int) $invoice['client_id']) ?>"
                               title="<?= esc(format_client($invoice), 'attr') ?>">
                                <?= esc(format_client($invoice)) ?>
                            </a>
                        </td>

                        <td class="amount ip-hide-on-mobile ip-col-secondary" data-label="<?= esc(trans('subtotal', '', 'Imponibile')) ?>">
                            <?= format_currency($invoice['invoice_item_subtotal']) ?>
                        </td>

                        <td class="amount d-none d-xxl-table-cell" data-label="<?= esc(trans('vat', '', 'IVA')) ?>">
                            <?= format_currency((float) $invoice['invoice_item_tax_total'] + (float) $invoice['invoice_tax_total']) ?>
                        </td>

                        <td class="amount <?= $invoice['invoice_sign'] == '-1' ? 'text-danger' : '' ?>" data-cell="amount" data-label="<?= esc(trans('total', '', 'Totale')) ?>">
                            <?= format_currency($invoice['invoice_total']) ?>
                        </td>

                        <td class="amount <?= $invoice['invoice_sign'] == '-1' ? 'text-danger' : '' ?>" data-cell="balance" data-label="<?= esc(trans('balance_to_collect', '', 'Da incassare')) ?>">
                            <?= format_currency($invoice['invoice_balance']) ?><?php if ($splitVat): ?><span class="ip-split-tag" role="img"
                                  title="<?= esc($splitHint, 'attr') ?>"
                                  aria-label="<?= esc($splitHint, 'attr') ?>">SP</span><?php endif; ?>
                        </td>

                        <td class="ip-hide-on-mobile" data-label="<?= esc(trans('options', '', 'Opzioni')) ?>">
                            <?php /* L'unica form della riga: la usano il preferito
                                     (nella sua colonna), «Elimina» e «Invia a SdI»
                                     (qui sotto, con data-confirm-action). Senza
                                     campi visibili, quindi non occupa spazio. */ ?>
                            <form method="POST" id="ip-row-form-<?= (int) $invoice['invoice_id'] ?>"
                                  action="<?= site_url('invoices/toggle_favourite/' . (int) $invoice['invoice_id']) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="back" value="<?= esc(current_url(true), 'attr') ?>">
                            </form>
                            <div class="options btn-group">
                                <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                                    <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i> <?= trans('options', '', 'Opzioni') ?>
                                </button>
                                <ul class="dropdown-menu">
                                    <li>
                                        <a href="<?= site_url('invoices/view/' . (int) $invoice['invoice_id']) ?>">
                                            <i class="fa fa-solid fa-eye fa-margin" aria-hidden="true"></i> <?= trans('view', '', 'Vista') ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a href="<?= site_url('invoices/edit/' . (int) $invoice['invoice_id']) ?>">
                                            <i class="fa fa-regular fa-edit fa-margin" aria-hidden="true"></i> <?= trans('edit', '', 'Modifica') ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a href="<?= site_url('invoices/generate_pdf/' . (int) $invoice['invoice_id']) ?>"
                                           target="_blank">
                                            <i class="fa fa-regular fa-file-pdf fa-margin" aria-hidden="true"></i> <?= trans('download_pdf', '', 'PDF') ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a href="<?= site_url('mailer/invoice/' . (int) $invoice['invoice_id']) ?>">
                                            <i class="fa fa-solid fa-envelope fa-margin" aria-hidden="true"></i> <?= trans('email_invoice', '', 'Invia fattura') ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a href="<?= site_url('invoices/preview_xml/' . (int) $invoice['invoice_id']) ?>">
                                            <i class="fa fa-regular fa-file-code fa-margin" aria-hidden="true"></i> <?= trans('xml_preview', '', 'Anteprima fattura elettronica') ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a href="<?= site_url('invoices/generate_xml/' . (int) $invoice['invoice_id']) ?>"
                                           target="_blank">
                                            <i class="fa fa-regular fa-file-code fa-margin" aria-hidden="true"></i> <?= trans('it_download_xml', '', 'XML FatturaPA') ?>
                                        </a>
                                    </li>
                                    <?php if ((int) $invoice['invoice_status_id'] === 1): ?>
                                        <li>
                                            <button type="button" class="dropdown-button"
                                                    form="ip-row-form-<?= (int) $invoice['invoice_id'] ?>"
                                                    data-confirm-action="<?= site_url('invoices/delete/' . (int) $invoice['invoice_id']) ?>"
                                                    data-bs-toggle="confirm" data-confirm-title="<?= esc(trans('confirm', '', 'Conferma')) ?>" data-confirm-body="<?= esc(trans('delete_invoice_warning', '', 'Eliminare la fattura?')) ?>" data-confirm-ok="<?= esc(trans('delete', '', 'Elimina')) ?>" data-confirm-danger="1">
                                                <i class="fa fa-solid fa-trash-can fa-margin" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?>
                                            </button>
                                        </li>
                                    <?php endif; ?>
                                    <li>
                                        <button type="button" class="dropdown-button"
                                                form="ip-row-form-<?= (int) $invoice['invoice_id'] ?>"
                                                data-confirm-action="<?= site_url('invoices/send_sdi/' . (int) $invoice['invoice_id']) ?>"
                                                data-bs-toggle="confirm" data-confirm-title="<?= esc(trans('confirm', '', 'Conferma')) ?>"
                                                data-confirm-body="<?= esc(trans('send_to_sdi_confirm', '', 'Inviare la fattura allo SdI (Sistema di Interscambio) tramite il canale configurato?')) ?>"
                                                data-confirm-ok="<?= esc(trans('send_to_sdi', '', 'Invia a SdI')) ?>">
                                            <i class="fa fa-regular fa-paper-plane fa-margin" aria-hidden="true"></i> <?= trans('send_to_sdi', '', 'Invia a SdI') ?>
                                        </button>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($invoices)): ?>
                    <?= $this->include('layout/empty_row', [
                        'colspan'   => 12,
                        'message'   => trans('no_invoices'),
                        'icon'      => 'fa-regular fa-file-text',
                        'filters'   => $filtriAttivi,
                        'clear_url' => $azzeraFiltri,
                        'actions'   => [[
                            'url'   => site_url('invoices/form_create'),
                            'label' => trans('new_invoice', '', 'Nuova fattura'),
                            'icon'  => 'fa-solid fa-plus',
                        ]],
                    ]) ?>
                <?php endif; ?>
                </tbody>

                <?php
                /* Totali sotto le colonne che riassumono. Con l'elenco vuoto
                   il partial non stampa nulla: gli zeri sarebbero una terza
                   copia del "non c'è niente" (empty-state + riepilogo in
                   testa) e ruberebbero spazio alla chiamata all'azione. */
                ?>
                <?= $this->include('layout/list_totals', [
                    'totals'        => $period_totals ?? [],
                    'balance_label' => trans('balance_to_collect', '', 'Da incassare'),
                    'label_colspan' => 7,
                    // "Data" (dentro le 7) e "Imponibile" sono colonne
                    // secondarie: il piede deve sparire con loro.
                    'secondary_before' => 1,
                    'net_secondary'    => true,
                ]) ?>

            </table>
        </div>
        </div>
        <?php
        /* Esportazioni coerenti con il periodo mostrato: anno e mesi passano
           nella query string, così il file contiene le stesse righe che si
           stanno guardando. Con la lista vuota la barra sparisce: non c'è
           nulla da esportare. */
        $exportQuery = '?year=' . (int) ($year ?? 0)
                     . ($monthQuery !== [] ? '&' . http_build_query($monthQuery) : '')
                     . ($sign !== '' ? '&sign=' . $sign : '');
        ?>
        <?= $this->include('layout/pager_footer', [
            'group'  => 'ip_invoices',
            'export' => [
                [
                    'url'   => site_url('exports/invoices') . $exportQuery,
                    'label' => trans('export_invoices_xls', '', 'Fatture in XLS'),
                    'icon'  => 'fa-solid fa-file-excel',
                ],
                [
                    'url'   => site_url('exports/xml') . $exportQuery,
                    'label' => trans('export_invoices_xml', '', 'Archivio XML fatture'),
                    'icon'  => 'fa-solid fa-file-code',
                ],
            ],
        ]) ?>
    </div>
</div>

<?= $this->endSection() ?>