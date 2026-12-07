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

    public function testSenzaConfigurazioneLeggeTuttoENonScriveNulla(): void
    {
        $this->assertTrue(ReadOnlyPolicy::allows('GET', 'f24', null, null));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'expenses/form', null, null));
    }

    public function testUnaAreaSenzaAccessoNonSiApreNeSiScrive(): void
    {
        $livelli = ['fisco' => 'none', 'banca' => 'none'];

        foreach (['f24', 'f24/form/3', 'vat', 'reconciliation', 'bank_accounts'] as $percorso) {
            $this->assertFalse(ReadOnlyPolicy::allows('GET', $percorso, null, $livelli), $percorso);
        }

        $this->assertTrue(ReadOnlyPolicy::allows('GET', 'invoices', null, $livelli), 'Le altre aree restano in lettura');
    }

    public function testUnaAreaInScritturaSiModificaSoloQuella(): void
    {
        $livelli = ['spese' => 'write'];

        $this->assertTrue(ReadOnlyPolicy::allows('POST', 'expenses/form', null, $livelli));
        $this->assertTrue(ReadOnlyPolicy::allows('POST', 'self_invoices/form', null, $livelli));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'invoices/ajax/save', null, $livelli));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'f24/form', null, $livelli));
    }

    public function testLeConfigurazioniNonSiScrivonoMaiNemmenoConScritturaTotale(): void
    {
        $tutto = array_fill_keys(array_keys(ReadOnlyPolicy::AREE), 'write');

        foreach (['tax_rates/form', 'invoice_groups/form', 'payment_methods/delete/2', 'fiscal_years/form'] as $percorso) {
            $this->assertFalse(ReadOnlyPolicy::allows('POST', $percorso, null, $tutto), $percorso);
        }

        foreach (['settings', 'users', 'mcp/settings', 'email_senders'] as $percorso) {
            $this->assertFalse(ReadOnlyPolicy::allows('GET', $percorso, null, $tutto), $percorso);
        }
    }

    public function testEsportareUnAreaSenzaAccessoNonSiPuo(): void
    {
        $this->assertTrue(ReadOnlyPolicy::allows('POST', 'exports/run', null, null));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'exports/run', null, ['report' => 'none']));
        $this->assertFalse(ReadOnlyPolicy::allows('POST', 'clients/ajax/name_query', null, ['anagrafiche' => 'none']));
    }

    public function testUscireESicurezzaValgonoSempreAnchePerChiNonHaAccessoAdAlcunaArea(): void
    {
        $nulla = array_fill_keys(array_keys(ReadOnlyPolicy::AREE), 'none');

        $this->assertTrue(ReadOnlyPolicy::allows('POST', 'sessions/logout', null, $nulla));
        $this->assertTrue(ReadOnlyPolicy::allows('GET', 'dashboard', null, $nulla));
        $this->assertTrue(ReadOnlyPolicy::allows('POST', 'security/totp/setup', null, $nulla));
    }

    public function testIJsonSalvatiSiRipulisconoEPredefinitoNonSiSalva(): void
    {
        $this->assertNull(ReadOnlyPolicy::parseLevels(null));
        $this->assertNull(ReadOnlyPolicy::parseLevels('non json'));
        $this->assertSame(['fisco' => 'none'], ReadOnlyPolicy::parseLevels('{"fisco":"none","inventata":"write","spese":"tutto"}'));

        $this->assertNull(ReadOnlyPolicy::levelsToJson([]), 'Tutto in lettura è il predefinito');
        $this->assertNull(ReadOnlyPolicy::levelsToJson(['fisco' => 'read']));

        $json = ReadOnlyPolicy::levelsToJson(['fisco' => 'none', 'spese' => 'write', 'banca' => 'x']);
        $this->assertSame('none', ReadOnlyPolicy::parseLevels($json)['fisco']);
        $this->assertSame('write', ReadOnlyPolicy::parseLevels($json)['spese']);
        $this->assertSame('read', ReadOnlyPolicy::parseLevels($json)['banca'], 'Un livello sconosciuto torna a lettura');
    }

    public function testOgniPercorsoMappatoHaUnAreaDichiarata(): void
    {
        foreach (ReadOnlyPolicy::PERCORSO_AREA as $percorso => $area) {
            $this->assertArrayHasKey($area, ReadOnlyPolicy::AREE, $percorso);
        }
    }

    public function testIlBrowserRiceveLaStessaRegolaDelServer(): void
    {
        $cfg = ReadOnlyPolicy::clientConfig(['spese' => 'write', 'fisco' => 'none']);

        $this->assertSame(['spese'], $cfg['scrivibili']);
        $this->assertSame(ReadOnlyPolicy::PERCORSO_AREA, $cfg['map']);
        $this->assertContains('sessions/logout', $cfg['sempre']);
        $this->assertContains('exports/run', $cfg['sempre']);
        $this->assertContains('tax_rates', $cfg['config']);

        $this->assertSame([], ReadOnlyPolicy::clientConfig(null)['scrivibili']);
    }
}
