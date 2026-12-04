<?php

namespace App\Controllers;

use App\Services\PwaManifest;
use CodeIgniter\Controller;

/**
 * Manifest della PWA, servito a /manifest.json.
 *
 * Non è più un file in `public/`: lì il webserver lo servirebbe da sé, senza
 * passare dalle rotte, e le icone resterebbero quelle con il `?v=` scritto a
 * mano. La costruzione sta in PwaManifest, che si prova senza HTTP.
 *
 * Senza filtro `auth`: il browser chiede il manifest mentre carica la pagina
 * di accesso, che una sessione non ce l'ha. Nessuna cache lunga — resta il
 * `no-store` che l'app manda su ogni risposta non asset — perché il manifest
 * contiene gli indirizzi versionati delle icone e va riletto quando l'app
 * cambia: una copia ferma vorrebbe dire icone vecchie su un'app installata.
 */
class Manifest extends Controller
{
    public function index()
    {
        return $this->response
            ->setHeader('Content-Type', 'application/manifest+json')
            ->setBody(json_encode(
                PwaManifest::build(),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ));
    }
}
