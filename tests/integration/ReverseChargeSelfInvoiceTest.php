<?php

use App\Libraries\FatturaXml;
use App\Libraries\PurchaseInvoiceImporter;
use App\Libraries\VatReport;
use App\Models\SelfInvoiceModel;
use App\Services\SelfInvoiceFromExpense;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Autofattura automatica per gli acquisti in inversione contabile.
 *
 * Sulla spesa l'imposta resta a zero (non è un costo e non si paga al
 * fornitore), ma senza il documento collegato l'IVA autoliquidata non
 * compariva in nessun registro: VatReport sostituisce la spesa con la sua
 * autofattura, che entra alle vendite a debito e agli acquisti a credito.
 * Prima andava creata a mano spesa per spesa, e nessuna lo era stata.
 *
 * Transazione chiusa con rollback; azienda e fornitori fittizi.
 *
 * @internal
 */
final class ReverseChargeSelfInvoiceTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private const AZIENDA = '01234567890';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var list<int> */
    private array $spese = [];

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
            $this->testDb->query('SELECT taxable FROM ip_self_invoices LIMIT 1');
            $this->testDb->query('SELECT expense_tax FROM ip_expenses LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        helper(['ip_helpers', 'setting']);
        $this->testDb->transBegin();

        // Azienda nuova con partita IVA fittizia, come negli import di prova:
        // i documenti del test non toccano quelli dell'azienda 1.
        $azienda = (array) $this->testDb->table('ip_companies')->where('company_id', 1)->get()->getRowArray();
        unset($azienda['company_id']);
        $this->testDb->table('ip_companies')->insert(['company_vat_id' => self::AZIENDA, 'company_tax_code' => ''] + $azienda);
        $_SESSION['active_company_id'] = (int) $this->testDb->insertID();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        foreach ($this->spese as $id) {
            @unlink(WRITEPATH . 'uploads/expenses/' . $id . '.xml');
        }

        $this->restoreConnections();
        parent::tearDown();
    }

    /**
     * Un TD17 già emesso altrove entra come spesa con imposta zero, ma la sua
     * IVA finisce nei registri tramite l'autofattura che l'import collega.
     */
    public function testTd17ImportataCollegaAutofatturaSegnataNeiRegistri(): void
    {
        $xml = $this->documento('TD17', '1/AUT', '100.00', '22.00', '', '22.00', 'DE123456789', 'DE');

        $esito = $this->importa($xml);

        $this->assertTrue($esito['self_invoice_created'] ?? false, 'autofattura creata all\'import');

        $spesa = (array) $this->testDb->table('ip_expenses')->where('expense_id', $esito['expense_id'])->get()->getRowArray();
        $this->assertSame(100.0, (float) $spesa['expense_amount']);
        $this->assertSame(0.0, (float) $spesa['expense_tax'], 'sulla spesa l\'imposta resta zero: non è un costo');
        $this->assertSame(100.0, (float) $spesa['expense_total'], 'il totale da pagare resta l\'imponibile');

        $autofattura = (new SelfInvoiceModel())->forExpense((int) $esito['expense_id']);

        $this->assertNotNull($autofattura, 'autofattura collegata assente');
        $this->assertSame('TD17', $autofattura['doc_type']);
        $this->assertSame('2026-03-28', substr((string) $autofattura['doc_date'], 0, 10));
        $this->assertSame('1/AUT', $autofattura['original_number']);
        $this->assertSame('DE', $autofattura['supplier_country']);
        $this->assertSame(100.0, (float) $autofattura['taxable']);
        $this->assertSame(22.0, (float) $autofattura['tax_rate']);
        $this->assertSame(22.0, (float) $autofattura['tax']);
        $this->assertSame('2026-03-28', substr((string) $autofattura['sent_date'], 0, 10),
            'un TD17 importato è già passato dallo SdI: nasce segnata come inviata');

        // Registri: una sola riga d'acquisto (quella dell'autofattura, con la
        // sua imposta detraibile) e la stessa IVA a debito fra le vendite.
        $report    = new VatReport();
        $acquisti  = array_values(array_filter($report->purchases('2026-03-01', '2026-03-31'),
            static fn (array $riga): bool => (int) $riga['id'] === (int) $esito['expense_id']));
        $vendite   = array_values(array_filter($report->sales('2026-03-01', '2026-03-31'),
            static fn (array $riga): bool => ($riga['self'] ?? false) && (int) $riga['id'] === (int) $esito['expense_id']));

        $this->assertCount(1, $acquisti, 'la spesa non deve contare due volte: una volta sola, come autofattura');
        $this->assertSame(100.0, $acquisti[0]['taxable']);
        $this->assertSame(22.0, $acquisti[0]['tax']);
        $this->assertSame(22.0, $acquisti[0]['deductible']);

        $this->assertCount(1, $vendite, 'l\'imposta autoliquidata deve stare anche a debito');
        $this->assertSame(22.0, $vendite[0]['tax']);

        // Richiamare il servizio non raddoppia: è ciò che rende sicura la
        // migrazione di riallineamento sulle spese già presenti.
        $seconda = (new SelfInvoiceFromExpense())->createForExpense($spesa, (new FatturaXml())->parse($xml));

        $this->assertSame((int) $autofattura['self_invoice_id'], $seconda);
        $this->assertSame(1, $this->testDb->table('ip_self_invoices')
            ->where('expense_id', $esito['expense_id'])->countAllResults());
    }

    /**
     * Un acquisto del fornitore con Natura N6.x non porta imposta: l'app
     * prepara la bozza TD16 di integrazione al 22%, da trasmettere.
     */
    public function testAcquistoN6PreparaBozzaDiIntegrazione(): void
    {
        $xml = $this->documento('TD01', '77/2026', '50.00', '0.00', 'N6.6', '0.00', '09876543217', 'IT');

        $esito = $this->importa($xml);

        $this->assertTrue($esito['self_invoice_created'] ?? false, 'bozza di integrazione creata all\'import');

        $autofattura = (new SelfInvoiceModel())->forExpense((int) $esito['expense_id']);

        $this->assertNotNull($autofattura, 'bozza di integrazione assente');
        $this->assertSame('TD16', $autofattura['doc_type']);
        $this->assertSame('77/2026', $autofattura['original_number']);
        $this->assertSame(50.0, (float) $autofattura['taxable']);
        $this->assertSame(22.0, (float) $autofattura['tax_rate']);
        $this->assertSame(11.0, (float) $autofattura['tax']);
        $this->assertEmpty($autofattura['sent_date'], 'la TD16 nasce da trasmettere: non è stata inviata da nessuno SdI');

        $spesa = (array) $this->testDb->table('ip_expenses')->where('expense_id', $esito['expense_id'])->get()->getRowArray();
        $this->assertSame(0.0, (float) $spesa['expense_tax']);
        $this->assertSame(50.0, (float) $spesa['expense_total']);
    }

    /**
     * Forfettario e acquisto ordinario non hanno IVA autoliquidata: nessuna
     * autofattura collegata, come prima di questa correzione.
     */
    public function testForfettarioEOrdinariaNonCreanoAutofattura(): void
    {
        $forfettario = $this->importa($this->documento('TD01', '9/2026', '29.99', '0.00', 'N2.2', '0.00', '05556667771', 'IT'));
        $ordinaria   = $this->importa($this->documento('TD01', '10/2026', '100.00', '22.00', '', '22.00', '09876543217', 'IT'));

        $this->assertFalse($forfettario['self_invoice_created'] ?? true, 'il forfettario non ha IVA da autoliquidare');
        $this->assertFalse($ordinaria['self_invoice_created'] ?? true, 'l\'acquisto ordinario ha già la sua imposta in spesa');

        $this->assertNull((new SelfInvoiceModel())->forExpense((int) $forfettario['expense_id']));
        $this->assertNull((new SelfInvoiceModel())->forExpense((int) $ordinaria['expense_id']));

        $spesa = (array) $this->testDb->table('ip_expenses')->where('expense_id', $ordinaria['expense_id'])->get()->getRowArray();
        $this->assertSame(22.0, (float) $spesa['expense_tax'], 'l\'ordinaria conserva la sua imposta');
    }

    /** @return array<string, mixed> */
    private function importa(string $xml): array
    {
        $esito = (new PurchaseInvoiceImporter())->importDocument($xml, null, 'prova.xml');

        $this->assertNotNull($esito);
        $this->assertArrayNotHasKey('rejected', $esito, $esito['rejected'] ?? '');
        $this->assertArrayNotHasKey('error', $esito, $esito['error'] ?? '');
        $this->spese[] = (int) $esito['expense_id'];

        return $esito;
    }

    private function documento(string $tipo, string $numero, string $imponibile, string $imposta, string $natura, string $aliquota, string $fornitorePiva, string $fornitorePaese): string
    {
        $naturaRiga = $natura === '' ? '' : '<Natura>' . $natura . '</Natura>';

        $parte = static function (string $piva, string $nome, string $paese): string {
            return '<DatiAnagrafici><IdFiscaleIVA><IdPaese>' . $paese . '</IdPaese><IdCodice>' . $piva
                . '</IdCodice></IdFiscaleIVA><Anagrafica><Denominazione>' . $nome . '</Denominazione></Anagrafica></DatiAnagrafici>'
                . '<Sede><Indirizzo>Via Prova 1</Indirizzo><CAP>00100</CAP><Comune>Roma</Comune><Nazione>' . $paese . '</Nazione></Sede>';
        };

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<p:FatturaElettronica versione="FPR12" xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2">'
            . '<FatturaElettronicaHeader>'
            . '<CedentePrestatore>' . $parte($fornitorePiva, 'Fornitore Prova Srl', $fornitorePaese) . '</CedentePrestatore>'
            . '<CessionarioCommittente>' . $parte(self::AZIENDA, 'Azienda di Prova', 'IT') . '</CessionarioCommittente>'
            . '</FatturaElettronicaHeader>'
            . '<FatturaElettronicaBody><DatiGenerali><DatiGeneraliDocumento><TipoDocumento>' . $tipo . '</TipoDocumento>'
            . '<Divisa>EUR</Divisa><Data>2026-03-28</Data><Numero>' . $numero . '</Numero></DatiGeneraliDocumento></DatiGenerali>'
            . '<DatiBeniServizi><DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>Prestazione di prova</Descrizione>'
            . '<Quantita>1.00</Quantita><PrezzoUnitario>' . $imponibile . '</PrezzoUnitario><PrezzoTotale>' . $imponibile . '</PrezzoTotale>'
            . '<AliquotaIVA>' . $aliquota . '</AliquotaIVA>' . $naturaRiga . '</DettaglioLinee>'
            . '<DatiRiepilogo><AliquotaIVA>' . $aliquota . '</AliquotaIVA>' . $naturaRiga
            . '<ImponibileImporto>' . $imponibile . '</ImponibileImporto><Imposta>' . $imposta . '</Imposta></DatiRiepilogo>'
            . '</DatiBeniServizi></FatturaElettronicaBody></p:FatturaElettronica>';
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }

    private function restoreConnections(): void
    {
        config('Database')->tests = $this->originalTests;
        $this->resetConnections();
    }
}
