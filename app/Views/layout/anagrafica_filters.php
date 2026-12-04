<?php
/**
 * Partial: filtri delle anagrafiche (clienti e fornitori) in forma compatta.
 *
 * Sta fuori da layout/anagrafica_bar perché il posto dove vanno disegnati è la
 * testata della card, che è nella view dell'elenco: la barra emette
 * l'headerbar (comandi di pagina), questo emette i menu dei filtri. I gruppi
 * nascono qui una volta sola, così clienti e fornitori non possono divergere
 * né nelle voci né nell'ordine — prima la barra componeva il markup a mano, due
 * volte (headerbar e sottomenu mobile), e il commutatore Clienti/Fornitori
 * usava i pulsanti "grossi" di Bootstrap invece dei segmenti delle altre liste.
 *
 * Parametri:
 *   entity 'clients' | 'suppliers'
 *   status 'active' | 'inactive' | 'all'  (default 'active')
 */
// I parametri arrivano in due modi: $this->include() li lascia in
// renderVars['options'], view() li passa come variabili locali (è così che
// li riceve anche layout/list_filters). Si guardano tutti e due, altrimenti
// la pagina fornitori disegnava le schede dei clienti.
$_af    = (array) ($this->renderVars['options'] ?? []);
$entity = ($_af['entity'] ?? $entity ?? 'clients') === 'suppliers' ? 'suppliers' : 'clients';
$status = (string) ($_af['status'] ?? $status ?? 'active');
$isSupplier = $entity === 'suppliers';
$base       = $isSupplier ? 'suppliers' : 'clients';
// L'ordinamento della lista resta quando si cambia scheda o stato: colonna e
// verso arrivano dalla vista che include questo partial, e senza di essi il
// link del filtro riportava l'elenco all'ordine predefinito (ListSort::conOrdine).
// Si leggono solo da qui e non dalle variabili locali: con view() il renderer
// tiene i dati da una chiamata all'altra, e un $sort lasciato da una pagina
// precedente finirebbe nei link di questa.
$ordine = [
    'sort' => (string) ($_af['sort'] ?? ''),
    'dir'  => (string) ($_af['dir'] ?? ''),
];

$statusLabels = [
    'active'   => trans('active'),
    'inactive' => trans('inactive'),
    'all'      => trans('all'),
];
// Uno stato fuori elenco (URL digitato a mano) non deve accendere nessuna
// linguetta: il filtro "attivo" sarebbe una bugia su ciò che si sta vedendo.
$status = array_key_exists($status, $statusLabels) ? $status : '';

$filterGroups = [
    [
        'label'   => trans('anagrafiche', '', 'Anagrafiche'),
        // Commutatore, non filtro: una delle due schede è sempre scelta, quindi
        // non deve contare nel «Filtra 1» del telefono né portare il segno del
        // filtro acceso come se l'elenco fosse ristretto.
        'filter'  => false,
        'buttons' => [
            [
                'url'    => \App\Libraries\ListSort::conOrdine(site_url('clients'), $ordine),
                'label'  => trans('clients'),
                'icon'   => 'fa-solid fa-users',
                'active' => !$isSupplier,
            ],
            [
                'url'    => \App\Libraries\ListSort::conOrdine(site_url('suppliers'), $ordine),
                'label'  => trans('suppliers', '', 'Fornitori'),
                'icon'   => 'fa-solid fa-shopping-basket',
                'active' => $isSupplier,
            ],
        ],
    ],
    [
        'label'   => trans('status', '', 'Stato'),
        'buttons' => array_map(static fn (string $key, string $label): array => [
            'url'    => \App\Libraries\ListSort::conOrdine(site_url($base . '/status/' . $key), $ordine),
            'label'  => $label,
            'active' => $status === $key,
        ], array_keys($statusLabels), $statusLabels),
    ],
];
?>
<?= view('layout/list_filters', ['groups' => $filterGroups, 'compact' => true]) ?>
