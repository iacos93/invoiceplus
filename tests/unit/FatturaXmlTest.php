<?php

use App\Libraries\FatturaXml;
use App\Libraries\PurchaseInvoiceImporter;

/**
 * Lettura delle fatture di acquisto: segno per tipo documento, IVA delle
 * autofatture in inversione contabile, buste .p7m dello SdI.
 *
 * Le buste reali dello SdI sono CMS in BER a lunghezza indefinita con il
 * contenuto spezzato in blocchi: qui se ne costruisce una a mano, con un
 * blocco che taglia a metà un tag, perché è esattamente il caso che il
 * vecchio taglio per sottostringa trasformava in XML illeggibile.
 *
 * @internal
 */
final class FatturaXmlTest extends CodeIgniter\Test\CIUnitTestCase
{
    private function xml(string $type, string $imponibile = '263.08', string $imposta = '57.88', ?string $natura = null, string $aliquota = '22.00'): string
    {
        $naturaRiga = $natura === null ? '' : '<Natura>' . $natura . '</Natura>';
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<p:FatturaElettronica xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" versione="FPR12">
  <FatturaElettronicaHeader>
    <CedentePrestatore>
      <DatiAnagrafici>
        <IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>01234567890</IdCodice></IdFiscaleIVA>
        <Anagrafica><Denominazione>Fornitore Srl</Denominazione></Anagrafica>
      </DatiAnagrafici>
    </CedentePrestatore>
    <CessionarioCommittente>
      <DatiAnagrafici>
        <IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>09876543210</IdCodice></IdFiscaleIVA>
        <CodiceFiscale>RSSMRA80A01F205X</CodiceFiscale>
        <Anagrafica><Denominazione>Cliente</Denominazione></Anagrafica>
      </DatiAnagrafici>
    </CessionarioCommittente>
  </FatturaElettronicaHeader>
  <FatturaElettronicaBody>
    <DatiGenerali>
      <DatiGeneraliDocumento>
        <TipoDocumento>{$type}</TipoDocumento>
        <Data>2026-05-07</Data>
        <Numero>NC-1</Numero>
      </DatiGeneraliDocumento>
    </DatiGenerali>
    <DatiBeniServizi>
      <DatiRiepilogo>
        <AliquotaIVA>{$aliquota}</AliquotaIVA>
        {$naturaRiga}
        <ImponibileImporto>{$imponibile}</ImponibileImporto>
        <Imposta>{$imposta}</Imposta>
      </DatiRiepilogo>
    </DatiBeniServizi>
  </FatturaElettronicaBody>
</p:FatturaElettronica>
XML;
    }

    public function testParseKeepsSupplierAddressContactsAndIban(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<p:FatturaElettronica xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" versione="FPR12">
  <FatturaElettronicaHeader>
    <CedentePrestatore>
      <DatiAnagrafici>
        <IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>01234567890</IdCodice></IdFiscaleIVA>
        <Anagrafica><Denominazione>Fornitore Srl</Denominazione></Anagrafica>
      </DatiAnagrafici>
      <Sede>
        <Indirizzo>Via dell'Industria</Indirizzo>
        <NumeroCivico>40</NumeroCivico>
        <CAP>20100</CAP>
        <Comune>Milano</Comune>
        <Provincia>MI</Provincia>
        <Nazione>IT</Nazione>
      </Sede>
      <Contatti>
        <Telefono>0212345678</Telefono>
        <Email>amministrazione@fornitore.it</Email>
      </Contatti>
    </CedentePrestatore>
    <CessionarioCommittente>
      <DatiAnagrafici>
        <IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>09876543210</IdCodice></IdFiscaleIVA>
        <Anagrafica><Denominazione>Cliente</Denominazione></Anagrafica>
      </DatiAnagrafici>
    </CessionarioCommittente>
  </FatturaElettronicaHeader>
  <FatturaElettronicaBody>
    <DatiGenerali>
      <DatiGeneraliDocumento>
        <TipoDocumento>TD01</TipoDocumento>
        <Data>2026-05-07</Data>
        <Numero>12</Numero>
      </DatiGeneraliDocumento>
    </DatiGenerali>
    <DatiBeniServizi>
      <DatiRiepilogo>
        <AliquotaIVA>22.00</AliquotaIVA>
        <ImponibileImporto>100.00</ImponibileImporto>
        <Imposta>22.00</Imposta>
      </DatiRiepilogo>
    </DatiBeniServizi>
    <DatiPagamento>
      <CondizioniPagamento>TP02</CondizioniPagamento>
      <DettaglioPagamento>
        <ModalitaPagamento>MP05</ModalitaPagamento>
        <IBAN>IT60X0542811101000000123456</IBAN>
      </DettaglioPagamento>
    </DatiPagamento>
  </FatturaElettronicaBody>
</p:FatturaElettronica>
XML;

        $parsed = (new FatturaXml())->parse($xml);

        $this->assertIsArray($parsed);
        // Sede e contatti del cedente: vengono dallo stesso documento e servono
        // all'anagrafica del fornitore, che prima restava senza indirizzo.
        $this->assertSame("Via dell'Industria 40", $parsed['supplier_address']);
        $this->assertSame('20100', $parsed['supplier_zip']);
        $this->assertSame('Milano', $parsed['supplier_city']);
        $this->assertSame('MI', $parsed['supplier_state']);
        $this->assertSame('IT', $parsed['supplier_country']);
        $this->assertSame('amministrazione@fornitore.it', $parsed['supplier_email']);
        $this->assertSame('0212345678', $parsed['supplier_phone']);
        $this->assertSame('IT60X0542811101000000123456', $parsed['supplier_iban']);
    }

    public function testParseWithoutSedeLeavesSupplierFieldsEmpty(): void
    {
        // Documenti vecchi o minimi: niente Sede, niente Contatti, niente
        // DatiPagamento. I campi devono restare stringa vuota, non null, perché
        // l'importazione li passa così come sono al modello.
        $parsed = (new FatturaXml())->parse($this->xml('TD01'));

        $this->assertIsArray($parsed);
        $this->assertSame('', $parsed['supplier_address']);
        $this->assertSame('', $parsed['supplier_city']);
        $this->assertSame('', $parsed['supplier_email']);
        $this->assertSame('', $parsed['supplier_iban']);
    }

    public function testFatturaOrdinariaRestaPositiva(): void
    {
        $parsed = (new FatturaXml())->parse($this->xml('TD01'));

        $this->assertSame('TD01', $parsed['document_type']);
        $this->assertSame(263.08, $parsed['amount']);
        $this->assertSame(320.96, $parsed['total']);
        $this->assertSame('IT09876543210', $parsed['customer_vat']);
        $this->assertSame('RSSMRA80A01F205X', $parsed['customer_tax_code']);
    }

    public function testNotaDiCreditoVaInNegativo(): void
    {
        $parsed = (new FatturaXml())->parse($this->xml('TD04'));

        $this->assertSame(-263.08, $parsed['amount']);
        $this->assertSame(-57.88, $parsed['tax']);
        $this->assertSame(-320.96, $parsed['total']);
    }

    public function testNotaDiCreditoGiaNegativaNonTornaPositiva(): void
    {
        $parsed = (new FatturaXml())->parse($this->xml('TD04', '-100.00', '-22.00'));

        $this->assertSame(-122.0, $parsed['total']);
    }

    public function testAutofatturaReverseChargeNonCaricaIva(): void
    {
        $parsed = (new FatturaXml())->parse($this->xml('TD17', '180.00', '39.60'));

        $this->assertSame(180.0, $parsed['amount']);
        $this->assertSame(0.0, $parsed['tax']);
        $this->assertSame(180.0, $parsed['total']);

        // L'imposta resta fuori dalla spesa, ma il parser la espone: è quella
        // che l'autofattura collegata deve portare nei registri, invece di
        // ricalcolarla da un'aliquota presunta.
        $this->assertSame(180.0, $parsed['vat_taxable']);
        $this->assertSame(39.6, $parsed['vat_tax']);
        $this->assertSame(22.0, $parsed['vat_rate']);
        $this->assertSame([], $parsed['nature']);
    }

    public function testAcquistoInInversioneEsponeNaturaSenzaImposta(): void
    {
        // Fattura del fornitore in inversione contabile: imposta zero nel
        // documento, Natura N6.x fra i riepiloghi. È il segno da cui parte
        // l'integrazione TD16 collegata alla spesa.
        $parsed = (new FatturaXml())->parse($this->xml('TD01', '263.08', '0.00', 'N6.6', '0.00'));

        $this->assertSame(263.08, $parsed['amount']);
        $this->assertSame(0.0, $parsed['tax']);
        $this->assertSame(263.08, $parsed['vat_taxable']);
        $this->assertSame(0.0, $parsed['vat_tax']);
        $this->assertSame(0.0, $parsed['vat_rate']);
        $this->assertSame(['N6.6'], $parsed['nature']);
    }

    public function testFatturaOrdinariaEsponeAliquotaESenzaNatura(): void
    {
        $parsed = (new FatturaXml())->parse($this->xml('TD01'));

        $this->assertSame(263.08, $parsed['vat_taxable']);
        $this->assertSame(57.88, $parsed['vat_tax']);
        $this->assertSame(22.0, $parsed['vat_rate']);
        $this->assertSame([], $parsed['nature']);
    }

    public function testBustaBerIndefinitaABlocchi(): void
    {
        $xml      = "\xEF\xBB\xBF" . $this->xml('TD01');
        $envelope = $this->berEnvelope($xml, 97);
        $path     = tempnam(sys_get_temp_dir(), 'p7m');
        file_put_contents($path, $envelope);

        try {
            $documents = (new FatturaXml())->extract($path, 'fattura.xml.p7m');
        } finally {
            @unlink($path);
        }

        $this->assertCount(1, $documents);
        // Senza BOM e senza gli header ASN.1 dei blocchi in mezzo.
        $this->assertSame($this->xml('TD01'), $documents[0]['xml']);
        $this->assertSame('NC-1', (new FatturaXml())->parse($documents[0]['xml'])['number']);
    }

    public function testNormalizzazionePartitaIva(): void
    {
        $this->assertSame('09876543210', PurchaseInvoiceImporter::normalizeId('IT 09876543210'));
        $this->assertSame('09876543210', PurchaseInvoiceImporter::normalizeId('09876543210'));
        $this->assertSame('RSSMRA80A01F205X', PurchaseInvoiceImporter::normalizeId('rssmra80a01f205x'));
        // Prefisso estero: resta com'è, non è una partita IVA italiana.
        $this->assertSame('IE3668997OH', PurchaseInvoiceImporter::normalizeId('IE3668997OH'));
    }

    /**
     * Busta CMS SignedData minimale come la produce lo SdI: lunghezze
     * indefinite e OCTET STRING costruita a blocchi di $chunk byte.
     */
    private function berEnvelope(string $content, int $chunk): string
    {
        $len = static function (int $n): string {
            if ($n < 0x80) {
                return chr($n);
            }

            $bytes = ltrim(pack('N', $n), "\x00");

            return chr(0x80 | strlen($bytes)) . $bytes;
        };

        $blocks = '';

        foreach (str_split($content, $chunk) as $piece) {
            $blocks .= "\x04" . $len(strlen($piece)) . $piece;
        }

        $oidData   = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x01";
        $oidSigned = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02";
        $digestSet = "\x31\x0d\x30\x0b\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01";

        $encap  = "\x30\x80" . $oidData . "\xa0\x80" . "\x24\x80" . $blocks . "\x00\x00" . "\x00\x00" . "\x00\x00";
        $signed = "\x30\x80" . "\x02\x01\x01" . $digestSet . $encap . "\x31\x00" . "\x00\x00";

        return "\x30\x80" . $oidSigned . "\xa0\x80" . $signed . "\x00\x00" . "\x00\x00";
    }

    /**
     * File lotto: più FatturaElettronicaBody sotto la stessa testata. Prima
     * l'import leggeva solo il primo body e perdeva le altre fatture.
     */
    public function testLottoSiDivideInUnaFatturaPerBody(): void
    {
        $single = $this->xml('TD01');
        $body2  = str_replace(
            ['<Numero>NC-1</Numero>', '<ImponibileImporto>263.08</ImponibileImporto>', '<Imposta>57.88</Imposta>'],
            ['<Numero>NC-2</Numero>', '<ImponibileImporto>100.00</ImponibileImporto>', '<Imposta>22.00</Imposta>'],
            substr($single, strpos($single, '<FatturaElettronicaBody>'), strpos($single, '</FatturaElettronicaBody>') + strlen('</FatturaElettronicaBody>') - strpos($single, '<FatturaElettronicaBody>'))
        );
        $lotto = str_replace('</p:FatturaElettronica>', $body2 . "\n</p:FatturaElettronica>", $single);

        $reader = new FatturaXml();
        $pieces = $reader->splitBodies($lotto);

        $this->assertCount(2, $pieces);

        $first  = $reader->parse($pieces[0]);
        $second = $reader->parse($pieces[1]);

        $this->assertSame('NC-1', $first['number']);
        $this->assertSame(320.96, $first['total']);
        $this->assertSame('NC-2', $second['number']);
        $this->assertSame(122.0, $second['total']);
        // Ogni pezzo resta una fattura completa: testata e un solo body.
        $this->assertSame('Fornitore Srl', $second['supplier_name']);
        $this->assertSame(1, substr_count($pieces[1], '<FatturaElettronicaBody>'));
        $this->assertStringContainsString('xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2"', $pieces[1]);
    }

    /** Il caso normale, un body solo, torna identico. */
    public function testFatturaSingolaNonVieneToccata(): void
    {
        $xml = $this->xml('TD01');

        $this->assertSame([$xml], (new FatturaXml())->splitBodies($xml));
    }

    /**
     * Fattura emessa: cliente, righe con sconto e prezzo a più decimali,
     * riferimenti di commessa, pagamento. Gli allegati (PDF base64) vengono
     * ignorati.
     */
    public function testParseIssuedLeggeTuttoIlDocumento(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<ns3:FatturaElettronica xmlns:ns3="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" versione="FPA12">
  <FatturaElettronicaHeader>
    <DatiTrasmissione><CodiceDestinatario>ABC123</CodiceDestinatario></DatiTrasmissione>
    <CedentePrestatore><DatiAnagrafici><IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>09876543210</IdCodice></IdFiscaleIVA>
      <Anagrafica><Nome>Mario</Nome><Cognome>Rossi</Cognome></Anagrafica></DatiAnagrafici></CedentePrestatore>
    <CessionarioCommittente><DatiAnagrafici><CodiceFiscale>90000000001</CodiceFiscale><Anagrafica><Denominazione>ICS Valle d'Oro</Denominazione></Anagrafica></DatiAnagrafici>
      <Sede><Indirizzo>Via dell'Esempio, 1</Indirizzo><CAP>00100</CAP><Comune>Roma</Comune><Provincia>RM</Provincia><Nazione>IT</Nazione></Sede></CessionarioCommittente>
  </FatturaElettronicaHeader>
  <FatturaElettronicaBody>
    <DatiGenerali>
      <DatiGeneraliDocumento><TipoDocumento>TD01</TipoDocumento><Divisa>EUR</Divisa><Data>2026-01-26</Data><Numero>1</Numero></DatiGeneraliDocumento>
      <DatiOrdineAcquisto><IdDocumento>1000001</IdDocumento><Data>2025-07-08</Data><CodiceCIG>B000000A01</CodiceCIG></DatiOrdineAcquisto>
    </DatiGenerali>
    <DatiBeniServizi>
      <DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>Assistenza // dettaglio</Descrizione><Quantita>4.00</Quantita><PrezzoUnitario>93.00</PrezzoUnitario>
        <ScontoMaggiorazione><Tipo>SC</Tipo><Percentuale>25.00</Percentuale></ScontoMaggiorazione><PrezzoTotale>279.00</PrezzoTotale><AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee>
      <DettaglioLinee><NumeroLinea>2</NumeroLinea><Descrizione>Scorporo</Descrizione><Quantita>1.00</Quantita><PrezzoUnitario>286.8852459</PrezzoUnitario><PrezzoTotale>286.89</PrezzoTotale><AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee>
      <DatiRiepilogo><AliquotaIVA>22.00</AliquotaIVA><ImponibileImporto>565.89</ImponibileImporto><Imposta>124.49</Imposta><EsigibilitaIVA>S</EsigibilitaIVA></DatiRiepilogo>
    </DatiBeniServizi>
    <DatiPagamento><CondizioniPagamento>TP02</CondizioniPagamento><DettaglioPagamento><ModalitaPagamento>MP05</ModalitaPagamento><DataScadenzaPagamento>2026-02-25</DataScadenzaPagamento><ImportoPagamento>565.89</ImportoPagamento></DettaglioPagamento></DatiPagamento>
    <Allegati><NomeAttachment>f.pdf</NomeAttachment><Attachment>JVBERi0xLjQK</Attachment></Allegati>
  </FatturaElettronicaBody>
</ns3:FatturaElettronica>
XML;

        $doc = (new FatturaXml())->parseIssued($xml);

        $this->assertSame('FPA12', $doc['format']);
        $this->assertSame('09876543210', $doc['supplier']['vat']);
        $this->assertSame("ICS Valle d'Oro", $doc['customer']['name']);
        $this->assertSame('90000000001', $doc['customer']['tax_code']);
        $this->assertSame('1', $doc['number']);
        $this->assertSame('B000000A01', $doc['order']['cig']);
        $this->assertSame('1000001', $doc['order']['id']);
        $this->assertCount(2, $doc['lines']);
        $this->assertSame(25.0, $doc['lines'][0]['discount_percent']);
        $this->assertSame(286.8852459, $doc['lines'][1]['price']);
        $this->assertSame('S', $doc['vat_exigibility']);
        $this->assertSame(690.38, $doc['total']);
        $this->assertSame('MP05', $doc['payment']['mode']);
        $this->assertSame('2026-02-25', $doc['payment']['due_date']);
    }
}
