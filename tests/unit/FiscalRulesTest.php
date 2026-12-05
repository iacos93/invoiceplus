<?php

use App\Validation\FiscalRules;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Copertura dei dati che finiscono nell'anagrafica della fattura elettronica:
 * partita IVA, codice fiscale e codice destinatario.
 *
 * Come per l'IBAN, l'errore non si vede nell'applicazione: il numero entra
 * nell'XML di ogni fattura e torna indietro come scarto dello SdI giorni dopo,
 * quando il documento è numerato e consegnato. I valori qui sono tutti
 * inventati e passano solo il controllo di forma: nessuno è una posizione
 * fiscale reale.
 *
 * @internal
 */
final class FiscalRulesTest extends CIUnitTestCase
{
    private FiscalRules $rules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rules = new FiscalRules();
    }

    // -- partita IVA ---------------------------------------------------------

    public function testPartitaIvaConCifraDiControlloGiusta(): void
    {
        $this->assertTrue($this->rules->valid_vat_id('12345678903'));
        $this->assertTrue($this->rules->valid_vat_id('00000000000'));
    }

    public function testPartitaIvaScrittaConPrefissoESeparatori(): void
    {
        // È come si copia da una visura: con il prefisso paese, gli spazi e i
        // punti. Rifiutarla costringerebbe a ripulirla a mano.
        $this->assertTrue($this->rules->valid_vat_id('IT 123 456 789 03'));
        $this->assertTrue($this->rules->valid_vat_id('IT12345678903'));
        $this->assertTrue($this->rules->valid_vat_id('123.456.789-03'));
    }

    public function testPartitaIvaConCifraDiControlloSbagliata(): void
    {
        $errore = null;

        $this->assertFalse($this->rules->valid_vat_id('12345678904', $errore));
        $this->assertStringContainsString('controllo di validità', (string) $errore);
    }

    public function testPartitaIvaItalianaDiLunghezzaSbagliata(): void
    {
        $errore = null;

        $this->assertFalse($this->rules->valid_vat_id('123456789', $errore));
        $this->assertStringContainsString('11 cifre', (string) $errore);
    }

    public function testPartitaIvaEsteraPassaColSoloControlloDeiCaratteri(): void
    {
        // Il numero lo assegna il paese d'origine, la sua tavola di controllo
        // non l'abbiamo: meglio accettarlo che rifiutare un codice corretto.
        $this->assertTrue($this->rules->valid_vat_id('DE123456789'));
        $this->assertTrue($this->rules->valid_vat_id('FRAB123456789'));
    }

    public function testPartitaIvaConSimboli(): void
    {
        $this->assertFalse($this->rules->valid_vat_id('1234$67890'));
    }

    public function testPartitaIvaVuotaLAvevaGiaPermitEmpty(): void
    {
        $this->assertTrue($this->rules->valid_vat_id(''));
        $this->assertTrue($this->rules->valid_vat_id(null));
    }

    // -- codice fiscale ------------------------------------------------------

    public function testCodiceFiscaleDiPersonaFisica(): void
    {
        $this->assertTrue($this->rules->valid_tax_code('RSSMRA80A01F205X'));
        $this->assertTrue($this->rules->valid_tax_code('rssmra80a01f205x'));
    }

    public function testCodiceFiscaleConLetteraDiControlloSbagliata(): void
    {
        $errore = null;

        $this->assertFalse($this->rules->valid_tax_code('RSSMRA80A01F205Y', $errore));
        $this->assertStringContainsString('controllo di validità', (string) $errore);
    }

    public function testCodiceFiscaleDiSocietaEQuelloDellaPartitaIva(): void
    {
        // Per società ed enti il codice fiscale è la partita IVA: si controlla
        // allo stesso modo, cifra di controllo compresa.
        $this->assertTrue($this->rules->valid_tax_code('12345678903'));
        $this->assertFalse($this->rules->valid_tax_code('12345678904'));
    }

    public function testCodiceFiscaleConFormaSbagliata(): void
    {
        $errore = null;

        $this->assertFalse($this->rules->valid_tax_code('RSSMRA80A01F20', $errore));
        $this->assertStringContainsString('16 caratteri', (string) $errore);
        $this->assertFalse($this->rules->valid_tax_code('1SSMRA80A01F205X'));
    }

    public function testCodiceFiscaleVuoto(): void
    {
        $this->assertTrue($this->rules->valid_tax_code(''));
        $this->assertTrue($this->rules->valid_tax_code(null));
    }

    // -- codice destinatario -------------------------------------------------

    public function testCodiceDestinatarioDiSeiOSetteCaratteri(): void
    {
        $this->assertTrue($this->rules->valid_sdi_code('ABCDEFG'));
        $this->assertTrue($this->rules->valid_sdi_code('0000000'));
        $this->assertTrue($this->rules->valid_sdi_code('abc1234'));
    }

    /**
     * Il codice univoco ufficio delle pubbliche amministrazioni è di sei
     * caratteri, e lo schema della fattura lo ammette: rifiutarlo
     * bloccherebbe proprio i clienti enti pubblici.
     */
    public function testCodiceUnivocoUfficioDiSeiCaratteri(): void
    {
        $this->assertTrue($this->rules->valid_sdi_code('UF5C73'));
        $this->assertTrue($this->rules->valid_sdi_code('uf5c73'));
    }

    public function testCodiceDestinatarioDiLunghezzaSbagliata(): void
    {
        $errore = null;

        // La sola max_length lo lasciava passare, e il SdI lo rifiuta.
        $this->assertFalse($this->rules->valid_sdi_code('UF5C7', $errore));
        $this->assertStringContainsString('sei o sette caratteri', (string) $errore);
        $this->assertFalse($this->rules->valid_sdi_code('ABCDEFGH'));
    }

    public function testCodiceDestinatarioVuotoPerIlCanalePec(): void
    {
        $this->assertTrue($this->rules->valid_sdi_code(''));
        $this->assertTrue($this->rules->valid_sdi_code(null));
    }
}
