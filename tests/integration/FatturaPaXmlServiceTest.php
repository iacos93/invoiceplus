<?php

use App\Models\InvoiceAmountModel;
use App\Models\InvoiceModel;
use App\Models\ItemAmountModel;
use App\Models\ItemModel;
use App\Models\SettingModel;
use App\Services\FatturaPaXmlService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il tracciato di una fattura con ritenuta, cassa previdenziale, bollo e
 * riferimenti d'ordine, su dati di fantasia creati dal test.
 *
 * build() è stato diviso in metodi piccoli confrontando l'XML di cento
 * fatture prima e dopo (nessuna differenza): questo test lascia nel progetto
 * i punti che contano per lo SdI, così una modifica futura che sposta un
 * blocco si vede qui e non come scarto del Sistema di Interscambio. Gira in
 * una transazione chiusa con rollback; se la copia del database non c'è, si
 * salta.
 *
 * @internal
 */
final class FatturaPaXmlServiceTest extends CIUnitTestCase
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
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile');
        }

        $prop = (new ReflectionClass(SettingModel::class))->getProperty('settingsCache');
        $prop->setValue(null, null);

        $_SESSION['active_company_id'] = 1;
        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testFatturaConRitenutaCassaBolloEOrdine(): void
    {
        $id  = $this->creaFattura([
            'invoice_withholding_type'   => 'RT01',
            'invoice_withholding_rate'   => 20,
            'invoice_withholding_reason' => 'A',
            'invoice_fund_type'          => 'TC22',
            'invoice_fund_rate'          => 4,
            'invoice_stamp_mode'         => 'si',
            'invoice_stamp_amount'       => 2,
            'invoice_cig'                => 'B000000A01',
            'invoice_order_number'       => '1000001',
            'invoice_order_date'         => '2026-01-10',
        ]);
        $dom = $this->xmlDi($id);

        $this->assertSame('TD01', $this->testo($dom, 'TipoDocumento'));
        $this->assertSame('77', $this->testo($dom, 'Numero'));
        $this->assertSame('FPR12', $dom->documentElement->getAttribute('versione'));
        $this->assertSame('EUR', $this->testo($dom, 'Divisa'));

        // Due righe di articolo, nessuna riga di sconto.
        $this->assertSame(2, $dom->getElementsByTagNameNS('*', 'DettaglioLinee')->length);

        // I blocchi fiscali.
        $this->assertSame('RT01', $this->testo($dom, 'TipoRitenuta'));
        $this->assertSame('TC22', $this->testo($dom, 'TipoCassa'));
        $this->assertSame('SI', $this->testo($dom, 'BolloVirtuale'));
        $this->assertSame('2.00', $this->testo($dom, 'ImportoBollo'));
        $this->assertSame('B000000A01', $this->testo($dom, 'CodiceCIG'));
        $this->assertSame('1000001', $this->testo($dom, 'IdDocumento'));

        // Con una ritenuta lo SdI vuole ogni linea marcata (scarto 00411).
        foreach ($dom->getElementsByTagNameNS('*', 'DettaglioLinee') as $linea) {
            $this->assertSame('SI', $linea->getElementsByTagNameNS('*', 'Ritenuta')->item(0)->textContent);
        }

        // La cassa (4% di 150) entra nell'imponibile del riepilogo al 22%:
        // 156,00 di imponibile, 34,32 di IVA, 190,32 di totale documento.
        $this->assertSame('156.00', $this->testo($dom, 'ImponibileImporto'));
        $this->assertSame('34.32', $this->testo($dom, 'Imposta'));
        $this->assertSame('190.32', $this->testo($dom, 'ImportoTotaleDocumento'));
    }

    public function testLoSplitPaymentEMarcatoNelRiepilogo(): void
    {
        $dom = $this->xmlDi($this->creaFattura(['invoice_vat_exigibility' => 'S']));

        $this->assertSame('S', $this->testo($dom, 'EsigibilitaIVA'));
    }

    public function testLoScontoDiDocumentoDiventaUnaRigaPerAliquota(): void
    {
        $dom = $this->xmlDi($this->creaFattura(['invoice_discount_percent' => 10]));

        // Due articoli e una riga di sconto (TipoCessionePrestazione SC).
        $this->assertSame(3, $dom->getElementsByTagNameNS('*', 'DettaglioLinee')->length);
        $this->assertSame('SC', $this->testo($dom, 'TipoCessionePrestazione'));
        // Imponibile al netto del 10% di 150: 135,00.
        $this->assertSame('135.00', $this->testo($dom, 'ImponibileImporto'));
    }

    public function testLaFatturaCartaDelDocenteVaAlMinistero(): void
    {
        $dom = $this->xmlDi($this->creaFattura([
            'invoice_carta_docente' => true,
            'invoice_voucher_code'  => 'ABC123XYZ',
        ]));

        $this->assertSame('FPA12', $dom->documentElement->getAttribute('versione'));
        $this->assertSame('QGGT71', $this->testo($dom, 'CodiceDestinatario'));
    }

    /**
     * @param array<string, mixed> $campi colonne di ip_invoices da impostare
     */
    private function creaFattura(array $campi): int
    {
        $this->testDb->table('ip_clients')->insert([
            'client_name'          => 'Cliente di prova S.r.l.',
            'client_type'          => 'company',
            'client_vat_id'        => 'IT09876543210',
            'client_address_1'     => 'Via Roma 1',
            'client_zip'           => '20100',
            'client_city'          => 'Milano',
            'client_state'         => 'MI',
            'client_country'       => 'IT',
            'client_sdi_code'      => 'ABCDEFG',
            'client_date_created'  => date('Y-m-d H:i:s'),
            'client_date_modified' => date('Y-m-d H:i:s'),
            'company_id'           => 1,
        ]);
        $clientId = (int) $this->testDb->insertID();

        $gruppo = (int) $this->testDb->query('SELECT MIN(invoice_group_id) AS id FROM ip_invoice_groups')->getRow()->id;
        $id     = (int) (new InvoiceModel())->create([
            'company_id'           => 1,
            'client_id'            => $clientId,
            'invoice_group_id'     => $gruppo,
            'invoice_number'       => '77',
            'invoice_date_created' => '2026-03-15',
            'invoice_status_id'    => 2,
        ], false);

        $aliquota = (int) $this->testDb->query('SELECT tax_rate_id AS id FROM ip_tax_rates WHERE tax_rate_percent = 22 ORDER BY tax_rate_id LIMIT 1')->getRow()->id;

        foreach ([['Consulenza', 100], ['Materiale', 50]] as $ordine => [$nome, $prezzo]) {
            $riga = (int) (new ItemModel())->insert([
                'invoice_id'       => $id,
                'item_name'        => $nome,
                'item_quantity'    => 1,
                'item_price'       => $prezzo,
                'item_tax_rate_id' => $aliquota,
                'item_order'       => $ordine + 1,
            ], true);
            (new ItemAmountModel())->calculate($riga);
        }

        $this->testDb->table('ip_invoices')->where('invoice_id', $id)->update($campi);
        (new InvoiceAmountModel())->calculate($id);

        return $id;
    }

    private function xmlDi(int $id): DOMDocument
    {
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML((new FatturaPaXmlService())->build($id)['xml']));

        return $dom;
    }

    private function testo(DOMDocument $dom, string $tag): string
    {
        $nodo = $dom->getElementsByTagNameNS('*', $tag)->item(0);
        $this->assertNotNull($nodo, "Manca <$tag> nel tracciato");

        return trim($nodo->textContent);
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Chiuse prima di dimenticarle: su MariaDB le connessioni aperte
        // esaurirebbero max_connections negli ultimi test della suite.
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
