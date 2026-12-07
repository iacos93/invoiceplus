<?php

use App\Libraries\PortalInviteMail;
use App\Models\SettingModel;
use App\Services\PortalAccess;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Invito, nuovo invito e revoca dell'accesso al portale dalla scheda cliente.
 *
 * Gira sulla copia del database perché tocca utenti, collegamenti ai clienti
 * e il link del reset password; ogni utente creato qui ha un indirizzo
 * @example.test e viene tolto alla fine, con i suoi collegamenti.
 *
 * @internal
 */
final class PortalAccessTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');

        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_users LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile');
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);
        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            $ids = array_column($this->testDb->table('ip_users')->select('user_id')
                ->like('user_email', 'portale-test-', 'after')->get()->getResultArray(), 'user_id');

            if ($ids !== []) {
                $this->testDb->table('ip_user_clients')->whereIn('user_id', $ids)->delete();
                $this->testDb->table('ip_users')->whereIn('user_id', $ids)->delete();
            }
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testLInvitoCreaUnUtenteDelPortaleCollegatoConUnLinkDiUnaSettimana(): void
    {
        $clientId = $this->cliente();

        $esito = (new PortalAccess())->invite($clientId, 'portale-test-1@example.test', 'Mario Rossi');

        $this->assertTrue($esito['nuovo']);
        $this->assertNotNull($esito['token']);

        $user = $this->utente($esito['user_id']);
        $this->assertSame(2, (int) $user['user_type'], 'L\'invitato deve essere un utente del portale');
        $this->assertSame($esito['token'], $user['user_passwordreset_token']);
        $this->assertEqualsWithDelta(time() + PortalAccess::INVITE_TTL, strtotime((string) $user['user_passwordreset_token_expires']), 120);
        $this->assertNotSame('', (string) $user['user_password'], 'Senza una password, anche casuale, l\'account si aprirebbe vuoto');

        $accessi = (new PortalAccess())->forClient($clientId);
        $this->assertContains('portale-test-1@example.test', array_column($accessi, 'user_email'));
        $this->assertSame(PortalAccess::INVITATO, $this->statoDi($accessi, 'portale-test-1@example.test'));
    }

    public function testUnIndirizzoGiaDelPortaleSiCollegaSenzaUnSecondoUtente(): void
    {
        [$primo, $secondo] = $this->dueClienti();
        $servizio = new PortalAccess();

        $prima = $servizio->invite($primo, 'portale-test-2@example.test', 'Referente');
        // Il referente ha scelto la password: il link si svuota.
        $this->testDb->table('ip_users')->where('user_id', $prima['user_id'])
            ->update(['user_passwordreset_token' => '', 'user_passwordreset_token_expires' => null]);

        $dopo = $servizio->invite($secondo, 'portale-test-2@example.test', 'Referente');

        $this->assertFalse($dopo['nuovo']);
        $this->assertSame($prima['user_id'], $dopo['user_id']);
        $this->assertNull($dopo['token'], 'Chi ha già la password non deve ricevere un nuovo link');
        $this->assertSame(1, $this->testDb->table('ip_users')->where('user_email', 'portale-test-2@example.test')->countAllResults());
        $this->assertSame(PortalAccess::ATTIVO, $this->statoDi($servizio->forClient($secondo), 'portale-test-2@example.test'));
    }

    public function testLIndirizzoDiUnAmministratoreSiRifiuta(): void
    {
        $admin = $this->testDb->table('ip_users')->select('user_email')->where('user_type', 1)->get()->getRowArray();
        $this->assertNotNull($admin);

        $this->expectException(RuntimeException::class);

        (new PortalAccess())->invite($this->cliente(), (string) $admin['user_email'], 'Chiunque');
    }

    public function testUnIndirizzoNonValidoSiRifiutaSenzaScrivereNiente(): void
    {
        $prima = $this->testDb->table('ip_users')->countAllResults();

        try {
            (new PortalAccess())->invite($this->cliente(), 'portale-test-non-valido', 'X');
            $this->fail('Un indirizzo non valido è stato accettato');
        } catch (RuntimeException) {
        }

        $this->assertSame($prima, $this->testDb->table('ip_users')->countAllResults());
    }

    public function testIlNuovoInvitoRinnovaUnLinkScaduto(): void
    {
        $clientId = $this->cliente();
        $servizio = new PortalAccess();
        $esito    = $servizio->invite($clientId, 'portale-test-3@example.test', 'Scaduto');

        $this->testDb->table('ip_users')->where('user_id', $esito['user_id'])
            ->update(['user_passwordreset_token_expires' => date('Y-m-d H:i:s', time() - 60)]);
        $this->assertSame(PortalAccess::SCADUTO, $this->statoDi($servizio->forClient($clientId), 'portale-test-3@example.test'));

        $token = $servizio->reinvite($clientId, $esito['user_id']);

        $this->assertNotSame($esito['token'], $token);
        $this->assertSame(PortalAccess::INVITATO, $this->statoDi($servizio->forClient($clientId), 'portale-test-3@example.test'));
    }

    public function testLaRevocaDellUltimoClienteDisattivaLUtenteEAnnullaIlLink(): void
    {
        [$primo, $secondo] = $this->dueClienti();
        $servizio = new PortalAccess();

        $esito = $servizio->invite($primo, 'portale-test-4@example.test', 'Due clienti');
        $servizio->invite($secondo, 'portale-test-4@example.test', 'Due clienti');

        $servizio->revoke($primo, $esito['user_id']);
        $this->assertTrue(db_bool($this->utente($esito['user_id'])['user_active']), 'Con un cliente rimasto l\'utente resta attivo');
        $this->assertSame([], $servizio->forClient($primo) === [] ? [] : array_filter(
            $servizio->forClient($primo),
            static fn (array $a): bool => $a['user_email'] === 'portale-test-4@example.test'
        ));

        $servizio->revoke($secondo, $esito['user_id']);
        $user = $this->utente($esito['user_id']);
        $this->assertFalse(db_bool($user['user_active']), 'Senza clienti l\'utente deve essere disattivato');
        $this->assertSame('', (string) $user['user_passwordreset_token'], 'Il link in sospeso deve smettere di funzionare');
    }

    public function testNonSiRevocaUnUtenteDiUnAltroCliente(): void
    {
        [$primo, $secondo] = $this->dueClienti();
        $esito = (new PortalAccess())->invite($primo, 'portale-test-5@example.test', 'Altro');

        $this->expectException(RuntimeException::class);

        (new PortalAccess())->revoke($secondo, $esito['user_id']);
    }

    public function testLEmailDInvitoPortaIlLinkELaScadenza(): void
    {
        $html = (new PortalInviteMail())->body('https://example.test/sessions/passwordreset/abc', 'Mario Rossi', 'Studio Esempio', '14/12/2026');

        // L'attributo è codificato come nell'email di reset: si legge decodificato.
        $this->assertStringContainsString('href="https://example.test/sessions/passwordreset/abc"', html_entity_decode($html));
        $this->assertStringContainsString('Mario Rossi', $html);
        $this->assertStringContainsString('Studio Esempio', $html);
        $this->assertStringContainsString('14/12/2026', $html);
    }

    private function cliente(): int
    {
        return $this->dueClienti()[0];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function dueClienti(): array
    {
        $righe = $this->testDb->table('ip_clients')->select('client_id')
            ->groupStart()->where('company_id', 1)->orWhere('company_id', null)->groupEnd()
            ->orderBy('client_id')->limit(2)->get()->getResultArray();

        if (count($righe) < 2) {
            $this->markTestSkipped('Servono due clienti nella copia del database');
        }

        return [(int) $righe[0]['client_id'], (int) $righe[1]['client_id']];
    }

    /**
     * @return array<string, mixed>
     */
    private function utente(int $id): array
    {
        return $this->testDb->table('ip_users')->where('user_id', $id)->get()->getRowArray();
    }

    /**
     * @param list<array{user_email: string, stato: string}> $accessi
     */
    private function statoDi(array $accessi, string $email): ?string
    {
        foreach ($accessi as $a) {
            if ($a['user_email'] === $email) {
                return $a['stato'];
            }
        }

        return null;
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\Config\Database::class);

        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }

    private function restoreConnections(): void
    {
        $this->resetConnections();

        if ($this->originalTests !== []) {
            config('Database')->tests = $this->originalTests;
        }

        $this->testDb = null;
    }
}
