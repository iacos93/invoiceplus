<?php

use App\Libraries\FatturaPreview;

/**
 * Estrazione dei campi chiave dalla fattura elettronica.
 *
 * La lettura e' indipendente dal namespace (XPath su local-name()) perche'
 * il tracciato puo' girare con prefissi diversi; qui si verifica che i campi
 * principali vengano fuori anche da un XML minimale, e che un documento
 * malformato o vuoto non sollevi nulla ma torni soltanto campi vuoti.
 *
 * @internal
 */
final class FatturaPreviewTest extends CodeIgniter\Test\CIUnitTestCase
{
    private function xml(): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<p:FatturaElettronica xmlns:p="http://www.fatturapa.gov.it/schema/fattura/v1.2"
  versione="FPR12">
  <FatturaElettronicaHeader>
    <DatiTrasmissione>
      <ProgressivoInvio>00001</ProgressivoInvio>
      <FormatoTrasmissione>FPR12</FormatoTrasmissione>
    </DatiTrasmissione>
    <CedentePrestatore>
      <DatiAnagrafici>
        <Anagrafica><Denominazione>Rossi Srl</Denominazione></Anagrafica>
      </DatiAnagrafici>
    </CedentePrestatore>
    <CessionarioCommittente>
      <DatiAnagrafici>
        <Anagrafica><Denominazione>Verdi SpA</Denominazione></Anagrafica>
      </DatiAnagrafici>
    </CessionarioCommittente>
  </FatturaElettronicaHeader>
  <FatturaElettronicaBody>
    <DatiGenerali>
      <DatiGeneraliDocumento>
        <TipoDocumento>TD01</TipoDocumento>
        <Numero>2025/0001</Numero>
        <Data>2025-04-10</Data>
        <ImportoTotaleDocumento>122.00</ImportoTotaleDocumento>
      </DatiGeneraliDocumento>
    </DatiGenerali>
    <DatiBeniServizi>
      <DatiRiepilogo>
        <ImponibileImporto>100.00</ImponibileImporto>
        <Imposta>22.00</Imposta>
      </DatiRiepilogo>
    </DatiBeniServizi>
  </FatturaElettronicaBody>
</p:FatturaElettronica>
XML;
    }

    public function testEstrarreCampiChiave(): void
    {
        $s = (new FatturaPreview())->summary($this->xml());

        $this->assertSame('Fattura', $s['tipo']);
        $this->assertSame('2025/0001', $s['numero']);
        $this->assertSame('2025-04-10', $s['data']);
        $this->assertSame('122.00', $s['totale']);
        $this->assertSame('100.00', $s['imponibile']);
        $this->assertSame('22.00', $s['imposta']);
        $this->assertSame('Rossi Srl', $s['cedente']);
        $this->assertSame('Verdi SpA', $s['cessionario']);
        $this->assertSame('00001', $s['progressivo']);
        $this->assertSame('FPR12', $s['formato']);
    }

    /**
     * XML con un contratto e una sola riga: verifica che il foglio Invoice+
     * non spacci i riferimenti documentali per articoli.
     */
    private function xmlConContratto(): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<p:FatturaElettronica xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" versione="FPR12">
  <FatturaElettronicaHeader>
    <DatiTrasmissione>
      <ProgressivoInvio>00001</ProgressivoInvio>
      <FormatoTrasmissione>FPR12</FormatoTrasmissione>
    </DatiTrasmissione>
    <CedentePrestatore>
      <DatiAnagrafici><Anagrafica><Denominazione>Rossi Srl</Denominazione></Anagrafica></DatiAnagrafici>
    </CedentePrestatore>
    <CessionarioCommittente>
      <DatiAnagrafici><Anagrafica><Denominazione>Verdi SpA</Denominazione></Anagrafica></DatiAnagrafici>
    </CessionarioCommittente>
  </FatturaElettronicaHeader>
  <FatturaElettronicaBody>
    <DatiGenerali>
      <DatiGeneraliDocumento>
        <TipoDocumento>TD01</TipoDocumento>
        <Numero>2025/0001</Numero>
        <Data>2025-04-10</Data>
        <ImportoTotaleDocumento>122.00</ImportoTotaleDocumento>
      </DatiGeneraliDocumento>
      <DatiContratto>
        <IdDocumento>1000002</IdDocumento>
        <Data>2025-12-12</Data>
        <CodiceCIG>B000000A02</CodiceCIG>
      </DatiContratto>
    </DatiGenerali>
    <DatiBeniServizi>
      <DettaglioLinee>
        <NumeroLinea>1</NumeroLinea>
        <Descrizione>Consulenza</Descrizione>
        <Quantita>1.00</Quantita>
        <PrezzoUnitario>100.00</PrezzoUnitario>
        <PrezzoTotale>100.00</PrezzoTotale>
        <AliquotaIVA>22.00</AliquotaIVA>
      </DettaglioLinee>
      <DatiRiepilogo>
        <AliquotaIVA>22.00</AliquotaIVA>
        <ImponibileImporto>100.00</ImponibileImporto>
        <Imposta>22.00</Imposta>
      </DatiRiepilogo>
    </DatiBeniServizi>
  </FatturaElettronicaBody>
</p:FatturaElettronica>
XML;
    }

    public function testAnteprimaInvoicePlusSeparaiRiferimentiDagliArticoli(): void
    {
        $result = (new FatturaPreview())->render($this->xmlConContratto(), 'invoiceplus');

        $this->assertTrue($result['ok'], $result['error'] ?? '');

        $html = (string) ($result['html'] ?? '');
        $doc  = new \DOMDocument();
        @$doc->loadHTML($html);
        $xpath = new \DOMXPath($doc);

        // Nella tabella degli articoli c'e' solo la riga dell'articolo.
        $tabellaArticoli = null;
        foreach ($xpath->query('//table[.//th[normalize-space(.)="Cod. articolo"]]') as $table) {
            $tabellaArticoli = $table;
        }

        $this->assertNotNull($tabellaArticoli);
        $righe = $xpath->query('./tbody/tr', $tabellaArticoli);
        $this->assertSame(1, $righe->length);
        $this->assertStringContainsString('Consulenza', (string) $righe->item(0)->textContent);

        // Il contratto sta nella sua sezione, non tra gli articoli.
        $tabellaRiferimenti = null;
        foreach ($xpath->query('//table[.//th[normalize-space(.)="Tipologia"]]') as $table) {
            $tabellaRiferimenti = $table;
        }

        $this->assertNotNull($tabellaRiferimenti);
        $this->assertStringContainsString('Contratto', (string) $tabellaRiferimenti->textContent);
        $this->assertStringContainsString('1000002 del 12-12-2025 CIG: B000000A02', (string) $tabellaRiferimenti->textContent);
        $this->assertStringNotContainsString('------------------------', $html);
    }

    public function testIlFoglioInvoicePlusHaIlSuoDisegno(): void
    {
        $result = (new FatturaPreview())->render($this->xmlConContratto(), 'invoiceplus');

        $this->assertTrue($result['ok'], $result['error'] ?? '');

        $html = (string) $result['html'];

        // Segoe UI c'è solo su Windows: senza il carattere di sistema davanti
        // su Mac e Linux usciva Geneva o Verdana.
        $this->assertMatchesRegularExpression('/#fattura-elettronica\.page \{[^}]*font-family: system-ui/', $html);
        // Niente griglia: le celle non hanno bordi laterali, solo il filo sotto.
        $this->assertMatchesRegularExpression('/table\.tbFoglio td \{[^}]*border: 0 !important; border-bottom: 1px solid #eceff3/', $html);
        // Su schermo stretto il foglio scorre invece di tagliare l'ultima colonna.
        $this->assertMatchesRegularExpression('/#fattura-elettronica\.page \{[^}]*overflow-x: auto/', $html);
        // Il CSS arriva senza commenti: finisce in ogni anteprima.
        $this->assertStringNotContainsString('Il totale documento è la cifra', $html);
    }

    public function testIlFoglioMinisterialeNonPrendeIlDisegnoInvoicePlus(): void
    {
        // Le regole stanno nello stesso <style>, ma i selettori usano classi
        // che il foglio ministeriale non emette: il documento non ne ha.
        $result = (new FatturaPreview())->render($this->xmlConContratto(), 'ade');

        $this->assertTrue($result['ok'], $result['error'] ?? '');

        $doc = new \DOMDocument();
        @$doc->loadHTML((string) $result['html']);
        $xpath = new \DOMXPath($doc);

        $this->assertSame(0, $xpath->query('//*[contains(@class,"tbFoglio") or contains(@class,"tdHead") or contains(@class,"tbTitolo")]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="fattura-elettronica"][contains(concat(" ",@class," ")," page ")]')->length);
    }

    public function testIlTotaleDocumentoEQuelloCheIlSelettoreEvidenzia(): void
    {
        // Il selettore cerca l'ultima cella della riga sotto l'unica
        // intestazione che finisce con un th colspan=4: se il foglio cambia,
        // il grassetto finirebbe su un'altra cifra senza che nessuno se ne
        // accorga.
        $result = (new FatturaPreview())->render($this->xmlConContratto(), 'invoiceplus');
        $doc    = new \DOMDocument();
        @$doc->loadHTML((string) $result['html']);
        $xpath = new \DOMXPath($doc);

        $intestazioni = $xpath->query('//table[contains(@class,"tbFoglio")]//tr[th[last()][@colspan="4"]]');
        $this->assertSame(1, $intestazioni->length);

        $this->assertStringContainsString('Totale documento', (string) $intestazioni->item(0)->textContent);

        $riga = $xpath->query('following-sibling::tr[1]/td[last()]', $intestazioni->item(0));
        $this->assertStringContainsString('122,00', (string) $riga->item(0)->textContent);
    }

    public function testXmlVuotoTornaVuoto(): void
    {
        $s = (new FatturaPreview())->summary('');

        $this->assertSame('', $s['numero']);
        $this->assertSame('', $s['totale']);
    }

    public function testXmlMalformatoNonSolleva(): void
    {
        $s = (new FatturaPreview())->summary('<<<non-xml');

        $this->assertSame('', $s['tipo']);
    }
}
