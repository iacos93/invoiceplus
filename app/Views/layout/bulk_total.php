<?php
/**
 * Partial: somma delle righe selezionate nella barra delle azioni di gruppo.
 *
 * La barra diceva solo quante righe erano spuntate: per sapere la cifra prima
 * di «Segna come pagate» o di un'esportazione bisognava sommare a mano. Il
 * conto non si può fare qui: la selezione vive nel browser (le caselle
 * dichiarano form="ip-bulk-form" e il server riceve gli id solo al POST),
 * quindi ogni casella porta il proprio importo in data-amount — e in
 * data-balance dove la lista ha un residuo da incassare — e lo script somma.
 *
 * La formattazione non è indovinata: separatori, decimali e posizione del
 * simbolo sono scelte dell'utente (format_currency le legge dalle
 * impostazioni) e una cifra scritta in un altro modo sembrerebbe un'altra
 * cifra, quindi la stessa configurazione viaggia in data-currency. I testi
 * arrivano dalle lingue, come per il conteggio.
 *
 * Nessun parametro: le voci del residuo compaiono solo se le caselle spuntate
 * hanno data-balance.
 */
$_bt = (array) ($this->renderVars['options'] ?? []);

$decimalPoint = (string) ($_bt['decimal_point'] ?? get_setting('decimal_point', ','));

$currency = [
    'thousands' => (string) get_setting('thousands_separator', '.'),
    'decimal'   => $decimalPoint,
    // Senza separatore decimale configurato la valuta non ha decimali, come
    // in format_currency(): il parametro non deve reintrodurli.
    'decimals'  => $decimalPoint === '' ? 0 : 2,
    'symbol'    => currency_symbol(),
    'placement' => (string) get_setting('currency_symbol_placement', 'afterspace'),
];
?>
<span class="ip-bulk-bar__total" id="ip-bulk-total" hidden
      data-currency="<?= esc(json_encode($currency), 'attr') ?>"
      data-template-total="<?= esc(trans('bulk_total', '', 'Totale %s'), 'attr') ?>"
      data-template-balance="<?= esc(trans('bulk_balance_due', '', 'da incassare %s'), 'attr') ?>"></span>
