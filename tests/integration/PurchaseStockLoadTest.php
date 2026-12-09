<?php

use App\Libraries\PurchaseInvoiceImporter;
use App\Services\PurchaseStockLoader;
use App\Services\StockPendingSync;
use App\Services\StockReceiving;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Carico automatico dagli acquisti sul database vero: la prima fattura di un
 * fornitore non carica nulla, dopo l'abbinamento la successiva si carica da
 * sola all'import, e una riga caricata non si carica una seconda volta.
 *
 * Transazione chiusa con rollback; dati fittizi.
 *
 * @internal
 */
final class PurchaseStockLoadTest extends CIUnitTestCase
{
    private const DB_COPY  = 'invoiceplane_posttest';
    private const AZIENDA  = '01234567890';
    private const FORNITORE = '09876543217';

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
            $this->testDb->query('SELECT expense_line FROM ip_stock_movements LIMIT 1');
            $this->testDb->query('SELECT factor FROM ip_supplier_product_links LIMIT 1');
            $this->testDb->query('SELECT expense_stock_pending FROM ip_expenses LIMIT 1');
            $this->testDb->query('SELECT product_low_since FROM ip_products LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non aggiornata: ' . $config->tests['database']);
        }

        helper(['ip_helpers', 'setting']);
        $this->testDb->transBegin();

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
     * Il «Non caricare» vale per tutto il fornitore: la fattura successiva con
     * la stessa riga non deve restare nell'elenco da caricare con una riga già
     * scartata, altrimenti il pulsante non ha più nulla da scartare.
     */
    public function testNonCaricareAggiornaLaFatturaDelloStessoFornitore(): void
    {
        $prima   = $this->importa('ACQ-20');
        $seconda = $this->importa('ACQ-21');
        $this->assertSame(1, $this->pendenti($seconda['expense_id']));

        $spesa = (array) $this->testDb->table('ip_expenses')->where('expense_id', $prima['expense_id'])->get()->getRowArray();
        $righe = (new \App\Libraries\FatturaXml())->parseIssued($this->xml('ACQ-20'))['lines'];
        $this->assertSame(1, (new PurchaseStockLoader())->dismissUnknown($spesa, $righe));

        $this->assertSame(0, $this->pendenti($seconda['expense_id']), 'la seconda fattura non resta da caricare con una riga già scartata');
    }

    public function testLaSecondaFatturaDelFornitoreSiCaricaDaSola(): void
    {
        $prima = $this->importa('ACQ-1');
        $this->assertSame(0, $prima['stock_loaded'], 'senza abbinamenti non si carica nulla');
        $this->assertSame(1, $this->pendenti($prima['expense_id']), 'la riga nuova resta segnalata, non ferma in silenzio');

        $spesa = (array) $this->testDb->table('ip_expenses')->where('expense_id', $prima['expense_id'])->get()->getRowArray();
        $this->testDb->table('ip_products')->insert([
            'product_name' => 'Toner di prova', 'product_price' => 0, 'company_id' => $_SESSION['active_company_id'],
        ]);
        $prodotto = (int) $this->testDb->insertID();

        $chiave = StockReceiving::lineKey(['codes' => ['SKU' => 'TN-1']]);
        (new PurchaseStockLoader())->remember($spesa, $chiave, $prodotto, 12.0);

        $seconda = $this->importa('ACQ-2');
        $this->assertSame(1, $seconda['stock_loaded']);

        $carichi = $this->testDb->table('ip_stock_movements')->where('expense_id', $seconda['expense_id'])->get()->getResultArray();
        $this->assertCount(1, $carichi, 'lo sconto non è merce');
        $this->assertSame($prodotto, (int) $carichi[0]['product_id']);
        $this->assertEqualsWithDelta(60.0, (float) $carichi[0]['quantity'], 0.0001, '5 confezioni da 12');
        $this->assertSame(0, $this->pendenti($seconda['expense_id']));
        $this->assertSame(0, (int) $carichi[0]['expense_line']);

        $righe = (new \App\Libraries\FatturaXml())->parseIssued($this->xml('ACQ-2'))['lines'];
        $spesa2 = (array) $this->testDb->table('ip_expenses')->where('expense_id', $seconda['expense_id'])->get()->getRowArray();
        $this->assertSame(0, (new PurchaseStockLoader())->autoLoad($spesa2, $righe), 'una riga caricata non si ricarica');
    }

    public function testNonCaricareSpegneLaSegnalazione(): void
    {
        $prima = $this->importa('ACQ-3');
        $spesa = (array) $this->testDb->table('ip_expenses')->where('expense_id', $prima['expense_id'])->get()->getRowArray();
        $righe = (new \App\Libraries\FatturaXml())->parseIssued($this->xml('ACQ-3'))['lines'];

        $loader = new PurchaseStockLoader();
        $loader->remember($spesa, StockReceiving::lineKey($righe[0]), 0);
        $loader->refreshPending($spesa, $righe);
        $this->assertSame(0, $this->pendenti($prima['expense_id']));

        $seconda = $this->importa('ACQ-4');
        $this->assertSame(0, $seconda['stock_loaded']);
        $this->assertSame(0, $this->pendenti($seconda['expense_id']), 'la riga segnata non si ripropone sulla fattura dopo');
    }

    public function testNonCaricareSullaFatturaIntera(): void
    {
        $prima = $this->importa('ACQ-7');
        $spesa = (array) $this->testDb->table('ip_expenses')->where('expense_id', $prima['expense_id'])->get()->getRowArray();
        $righe = (new \App\Libraries\FatturaXml())->parseIssued($this->xml('ACQ-7'))['lines'];
        $this->assertSame(1, $this->pendenti($prima['expense_id']));

        $this->assertSame(1, (new PurchaseStockLoader())->dismissUnknown($spesa, $righe));
        $this->assertSame(0, $this->pendenti($prima['expense_id']), 'la fattura esce dall\'elenco');
        $this->assertSame(0, $this->testDb->table('ip_stock_movements')->where('expense_id', $prima['expense_id'])->countAllResults(), 'non carica nulla');
        $this->assertSame(0, (new PurchaseStockLoader())->dismissUnknown($spesa, $righe), 'il secondo giro non trova più righe');

        $seconda = $this->importa('ACQ-8');
        $this->assertSame(0, $this->pendenti($seconda['expense_id']), 'la riga scartata non si ripropone sulla fattura dopo');
    }

    public function testLaNotaDiCreditoScaricaLaMerceResa(): void
    {
        $fattura = $this->importa('ACQ-5');
        $spesa   = (array) $this->testDb->table('ip_expenses')->where('expense_id', $fattura['expense_id'])->get()->getRowArray();
        $this->testDb->table('ip_products')->insert([
            'product_name' => 'Toner di prova', 'product_price' => 0, 'company_id' => $_SESSION['active_company_id'],
        ]);
        $prodotto = (int) $this->testDb->insertID();
        (new PurchaseStockLoader())->remember($spesa, StockReceiving::lineKey(['codes' => ['SKU' => 'TN-1']]), $prodotto, 12.0);

        $nota = $this->importa('NC-1', 'TD04');
        $this->assertSame(1, $nota['stock_loaded']);

        $mov = $this->testDb->table('ip_stock_movements')->where('expense_id', $nota['expense_id'])->get()->getRowArray();
        $this->assertSame('scarico', $mov['movement_type']);
        $this->assertEqualsWithDelta(-60.0, (float) $mov['quantity'], 0.0001, '5 confezioni da 12 tornano al fornitore');
    }

    public function testIlConteggioDelleSpeseGiaSalvateSiRiallinea(): void
    {
        $importata = $this->importa('ACQ-6');
        $id        = (int) $importata['expense_id'];

        // Il conteggio scritto all'import è quello di prima delle regole
        // nuove: sommava anche il riferimento al DDT, che non è merce.
        $this->testDb->table('ip_expenses')->where('expense_id', $id)->update(['expense_stock_pending' => 2]);
        $this->assertSame(2, $this->pendenti($id));

        $stats = (new StockPendingSync())->run();

        $this->assertSame(1, $this->pendenti($id), 'resta la sola riga di merce');
        $this->assertGreaterThanOrEqual(1, $stats['changed']);
        $this->assertSame(0, (new StockPendingSync())->run()['changed'], 'il secondo giro non cambia niente');
    }

    public function testScortaMinimaAvvisaUnaVoltaPerDiscesa(): void
    {
        $azienda = $_SESSION['active_company_id'];
        $this->testDb->table('ip_products')->insert([
            'product_name' => 'Carta di prova', 'product_price' => 0, 'company_id' => $azienda, 'product_min_stock' => 5,
        ]);
        $prodotto = (int) $this->testDb->insertID();
        $carico   = fn(float $q) => $this->testDb->table('ip_stock_movements')->insert([
            'company_id' => $azienda, 'product_id' => $prodotto, 'movement_date' => '2026-12-01',
            'movement_type' => $q > 0 ? 'carico' : 'scarico', 'quantity' => $q,
        ]);
        $alert = new \App\Services\StockAlert();

        $carico(3);
        $this->assertSame([$prodotto], array_map('intval', array_column($alert->refresh()['new'], 'product_id')));
        $this->assertSame(1, \App\Services\StockAlert::count());
        $this->assertSame([], $alert->refresh()['new'], 'resta sotto: nessun secondo avviso');

        $carico(10);
        $this->assertSame([$prodotto], $alert->refresh()['recovered']);
        $this->assertSame(0, \App\Services\StockAlert::count());
    }

    private function pendenti(int $expenseId): ?int
    {
        $v = $this->testDb->table('ip_expenses')->select('expense_stock_pending')->where('expense_id', $expenseId)->get()->getRow()->expense_stock_pending;

        return $v === null ? null : (int) $v;
    }

    /** @return array<string, mixed> */
    private function importa(string $numero, string $tipo = 'TD01'): array
    {
        $esito = (new PurchaseInvoiceImporter())->importDocument($this->xml($numero, $tipo), null, $numero . '.xml');

        $this->assertNotNull($esito);
        $this->assertArrayNotHasKey('rejected', $esito, $esito['rejected'] ?? '');
        $this->assertArrayNotHasKey('error', $esito, $esito['error'] ?? '');
        $this->spese[] = (int) $esito['expense_id'];

        return $esito;
    }

    private function xml(string $numero, string $tipo = 'TD01'): string
    {
        $anagrafica = static fn (string $partita, string $nome): string => '<DatiAnagrafici><IdFiscaleIVA>'
            . '<IdPaese>IT</IdPaese><IdCodice>' . $partita . '</IdCodice></IdFiscaleIVA>'
            . '<Anagrafica><Denominazione>' . $nome . '</Denominazione></Anagrafica></DatiAnagrafici>'
            . '<Sede><Indirizzo>Via Prova 1</Indirizzo><CAP>00100</CAP><Comune>Roma</Comune><Nazione>IT</Nazione></Sede>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<p:FatturaElettronica versione="FPR12" xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2">'
            . '<FatturaElettronicaHeader>'
            . '<CedentePrestatore>' . $anagrafica(self::FORNITORE, 'Fornitore Magazzino Esempio') . '</CedentePrestatore>'
            . '<CessionarioCommittente>' . $anagrafica(self::AZIENDA, 'Azienda di prova') . '</CessionarioCommittente>'
            . '</FatturaElettronicaHeader>'
            . '<FatturaElettronicaBody><DatiGenerali><DatiGeneraliDocumento><TipoDocumento>' . $tipo . '</TipoDocumento>'
            . '<Divisa>EUR</Divisa><Data>2026-11-10</Data><Numero>' . $numero . '</Numero>'
            . '<ImportoTotaleDocumento>48.80</ImportoTotaleDocumento></DatiGeneraliDocumento></DatiGenerali>'
            . '<DatiBeniServizi>'
            . '<DettaglioLinee><NumeroLinea>1</NumeroLinea><CodiceArticolo><CodiceTipo>SKU</CodiceTipo><CodiceValore>TN-1</CodiceValore></CodiceArticolo>'
            . '<Descrizione>Toner nero</Descrizione><Quantita>5.00</Quantita><PrezzoUnitario>10.00</PrezzoUnitario><PrezzoTotale>50.00</PrezzoTotale><AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee>'
            . '<DettaglioLinee><NumeroLinea>2</NumeroLinea><TipoCessionePrestazione>SC</TipoCessionePrestazione>'
            . '<Descrizione>Sconto</Descrizione><Quantita>1.00</Quantita><PrezzoUnitario>-10.00</PrezzoUnitario><PrezzoTotale>-10.00</PrezzoTotale><AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee>'
            // Riferimento a un altro documento: importo zero, nessuna Quantita.
            . '<DettaglioLinee><NumeroLinea>3</NumeroLinea>'
            . '<Descrizione>** Rif. Doc. di trasporto 439 del 30/01/2026</Descrizione>'
            . '<PrezzoUnitario>0.00</PrezzoUnitario><PrezzoTotale>0.00</PrezzoTotale><AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee>'
            . '<DatiRiepilogo><AliquotaIVA>22.00</AliquotaIVA><ImponibileImporto>40.00</ImponibileImporto><Imposta>8.80</Imposta></DatiRiepilogo>'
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
