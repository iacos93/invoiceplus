<?php

namespace App\Controllers;

use App\Libraries\PortalInviteMail;
use App\Models\ClientModel;
use App\Models\UserModel;
use App\Services\PortalAccess;
use CodeIgniter\Exceptions\PageNotFoundException;
use RuntimeException;

/**
 * La sezione «Accesso al portale» della scheda cliente: invito, nuovo invito,
 * revoca. Tutto in POST, e tutto torna alla scheda con un messaggio che dice
 * cosa è successo davvero: un invito salvato con l'email non partita non si
 * annuncia come inviato.
 */
class ClientPortal extends BaseController
{
    protected $helpers = ['date', 'setting'];

    public function invite(int $clientId)
    {
        $client = $this->cliente($clientId);
        $email  = (string) $this->request->getPost('portal_email');
        $nome   = (string) ($this->request->getPost('portal_name') ?: format_client($client));

        try {
            $esito = (new PortalAccess())->invite($clientId, $email, $nome);
        } catch (RuntimeException $e) {
            return $this->torna($clientId, 'alert_error', $e->getMessage());
        }

        if ($esito['token'] === null) {
            return $this->torna($clientId, 'alert_success', sprintf(
                trans('portal_linked', '', '%s ha già un accesso al portale: da ora vede anche questo cliente.'),
                trim($email)
            ));
        }

        return $this->invia($clientId, $esito['user_id'], $esito['token']);
    }

    public function reinvite(int $clientId, int $userId)
    {
        $this->cliente($clientId);

        try {
            $token = (new PortalAccess())->reinvite($clientId, $userId);
        } catch (RuntimeException $e) {
            return $this->torna($clientId, 'alert_error', $e->getMessage());
        }

        return $this->invia($clientId, $userId, $token);
    }

    public function revoke(int $clientId, int $userId)
    {
        $this->cliente($clientId);

        try {
            (new PortalAccess())->revoke($clientId, $userId);
        } catch (RuntimeException $e) {
            return $this->torna($clientId, 'alert_error', $e->getMessage());
        }

        return $this->torna($clientId, 'alert_success', trans('portal_revoked', '', 'Accesso al portale revocato per questo cliente.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function cliente(int $clientId): array
    {
        // findScoped(): un cliente di un'altra azienda non si raggiunge
        // cambiando il numero nell'indirizzo.
        $client = (new ClientModel())->findScoped($clientId);

        if ($client === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $client;
    }

    private function invia(int $clientId, int $userId, string $token)
    {
        $user  = (new UserModel())->find($userId);
        $scade = date_from_mysql(date('Y-m-d', time() + PortalAccess::INVITE_TTL));
        $link  = site_url('sessions/passwordreset/' . $token);

        if (!(new PortalInviteMail())->send((string) $user['user_email'], $link, (string) $user['user_name'], $scade)) {
            // L'accesso è salvato, l'email no: lo si dice, e il rimedio è il
            // pulsante «Reinvia invito» quando la posta funziona.
            return $this->torna($clientId, 'alert_error', sprintf(
                trans('portal_invite_not_sent', '', 'Accesso creato per %s, ma l\'email d\'invito non è partita: controlla la casella di invio in Impostazioni > Email e usa «Reinvia invito».'),
                $user['user_email']
            ));
        }

        return $this->torna($clientId, 'alert_success', sprintf(
            trans('portal_invite_sent', '', 'Invito inviato a %s: il link per scegliere la password vale fino al %s.'),
            $user['user_email'],
            $scade
        ));
    }

    private function torna(int $clientId, string $tipo, string $messaggio)
    {
        session()->setFlashdata($tipo, $messaggio);

        return redirect()->to(site_url('clients/view/' . $clientId) . '#portal-access');
    }
}
