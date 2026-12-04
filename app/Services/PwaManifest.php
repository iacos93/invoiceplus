<?php

namespace App\Services;

/**
 * PwaManifest — il manifest della PWA, con le icone versionate dal file.
 *
 * Era un file statico (`public/manifest.json`) con `?v=3` e `?v=2` scritti a
 * mano: lo stesso problema degli altri asset, in piccolo. L'indirizzo di
 * un'icona non cambiava quando cambiava il disegno, quindi chi aveva già
 * installato l'app continuava a vederla vecchia (e con l'app aperta, la barra
 * del sistema la prende dalla cache dell'installazione); l'unico rimedio era
 * ricordarsi di alzare il numero — cioè proprio il numero di versione che
 * `asset_version()` esiste per non dover tenere a mente.
 *
 * Qui la versione è l'impronta del contenuto del file, la stessa che finisce
 * negli URL di CSS e immagini: rigenerata l'icona, l'indirizzo cambia da solo,
 * e un rilascio che non la tocca non la fa riscaricare.
 *
 * Il resto della struttura non dipende da impostazioni né dall'azienda attiva:
 * serve al browser per proporre l'installazione, e resta quello di prima.
 */
final class PwaManifest
{
    /**
     * Le icone che Chrome chiede per proporre l'installazione (192 e 512) più
     * le due "maskable", che Android ritaglia nella sagoma del sistema.
     *
     * @var list<array{src: string, sizes: string, type: string, purpose: string}>
     */
    private const ICONS = [
        ['src' => 'assets/core/img/pwa-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/core/img/pwa-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/core/img/pwa-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => 'assets/core/img/pwa-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function build(): array
    {
        $icons = [];

        foreach (self::ICONS as $icon) {
            $icons[] = [
                // asset_version() restituisce "?v=<impronta del contenuto>" oppure ''
                // se il file non c'è: un'icona mancante resta un errore da
                // vedere su disco (PwaTest la cerca), non un URL ritoccato qui.
                'src'     => $icon['src'] . asset_version($icon['src']),
                'sizes'   => $icon['sizes'],
                'type'    => $icon['type'],
                'purpose' => $icon['purpose'],
            ];
        }

        // Le scorciatoie riusano l'icona 192 già versionata: duplicarne
        // l'indirizzo a mano è il punto da cui è partito tutto questo.
        $iconaScorciatoie = [['src' => $icons[0]['src'], 'sizes' => '192x192']];

        return [
            'name'             => 'Invoice+',
            'short_name'       => 'Invoice+',
            'description'      => 'Fatture, preventivi e incassi su un unico registro.',
            'lang'             => 'it',
            'dir'              => 'ltr',
            // Percorsi relativi: l'app può stare in una sottocartella, e il
            // manifest viene servito dalla stessa cartella delle pagine.
            'id'               => './',
            'start_url'        => './dashboard',
            'scope'            => './',
            'display'          => 'standalone',
            'orientation'      => 'any',
            'background_color' => '#151518',
            'theme_color'      => '#ffffff',
            'categories'       => ['business', 'finance', 'productivity'],
            'icons'            => $icons,
            'shortcuts'        => [
                ['name' => 'Nuova fattura', 'url' => './invoices/form_create', 'icons' => $iconaScorciatoie],
                ['name' => 'Nuovo preventivo', 'url' => './quotes/form_create', 'icons' => $iconaScorciatoie],
                ['name' => 'Scadenzario', 'url' => './schedule', 'icons' => $iconaScorciatoie],
            ],
        ];
    }
}
