<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Method;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Security\Security;

/**
 * Stesso lavoro del filtro CSRF di CodeIgniter (Config\Filters puntava
 * direttamente a CodeIgniter\Filters\CSRF), con una sola differenza: in
 * caso di token disallineato il messaggio va nella flashdata 'alert_error',
 * non nella generica 'error' che usa il framework. layout/alerts.php (il
 * toast dell'app) legge solo alert_success/alert_info/alert_error — con la
 * chiave del framework il redirect avveniva comunque ma senza che l'utente
 * vedesse alcun messaggio, un fallimento silenzioso ancora piu' confuso
 * dello stack trace che sostituiva (vedi Config/Security::$redirect).
 */
class CsrfFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $this->senzaRinnovo($request);

        /** @var Security $security */
        $security = service('security');

        try {
            $security->verify($request);
        } catch (SecurityException $e) {
            if ($security->shouldRedirect() && ! $request->isAJAX()) {
                return redirect()->back()->with(
                    'alert_error',
                    trans('csrf_expired', '', 'La pagina era rimasta aperta troppo a lungo o è stata inviata due volte: riprova.')
                );
            }

            throw $e;
        }

        return null;
    }

    /**
     * Le POST ausiliarie da un form aperto non fanno ruotare il token:
     * l'anteprima di un modello email e la lettura della quietanza nel
     * modulo F24.
     *
     * In entrambi i casi la pagina del form resta aperta con il suo token:
     * se la POST lo rinnovasse, il salvataggio (o il secondo clic su
     * «Anteprima») verrebbe respinto, e il rimando finirebbe su un indirizzo
     * che risponde solo in POST, cioè su un 404 senza spiegazione. Le
     * richieste non scrivono niente: il token si verifica come per le altre
     * POST, ma non si rinnova.
     */
    private function senzaRinnovo(IncomingRequest $request): void
    {
        if ($request->getMethod() !== Method::POST) {
            return;
        }

        $path = trim($request->getPath(), '/');
        if (str_starts_with($path, 'index.php/')) {
            $path = substr($path, strlen('index.php/'));
        }

        $allowed = ['email_templates/preview', 'f24/parse_receipt'];

        if (!in_array($path, $allowed, true)) {
            $uriPath = trim($request->getUri()->getPath(), '/');
            if (str_starts_with($uriPath, 'index.php/')) {
                $uriPath = substr($uriPath, strlen('index.php/'));
            }

            if (!in_array($uriPath, $allowed, true)) {
                return;
            }
        }

        config('Security')->regenerate = false;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
