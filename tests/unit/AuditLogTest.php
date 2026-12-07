<?php

use App\Services\AuditLog;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Cosa il registro delle modifiche decide di scrivere, senza database:
 * le differenze, i valori che non si mostrano mai, l'etichetta del record.
 *
 * @internal
 */
final class AuditLogTest extends CIUnitTestCase
{
    public function testSoloLeColonneCambiateEntranoNelRegistro(): void
    {
        $prima = ['client_name' => 'Rossi Srl', 'client_city' => 'Milano', 'client_email' => 'a@example.test'];
        $nuovi = ['client_name' => 'Rossi Srl', 'client_city' => 'Torino'];

        $this->assertSame(['client_city' => ['Milano', 'Torino']], AuditLog::diff($prima, $nuovi));
    }

    public function testUnImportoRiscrittoConDecimaliDiversiNonESiModifica(): void
    {
        $prima = ['item_price' => '12.50', 'item_quantity' => '3.000000'];
        $nuovi = ['item_price' => 12.5, 'item_quantity' => '3'];

        $this->assertSame([], AuditLog::diff($prima, $nuovi));
    }

    public function testNullEStringaVuotaSonoLaStessaCosa(): void
    {
        $this->assertSame([], AuditLog::diff(['client_note' => null], ['client_note' => '']));
    }

    public function testIBooleaniDiPostgresNonSembranoModifiche(): void
    {
        $this->assertSame([], AuditLog::diff(['client_active' => 't'], ['client_active' => 1]));
        $this->assertSame(['client_active' => ['1', '0']], AuditLog::diff(['client_active' => 't'], ['client_active' => 0]));
    }

    public function testUnCodiceConLoZeroInizialeNonSiConfrontaComeNumero(): void
    {
        $this->assertSame(
            ['client_vat_id' => ['01234567890', '1234567890']],
            AuditLog::diff(['client_vat_id' => '01234567890'], ['client_vat_id' => '1234567890']),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function segrete(): iterable
    {
        yield 'password' => ['user_password'];
        yield 'token di reset' => ['user_passwordreset_token'];
        yield 'chiave' => ['mcp_key'];
        yield 'segreto totp' => ['user_totp_secret'];
        yield 'smtp' => ['smtp_password'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('segrete')]
    public function testIValoriSegretiNonSiMostranoMai(string $colonna): void
    {
        $diff = AuditLog::diff([$colonna => 'vecchio-segreto'], [$colonna => 'nuovo-segreto']);

        $this->assertSame([AuditLog::MASCHERA, AuditLog::MASCHERA], $diff[$colonna]);
        $this->assertStringNotContainsString('segreto', json_encode($diff));
        $this->assertStringNotContainsString('segreto', json_encode(AuditLog::istantanea([$colonna => 'nuovo-segreto'], false)));
    }

    public function testLeColonneCheCambianoDaSoleNonFannoRumore(): void
    {
        $this->assertSame([], AuditLog::diff(['invoice_date_modified' => 'a'], ['invoice_date_modified' => 'b']));
    }

    public function testUnTestoLungoSiAccorcia(): void
    {
        $diff = AuditLog::diff(['client_note' => ''], ['client_note' => str_repeat('x', 500)]);

        $this->assertLessThanOrEqual(201, mb_strlen($diff['client_note'][1]));
    }

    public function testLIstantaneaSaltaIVuotiELaDirezioneDipendeDallAzione(): void
    {
        $riga = ['client_name' => 'Rossi Srl', 'client_note' => '', 'client_city' => null];

        $this->assertSame(['client_name' => [null, 'Rossi Srl']], AuditLog::istantanea($riga, false));
        $this->assertSame(['client_name' => ['Rossi Srl', null]], AuditLog::istantanea($riga, true));
    }

    public function testLEtichettaPreferisceIlNumeroDelDocumentoEPoiLId(): void
    {
        $this->assertSame('2026/0042', AuditLog::etichetta('ip_invoices', ['invoice_number' => '2026/0042'], 7));
        $this->assertSame('Rossi Srl', AuditLog::etichetta('ip_clients', ['client_name' => 'Rossi Srl'], 7));
        $this->assertSame('#7', AuditLog::etichetta('ip_invoices', ['invoice_number' => ''], 7));
        $this->assertSame('', AuditLog::etichetta('ip_settings', [], null));
    }

    public function testIlNomeDelCampoPerdeIlPrefissoDellaTabella(): void
    {
        $this->assertSame('Date due', AuditLog::nomeCampo('invoice_date_due'));
        $this->assertSame('City', AuditLog::nomeCampo('client_city'));
        $this->assertSame('Family id', AuditLog::nomeCampo('family_id'));
        $this->assertSame('Riga «Consulenza» · Price', AuditLog::nomeCampo('Riga «Consulenza»|item_price'));
        $this->assertSame('Mcp key', AuditLog::nomeCampo('mcp_key'));
    }
}
