<?php

namespace App\Services;

use App\Models\UserClientModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Accesso di un cliente al portale, gestito dalla sua scheda.
 *
 * Prima l'accesso si dava da Impostazioni > Account utenti: creare un utente
 * guest, inventargli una password, assegnargli il cliente e mandargli la
 * password per email in chiaro. Qui l'invito crea l'utente con una password
 * che nessuno conosce e un link per sceglierne una, lo stesso del reset
 * password: la password vera la scrive solo il cliente.
 *
 * Il perimetro azienda non si controlla qui: il chiamante passa un cliente
 * già letto con findScoped(), come fanno i form Utenti.
 */
final class PortalAccess
{
    /** Validità del link d'invito: una settimana, non l'ora del reset. */
    public const INVITE_TTL = 7 * 86400;

    public const ATTIVO      = 'attivo';
    public const INVITATO    = 'invitato';
    public const SCADUTO     = 'scaduto';
    public const DISATTIVATO = 'disattivato';

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Stato di un accesso: chi ha ancora un link in sospeso non ha mai scelto
     * la password, quindi è un invito e non un accesso attivo. Non serve una
     * colonna nuova: il token si svuota proprio quando la password è scritta.
     *
     * @param array<string, mixed> $user
     */
    public static function stato(array $user, int $ora): string
    {
        if (!db_bool($user['user_active'] ?? true)) {
            return self::DISATTIVATO;
        }

        if ((string) ($user['user_passwordreset_token'] ?? '') === '') {
            return self::ATTIVO;
        }

        $scade = strtotime((string) ($user['user_passwordreset_token_expires'] ?? ''));

        return $scade !== false && $scade > $ora ? self::INVITATO : self::SCADUTO;
    }

    /**
     * Utenti del portale collegati a un cliente, con il loro stato.
     *
     * @return list<array{user_id: int, user_name: string, user_email: string, stato: string, scade: ?string}>
     */
    public function forClient(int $clientId): array
    {
        $righe = $this->db->table('ip_user_clients uc')
            ->select('u.user_id, u.user_name, u.user_email, u.user_active, u.user_passwordreset_token, u.user_passwordreset_token_expires')
            ->join('ip_users u', 'u.user_id = uc.user_id')
            ->where('uc.client_id', $clientId)
            ->where('u.user_type', 2)
            ->orderBy('u.user_name', 'ASC')
            ->get()
            ->getResultArray();

        $ora = time();

        return array_map(static fn (array $u): array => [
            'user_id'    => (int) $u['user_id'],
            'user_name'  => (string) $u['user_name'],
            'user_email' => (string) $u['user_email'],
            'stato'      => self::stato($u, $ora),
            'scade'      => ($u['user_passwordreset_token'] ?? '') !== '' ? (string) $u['user_passwordreset_token_expires'] : null,
        ], $righe);
    }

    /**
     * Invita un indirizzo al portale per un cliente.
     *
     * Un indirizzo già usato da un utente del portale (il referente che segue
     * più aziende) si collega anche a questo cliente invece di creare un
     * secondo utente; se aveva già scelto la password non riceve un nuovo
     * link, perché vede il cliente al prossimo accesso. Un indirizzo di un
     * amministratore si rifiuta: diventerebbe un guest e perderebbe l'accesso.
     *
     * @return array{user_id: int, token: ?string, nuovo: bool}
     *
     * @throws RuntimeException con il messaggio da mostrare
     */
    public function invite(int $clientId, string $email, string $nome): array
    {
        $email = trim($email);
        $nome  = trim($nome);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Indirizzo email non valido.');
        }

        $users     = new UserModel();
        $esistente = $users->findByEmail($email);

        if ($esistente !== null && (int) $esistente['user_type'] !== 2) {
            throw new RuntimeException('Questo indirizzo appartiene a un utente dell\'amministrazione: usa un altro indirizzo per il portale.');
        }

        return $this->inTransazione(function () use ($users, $esistente, $clientId, $email, $nome): array {
            $nuovo  = $esistente === null;
            $userId = $nuovo ? $this->creaUtente($users, $email, $nome !== '' ? $nome : $email) : (int) $esistente['user_id'];

            $this->collega($userId, $clientId);

            $haPassword = !$nuovo && self::stato($esistente, time()) === self::ATTIVO;
            $token      = $haPassword ? null : $this->nuovoToken($users, $userId);

            if (!$nuovo && !db_bool($esistente['user_active'] ?? true)) {
                $this->salva($users, $userId, ['user_active' => true]);
            }

            return ['user_id' => $userId, 'token' => $token, 'nuovo' => $nuovo];
        });
    }

    /**
     * Nuovo link per chi non ha ancora scelto la password, o lo ha perso.
     *
     * @throws RuntimeException se l'utente non è del portale o non è di questo cliente
     */
    public function reinvite(int $clientId, int $userId): string
    {
        $users = new UserModel();
        $user  = $this->utenteDelCliente($users, $clientId, $userId);

        return $this->inTransazione(function () use ($users, $user, $userId): string {
            if (!db_bool($user['user_active'] ?? true)) {
                $this->salva($users, $userId, ['user_active' => true]);
            }

            return $this->nuovoToken($users, $userId);
        });
    }

    /**
     * Toglie a un utente l'accesso a questo cliente. Se non gli resta nessun
     * altro cliente l'utente si disattiva e il link in sospeso si annulla:
     * un account del portale senza clienti entrerebbe in una Bacheca vuota.
     *
     * @throws RuntimeException se l'utente non è del portale o non è di questo cliente
     */
    public function revoke(int $clientId, int $userId): void
    {
        $users = new UserModel();
        $this->utenteDelCliente($users, $clientId, $userId);

        $this->inTransazione(function () use ($users, $clientId, $userId): void {
            $this->db->table('ip_user_clients')->where('user_id', $userId)->where('client_id', $clientId)->delete();

            if ((new UserClientModel())->clientIdsFor($userId) === []) {
                $this->salva($users, $userId, [
                    'user_active'                      => false,
                    'user_passwordreset_token'         => '',
                    'user_passwordreset_token_expires' => null,
                ]);
            }
        });
    }

    private function creaUtente(UserModel $users, string $email, string $nome): int
    {
        // Password casuale che nessuno conosce: l'account esiste ma non si
        // apre finché il cliente non ne sceglie una dal link d'invito.
        $id = $users->saveRecord(null, [
            'user_type'        => 2,
            'user_name'        => $nome,
            'user_email'       => $email,
            'user_password'    => bin2hex(random_bytes(24)),
            'user_language'    => 'system',
            'user_active'      => true,
            'user_all_clients' => 0,
        ]);

        if (!$id) {
            throw new RuntimeException('Utente del portale non creato: ' . $users->saveErrorSummary());
        }

        return (int) $id;
    }

    private function collega(int $userId, int $clientId): void
    {
        $gia = $this->db->table('ip_user_clients')
            ->where('user_id', $userId)
            ->where('client_id', $clientId)
            ->countAllResults();

        if ($gia === 0 && !$this->db->table('ip_user_clients')->insert(['user_id' => $userId, 'client_id' => $clientId])) {
            throw new RuntimeException('Collegamento al cliente non salvato.');
        }
    }

    private function nuovoToken(UserModel $users, int $userId): string
    {
        $token = bin2hex(random_bytes(32));

        $this->salva($users, $userId, [
            'user_passwordreset_token'         => $token,
            'user_passwordreset_token_expires' => date('Y-m-d H:i:s', time() + self::INVITE_TTL),
        ]);

        return $token;
    }

    /**
     * @param array<string, mixed> $campi
     */
    private function salva(UserModel $users, int $userId, array $campi): void
    {
        // Senza deroga la validazione interna del modello pretende email e
        // password a ogni update e rifiuta in silenzio (vedi UserModel).
        $users->skipValidation(true);

        try {
            if (!$users->update($userId, $campi)) {
                throw new RuntimeException('Utente del portale non aggiornato: ' . $users->saveErrorSummary());
            }
        } finally {
            $users->skipValidation(false);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function utenteDelCliente(UserModel $users, int $clientId, int $userId): array
    {
        $user = $users->find($userId);

        $collegato = $user !== null && $this->db->table('ip_user_clients')
            ->where('user_id', $userId)
            ->where('client_id', $clientId)
            ->countAllResults() > 0;

        if (!$collegato || (int) $user['user_type'] !== 2) {
            throw new RuntimeException('Questo utente non ha accesso al portale per questo cliente.');
        }

        return $user;
    }

    /**
     * Utente, collegamento e link vanno scritti insieme: un utente creato
     * senza collegamento, o collegato senza link, sarebbe un account che il
     * cliente non può aprire e che nessuno vede nella scheda.
     *
     * @template T
     *
     * @param callable(): T $lavoro
     *
     * @return T
     */
    private function inTransazione(callable $lavoro)
    {
        $this->db->transBegin();

        try {
            $esito = $lavoro();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        if ($this->db->transStatus() === false) {
            $this->db->transRollback();

            throw new RuntimeException('Accesso al portale non salvato: il database ha rifiutato la scrittura.');
        }

        $this->db->transCommit();

        return $esito;
    }
}
