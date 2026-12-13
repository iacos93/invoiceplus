<?php
/**
 * Partial: barra di intestazione delle anagrafiche (clienti e fornitori).
 *
 * Clienti e fornitori sono la stessa schermata con due elenchi diversi, ma il
 * markup era scritto due volte — schede, filtro di stato, esporta/importa e
 * pulsante "nuovo" — e le due copie avevano già iniziato a divergere (una sola
 * aveva il sottomenu mobile compilato in modo identico, e le etichette di
 * esportazione non coincidevano). Qui la barra nasce da un solo posto, e il
 * parametro $entity decide solo destinazioni, etichette e icona.
 *
 * Emette solo l'headerbar: i filtri (schede Clienti/Fornitori e stato) sono
 * in layout/anagrafica_filters, che la view dell'elenco mette nella testata
 * della card — lo stesso posto dei filtri di fatture, preventivi e spese.
 *
 * Parametri:
 *   entity 'clients' | 'suppliers'
 */
$_ab = (array) ($this->renderVars['options'] ?? []);

$entity     = ($_ab['entity'] ?? 'clients') === 'suppliers' ? 'suppliers' : 'clients';
$isSupplier = $entity === 'suppliers';
$base       = $isSupplier ? 'suppliers' : 'clients';
$otherBase  = $isSupplier ? 'clients' : 'suppliers';

$labelSelf  = $isSupplier ? trans('suppliers', '', 'Fornitori') : trans('clients');

// Etichette di esportazione: il tracciato è lo stesso nelle due anagrafiche,
// cambia solo il soggetto. Un fallback unico evita le due diciture diverse che
// c'erano nei due file.
$exportLabel = sprintf(
    $isSupplier ? trans('export_suppliers', '', 'Esporta %s CSV') : trans('export_clients', '', 'Esporta %s CSV'),
    mb_strtolower($labelSelf)
);
$importLabel = sprintf(
    $isSupplier ? trans('import_suppliers', '', 'Importa %s CSV') : trans('import_clients', '', 'Importa %s CSV'),
    mb_strtolower($labelSelf)
);
// "Nuovo cliente" e non "Aggiungi cliente": la stessa azione si chiamava in
// due modi (il fornitore era gia' "Nuovo") e la chiave add_client resta
// legata al suo altro senso, cioe' assegnare un cliente a un utente.
$addLabel = $isSupplier
    ? trans('add_supplier', '', 'Nuovo fornitore')
    : trans('new_client', '', 'Nuovo cliente');
$addOtherLabel = $isSupplier
    ? trans('new_client', '', 'Nuovo cliente')
    : trans('add_supplier', '', 'Nuovo fornitore');

$actions = '<div class="btn-group btn-group-sm me-1">'
    . '<a class="btn btn-sm btn-secondary" href="' . site_url($base . '/export') . '" data-bs-toggle="tooltip" title="' . esc($exportLabel, 'attr') . '">'
    . '<i class="fa fa-solid fa-download" aria-hidden="true"></i> <span class="ip-phone-sr">' . esc(trans('export', '', 'Esporta')) . '</span></a>'
    . '<button type="button" class="btn btn-sm btn-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">'
    . '<span class="visually-hidden">' . esc(trans('options', '', 'Opzioni')) . '</span></button>'
    . '<ul class="dropdown-menu dropdown-menu-end">'
    . '<li><a class="dropdown-item" href="' . site_url($base . '/export') . '">'
    . '<i class="fa fa-solid fa-download fa-margin" aria-hidden="true"></i> ' . esc($exportLabel) . '</a></li>'
    . '<li><a class="dropdown-item" href="' . site_url($base . '/export_template') . '">'
    . '<i class="fa fa-regular fa-file-text fa-margin" aria-hidden="true"></i> ' . esc(trans('download_template', '', 'Scarica template CSV')) . '</a></li>'
    . '<li><hr class="dropdown-divider"></li>'
    . '<li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#import' . ($isSupplier ? 'Suppliers' : 'Clients') . 'Modal">'
    . '<i class="fa fa-solid fa-upload fa-margin" aria-hidden="true"></i> ' . esc($importLabel) . '</a></li>'
    . '</ul>'
    . '</div>'
    . '<div class="btn-group btn-group-sm">'
    . '<a class="btn btn-sm btn-primary" href="' . site_url($base . '/form') . '">'
    . '<i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . esc($addLabel) . '</a>'
    . '<button type="button" class="btn btn-sm btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">'
    . '<span class="visually-hidden">' . esc(trans('options', '', 'Opzioni')) . '</span></button>'
    . '<ul class="dropdown-menu dropdown-menu-end">'
    . '<li><a class="dropdown-item" href="' . site_url($base . '/form') . '">'
    . '<i class="fa fa-solid fa-plus-circle fa-margin" aria-hidden="true"></i> ' . esc($addLabel) . '</a></li>'
    . '<li><a class="dropdown-item" href="' . site_url($otherBase . '/form') . '">'
    . '<i class="fa fa-solid fa-user-plus fa-margin" aria-hidden="true"></i> ' . esc($addOtherLabel) . '</a></li>'
    . '</ul>'
    . '</div>';
?>
<?= $this->include('layout/headerbar', [
    'title'   => $labelSelf,
    'actions' => $actions,
]) ?>
