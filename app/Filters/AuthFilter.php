<?php

namespace App\Filters;

use App\Libraries\ReadOnlyPolicy;
use App\Libraries\SessionUserGuard;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * AuthFilter
 *
 * Equivalente di Admin_Controller (CI3): richiede una sessione
 * con user_type 1 (amministratore) o 3 (sola consultazione, vedi
 * ReadOnlyPolicy), altrimenti redirect alla pagina di login.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $type = (int) session('user_type');

        if ($type !== 1 && $type !== ReadOnlyPolicy::USER_TYPE) {
            return redirect()->to('/sessions/login');
        }

        // Il tipo in sessione non basta: l'utente può essere stato eliminato
        // o disattivato dopo il login. In quel caso la sessione va distrutta,
        // non solo rimandata al login, perché le altre chiavi (azienda attiva,
        // lingua) non devono sopravvivere al prossimo accesso.
        if (!SessionUserGuard::isValid(session('user_id'), $type)) {
            SessionUserGuard::reject();

            return redirect()->to('/sessions/login');
        }

        if ($type === ReadOnlyPolicy::USER_TYPE) {
            // Letti a ogni richiesta: se l'amministratore cambia i livelli,
            // vale subito, senza aspettare che l'utente esca e rientri.
            $row     = (new \App\Models\UserModel())->select('user_access')->find((int) session('user_id'));
            $livelli = ReadOnlyPolicy::parseLevels($row['user_access'] ?? null);

            ReadOnlyPolicy::setCurrent($livelli);

            if (!ReadOnlyPolicy::allows($request->getMethod(), $request->getUri()->getPath(), (int) session('user_id'), $livelli)) {
                return $this->denied($request);
            }
        }

        return null;
    }

    /**
     * Rifiuto di una richiesta non consentita a un utente di sola consultazione:
     * 403 per le chiamate di script (che non possono mostrare una pagina),
     * altrimenti messaggio e ritorno alla pagina di partenza.
     */
    private function denied(RequestInterface $request)
    {
        $message = ReadOnlyPolicy::message($request->getMethod());

        if ($request instanceof \CodeIgniter\HTTP\IncomingRequest && $request->isAJAX()) {
            return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => $message]);
        }

        session()->setFlashdata('alert_error', $message);

        $back = (string) $request->getServer('HTTP_REFERER');
        $own  = (string) base_url();

        return redirect()->to($back !== '' && str_starts_with($back, $own) ? $back : '/dashboard');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): ?ResponseInterface
    {
        // Nessuna modifica alla risposta in uscita.
        return null;
    }
}