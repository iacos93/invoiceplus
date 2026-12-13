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

        // La deroga vale per questa richiesta sola: config('Security') è
        // un'istanza condivisa, e lasciarla spenta la toglieva a ogni POST
        // successivo dello stesso processo (una prova, un worker lungo). In
        // produzione non si vedeva perché la configurazione nasce a ogni
        // richiesta; in una prova sì, e la suite intera passava solo perché
        // un'altra prova aveva già spento il rinnovo prima di questa.
        // Il valore va letto PRIMA della deroga: dopo sarebbe già quello
        // spento, e il rinnovo resterebbe spento per sempre.
        $rinnovo = config('Security')->regenerate;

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
        } finally {
            config('Security')->regenerate = $rinnovo;
        }

        return null;
    }

    /**
     * La POST ausiliaria da un form aperto non fa ruotare il token:
     * l'anteprima di un modello email.
     *
     * La pagina del form resta aperta con il suo token: se la POST lo
     * rinnovasse, il secondo clic su «Anteprima» verrebbe respinto, e il
     * rimando finirebbe su un indirizzo che risponde solo in POST, cioè su
     * un 404 senza spiegazione. La richiesta non scrive niente: il token si
     * verifica come per le altre POST, ma non si rinnova.
     *
     * La lettura della quietanza F24 non sta qui: quella POST rinnova il
     * token e lo restituisce nel JSON (F24::parseReceipt), perché il modulo
     * che resta aperto deve salvare con il token nuovo — una deroga al rinnovo
     * valeva per il processo intero (vedi before()), non per la richiesta.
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

        $allowed = ['email_templates/preview'];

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
