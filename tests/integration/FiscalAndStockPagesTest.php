<?php

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * Magazzino, bonifici, autofatture, proforma e IVA: dal POST alla riga e di
 * nuovo alla pagina, passando dai filtri veri. Ogni prova gira in una
 * transazione chiusa con rollback.
 *
 * @internal
 */
final class FiscalAndStockPagesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $utente = 1;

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
            $this->testDb->query('SELECT 1 FROM ip_units LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $row          = $this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow();
        $this->utente = (int) ($row->user_id ?? 1);

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        // La connessione si chiude qui e non si lascia al garbage collector:
        // ogni prova ne apre una nuova, e su MariaDB il contatore delle
        // connessioni aperte resta alto finché gli oggetti non vengono
        // liberati. Con le altre prove del file la suite intera arrivava a
        // «Too many connections», e i test che venivano dopo — fornitori,
        // stato del sistema, anno — si saltavano da soli: in CI un salto vale
        // come un guasto, quindi il rosso finiva su prove che non c'entravano.
        if ($this->testDb !== null) {
            $this->testDb->close();
            $this->testDb = null;
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testIlMagazzinoRegistraUnInventario(): void
    {
        $this->testDb->table('ip_products')->insert([
            'company_id' => 1, 'product_name' => 'Collaudo Merce', 'product_price' => 10, 'purchase_price' => 4,
        ]);
        $id = (int) $this->testDb->insertID();

        $response = $this->inviaConToken('/stock/save', [
            'product_id' => $id, 'movement_type' => 'inventario', 'movement_date' => date_from_mysql(date('Y-m-d')),
            'quantity' => '7', 'movement_note' => '',
        ], '/stock');

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertStringContainsString('Collaudo Merce', $this->pagina('/stock'));
        $this->assertStringContainsString('Collaudo Merce', $this->pagina('/stock/view/' . $id));
    }

    public function testUnaSpesaFinisceInDistintaEInAutofattura(): void
    {
        $this->testDb->table('ip_suppliers')->insert([
            'company_id' => 1, 'supplier_name' => 'Collaudo Vendor', 'supplier_country' => 'IE',
            'supplier_iban' => 'IT60X0542811101000000123456', 'supplier_vat_id' => 'IE1234567AB',
            'supplier_address_1' => '1 Main Street', 'supplier_city' => 'Dublin',
        ]);
        $supplier = (int) $this->testDb->insertID();
        $this->testDb->table('ip_expenses')->insert([
            'company_id' => 1, 'supplier_id' => $supplier, 'supplier_name' => 'Collaudo Vendor',
            'expense_date' => '2031-03-05', 'expense_number' => 'COLL-1', 'expense_amount' => 100,
            'expense_tax' => 0, 'expense_total' => 100, 'expense_paid' => 0, 'expense_note' => 'Servizi',
        ]);
        $expense = (int) $this->testDb->insertID();

        $this->assertStringContainsString('IT60X0542811101000000123456', $this->pagina('/sepa'));

        $url      = '/self_invoices/form/' . $expense;
        $response = $this->inviaConToken($url, [
            'doc_type' => 'TD17', 'doc_date' => date_from_mysql('2031-03-31'), 'original_number' => 'COLL-1',
            'original_date' => date_from_mysql('2031-03-05'), 'supplier_name' => 'Collaudo Vendor',
            'supplier_vat' => 'IE1234567AB', 'supplier_country' => 'IE', 'supplier_address' => '1 Main Street',
            'supplier_zip' => '', 'supplier_city' => 'Dublin', 'supplier_state' => '',
            'description' => 'Servizi', 'taxable' => '100', 'tax_rate' => '22', 'natura' => '',
        ], $url);

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertStringContainsString('AF-1/2031', $this->pagina($url));
        $this->assertStringContainsString('AF-1/2031', $this->pagina('/vat/register/sales?year=2031'));
        $this->assertStringContainsString('AF-1/2031', $this->pagina('/vat/register/purchases?year=2031'));

        // Debito e credito si compensano: nel periodo non resta nulla da versare.
        $_SESSION['active_company_id'] = 1;
        $march = (new \App\Libraries\VatReport())->settlement(2031, 'mensile', 0)[2];
        $this->assertEqualsWithDelta(22.0, $march['debit'], 0.001);
        $this->assertEqualsWithDelta(22.0, $march['credit'], 0.001);
    }

    public function testLaProformaHaUnNumeroStabile(): void
    {
        $model = new \App\Models\QuoteModel();
        $row   = $this->testDb->query('SELECT quote_id FROM ip_quotes WHERE company_id = 1 ORDER BY quote_id DESC LIMIT 1')->getRow();
        $this->assertNotNull($row, 'Serve un preventivo nella copia');

        $quote = $model->getByIdScoped((int) $row->quote_id);
        $first = $model->assignProforma($quote);
        $again = $model->assignProforma($model->getByIdScoped((int) $row->quote_id));

        $this->assertMatchesRegularExpression('#^PF-\d+/\d{4}$#', $first['number']);
        $this->assertSame($first['number'], $again['number']);
    }

    public function testLePagineDeiRiepiloghiSiAprono(): void
    {
        foreach (['/stamp_duty', '/vat', '/vat/register/sales', '/calendar'] as $url) {
            $response = $this->withSession($this->sessione())->get($url);

            $this->assertSame(200, $response->response()->getStatusCode(), $url);
        }
    }

    public function testLaLiquidazioneIvaChiudeConLaRigaDeiTotali(): void
    {
        $html = (string) $this->withSession($this->sessione())->get('/vat?year=2026')->response()->getBody();

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $tabella = null;
        foreach ($dom->getElementsByTagName('table') as $table) {
            if ($table->getElementsByTagName('tfoot')->length > 0) {
                $tabella = $table;
                break;
            }
        }

        $this->assertNotNull($tabella, 'Manca la riga dei totali sotto la liquidazione');

        $celle = static function (\DOMElement $tr): array {
            $out = [];
            foreach ($tr->childNodes as $nodo) {
                if ($nodo instanceof \DOMElement) {
                    $out[] = trim($nodo->textContent);
                }
            }

            return $out;
        };

        $righe = $tabella->getElementsByTagName('tbody')->item(0)->getElementsByTagName('tr');
        $piede = $celle($tabella->getElementsByTagName('tfoot')->item(0)->getElementsByTagName('tr')->item(0));

        $dec = (string) get_setting('decimal_point', ',');
        $tho = (string) get_setting('thousands_separator', '.');
        $importo = static fn (string $t): float => (float) str_replace([$tho, $dec, ' ', "\u{00A0}"], ['', '.', '', ''], $t);

        $this->assertStringContainsString('Totale 2026', $piede[0]);

        $somme = [1 => 0.0, 2 => 0.0, 4 => 0.0];
        $creditoFinale = 0.0;

        foreach ($righe as $tr) {
            $valori = $celle($tr);
            if (count($valori) < 8) {
                continue;
            }

            foreach (array_keys($somme) as $colonna) {
                $somme[$colonna] += $importo($valori[$colonna]);
            }
            $creditoFinale = $importo($valori[5]);
        }

        // Il piede somma le stesse colonne del registro, e il credito è quello
        // che resta a dicembre (l'ultimo periodo), non la somma dei riporti.
        foreach ($somme as $colonna => $atteso) {
            $this->assertEqualsWithDelta($atteso, $importo($piede[$colonna]), 0.01, "Colonna {$colonna}");
        }
        $this->assertEqualsWithDelta($creditoFinale, $importo($piede[5]), 0.01);
    }

    public function testLaLiquidazioneIvaMostraLaQuotaVersataDaEnti(): void
    {
        // La copia non ha fatture ad enti con IVA: quella in esigibilità «S»
        // dell'anno fittizio 2037 si crea qui, e si annulla alla fine.
        $this->testDb->transBegin();

        try {
            $this->testDb->table('ip_clients')->insert([
                'client_name'          => 'Ente di prova',
                'client_type'          => 'company',
                'client_split_payment' => 'no',
                'client_country'       => 'IT',
                'client_date_created'  => date('Y-m-d H:i:s'),
                'client_date_modified' => date('Y-m-d H:i:s'),
                'company_id'           => 1,
            ]);
            $cliente = (int) $this->testDb->insertID();

            $gruppo   = (int) $this->testDb->query('SELECT MIN(invoice_group_id) AS id FROM ip_invoice_groups')->getRow()->id;
            $aliquota = (int) $this->testDb->query('SELECT tax_rate_id AS id FROM ip_tax_rates WHERE tax_rate_percent = 22 ORDER BY tax_rate_id LIMIT 1')->getRow()->id;

            $fattura = (int) (new \App\Models\InvoiceModel())->create([
                'company_id'               => 1,
                'client_id'                => $cliente,
                'invoice_group_id'         => $gruppo,
                'invoice_number'           => 'ENTI-1',
                'invoice_date_created'     => '2037-03-10',
                'invoice_date_due'         => '2037-04-10',
                'invoice_status_id'        => 2,
                'invoice_vat_exigibility'  => 'S',
            ], false);

            $riga = (int) (new \App\Models\ItemModel())->insert([
                'invoice_id'       => $fattura,
                'item_name'        => 'Consulenza',
                'item_quantity'    => 1,
                'item_price'       => 100,
                'item_tax_rate_id' => $aliquota,
                'item_order'       => 1,
            ], true);

            (new \App\Models\ItemAmountModel())->calculate($riga);
            (new \App\Models\InvoiceAmountModel())->calculate($fattura);

            $html = (string) $this->withSession($this->sessione())->get('/vat?year=2037')->response()->getBody();

            // L'IVA in scissione non entra nel debito, ma la pagina la dichiara
            // nella striscia dei totali con lo stesso importo della card in
            // Bacheca, e il perché nel tooltip dell'etichetta.
            $this->assertSame(1, preg_match('~ip-summary-label" title="([^"]*)">IVA versata da enti</span>\s*<span class="ip-summary-value">(.*?)</span>~s', $html, $nota));
            $this->assertSame(format_currency(22.0), trim($nota[2]));
            $this->assertStringContainsString('pubblica amministrazione', html_entity_decode($nota[1], ENT_QUOTES | ENT_HTML5));
        } finally {
            $this->testDb->transRollback();
        }
    }

    public function testIlModuloF24SeparaIDocumentiDaiDatiDellaDelega(): void
    {
        $html = (string) $this->withSession($this->sessione())->get('/f24/form')->response()->getBody();

        // Modello e quietanza stanno affiancati in una sezione loro: nella
        // griglia dei campi la quietanza restava da sola, mezza riga sotto il
        // modello, con una cella vuota accanto.
        $this->assertSame(1, preg_match('~id="f24-documents".*?name="f24_file".*?name="f24_receipt_file".*?</section>~s', $html));

        // La delega si compila in tre passi: dati, documenti, tributi.
        $this->assertStringContainsString('<span class="ip-doc-step">3</span>', $html);

        // La testata dice che si sta creando una delega nuova e porta il
        // totale accanto a Salva: senza righe non c'è ancora un importo.
        $this->assertStringContainsString('<h1 class="headerbar-title">Nuovo F24</h1>', $html);
        $this->assertStringContainsString('data-f24-total-mirror>—</span>', $html);

        // Sotto la tabella arriva il controllo del credito 6099: i numeri
        // vengono dal servizio, la vista li mostra e basta.
        $this->assertStringContainsString('data-f24-credit', $html);
        $this->assertSame(1, preg_match('~Credito IVA \d{4}~u', $html));
    }

    public function testIlModuloF24PermetteDiAggiungereOgniSezioneAMano(): void
    {
        $html = (string) $this->withSession($this->sessione())->get('/f24/form')->response()->getBody();

        // Prima un blocco nuovo nasceva solo dalla quietanza letta: a mano si
        // scriveva soltanto nell'Erario, e un contributo INPS o l'IMU si
        // salvavano come tributi erariali.
        $this->assertStringContainsString('data-f24-add-section', $html);
        foreach (\App\Services\F24Lines::SECTIONS as $sezione) {
            $this->assertStringContainsString('data-f24-section-add="' . $sezione . '"', $html, 'Manca la sezione ' . $sezione);
        }
        $this->assertStringContainsString('>IMU e altri tributi locali</button>', $html);
    }

    public function testIlPieDellElencoF24NonMostraZeroSenzaRigheTributi(): void
    {
        // Nessuna delega con righe tributi (dentro la transazione del test):
        // debito e credito del piè restano il tratto delle celle, non 0,00 €.
        $this->testDb->table('ip_f24_lines')->where('f24_id >', 0)->delete();
        $this->testDb->table('ip_f24')->insert([
            'company_id' => 1, 'f24_due_date' => date('Y-m-d', strtotime('+20 days')), 'f24_amount' => 50.00, 'f24_period' => 'Collaudo piè',
        ]);

        $html = (string) $this->withSession($this->sessione())->get('/f24')->response()->getBody();

        $this->assertSame(1, preg_match('~<tfoot.*?</tfoot>~s', $html, $piede));
        // Le celle di debito e credito della riga «Totale» (la prima del piè).
        $this->assertSame(1, preg_match('~data-label="A&#x20;debito">(.*?)</td>\s*<td[^>]*data-label="A&#x20;credito">(.*?)</td>~s', $piede[0], $celle));
        $this->assertSame('<span class="text-muted">—</span>', $celle[1]);
        $this->assertSame('<span class="text-muted">—</span>', $celle[2]);
    }

    public function testLaPrimaNotaHaContoETipoComeMenuDellaTestata(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto collaudo', 'company_id' => 1]);
        $idConto = (int) $this->testDb->insertID();

        $html = (string) $this->withSession($this->sessione())->get('/prima_nota?account=all')->response()->getBody();

        // Conto e tipo di movimento sono i menu dei filtri delle altre liste:
        // prima una tendina che si inviava da sola e una striscia di pulsanti.
        $this->assertStringNotContainsString('id="pn_account"', $html);
        $inizio  = strpos($html, 'card-header ip-table-card-header');
        $fine    = strpos($html, 'class="ip-audit-filters"');
        $this->assertNotFalse($inizio);
        $this->assertNotFalse($fine);
        $testata = html_entity_decode(substr($html, $inizio, $fine - $inizio), ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('ip-filter-select', $testata);
        $this->assertStringContainsString('account=' . $idConto, $testata);
        $this->assertStringContainsString('movement=out', $testata);
        // Il periodo si applica con «Applica»: «Filtra» è già il pulsante che
        // sul telefono apre i menu della testata.
        $this->assertStringContainsString('Applica</button>', $html);
    }

    public function testLaTestataDelF24DiceQualeDelegaEQuantoVale(): void
    {
        $this->testDb->table('ip_f24')->insert([
            'company_id'   => 1,
            'f24_due_date' => '2036-06-30',
            'f24_amount'   => 1234.56,
            'f24_period'   => '06/2036',
        ]);

        $html = (string) $this->withSession($this->sessione())
            ->get('/f24/form/' . (int) $this->testDb->insertID())->response()->getBody();

        // «F24» da solo non distingueva una delega dall'altra, e il totale
        // stava solo nel campo in mezzo ai dati: scorrendo ai tributi non si
        // sapeva più quanto valeva quella che si stava guardando.
        $this->assertStringContainsString('<h1 class="headerbar-title">F24 del 30/06/2036</h1>', $html);
        $this->assertStringContainsString('data-f24-total-mirror>' . format_currency(1234.56) . '</span>', $html);
    }

    public function testLElencoF24DistingueLeScaduteDalleDaPagare(): void
    {
        $this->testDb->table('ip_f24')->insertBatch([
            ['company_id' => 1, 'f24_due_date' => date('Y-m-d', strtotime('-40 days')), 'f24_amount' => 111.11, 'f24_period' => 'Collaudo scaduta'],
            ['company_id' => 1, 'f24_due_date' => date('Y-m-d', strtotime('+30 days')), 'f24_amount' => 222.22, 'f24_period' => 'Collaudo futura'],
        ]);

        $html = (string) $this->withSession($this->sessione())->get('/f24')->response()->getBody();

        // La scaduta dice da quanti giorni è in ritardo; la futura resta un
        // semplice «Da pagare». Il riepilogo accanto al saldo le conta.
        $this->assertStringContainsString('giorni di ritardo', $html);
        $this->assertSame(1, preg_match('/\d+ scadut[ae]/u', $html));
        $this->assertStringContainsString('Collaudo futura', $html);
    }

    /**
     * Nell'elenco, modello e quietanza hanno ognuno i suoi due comandi:
     * scaricare e aprire nel browser sono azioni indipendenti, e in un
     * .btn-group gli angoli in comune le facevano sembrare le parti di un solo
     * comando segmentato. Il difetto non si vede finché la delega non ha
     * documenti allegati: le prove qui sopra guardano righe senza.
     */
    public function testLElencoF24SeparaIComandiDiOgniDocumento(): void
    {
        $this->testDb->table('ip_f24')->insert([
            'company_id'       => 1,
            'f24_due_date'     => date('Y-m-d', strtotime('+30 days')),
            'f24_amount'       => 333.33,
            'f24_period'       => 'Collaudo documenti',
            'f24_file'         => 'modello.pdf',
            'f24_receipt_file' => 'quietanza.pdf',
        ]);
        $idF24 = (int) $this->testDb->insertID();

        $html = (string) $this->withSession($this->sessione())->get('/f24')->response()->getBody();

        $this->assertStringNotContainsString('btn-group btn-group-sm" role="group"', $html, 'I comandi del documento sono ancora uniti in un gruppo');
        $this->assertStringContainsString('class="ip-doc-actions"', $html, 'I comandi del documento non stanno in fila come comandi affiancati');
        // Due documenti, due comandi ciascuno: scarico e apertura.
        $this->assertSame(4, substr_count($html, 'btn btn-sm btn-secondary ip-doc-icon'));
        $this->assertStringContainsString(site_url('f24/download/' . $idF24), $html);
        $this->assertStringContainsString(site_url('f24/view/' . $idF24), $html);
        $this->assertStringContainsString(site_url('f24/receipt/' . $idF24), $html);
        $this->assertStringContainsString(site_url('f24/receipt/view/' . $idF24), $html);
    }

    public function testLaNotaDelRiportoMostraIlCreditoDellAnnoPrima(): void
    {
        // Il ciclo della tabella usa una sua $carried (il riporto di ogni
        // mese): quando la vista la riceveva con lo stesso nome, la nota
        // mostrava il riporto di dicembre al posto del credito di fine anno.
        $this->testDb->transBegin();

        try {
            (new SettingModel())->setSettings([
                'vat_periodicity_c1'      => 'monthly',
                'vat_credit_2035_c1'      => '0',
                'vat_credit_2036_c1'      => '1500',
                'vat_credit_used_2037_c1' => '400',
            ]);
            (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

            $html = html_entity_decode(
                (string) $this->withSession($this->sessione())->get('/vat?year=2037')->response()->getBody(),
                ENT_QUOTES | ENT_HTML5
            );

            // format_currency() separa il simbolo con uno spazio non
            // separabile: si normalizzano gli spazi da entrambe le parti.
            $spazi = static fn (string $t): string => (string) preg_replace('/\s+/u', ' ', $t);

            $this->assertStringContainsString(
                $spazi('cioè ' . format_currency(1500.0) . ' con cui chiude il 2036 meno ' . format_currency(400.0)),
                $spazi($html)
            );
        } finally {
            $this->testDb->transRollback();
        }
    }

    public function testUnClienteConDocumentiNonSiElimina(): void
    {
        $row = $this->testDb->query('SELECT client_id FROM ip_invoices WHERE company_id = 1 ORDER BY invoice_id DESC LIMIT 1')->getRow();
        $id  = (int) $row->client_id;

        $response = $this->inviaConToken('/clients/delete/' . $id, [], '/clients/view/' . $id);

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertSame(1, $this->testDb->table('ip_clients')->where('client_id', $id)->countAllResults());
    }

    public function testIlDdtScaricaIlMagazzinoFinchéNonEFatturato(): void
    {
        $this->testDb->table('ip_products')->insert(['company_id' => 1, 'product_name' => 'Collaudo DDT', 'product_price' => 1]);
        $product = (int) $this->testDb->insertID();
        $client  = (int) $this->testDb->query('SELECT client_id FROM ip_invoices WHERE company_id = 1 LIMIT 1')->getRow()->client_id;
        $this->testDb->table('ip_delivery_notes')->insert([
            'company_id' => 1, 'client_id' => $client, 'delivery_note_date' => '2031-04-02', 'transport_reason' => 'Vendita',
        ]);
        $note = (int) $this->testDb->insertID();

        $_SESSION['active_company_id'] = 1;
        (new \App\Models\DeliveryNoteItemModel())->replaceItems($note, [
            ['item_name' => 'Collaudo DDT', 'item_quantity' => '3', 'item_product_id' => (string) $product],
        ]);

        $model = new \App\Models\StockMovementModel();
        $this->assertSame([3.0], array_column($model->sales([$product])[$product] ?? [], 'quantity'));

        $this->testDb->table('ip_delivery_notes')->where('delivery_note_id', $note)->update(['transport_reason' => 'Trasferimento interno']);
        $this->assertSame([], $model->sales([$product]));
    }

    public function testCaricoDaUnaSpesaEPagineNuove(): void
    {
        $this->testDb->table('ip_products')->insert(['company_id' => 1, 'product_name' => 'Collaudo Carico', 'product_price' => 1]);
        $product = (int) $this->testDb->insertID();
        $this->testDb->table('ip_expenses')->insert([
            'company_id' => 1, 'supplier_name' => 'Collaudo Vendor', 'expense_date' => '2031-05-05', 'expense_number' => 'C-2',
            'expense_amount' => 10, 'expense_tax' => 0, 'expense_total' => 10, 'expense_paid' => 0,
        ]);
        $expense = (int) $this->testDb->insertID();
        $url     = '/stock/receive/' . $expense;

        $response = $this->inviaConToken($url, [
            'product_id' => [$product], 'quantity' => ['5'], 'movement_date' => date_from_mysql('2031-05-05'),
        ], $url);

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertSame(1, $this->testDb->table('ip_stock_movements')->where('expense_id', $expense)->countAllResults());

        foreach (['/delivery_notes/form', '/calendar?vista=elenco', '/calendar/2026/12?vista=mese', '/vat?year=2031', $url] as $page) {
            $this->assertSame(200, $this->withSession($this->sessione())->get($page)->response()->getStatusCode(), $page);
        }

        // Il vecchio Scadenzario rimanda all'elenco delle scadenze: i segnalibri
        // devono continuare ad aprire il posto giusto.
        $vecchio = $this->withSession($this->sessione())->get('/schedule')->response();
        $this->assertSame(302, $vecchio->getStatusCode());
        $this->assertStringContainsString('calendar?vista=elenco', $vecchio->getHeaderLine('Location'));
    }

    public function testLaProformaDiUnaFatturaSeguelaStessaSerie(): void
    {
        $quote   = $this->testDb->query('SELECT * FROM ip_quotes WHERE company_id = 1 ORDER BY quote_id DESC LIMIT 1')->getRowArray();
        $invoice = $this->testDb->query('SELECT * FROM ip_invoices WHERE company_id = 1 ORDER BY invoice_id DESC LIMIT 1')->getRowArray();

        $first  = \App\Libraries\ProformaNumber::assign('ip_quotes', $quote);
        $second = \App\Libraries\ProformaNumber::assign('ip_invoices', $invoice);

        $this->assertNotSame($first['number'], $second['number']);

        $_SESSION['active_company_id'] = 1;
        $full = (new \App\Models\InvoiceModel())->getByIdScoped((int) $invoice['invoice_id']);
        $html = (new \App\Services\DocumentPdfBuilder())->invoiceProforma($full, $second);

        $this->assertStringContainsString($second['number'], $html);
    }

    public function testIPagamentiDelleSpeseHannoUnaDataEGuidanoLaCassa(): void
    {
        $_SESSION['active_company_id'] = 1;
        $model = new \App\Models\ExpenseModel();
        $this->testDb->table('ip_expenses')->insert([
            'company_id' => 1, 'supplier_name' => 'Collaudo Cassa', 'expense_date' => '2031-01-15', 'expense_number' => 'K-1',
            'expense_amount' => 100, 'expense_tax' => 22, 'expense_total' => 122, 'expense_paid' => 0,
        ]);
        $id = (int) $this->testDb->insertID();

        $model->paymentDate = '2031-03-10';
        $model->update($id, ['expense_paid' => '61.00']);

        $report = new \App\Libraries\VatReport();
        $rows   = $report->settlement(2031, 'mensile', 0, 0, 100, true);
        $this->assertEqualsWithDelta(0.0, $rows[0]['credit'], 0.001);
        $this->assertEqualsWithDelta(11.0, $rows[2]['credit'], 0.001);

        $model->paymentDate = null;
        $model->update($id, ['expense_paid' => '0.00']);
        $this->assertSame(0, $this->testDb->table('ip_expense_payments')->where('expense_id', $id)->countAllResults());
    }

    public function testLaRicevutaAggiornaLAutofattura(): void
    {
        $this->testDb->table('ip_self_invoices')->insert([
            'company_id' => 1, 'expense_id' => 99999901, 'doc_type' => 'TD17', 'sequence_year' => 2031, 'sequence_number' => 900,
            'doc_date' => '2031-01-31', 'original_number' => 'X', 'original_date' => '2031-01-31', 'supplier_name' => 'X',
            'supplier_country' => 'IE', 'supplier_address' => 'X', 'supplier_city' => 'X', 'description' => 'X',
        ]);
        $id    = (int) $this->testDb->insertID();
        $model = new \App\Models\SdiTransmissionModel();
        $sent  = (int) $model->insert(['invoice_id' => 0, 'self_invoice_id' => $id, 'filename' => 'IT00000000000_ZTEST.xml', 'channel' => 'pec']);
        $date  = fn () => $this->testDb->table('ip_self_invoices')->where('self_invoice_id', $id)->get()->getRow()->sent_date;

        $model->setEsito($sent, 'RC');
        $this->assertNotNull($date());
        $model->setEsito($sent, 'NS');
        $this->assertNull($date());
        $this->assertSame($sent, (int) $model->findByFilenameForCompany('IT00000000000_ZTEST.xml', 1)['sdi_transmission_id']);
    }

    public function testIlReportDeiCreditiScadutiSiApre(): void
    {
        foreach (['/reports/invoice_aging', '/dashboard'] as $url) {
            $this->assertSame(200, $this->withSession($this->sessione())->get($url)->response()->getStatusCode(), $url);
        }
    }

    public function testLaLipeSiScaricaDalleLiquidazioni(): void
    {
        // Azienda propria della prova: quella della copia può non avere partita
        // IVA, e active_company() tiene in memoria le aziende già lette.
        $this->testDb->table('ip_companies')->insert([
            'company_name' => 'Collaudo LIPE', 'company_vat_id' => 'IT01234567890',
            'company_tax_code' => 'RSSMRA80A01F205X', 'company_form' => 'semplificato',
        ]);
        $session = ['active_company_id' => (int) $this->testDb->insertID()] + $this->sessione();

        $response = $this->withSession($session)->get('/vat/lipe/1?year=2026');

        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertStringContainsString('<iv:CodiceFornitura>IVP18</iv:CodiceFornitura>', (string) $response->response()->getBody());
        $this->assertStringContainsString('LIPE', (string) $this->withSession($session)->get('/vat?year=2026')->response()->getBody());
    }

    /**
     * L'elenco «fatture con righe da caricare» non si ferma alle prime venti:
     * si pagina come gli altri elenchi, e le pagine successive mostrano le
     * fatture che la prima non contiene.
     */
    public function testElencoDaCaricareSiPaginaSenzaTaglioAVenti(): void
    {
        for ($i = 1; $i <= 22; $i++) {
            $this->testDb->table('ip_expenses')->insert([
                'company_id' => 1, 'supplier_name' => 'Collaudo Pending', 'expense_date' => sprintf('2031-06-%02d', $i),
                'expense_number' => 'P-' . $i, 'expense_amount' => 10, 'expense_tax' => 0, 'expense_total' => 10,
                'expense_paid' => 0, 'expense_stock_pending' => 1,
            ]);
        }

        $prima = $this->pagina('/stock?per_page=15');
        $this->assertStringContainsString('Collaudo Pending P-22', $prima);
        $this->assertStringContainsString('Collaudo Pending P-8', $prima);
        $this->assertStringNotContainsString('Collaudo Pending P-7<', $prima, 'la prima pagina ha quindici righe');

        $seconda = $this->pagina('/stock?per_page=15&page_stock_pending=2');
        $this->assertStringContainsString('Collaudo Pending P-7', $seconda);
        $this->assertStringContainsString('Collaudo Pending P-1', $seconda, 'la fattura più vecchia è nell\'ultima pagina');
    }

    /**
     * Senza prodotti ma con fatture da caricare non va mostrato «Crea prima un
     * prodotto»: le fatture dicono già cosa fare, e il messaggio le contraddice.
     */
    public function testSenzaProdottiMaConFattureNonSiMostraIlVuoto(): void
    {
        $this->testDb->table('ip_expenses')->insert([
            'company_id' => 1, 'supplier_name' => 'Collaudo Vuoto', 'expense_date' => '2031-07-01',
            'expense_number' => 'V-1', 'expense_amount' => 10, 'expense_tax' => 0, 'expense_total' => 10,
            'expense_paid' => 0, 'expense_stock_pending' => 1,
        ]);

        $pagina = $this->pagina('/stock');

        $this->assertStringContainsString('Collaudo Vuoto V-1', $pagina);
        $this->assertStringNotContainsString('Crea prima un prodotto', $pagina);
    }

    private function pagina(string $url): string
    {
        return (string) $this->withSession($this->sessione())->get($url)->response()->getBody();
    }

    private function inviaConToken(string $url, array $dati, string $paginaModulo): TestResponse
    {
        $pagina = $this->withSession($this->sessione())->get($paginaModulo);
        $html   = (string) $pagina->response()->getBody();

        $token = null;

        foreach ([
            '/name="csrf_test_name"[^>]*value="([^"]+)"/',
            '/value="([^"]+)"[^>]*name="csrf_test_name"/',
        ] as $schema) {
            if (preg_match($schema, $html, $trovato)) {
                $token = $trovato[1];
                break;
            }
        }

        $this->assertNotNull($token, "Nessun token CSRF nella pagina {$paginaModulo}");

        return $this->withSession($this->sessione())
            ->post($url, $dati + ['csrf_test_name' => $token]);
    }

    /** @return array<string, mixed> */
    private function sessione(): array
    {
        return [
            'user_id'           => $this->utente,
            'user_type'         => 1,
            'user_name'         => 'Admin',
            'active_company_id' => 1,
        ];
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Le connessioni si chiudono prima di dimenticarle: lasciate aperte
        // restano vive fino alla fine della suite, e su MariaDB, con un test
        // in piu', esauriscono max_connections e gli ultimi test si saltano.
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
