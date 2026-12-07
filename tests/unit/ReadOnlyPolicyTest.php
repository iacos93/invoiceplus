<?php

use App\Libraries\ReadOnlyPolicy;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Cosa può fare un utente di sola consultazione: leggere quasi tutto, non
 * scrivere nulla e non toccare i segreti dell'installazione.
 *
 * @internal
 */
final class ReadOnlyPolicyTest extends CIUnitTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lettureConsentite(): iterable
    {
        yield 'bacheca' => ['GET', 'dashboard'];
        yield 'elenco fatture' => ['GET', 'invoices'];
        yield 'fattura' => ['GET', 'invoices/view/12'];
        yield 'pdf' => ['GET', 'invoices/generate_pdf/12'];
        yield 'IVA' => ['GET', 'vat'];
        yield 'registro modifiche' => ['GET', 'audit_log'];
        yield 'stato del sistema' => ['GET', 'system/status'];
        yield 'la propria sicurezza' => ['GET', 'security'];
    }

    #[DataProvider('lettureConsentite')]
    public function testLeggeLePagineDiLavoro(string $metodo, string $percorso): void
    {
        $this->assertTrue(ReadOnlyPolicy::allows($metodo, $percorso));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pagineRiservate(): iterable
    {
        yield 'impostazioni' => ['GET', 'settings'];
        yield 'impostazioni SdI' => ['GET', 'sdi/settings'];
        yield 'elenco utenti' => ['GET', 'users'];
        yield 'scheda utente' => ['GET', 'users/form/3'];
        yield 'chiave MCP' => ['GET', 'mcp/settings'];
        yield 'caselle di posta' => ['GET', 'email_senders/form/1'];
        yield 'modifica azienda' => ['GET', 'companies/form/1'];
        yield 'scarico del backup' => ['GET', 'system/status/backup'];
        yield 'maiuscole e barre' => ['GET', '/Settings/'];
    }

    #[DataProvider('pagineRiservate')]
    public function testNonApreLePagineConISegreti(string $metodo, string $percorso): void
    {
        $this->assertFalse(ReadOnlyPolicy::allows($metodo, $percorso));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function scritture(): iterable
    {
        yield 'salvare una fattura' => ['POST', 'invoices/ajax/save'];
        yield 'nuovo cliente' => ['POST', 'clients/form'];
        yield 'eliminare' => ['POST', 'clients/delete/4'];
        yield 'aggiungere un pagamento' => ['POST', 'payments/ajax/add'];
        yield 'importare' => ['POST', 'imports/run'];
        yield 'PUT' => ['PUT', 'clients/form/4'];
        yield 'DELETE' => ['DELETE', 'clients/4'];
    }

    #[DataProvider('scritture')]
    public function testNonScriveNulla(string $metodo, string $percorso): void
    {
        $this->assertFalse(ReadOnlyPolicy::allows($metodo, $percorso));
    }

    public function testPuoUscireCambiareAziendaEAnnoEGestireLaPropriaSicurezza(): void
    {
        foreach (['sessions/logout', 'companies/switch', 'year_filter/set', 'security/totp/setup', 'security/passkey/options', 'exports/run'] as $percorso) {
            $this->assertTrue(ReadOnlyPolicy::allows('POST', $percorso), $percorso);
        }
    }

    public function testCambiaLaPropriaPasswordMaNonQuellaDiUnAltro(): void
    {
        $this->assertTrue(ReadOnlyPolicy::allows('GET', 'users/change_password/9', 9));
        $this->assertTrue(ReadOnlyPolicy::allows('POST', 'users/change_password/9', 9));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'users/change_password/1', 9));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'users/change_password/9'));
    }

    public function testUnPercorsoSimileNonEreditaLEccezione(): void
    {
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'sessions/logout_all'));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'companies/switcher'));
    }
}
