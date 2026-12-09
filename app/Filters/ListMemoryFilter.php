<?php

namespace App\Filters;

use App\Libraries\ListMemory;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Ricorda l'indirizzo delle liste viste e lo rimette sui redirect che, dopo
 * un'azione, tornano a una di esse (vedi ListMemory per il perché).
 *
 * Gira dopo il controller su tutte le route dell'area amministrativa.
 */
class ListMemoryFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        ListMemory::azzera();

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $metodo = strtolower($request->getMethod());

        if ($metodo === 'get') {
            if (ListMemory::segnata() && $response->getStatusCode() === 200 && method_exists($request, 'getPath')) {
                $memoria = (array) (session(ListMemory::SESSION_KEY) ?? []);
                session()->set(ListMemory::SESSION_KEY, ListMemory::ricorda($memoria, $request->getPath(), (string) $request->getUri()->getQuery()));
            }

            return null;
        }

        if (!$response instanceof RedirectResponse || !$response->hasHeader('Location')) {
            return null;
        }

        $memoria = (array) (session(ListMemory::SESSION_KEY) ?? []);
        if ($memoria === []) {
            return null;
        }

        $location = $response->getHeaderLine('Location');
        $base     = (string) (parse_url(config('App')->baseURL, PHP_URL_PATH) ?? '/');
        $nuova    = ListMemory::destinazione($memoria, $location, $base);

        // Solo indirizzi del sito: un redirect verso fuori resta com'è.
        if ($nuova !== $location && str_starts_with($location, rtrim(config('App')->baseURL, '/'))) {
            $response->setHeader('Location', $nuova);
        }

        return $response;
    }
}
