<?php

use App\Models\InvoiceAmountModel;
use App\Models\ItemAmountModel;
use App\Services\ReconciliationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Le scritture della riconciliazione sul database vero: pagamenti creati,
 * saldi ricalcolati, collegamenti, annullamento che toglie esattamente quello
 * che era stato messo, regole e abbinamento automatico all'import.
 *
 * Ogni test gira in una transazione chiusa con rollback; i dati sono creati
 * qui, fittizi.
 *
 * @internal
 */
final class ReconciliationServiceTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private int $cliente = 0;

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
            $this->testDb->query('SELECT link_id FROM ip_bank_transaction_links LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non aggiornata: ' . $config->tests['database']);
        }

        $_SESSION['active_company_id'] = 1;
        helper(['ip_helpers', 'setting']);

        $this->testDb->transBegin();

        $this->testDb->table('ip_bank_rules')->where('company_id', 1)->delete();
        $this->testDb->table('ip_clients')->insert([
            'client_name' => 'Cliente Riconciliazione Esempio', 'client_active' => 1, 'company_id' => 1,
        ]);
        $this->cliente = (int) $this->testDb->insertID();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testUnBonificoSaldaDueFattureEAnnullareLeRiapre(): void
    {
        $prima   = $this->fattura('RIC-TEST/901', 122.0, '2026-03-01');
        $seconda = $this->fattura('RIC-TEST/902', 244.0, '2026-03-05');
        $mov     = $this->movimento(366.0, 'SALDO FATT RIC-TEST/901 RIC-TEST/902');
        $service = new ReconciliationService();

        $this->assertNull($service->attach($mov, ['invoice:' . $prima, 'invoice:' . $seconda]));

        $this->assertSame(0.0, $this->saldo($prima));
        $this->assertSame(0.0, $this->saldo($seconda));
        $this->assertCount(2, $this->collegamenti($mov));

        $riga = $this->rilettura($mov);
        $this->assertTrue(db_bool($riga['is_reconciled']));
        $this->assertSame($prima, (int) $riga['invoice_id'], 'Il primo documento resta su invoice_id');

        $esito = $service->detach($riga);

        $this->assertTrue($esito['ok']);
        $this->assertSame(2, $esito['reverted']);
        $this->assertSame(122.0, $this->saldo($prima));
        $this->assertSame(244.0, $this->saldo($seconda));
        $this->assertCount(0, $this->collegamenti($mov));
        $this->assertFalse(db_bool($this->rilettura($mov)['is_reconciled']));
    }

    public function testUnDocumentoDiUnAltraAziendaNonSiAbbinaENienteSiScrive(): void
    {
        $mia   = $this->fattura('RIC-TEST/903', 100.0, '2026-03-01');
        $altra = $this->fattura('RIC-TEST/904', 100.0, '2026-03-01');
        $this->testDb->table('ip_invoices')->where('invoice_id', $altra)->update(['company_id' => 999999]);
        $mov = $this->movimento(200.0, 'BONIFICO');

        $errore = (new ReconciliationService())->attach($mov, ['invoice:' . $mia, 'invoice:' . $altra]);

        $this->assertNotNull($errore);
        $this->assertSame(100.0, $this->saldo($mia), 'Nessun pagamento a metà sulla fattura buona');
        $this->assertCount(0, $this->collegamenti($mov));
    }

    public function testImportAbbinaInAutomaticoSoloIlMovimentoCerto(): void
    {
        $fattura = $this->fattura('RIC-TEST/905', 122.0, '2026-03-01');

        $esito = (new ReconciliationService())->import([
            ['date' => '2026-03-20', 'amount' => 122.0, 'description' => 'BONIFICO SALDO FATT RIC-TEST/905'],
            ['date' => '2026-03-21', 'amount' => 122.0, 'description' => 'BONIFICO CLIENTE SENZA RIFERIMENTI 7Q'],
        ], null, true);

        $this->assertSame(2, $esito['imported']);
        $this->assertSame(1, $esito['auto']);
        $this->assertSame(0, $esito['auto_failed']);
        $this->assertSame(0.0, $this->saldo($fattura));

        $auto = $this->testDb->table('ip_bank_transactions')
            ->where('invoice_id', $fattura)->get()->getRowArray();
        $this->assertTrue(db_bool($auto['is_auto_matched']), 'Segnato come automatico, da controllare');
    }

    public function testSenzaAbbinamentoAutomaticoNonSiTocca(): void
    {
        $fattura = $this->fattura('RIC-TEST/906', 122.0, '2026-03-01');

        $esito = (new ReconciliationService())->import([
            ['date' => '2026-03-20', 'amount' => 122.0, 'description' => 'BONIFICO SALDO FATT RIC-TEST/906'],
        ], null, false);

        $this->assertSame(0, $esito['auto']);
        $this->assertSame(122.0, $this->saldo($fattura));
    }

    public function testLeRegoleClassificanoMaNonUnIncassoCitato(): void
    {
        $this->fattura('RIC-TEST/907', 50.0, '2026-03-01');
        $this->testDb->table('ip_bank_rules')->insert([
            'rule_pattern' => 'COMMISSIONI', 'rule_direction' => 'any', 'rule_label' => 'Commissioni bancarie', 'company_id' => 1,
        ]);

        $esito = (new ReconciliationService())->import([
            ['date' => '2026-03-20', 'amount' => -3.5, 'description' => 'COMMISSIONI BONIFICO 7Q'],
            ['date' => '2026-03-20', 'amount' => 48.0, 'description' => 'FATT RIC-TEST/907 COMMISSIONI DEDOTTE'],
        ], null, false);

        $this->assertSame(1, $esito['classified']);

        $classificato = $this->testDb->table('ip_bank_transactions')
            ->where('transaction_description', 'COMMISSIONI BONIFICO 7Q')->get()->getRowArray();
        $this->assertSame('Commissioni bancarie', $classificato['transaction_label']);
        $this->assertTrue(db_bool($classificato['is_reconciled']));

        $incasso = $this->testDb->table('ip_bank_transactions')
            ->where('transaction_description', 'FATT RIC-TEST/907 COMMISSIONI DEDOTTE')->get()->getRowArray();
        $this->assertFalse(db_bool($incasso['is_reconciled']), 'Cita una fattura: resta da abbinare');

        $annullato = (new ReconciliationService())->detach($classificato);
        $this->assertTrue($annullato['ok']);
        $this->assertNull($this->rilettura($classificato)['transaction_label']);
    }

    public function testAbbinamentoRifiutaVersoIncompatibileEFattureInBozza(): void
    {
        $normale = $this->fattura('RIC-TEST/980', 80.0, '2026-03-01');
        $bozza   = $this->fattura('RIC-TEST/981', 80.0, '2026-03-01', 1);
        $nota    = $this->fattura('RIC-TEST/982', -80.0, '2026-03-01');
        $uscita  = $this->movimento(-80.0, 'PAGAMENTO FATTURA PROVA');
        $entrata = $this->movimento(80.0, 'RIMBORSO NOTA PROVA');
        $bozzaMov = $this->movimento(80.0, 'INCASSO BOZZA PROVA');
        $service = new ReconciliationService();

        $erroreUscita = $service->attach($uscita, ['invoice:' . $normale]);
        $erroreNota   = $service->attach($entrata, ['invoice:' . $nota]);
        $erroreBozza  = $service->attach($bozzaMov, ['invoice:' . $bozza]);

        $this->assertStringContainsString('verso del movimento', (string) $erroreUscita);
        $this->assertStringContainsString('verso del movimento', (string) $erroreNota);
        $this->assertStringContainsString('fattura in bozza', (string) $erroreBozza);
        foreach ([$uscita, $entrata, $bozzaMov] as $movimento) {
            $this->assertFalse(db_bool($this->rilettura($movimento)['is_reconciled']));
            $this->assertCount(0, $this->collegamenti($movimento));
        }
        $this->assertSame(80.0, $this->saldo($normale));
        $this->assertSame(-80.0, $this->saldo($nota));
        $this->assertSame(80.0, $this->saldo($bozza));

        $notaMovimento = $this->movimento(-80.0, 'RIMBORSO NOTA CREDITO EMESSA');
        $rimborso = $this->spesa('RIC-SPESA/986', -80.0, '2026-03-01');
        $rimborsoMovimento = $this->movimento(80.0, 'RIMBORSO FORNITORE');

        $this->assertNull($service->attach($notaMovimento, ['invoice:' . $nota]));
        $this->assertNull($service->attach($rimborsoMovimento, ['expense:' . $rimborso]));
        $this->assertSame(0.0, $this->saldo($nota));
        $this->assertSame(-80.0, (float) $this->testDb->table('ip_expenses')
            ->where('expense_id', $rimborso)->get()->getRow('expense_paid'));
        $this->assertTrue(db_bool($this->rilettura($notaMovimento)['is_reconciled']));
        $this->assertTrue(db_bool($this->rilettura($rimborsoMovimento)['is_reconciled']));
        $this->assertFalse(ReconciliationService::directionCompatible(0.0, 'invoice', 80.0));
    }

    public function testLaRicercaManualeFiltraBozzeEVersoDelDocumento(): void
    {
        $fattura    = $this->fattura('RIC-TEST/983', 813.47, '2026-03-01');
        $bozza      = $this->fattura('RIC-TEST/984', 813.47, '2026-03-01', 1);
        $nota       = $this->fattura('RIC-TEST/985', -813.47, '2026-03-01');
        $spesa      = $this->spesa('RIC-SPESA/983', 813.47, '2026-03-01');
        $rimborso   = $this->spesa('RIC-SPESA/984', -813.47, '2026-03-01');

        $idsFor = function (string $direction): array {
            $response = $this->withSession([
                'user_id' => 1, 'user_type' => 1, 'user_name' => 'Admin', 'active_company_id' => 1,
            ])->get('/reconciliation/documents?amount=813.47&direction=' . $direction);

            $this->assertSame(200, $response->response()->getStatusCode());
            $items = json_decode((string) $response->response()->getBody(), true) ?: [];

            return array_map(static fn (array $item): string => $item['type'] . ':' . $item['id'], $items);
        };

        $entrate = $idsFor('in');
        $uscite  = $idsFor('out');

        $this->assertContains('invoice:' . $fattura, $entrate);
        $this->assertContains('expense:' . $rimborso, $entrate);
        $this->assertNotContains('invoice:' . $bozza, $entrate);
        $this->assertNotContains('invoice:' . $nota, $entrate);
        $this->assertNotContains('expense:' . $spesa, $entrate);

        $this->assertContains('invoice:' . $nota, $uscite);
        $this->assertContains('expense:' . $spesa, $uscite);
        $this->assertNotContains('invoice:' . $bozza, $uscite);
        $this->assertNotContains('invoice:' . $fattura, $uscite);
        $this->assertNotContains('expense:' . $rimborso, $uscite);
    }

    public function testLaListaPaginataMantieneIlRiepilogoDellInteroFiltro(): void
    {
        // La pagina guarda tutti gli anni (un 2098 senza documenti non è un
        // anno selezionabile): i movimenti aperti della copia del database
        // finivano nella lista. Tolti dentro la transazione del test.
        $this->testDb->table('ip_bank_transactions')->where('company_id', 1)->where('is_reconciled', false)->delete();

        for ($i = 1; $i <= 17; $i++) {
            $amount = $i % 2 === 1 ? 5.0 : -3.0;
            $this->movimento($amount, sprintf('RIC-PAG-%03d', $i), sprintf('2098-04-%02d', $i));
        }

        $model   = new \App\Models\BankTransactionModel();
        $page    = $model->getAll('open', 2098, 15, 2);
        $summary = $model->getSummary('open', 2098);

        $this->assertCount(2, $page);
        $this->assertSame(17, $summary['count']);
        $this->assertSame(17, $summary['open']);
        $this->assertSame(45.0, $summary['sum_in']);
        $this->assertSame(-24.0, $summary['sum_out']);

        $html = (string) $this->withSession([
            'user_id' => 1, 'user_type' => 1, 'user_name' => 'Admin', 'active_company_id' => 1,
            'selected_years' => [1 => 0],
        ])->get('/reconciliation?state=open&per_page=15&page_ip_bank_transactions=2')->response()->getBody();

        $this->assertStringContainsString('RIC-PAG-001', $html);
        $this->assertStringContainsString('RIC-PAG-002', $html);
        $this->assertSame(2, substr_count($html, 'class="ip-recon-row'));
    }

    public function testLaRigaDiceQuandoLaFatturaCitataPrecedeLArchivio(): void
    {
        // Una fattura del 2000 fissa l'inizio dell'archivio quale che sia il
        // contenuto della copia; la causale ne cita una del 1999.
        $this->testDb->table('ip_bank_transactions')->where('company_id', 1)->where('is_reconciled', false)->delete();
        $this->fattura('RIC-ARCH/1', 99.0, '2000-01-10');
        $this->movimento(3510.0, 'COMUNE DI ESEMPIO - Pagamento Fatt. n. 109 del 11-12-1999 - MANDATO 116', '2000-02-25');

        $html = (string) $this->withSession([
            'user_id' => 1, 'user_type' => 1, 'user_name' => 'Admin', 'active_company_id' => 1,
            'selected_years' => [1 => 0],
        ])->get('/reconciliation?state=open')->response()->getBody();

        $this->assertStringContainsString('Fattura del 11/12/1999, precedente all&#039;archivio', $html);
        $this->assertStringNotContainsString('Nessun documento corrispondente', $html);
        // «Classifica» arriva con l'etichetta dell'anno già scritta.
        $this->assertStringContainsString('value="Incasso&#x20;fatture&#x20;1999"', $html);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testEliminazioneRegolaRifiutataMostraErrore(): void
    {
        $this->withRoutes([
            ['POST', 'reconciliation/rules/delete/(:num)', '\ReconciliationRuleDeleteFailsController::deleteRule/$1'],
        ]);

        $session = [
            'user_id' => 1, 'user_type' => 1, 'user_name' => 'Admin', 'active_company_id' => 1,
        ];
        $page = (string) $this->withSession($session)->get('/reconciliation')->response()->getBody();
        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $page, $token);
        $this->assertNotSame('', $token[1] ?? '', 'Nessun token CSRF nella pagina di riconciliazione');

        $response = $this->withSession($session)->post('/reconciliation/rules/delete/77', [
            'csrf_test_name' => $token[1],
        ]);

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertStringContainsString('Regola non eliminata', (string) session()->getFlashdata('alert_error'));
        $this->assertNull(session()->getFlashdata('alert_success'));
    }

    // -----------------------------------------------------------------
    // Aiuti
    // -----------------------------------------------------------------

    public function testUnUscitaDiventaSpesaPagataEScollegandolaSparisce(): void
    {
        $movimento = $this->movimento(-39.00, 'FARMACIA ESEMPIO SRL - MILANO');
        $servizio  = new ReconciliationService();

        $this->assertNull($servizio->recordExpense($movimento, 'Farmacia Esempio srl'));

        $movimento = $this->rilettura($movimento);
        $spesa     = $this->testDb->table('ip_expenses')->where('expense_id', (int) $movimento['expense_id'])->get()->getRowArray();

        $this->assertTrue(db_bool($movimento['is_reconciled']));
        $this->assertSame('Farmacia Esempio srl', $spesa['supplier_name']);
        $this->assertSame(39.0, (float) $spesa['expense_total']);
        $this->assertSame(39.0, (float) $spesa['expense_paid'], 'La spesa nasce già pagata dal movimento');
        $this->assertSame('2026-03-20', substr((string) $spesa['expense_date'], 0, 10));
        $this->assertSame(1, (int) $spesa['company_id']);
        $this->assertCount(1, $this->collegamenti($movimento));

        $esito = $servizio->detach($movimento);

        $this->assertTrue($esito['ok']);
        $this->assertSame(0, $this->testDb->table('ip_expenses')->where('expense_id', (int) $spesa['expense_id'])->countAllResults(),
            'Scollegando, la spesa nata dal movimento va eliminata');
        $this->assertSame(0, $this->testDb->table('ip_expense_payments')->where('expense_id', (int) $spesa['expense_id'])->countAllResults());
        $this->assertFalse(db_bool($this->rilettura($movimento)['is_reconciled']));
    }

    public function testUnEntrataOUnMovimentoChiusoNonDiventanoSpesa(): void
    {
        $servizio = new ReconciliationService();
        $entrata  = $this->movimento(120.00, 'BONIFICO DA CLIENTE ESEMPIO');

        $this->assertNotNull($servizio->recordExpense($entrata, 'Cliente Esempio'));
        $this->assertFalse(db_bool($this->rilettura($entrata)['is_reconciled']));

        $uscita = $this->movimento(-10.00, 'PEDAGGIO ESEMPIO');
        $this->assertNotNull($servizio->recordExpense($uscita, ''), 'Senza fornitore non si registra');

        $servizio->classify($uscita, 'Pedaggi');
        $this->assertNotNull($servizio->recordExpense($this->rilettura($uscita), 'Autostrade Esempio'));
        $this->assertCount(0, $this->collegamenti($uscita));
    }

    public function testUnaRegolaRegistraLaSpesaSoloSulleUscite(): void
    {
        $this->testDb->table('ip_bank_rules')->insert([
            'rule_pattern' => 'PEDAGGIO', 'rule_direction' => 'any', 'rule_label' => 'Autostrade Esempio',
            'rule_creates_expense' => true, 'company_id' => 1,
        ]);
        $regola = (int) $this->testDb->insertID();

        $uscita  = $this->movimento(-12.40, 'PEDAGGIO ESEMPIO MILANO');
        $entrata = $this->movimento(12.40, 'RIMBORSO PEDAGGIO ESEMPIO');

        $this->assertSame(1, (new ReconciliationService())->applyRules([(int) $uscita['transaction_id'], (int) $entrata['transaction_id']]));

        $uscita = $this->rilettura($uscita);
        $spesa  = $this->testDb->table('ip_expenses')->where('expense_id', (int) $uscita['expense_id'])->get()->getRowArray();

        $this->assertTrue(db_bool($uscita['is_reconciled']));
        $this->assertTrue(db_bool($uscita['is_auto_matched']));
        $this->assertSame($regola, (int) $uscita['rule_id']);
        $this->assertSame('Autostrade Esempio', $spesa['supplier_name']);
        $this->assertSame(12.4, (float) $spesa['expense_paid']);
        $this->assertFalse(db_bool($this->rilettura($entrata)['is_reconciled']), 'Un\'entrata non diventa una spesa');
    }

    public function testLaSpesaDaMovimentoPrendeLaCategoriaDelFornitore(): void
    {
        $this->testDb->table('ip_expense_categories')->insertBatch([
            ['expense_category_name' => 'Categoria Prova Abituale'],
            ['expense_category_name' => 'Categoria Prova Scelta'],
        ]);
        $abituale = (int) $this->testDb->table('ip_expense_categories')->where('expense_category_name', 'Categoria Prova Abituale')->get()->getRow()->expense_category_id;
        $scelta   = (int) $this->testDb->table('ip_expense_categories')->where('expense_category_name', 'Categoria Prova Scelta')->get()->getRow()->expense_category_id;

        $this->testDb->table('ip_suppliers')->insert([
            'supplier_name' => 'Fornitore Categoria Esempio', 'supplier_active' => true, 'company_id' => 1,
            'supplier_expense_category_id' => $abituale,
        ]);
        $fornitore = (int) $this->testDb->insertID();
        $servizio  = new ReconciliationService();

        $senza = $this->movimento(-12.00, 'FORNITORE CATEGORIA ESEMPIO');
        $this->assertNull($servizio->recordExpense($senza, 'Fornitore Categoria Esempio'));
        $spesa = $this->testDb->table('ip_expenses')->where('expense_id', (int) $this->rilettura($senza)['expense_id'])->get()->getRowArray();

        $this->assertSame($abituale, (int) $spesa['expense_category_id']);
        $this->assertTrue(db_bool($spesa['expense_category_auto']), 'Messa dall\'app: resta da confermare');
        $this->assertSame($fornitore, (int) $spesa['supplier_id'], 'La spesa si collega al fornitore trovato per nome');

        $con = $this->movimento(-13.00, 'FORNITORE CATEGORIA ESEMPIO BIS');
        $this->assertNull($servizio->recordExpense($con, 'Fornitore Categoria Esempio', $scelta));
        $spesa = $this->testDb->table('ip_expenses')->where('expense_id', (int) $this->rilettura($con)['expense_id'])->get()->getRowArray();

        $this->assertSame($scelta, (int) $spesa['expense_category_id'], 'La scelta esplicita vince sulla categoria abituale');
        $this->assertFalse(db_bool($spesa['expense_category_auto']));

        // Senza categoria abituale vale l'ultima usata per lo stesso fornitore.
        $this->testDb->table('ip_suppliers')->where('supplier_id', $fornitore)->update(['supplier_expense_category_id' => null]);
        $terza = $this->movimento(-14.00, 'FORNITORE CATEGORIA ESEMPIO TER');
        $this->assertNull($servizio->recordExpense($terza, 'Fornitore Categoria Esempio'));
        $spesa = $this->testDb->table('ip_expenses')->where('expense_id', (int) $this->rilettura($terza)['expense_id'])->get()->getRowArray();

        $this->assertSame($scelta, (int) $spesa['expense_category_id']);
        $this->assertTrue(db_bool($spesa['expense_category_auto']));
    }

    public function testAbbinareDaAlPagamentoELaSpesaIlContoDelMovimento(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto prova abbinamento', 'company_id' => 1]);
        $conto = (int) $this->testDb->insertID();
        $this->testDb->table('ip_expenses')->insert([
            'expense_date' => '2026-03-02', 'expense_amount' => 100, 'expense_tax' => 22, 'expense_total' => 122, 'expense_paid' => 0,
            'supplier_name' => 'Fornitore Prova', 'company_id' => 1, 'expense_date_created' => '2026-03-02 00:00:00',
        ]);
        $spesa   = (int) $this->testDb->insertID();
        $fattura = $this->fattura('RIC-TEST/911', 61.0, '2026-03-01');
        $service = new ReconciliationService();

        $uscita = $this->movimento(-122.0, 'PAGAMENTO FORNITORE PROVA');
        $this->testDb->table('ip_bank_transactions')->where('transaction_id', $uscita['transaction_id'])->update(['bank_account_id' => $conto]);
        $entrata = $this->movimento(61.0, 'INCASSO RIC-TEST/911');
        $this->testDb->table('ip_bank_transactions')->where('transaction_id', $entrata['transaction_id'])->update(['bank_account_id' => $conto]);

        $this->assertNull($service->attach($this->rilettura($uscita), ['expense:' . $spesa]));
        $this->assertNull($service->attach($this->rilettura($entrata), ['invoice:' . $fattura]));

        $this->assertSame($conto, (int) $this->testDb->table('ip_expenses')->where('expense_id', $spesa)->get()->getRowArray()['bank_account_id'],
            'Senza il conto la spesa abbinata non entrava in Prima nota');
        $this->assertSame($conto, (int) $this->testDb->table('ip_payments')->where('invoice_id', $fattura)->get()->getRowArray()['bank_account_id'],
            'Senza il conto l\'incasso abbinato non entrava in Prima nota');
    }

    public function testCollegareUnaFatturaSaldataDaAlSuoIncassoIlContoEAnnullareLoToglie(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto prova saldata', 'company_id' => 1]);
        $conto   = (int) $this->testDb->insertID();
        $fattura = $this->fattura('RIC-TEST/970', 61.0, '2026-03-01');
        // Incasso registrato a mano senza conto: la fattura è saldata.
        $this->testDb->table('ip_payments')->insert(['invoice_id' => $fattura, 'payment_date' => '2026-03-20', 'payment_amount' => 61, 'payment_method_id' => 0]);
        $incasso = (int) $this->testDb->insertID();
        $this->testDb->table('ip_invoice_amounts')->where('invoice_id', $fattura)->update(['invoice_paid' => 61, 'invoice_balance' => 0]);
        $mov = $this->movimento(61.0, 'BONIFICO RIC-TEST/970');
        $this->testDb->table('ip_bank_transactions')->where('transaction_id', $mov['transaction_id'])->update(['bank_account_id' => $conto]);
        $service = new ReconciliationService();

        $this->assertNull($service->attach($this->rilettura($mov), ['invoice:' . $fattura]));
        $this->assertSame($conto, (int) $this->testDb->table('ip_payments')->where('payment_id', $incasso)->get()->getRowArray()['bank_account_id'],
            'Senza conto né l\'incasso né il movimento entravano in Prima nota');
        $this->assertSame(1, $this->testDb->table('ip_payments')->where('invoice_id', $fattura)->countAllResults(), 'Nessun secondo incasso');

        $this->assertTrue($service->detach($this->rilettura($mov))['ok']);
        $this->assertNull($this->testDb->table('ip_payments')->where('payment_id', $incasso)->get()->getRowArray()['bank_account_id'],
            'Annullando, il conto messo dall\'abbinamento si toglie');
    }

    public function testUnSecondoAddebitoNonSiCollegaAUnaSpesaGiaCoperta(): void
    {
        $this->testDb->table('ip_expenses')->insert([
            'expense_date' => '2026-03-02', 'expense_amount' => 100, 'expense_tax' => 22, 'expense_total' => 122, 'expense_paid' => 0,
            'supplier_name' => 'Fornitore Prova', 'company_id' => 1, 'expense_date_created' => '2026-03-02 00:00:00',
        ]);
        $spesa   = (int) $this->testDb->insertID();
        $service = new ReconciliationService();

        $this->assertNull($service->attach($this->movimento(-122.0, 'ORDINE PROVA 1'), ['expense:' . $spesa]));
        $doppio = $this->movimento(-122.0, 'ORDINE PROVA 1 BIS');

        $this->assertNotNull($service->attach($doppio, ['expense:' . $spesa]),
            'Un doppio addebito collegato alla spesa già pagata sparirebbe dalla Prima nota');
        $this->assertFalse(db_bool($this->rilettura($doppio)['is_reconciled']));
    }

    public function testUnIncassoOltreIlResiduoNonSiAbbinaENienteSiScrive(): void
    {
        $fattura = $this->fattura('RIC-TEST/971', 122.0, '2026-03-01');
        $mov     = $this->movimento(200.0, 'SALDO FATT RIC-TEST/971');

        $errore = (new ReconciliationService())->attach($mov, ['invoice:' . $fattura]);

        $this->assertNotNull($errore, 'La fattura risulterebbe pagata 78 € più del dovuto');
        $this->assertStringContainsString('supera', $errore);
        $this->assertSame(122.0, $this->saldo($fattura));
        $this->assertSame(0, (int) $this->testDb->table('ip_payments')->where('invoice_id', $fattura)->countAllResults());
        $this->assertFalse(db_bool($this->rilettura($mov)['is_reconciled']));
    }

    public function testUnUscitaOltreLaSpesaNonPerdeLEccedenzaInSilenzio(): void
    {
        $spesa = $this->spesa('RIC-TEST/S72', 100.0, '2026-03-01');
        $mov   = $this->movimento(-150.0, 'PAGAMENTO RIC-TEST/S72');

        $this->assertNotNull((new ReconciliationService())->attach($mov, ['expense:' . $spesa]),
            'Pagato fermato a 100 e movimento chiuso: 50 € sparivano dalla Prima nota');
        $this->assertSame(0.0, round((float) $this->testDb->table('ip_expenses')
            ->where('expense_id', $spesa)->get()->getRow('expense_paid'), 2));
        $this->assertFalse(db_bool($this->rilettura($mov)['is_reconciled']));
    }

    public function testUnaFatturaSaldataInSplitPaymentSiCollegaAlBonificoDellImponibile(): void
    {
        // Totale 1.220, la PA ha versato l'imponibile (1.000) e la fattura è
        // chiusa: il bonifico da 1.000 è la prova di quell'incasso.
        $fattura = $this->fattura('RIC-TEST/973', 1220.0, '2026-03-01');
        $this->testDb->table('ip_invoices')->where('invoice_id', $fattura)->update(['invoice_status_id' => 4]);
        $this->testDb->table('ip_invoice_amounts')->where('invoice_id', $fattura)->update(['invoice_paid' => 1000, 'invoice_balance' => 0]);

        $mov = $this->movimento(1000.0, 'SALDO FATT RIC-TEST/973');

        $this->assertNull((new ReconciliationService())->attach($mov, ['invoice:' . $fattura]));
        $this->assertTrue(db_bool($this->rilettura($mov)['is_reconciled']));
        $this->assertSame(0, (int) $this->testDb->table('ip_payments')->where('invoice_id', $fattura)->countAllResults(),
            'Già saldata: nessun secondo incasso');
    }

    public function testEliminazioneInBloccoRispettaAnnoSelezionato(): void
    {
        $selectedYear = (int) date('Y');
        $precedente = $this->movimento(-3.0, 'ANNO PRECEDENTE', ($selectedYear - 1) . '-12-31');
        $selezionato = $this->movimento(-4.0, 'ANNO SELEZIONATO', $selectedYear . '-06-15');
        $successivo = $this->movimento(-5.0, 'ANNO SUCCESSIVO', ($selectedYear + 1) . '-01-01');
        $session = [
            'user_id' => 1, 'user_type' => 1, 'user_name' => 'Admin', 'active_company_id' => 1,
            'selected_years' => [1 => $selectedYear],
        ];
        $page = (string) $this->withSession($session)->get('/reconciliation')->response()->getBody();
        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $page, $token);
        $this->assertNotSame('', $token[1] ?? '', 'Nessun token CSRF nella pagina di riconciliazione');

        $response = $this->withSession($session)->post('/reconciliation/delete', [
            'all' => '1', 'csrf_test_name' => $token[1],
        ]);

        $this->assertSame(302, $response->response()->getStatusCode());
        $this->assertNotEmpty($this->rilettura($precedente));
        $this->assertSame([], $this->testDb->table('ip_bank_transactions')
            ->where('transaction_id', $selezionato['transaction_id'])->get()->getResultArray());
        $this->assertNotEmpty($this->rilettura($successivo));
    }

    public function testSiEliminanoSoloIMovimentiApertiDellAzienda(): void
    {
        $fattura  = $this->fattura('RIC-TEST/950', 50.0, '2026-03-01');
        $abbinato = $this->movimento(50.0, 'SALDO RIC-TEST/950');
        $aperto   = $this->movimento(-12.0, 'COMMISSIONE ESEMPIO');
        $altro    = $this->movimento(-7.0, 'ALTRA AZIENDA ESEMPIO');
        $this->testDb->table('ip_bank_transactions')
            ->where('transaction_id', $altro['transaction_id'])->update(['company_id' => 2]);
        $this->assertNull((new ReconciliationService())->attach($abbinato, ['invoice:' . $fattura]));

        $model = new \App\Models\BankTransactionModel();

        $this->assertSame(0, $model->deleteOpen([(int) $abbinato['transaction_id'], (int) $altro['transaction_id']]),
            'Né l\'abbinato né il movimento di un\'altra azienda si eliminano');
        $this->assertSame(1, $model->deleteOpen([(int) $aperto['transaction_id']]));
        $this->assertSame([], $this->testDb->table('ip_bank_transactions')
            ->where('transaction_id', $aperto['transaction_id'])->get()->getResultArray());

        $this->movimento(-3.0, 'ALTRO APERTO ESEMPIO');
        $this->assertGreaterThanOrEqual(1, $model->deleteOpen());
        $this->assertSame(0, (int) $this->testDb->table('ip_bank_transactions')
            ->where('company_id', 1)->where('is_reconciled', false)->countAllResults());
        $this->assertTrue(db_bool($this->rilettura($abbinato)['is_reconciled']));
        $this->assertNotEmpty($this->rilettura($altro));
        $this->assertSame(0.0, $this->saldo($fattura));
    }

    public function testLaRicercaManualedeiDocumentiRestaNellAzienda(): void
    {
        $mia     = $this->fattura('RIC-TEST/970', 366.0, '2026-09-01');
        $altra   = $this->fattura('RIC-TEST/971', 366.0, '2026-09-01');
        $coevane = $this->fattura('RIC-TEST/972', 366.0, '2026-09-01');
        $this->testDb->table('ip_invoices')->where('invoice_id', $altra)->update(['company_id' => 999999]);

        $risposta = $this->withSession([
            'user_id'           => 1,
            'user_type'         => 1,
            'user_name'         => 'Admin',
            'active_company_id' => 1,
        ])->get('/reconciliation/documents?q=RIC-TEST/970');

        $this->assertSame(200, $risposta->response()->getStatusCode());
        $righe = json_decode((string) $risposta->response()->getBody(), true) ?: [];
        $id    = array_map('intval', array_column($righe, 'id'));

        $this->assertContains($mia, $id);
        $this->assertNotContains($altra, $id, 'Un documento di un’altra azienda non è scegliibile');

        $breve = $this->withSession(['user_id' => 1, 'user_type' => 1, 'active_company_id' => 1])
            ->get('/reconciliation/documents?q=R');

        $this->assertSame([], json_decode((string) $breve->response()->getBody(), true));

        // Aprire la modale senza digitare: l'importo del movimento basta per
        // mostrare i documenti plausibili, con il motivo della proposta.
        $perImporto = $this->withSession(['user_id' => 1, 'user_type' => 1, 'active_company_id' => 1])
            ->get('/reconciliation/documents?amount=366')->response()->getBody();
        $righe = json_decode((string) $perImporto, true) ?: [];

        $this->assertContains($mia, array_map('intval', array_column($righe, 'id')));
        $this->assertNotContains($altra, array_map('intval', array_column($righe, 'id')));
        $this->assertSame('importo', array_values(array_filter($righe,
            static fn (array $r): bool => (int) $r['id'] === $mia))[0]['reason'] ?? null);

        $perTesto = $this->withSession(['user_id' => 1, 'user_type' => 1, 'active_company_id' => 1])
            ->get('/reconciliation/documents?q=RIC-TEST/970&amount=366')->response()->getBody();
        $righe = json_decode((string) $perTesto, true) ?: [];

        $this->assertSame('testo', array_values(array_filter($righe,
            static fn (array $r): bool => (int) $r['id'] === $mia))[0]['reason'] ?? null);
        $this->assertSame('importo', array_values(array_filter($righe,
            static fn (array $r): bool => (int) $r['id'] === $coevane))[0]['reason'] ?? null,
            'Un documento con lo stesso importo compare anche se il nome non corrisponde');
    }

    public function testLaPaginaOffreLaSceltaManualeDelDocumento(): void
    {
        $html = (string) $this->withSession([
            'user_id'           => 1,
            'user_type'         => 1,
            'active_company_id' => 1,
        ])->get('/reconciliation')->response()->getBody();

        $this->assertStringContainsString('ip-recon-pick', $html);
        $this->assertStringContainsString('ip-pick-modal', $html);
    }

    public function testUnPagamentoCheCopreSaldataEApertaNonSovrappaga(): void
    {
        $saldata = $this->fattura('RIC-TEST/961', 122.0, '2026-08-24');
        $this->testDb->table('ip_invoices')->where('invoice_id', $saldata)->update(['invoice_status_id' => 4]);
        $this->testDb->table('ip_invoice_amounts')->where('invoice_id', $saldata)->update(['invoice_paid' => 122, 'invoice_balance' => 0]);

        $aperta = $this->fattura('RIC-TEST/962', 244.0, '2026-08-24');
        $mov    = $this->movimento(366.0, 'SALDO Vs. FATTURE nrr. RIC-TEST/961 RIC-TEST/962');

        $this->assertNull((new ReconciliationService())->attach($mov, ['invoice:' . $saldata, 'invoice:' . $aperta]));

        $this->assertSame(0.0, $this->saldo($aperta), 'Sulla fattura aperta va solo il residuo, non tutto il pagamento');
        $this->assertSame(244.0, round((float) $this->testDb->table('ip_payments')
            ->where('invoice_id', $aperta)->get()->getRow('payment_amount'), 2));
        $this->assertSame(0, (int) $this->testDb->table('ip_payments')->where('invoice_id', $saldata)->countAllResults());

        $links = $this->collegamenti($mov);
        $this->assertCount(2, $links);
        $importi = array_map(static fn (array $l): float => round((float) $l['link_amount'], 2), $links);
        sort($importi);
        $this->assertSame([122.0, 244.0], $importi);
    }

    public function testUnaFatturaGiaSaldataSiCollegaSenzaSecondoIncasso(): void
    {
        $fattura = $this->fattura('RIC-TEST/960', 122.0, '2026-03-01');
        // Importata come pagata: saldo zero, nessun incasso registrato.
        $this->testDb->table('ip_invoices')->where('invoice_id', $fattura)->update(['invoice_status_id' => 4]);
        $this->testDb->table('ip_invoice_amounts')->where('invoice_id', $fattura)->update(['invoice_paid' => 122, 'invoice_balance' => 0]);
        $mov     = $this->movimento(122.0, 'BONIFICO FATT RIC-TEST/960');
        $service = new ReconciliationService();

        $candidato = array_values(array_filter(
            (new \App\Libraries\BankReconciler())->candidatesFor($mov),
            static fn (array $c): bool => $c['type'] === 'invoice' && $c['id'] === $fattura
        ))[0] ?? null;
        $this->assertNotNull($candidato);
        $this->assertStringContainsString('(già saldata)', $candidato['label']);
        $this->assertFalse($candidato['exact'], 'Mai abbinato in automatico: il residuo è zero');

        $this->assertNull($service->attach($mov, ['invoice:' . $fattura]));

        $this->assertSame(0, (int) $this->testDb->table('ip_payments')->where('invoice_id', $fattura)->countAllResults(),
            'Nessun secondo incasso');
        $this->assertSame(0.0, $this->saldo($fattura));
        $this->assertTrue(db_bool($this->rilettura($mov)['is_reconciled']));
        $this->assertCount(1, $this->collegamenti($mov));

        // Già collegata: non si propone a un secondo movimento.
        $altro = $this->movimento(122.0, 'BONIFICO FATT RIC-TEST/960 BIS');
        $ids = array_column(array_filter(
            (new \App\Libraries\BankReconciler())->candidatesFor($altro),
            static fn (array $c): bool => $c['type'] === 'invoice'
        ), 'id');
        $this->assertNotContains($fattura, $ids);

        $esito = $service->detach($this->rilettura($mov));
        $this->assertTrue($esito['ok']);
        $this->assertSame(0, $esito['missing'], 'Niente pagamento da ritrovare');
        $this->assertCount(0, $this->collegamenti($mov));
        $this->assertFalse(db_bool($this->rilettura($mov)['is_reconciled']));
        $this->assertSame(0.0, $this->saldo($fattura), 'Il saldo non si tocca');
    }

    public function testEliminareIlPagamentoRiapreIlMovimentoBancario(): void
    {
        $fattura = $this->fattura('RIC-TEST/970', 100.0, '2026-03-01');
        $mov     = $this->movimento(100.0, 'BONIFICO RIC-TEST/970');
        $this->assertNull((new ReconciliationService())->attach($mov, ['invoice:' . $fattura]));

        $pagamento = $this->testDb->table('ip_payments')->where('invoice_id', $fattura)->get()->getRowArray();
        $this->assertNotEmpty($pagamento);

        (new \App\Models\PaymentModel())->delete((int) $pagamento['payment_id']);

        $riga = $this->rilettura($mov);
        $this->assertFalse(db_bool($riga['is_reconciled']), 'Il movimento torna da abbinare');
        $this->assertNull($riga['invoice_id']);
        $this->assertCount(0, $this->collegamenti($mov));
        $this->assertSame(100.0, $this->saldo($fattura));
    }

    public function testReimportareLoStessoEstrattoConOSenzaContoNonDuplica(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto Dedup Prova', 'company_id' => 1]);
        $conto = (int) $this->testDb->insertID();
        $righe = [
            ['date' => '2026-03-20', 'amount' => 61.0, 'description' => 'BONIFICO DEDUP PROVA UNO'],
            ['date' => '2026-03-21', 'amount' => -9.0, 'description' => 'COMMISSIONE DEDUP PROVA'],
        ];
        $service = new ReconciliationService();

        // Prima senza conto, poi con: le righe sono le stesse.
        $this->assertSame(2, $service->import($righe, null, false)['imported']);
        $esito = $service->import($righe, $conto, false);
        $this->assertSame(0, $esito['imported']);
        $this->assertSame(2, $esito['skipped']);

        $righeDb = $this->testDb->table('ip_bank_transactions')->whereIn('transaction_description', array_column($righe, 'description'))->get()->getResultArray();
        $this->assertCount(2, $righeDb, 'Nessuna copia');
        $this->assertSame([$conto, $conto], array_map(static fn (array $r): int => (int) $r['bank_account_id'], $righeDb),
            'Al movimento già presente si assegna il conto');

        // E nell'altro verso: senza conto un movimento già presente su un conto si salta.
        $this->assertSame(0, $service->import($righe, null, false)['imported']);
        $this->assertCount(2, $this->testDb->table('ip_bank_transactions')->whereIn('transaction_description', array_column($righe, 'description'))->get()->getResultArray());
    }

    public function testLoStessoMovimentoConUnAltraCausaleNonSiImportaDueVolte(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto Doppioni Prova', 'company_id' => 1]);
        $conto   = (int) $this->testDb->insertID();
        $service = new ReconciliationService();

        // Lo stesso mese scaricato da due canali: la banca scrive il punto
        // vendita, l'app il canale di pagamento.
        $service->import([['date' => '2026-01-14', 'amount' => -500.0, 'description' => 'CARBURANTI ESEMPIO SPA - MILANO']], $conto, false);
        $esito = $service->import([
            ['date' => '2026-01-14', 'amount' => -500.0, 'description' => 'CARBURANTI ESEMPIO SPA — Acquisto online'],
            ['date' => '2026-01-15', 'amount' => -12.0, 'description' => 'NUOVO MOVIMENTO DOPPIONI PROVA'],
        ], $conto, false);

        $this->assertSame(1, $esito['imported']);
        $this->assertCount(1, $esito['lookalikes']);
        $this->assertSame('CARBURANTI ESEMPIO SPA — Acquisto online', $esito['lookalikes'][0]['description']);
        $this->assertSame('CARBURANTI ESEMPIO SPA - MILANO', $esito['lookalikes'][0]['existing']);
        $this->assertSame(1, $this->testDb->table('ip_bank_transactions')
            ->where('bank_account_id', $conto)->where('transaction_date', '2026-01-14')->countAllResults(), 'Nessuna copia');
    }

    public function testDueMovimentiUgualiNelloStessoGiornoSiImportanoEntrambi(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto Doppioni Prova', 'company_id' => 1]);
        $conto   = (int) $this->testDb->insertID();
        $service = new ReconciliationService();

        // Due bonifici veri dello stesso importo nello stesso giorno: nel
        // primo estratto uno solo, nel secondo tutti e due, e quello nuovo
        // viene prima nel file. Non è un doppione dell'altro.
        $service->import([['date' => '2026-02-10', 'amount' => 50.0, 'description' => 'BONIFICO DA CLIENTE UNO PROVA']], $conto, false);
        $esito = $service->import([
            ['date' => '2026-02-10', 'amount' => 50.0, 'description' => 'BONIFICO DA CLIENTE DUE PROVA'],
            ['date' => '2026-02-10', 'amount' => 50.0, 'description' => 'BONIFICO DA CLIENTE UNO PROVA'],
        ], $conto, false);

        $this->assertSame(1, $esito['imported']);
        $this->assertSame(1, $esito['skipped']);
        $this->assertSame([], $esito['lookalikes']);

        // Nello stesso file due movimenti uguali sono due movimenti.
        $esito = $service->import([
            ['date' => '2026-02-11', 'amount' => 7.0, 'description' => 'COMMISSIONE PROVA A'],
            ['date' => '2026-02-11', 'amount' => 7.0, 'description' => 'COMMISSIONE PROVA B'],
        ], $conto, false);
        $this->assertSame(2, $esito['imported']);
        $this->assertSame([], $esito['lookalikes']);
    }

    public function testUnMovimentoUgualeSuUnAltroContoNonEUnDoppione(): void
    {
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto Doppioni Uno', 'company_id' => 1]);
        $uno = (int) $this->testDb->insertID();
        $this->testDb->table('ip_bank_accounts')->insert(['bank_account_name' => 'Conto Doppioni Due', 'company_id' => 1]);
        $due     = (int) $this->testDb->insertID();
        $service = new ReconciliationService();

        $service->import([['date' => '2026-03-05', 'amount' => -100.0, 'description' => 'GIROCONTO PROVA USCITA']], $uno, false);
        $esito = $service->import([['date' => '2026-03-05', 'amount' => -100.0, 'description' => 'ALTRA CAUSALE PROVA']], $due, false);

        $this->assertSame(1, $esito['imported']);
        $this->assertSame([], $esito['lookalikes']);
    }

    private function fattura(string $numero, float $importo, string $data, int $stato = 2): int
    {
        $this->testDb->table('ip_invoices')->insert([
            'user_id'              => 1,
            'client_id'            => $this->cliente,
            'invoice_group_id'     => 1,
            'invoice_status_id'    => $stato,
            'invoice_date_created' => $data,
            'invoice_date_due'     => $data,
            'invoice_number'       => $numero,
            'invoice_url_key'      => md5($numero),
            'company_id'           => 1,
        ]);
        $id = (int) $this->testDb->insertID();

        $this->testDb->table('ip_invoice_items')->insert([
            'invoice_id' => $id, 'item_name' => 'Servizio di prova', 'item_quantity' => 1,
            'item_price' => $importo, 'item_order' => 1,
        ]);

        (new ItemAmountModel())->calculate((int) $this->testDb->insertID());
        (new InvoiceAmountModel())->calculate($id);

        return $id;
    }

    private function spesa(string $numero, float $importo, string $data): int
    {
        $this->testDb->table('ip_expenses')->insert([
            'expense_date'         => $data,
            'expense_number'       => $numero,
            'supplier_name'        => 'Fornitore ' . $numero,
            'expense_amount'       => $importo,
            'expense_tax'          => 0,
            'expense_total'        => $importo,
            'expense_paid'         => 0,
            'expense_source'       => 'manual',
            'expense_date_created' => $data . ' 00:00:00',
            'company_id'           => 1,
        ]);

        return (int) $this->testDb->insertID();
    }

    private function movimento(float $importo, string $causale, string $data = '2026-03-20'): array
    {
        $this->testDb->table('ip_bank_transactions')->insert([
            'transaction_date'        => $data,
            'transaction_amount'      => $importo,
            'transaction_description' => $causale,
            'transaction_hash'        => hash('sha256', $causale . microtime()),
            'is_reconciled'           => false,
            'company_id'              => 1,
        ]);

        return $this->rilettura(['transaction_id' => (int) $this->testDb->insertID()]);
    }

    private function rilettura(array $movimento): array
    {
        return $this->testDb->table('ip_bank_transactions')
            ->where('transaction_id', (int) $movimento['transaction_id'])->get()->getRowArray();
    }

    private function collegamenti(array $movimento): array
    {
        return $this->testDb->table('ip_bank_transaction_links')
            ->where('transaction_id', (int) $movimento['transaction_id'])->get()->getResultArray();
    }

    private function saldo(int $fattura): float
    {
        return round((float) $this->testDb->table('ip_invoice_amounts')
            ->where('invoice_id', $fattura)->get()->getRow('invoice_balance'), 2);
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Chiuse prima di dimenticarle: aperte resterebbero vive fino alla
        // fine della suite ed esaurirebbero le connessioni di MariaDB.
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

final class ReconciliationRuleDeleteFailsController extends \App\Controllers\Reconciliation
{
    protected function bankRuleModel(): \App\Models\BankRuleModel
    {
        return new ReconciliationRuleDeleteFailsModel();
    }
}

final class ReconciliationRuleDeleteFailsModel extends \App\Models\BankRuleModel
{
    public function findScoped(int $id): ?array
    {
        return ['rule_id' => $id, 'company_id' => 1];
    }

    public function delete($id = null, bool $purge = false)
    {
        return false;
    }
}
