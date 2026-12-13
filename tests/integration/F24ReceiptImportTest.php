<?php

use App\Controllers\F24;
use App\Models\F24Model;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Importazione delle quietanze F24: dal PDF caricato alla riga scritta.
 *
 * L'abbinamento aggiorna la delega con data di versamento, protocollo e file
 * allegato. Quella scrittura passa dalle regole del modello, che richiedono
 * scadenza e importo: se l'update non li ricevesse — com'era prima — sarebbe
 * rifiutato in silenzio e la quietanza risulterebbe abbinata senza essere
 * allegata. Il test guarda la riga, non il solo esito dichiarato. Lo stesso
 * vale per la delega creata dalla quietanza quando nessuna corrisponde:
 * saveRecord() torna 0 se l'INSERT è rifiutato, e l'esito deve dirlo invece
 * di annunciare un F24 creato con un id 0.
 *
 * Un upload HTTP vero da CLI non esiste: is_uploaded_file() risponde sempre
 * no, e quindi nemmeno isValid() e move() funzionano su un file creato qui.
 * Il controller di prova in fondo al file sostituisce solo la lettura dei file
 * dal POST, con un PDF generato in casa e un UploadedFile che si lascia
 * spostare: parser, abbinamento, regole e scrittura restano quelli veri.
 *
 * Ogni test gira in una transazione chiusa con rollback; i file creati durante
 * il test (il PDF d'ingresso e l'allegato finito in writable/uploads/f24)
 * vengono cancellati alla fine.
 *
 * @internal
 */
final class F24ReceiptImportTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** File da cancellare a fine test: PDF d'ingresso e allegati nuovi. */
    private array $daCancellare = [];

    /** Allegati già presenti in writable/uploads/f24 prima del test. */
    private array $allegatiPrima = [];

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
            $this->testDb->query('SELECT 1 FROM ip_f24 LIMIT 1');
        } catch (\Throwable) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION['active_company_id'] = 1;

        $row          = $this->testDb->query('SELECT user_id FROM ip_users ORDER BY user_id LIMIT 1')->getRow();
        $this->utente = (int) ($row->user_id ?? 1);

        $this->allegatiPrima = $this->allegatiSalvati();

        $this->testDb->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }

        if ($this->testDb !== null) {
            $this->testDb->close();
            $this->testDb = null;
        }

        // Solo i file nati in questa prova: la cartella è quella vera.
        foreach (array_diff($this->allegatiSalvati(), $this->allegatiPrima) as $allegato) {
            unlink($allegato);
        }

        foreach ($this->daCancellare as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    /**
     * Una quietanza senza protocollo leggibile, importata due volte: la
     * seconda è un doppione e non deve diventare un secondo F24 pagato. Senza
     * protocollo il vecchio controllo non aveva niente da confrontare, e la
     * delega appena abbinata non era più fra le candidate.
     */
    public function testQuietanzaSenzaProtocolloReimportataNonCreaUnSecondoF24(): void
    {
        $importo    = 4321.09;
        $versamento = date('Y-m-d', strtotime('-2 days'));
        $pdf        = $this->quietanzaPdf($importo, $versamento, '');

        $this->delegaAperta($importo, date('Y-m-d'));

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        $conta = fn (): int => (int) $this->testDb->query(
            'SELECT COUNT(*) AS n FROM ip_f24 WHERE f24_amount = ?',
            [$importo]
        )->getRow()->n;

        F24ImportazioneDiProva::$file = [$this->uploadDiProva($pdf)];
        $this->postImport();

        $this->assertSame(1, $conta(), 'La prima importazione doveva abbinare la delega, non crearne una');

        $copia = tempnam(sys_get_temp_dir(), 'quietanza');
        copy($pdf, $copia);
        $this->daCancellare[] = $copia;

        F24ImportazioneDiProva::$file = [$this->uploadDiProva($copia)];
        $html = (string) $this->postImport()->response()->getBody();

        $this->assertSame(1, $conta(), 'La reimportazione ha creato un secondo F24 pagato');
        $this->assertStringContainsString(esc('Quietanza già importata'), $html, 'L\'esito non segnala il doppione');
    }

    /**
     * La quietanza di una delega aperta: data di versamento, protocollo e file
     * finiscono sulla riga giusta, e scadenza e importo restano com'erano.
     */
    /**
     * Una quietanza con le righe dei tributi crea la delega con le sue righe:
     * il 6099 compensato arriva così alla liquidazione IVA senza ricopiarlo.
     */
    public function testLeRigheDeiTributiArrivanoSullaDelegaCreata(): void
    {
        $versamento = '2041-06-16';
        $righe      = "SEZIONE ERARIO   codice tributo  anno     importi a debito   importi a credito\n"
                    . "ERARIO   1040    2041         1.250,50              0,00\n"
                    . "ERARIO   6099    2040             0,00            250,50\n";

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [$this->uploadDiProva($this->quietanzaPdf(1000.0, $versamento, '41061612345678901-000009', $righe))];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString('2 tributi letti dalla quietanza', $html);

        $f24Id = (int) $this->testDb->query('SELECT f24_id FROM ip_f24 WHERE f24_receipt_protocol = ?', ['41061612345678901-000009'])->getRow()->f24_id;
        $lines = (new App\Models\F24LineModel())->forF24($f24Id);

        $this->assertCount(2, $lines);
        $this->assertSame('6099', $lines[1]['f24_line_code']);
        $this->assertSame(2040, (int) $lines[1]['f24_line_year']);
        $this->assertSame(250.5, round((float) $lines[1]['f24_line_credit'], 2));
    }

    /**
     * Una quietanza con righe Erario, Regioni e IMU: tutte e tre finiscono
     * sulla delega creata, perché il loro saldo torna col totale. Prima
     * Regioni e IMU non si leggevano e la quietanza restava senza tributi.
     */
    public function testLeRigheRegioniEImuArrivanoSullaDelegaCreata(): void
    {
        $versamento = '2041-06-16';
        $righe      = "SEZIONE ERARIO   codice tributo  anno     importi a debito   importi a credito\n"
                    . "ERARIO   1040    2041         1.000,00              0,00\n"
                    . "REGIONI  05  3802  0101  2041  200,00  0,00\n"
                    . "IMU  F205  X  1  3918  2041  300,00  0,00\n";

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [$this->uploadDiProva($this->quietanzaPdf(1500.0, $versamento, '41061612345678901-000014', $righe))];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString('3 tributi letti dalla quietanza', $html);

        $f24Id = (int) $this->testDb->query('SELECT f24_id FROM ip_f24 WHERE f24_receipt_protocol = ?', ['41061612345678901-000014'])->getRow()->f24_id;
        $lines = (new App\Models\F24LineModel())->forF24($f24Id);

        $this->assertCount(3, $lines);
        $this->assertSame('3802', $lines[1]['f24_line_code']);
        $this->assertSame(2041, (int) $lines[1]['f24_line_year']);
        $this->assertSame(200.0, round((float) $lines[1]['f24_line_debit'], 2));
        $this->assertSame('3918', $lines[2]['f24_line_code']);
        $this->assertSame(2041, (int) $lines[2]['f24_line_year']);
        $this->assertSame(300.0, round((float) $lines[2]['f24_line_debit'], 2));
    }

    /**
     * Una quietanza con righe INPS e INAIL: anche la riga INAIL arriva sulla
     * delega creata, con la causale completa del suffisso («801234|D») e
     * l'anno ricavato dal suffisso dell'estremità («|41» → 2041), dato che
     * il periodo è vuoto nella stampa. Ogni riga conserva la sua sezione.
     * Prima la sezione INAIL non si leggeva, il saldo non tornava e la
     * delega restava senza tributi pur avendo importo, data e protocollo letti.
     */
    public function testLeRigheInpsEInailArrivanoSullaDelegaCreata(): void
    {
        $versamento = '2041-06-16';
        $righe      = "DETTAGLIO DEI TRIBUTI\n"
                    . " INPS   5200  CF       01234567890123456  1 2041 12 2041  745,20  0,00\n"
                    . " INAIL  54321 801234|D 0101198001234567|41              254,80  0,00\n";

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [$this->uploadDiProva($this->quietanzaPdf(1000.0, $versamento, '41061612345678901-000016', $righe))];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString('2 tributi letti dalla quietanza', $html);

        $f24Id = (int) $this->testDb->query('SELECT f24_id FROM ip_f24 WHERE f24_receipt_protocol = ?', ['41061612345678901-000016'])->getRow()->f24_id;
        $lines = (new App\Models\F24LineModel())->forF24($f24Id);

        $this->assertCount(2, $lines);
        $this->assertSame('CF', $lines[0]['f24_line_code']);
        $this->assertSame(2041, (int) $lines[0]['f24_line_year']);
        $this->assertSame('INPS', $lines[0]['f24_line_section']);
        $this->assertSame('01234567890123456', $lines[0]['f24_line_details'], 'La matricola INPS è l’estremità identificativa della riga');
        $this->assertSame('801234|D', $lines[1]['f24_line_code'], 'La causale INAIL va salvata completa del suffisso, com’è nella quietanza');
        $this->assertSame(2041, (int) $lines[1]['f24_line_year'], 'L’anno viene dal suffisso «|41» dell’estremità, il periodo è vuoto');
        $this->assertSame('INAIL', $lines[1]['f24_line_section']);
        $this->assertSame('0101198001234567|41', $lines[1]['f24_line_details'], 'L’estremità INAIL si conserva per intero, suffisso compreso');
        $this->assertSame(254.8, round((float) $lines[1]['f24_line_debit'], 2));
    }

    public function testQuietanzaAbbinataSiScriveSullaDelega(): void
    {
        $scadenza   = date('Y-m-d');
        $importo    = 1234.56;
        $versamento = date('Y-m-d', strtotime('-3 days'));
        $protocollo = '24051612345678901-000001';

        $f24Id = $this->delegaAperta($importo, $scadenza);

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, $versamento, $protocollo)),
        ];

        $risposta = $this->postImport();

        $html = (string) $risposta->response()->getBody();

        $this->assertSame(200, $risposta->response()->getStatusCode(), 'L\'importazione deve tornare la pagina d\'esito');
        $this->assertStringContainsString(esc('Abbinata'), $html, 'L\'esito non dice che la quietanza è stata abbinata');
        $this->assertStringContainsString('1 / 1', $html, 'L\'esito non conta la quietanza registrata');

        $riga = $this->testDb->query(
            'SELECT f24_due_date, f24_amount, f24_paid_date, f24_receipt_file, f24_receipt_protocol FROM ip_f24 WHERE f24_id = ?',
            [$f24Id]
        )->getRowArray();

        $this->assertNotNull($riga, 'La delega non esiste più');
        $this->assertSame($scadenza, substr((string) $riga['f24_due_date'], 0, 10), 'La scadenza è cambiata: l\'update doveva lasciarla com\'era');
        $this->assertSame($importo, round((float) $riga['f24_amount'], 2), 'L\'importo è cambiato: l\'update doveva lasciarlo com\'era');
        $this->assertSame($versamento, substr((string) $riga['f24_paid_date'], 0, 10), 'La data di versamento non è stata scritta');
        $this->assertSame($protocollo, $riga['f24_receipt_protocol'], 'Il protocollo della quietanza non è stato scritto');

        $allegato = (string) $riga['f24_receipt_file'];
        $this->assertNotSame('', $allegato, 'La quietanza risulta abbinata ma il file non è stato allegato');

        $percorso = WRITEPATH . 'uploads/f24/' . $allegato;
        $this->assertFileExists($percorso, 'Il nome dell\'allegato è in tabella ma il file non c\'è');

        $testo = App\Libraries\F24ReceiptParser::textFromPdf($percorso);
        $this->assertStringContainsString($protocollo, $testo, 'L\'allegato salvato non è il PDF caricato');
    }

    /**
     * Ogni documento caricato si può scaricare e aprire nel browser: il
     * modello e la quietanza della delega, la quietanza ancora in attesa.
     * «Aprire» vuol dire Content-Disposition inline con il tipo letto dal
     * contenuto; lo scarico resta un allegato, com'era prima.
     */
    public function testIDocumentiF24SiScaricanoESiApronoNelBrowser(): void
    {
        $pdf = $this->quietanzaPdf(1234.56, date('Y-m-d'), '24051612345678901-000007');

        $f24Id = $this->delegaAperta(1234.56, date('Y-m-d'));
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_file'         => $this->allegatoDiProva($pdf),
            'f24_receipt_file' => $this->allegatoDiProva($pdf),
        ]);

        $this->testDb->query(
            'INSERT INTO ip_f24_receipts (company_id, receipt_amount, receipt_date, receipt_file, receipt_original, receipt_created) VALUES (1, ?, ?, ?, ?, ?)',
            [1234.56, date('Y-m-d'), $this->allegatoDiProva($pdf), 'quietanza.pdf', date('Y-m-d H:i:s')]
        );
        $pendingId = (int) $this->testDb->insertID();

        foreach (['f24/view/' . $f24Id, 'f24/receipt/view/' . $f24Id, 'f24/import/file/view/' . $pendingId] as $url) {
            $response = $this->withSession($this->sessione())->get('/' . $url)->response();
            $response->buildHeaders();

            $this->assertSame(200, $response->getStatusCode(), $url . ': atteso il documento');
            $this->assertStringContainsString('inline', (string) $response->getHeaderLine('Content-Disposition'), $url . ': deve aprirsi nel browser, non scaricarsi');
            $this->assertStringContainsString('application/pdf', (string) $response->getHeaderLine('Content-Type'), $url . ': il tipo deve essere quello del PDF');
        }

        foreach (['f24/download/' . $f24Id, 'f24/receipt/' . $f24Id, 'f24/import/file/' . $pendingId] as $url) {
            $response = $this->withSession($this->sessione())->get('/' . $url)->response();
            $response->buildHeaders();

            $this->assertStringContainsString('attachment', (string) $response->getHeaderLine('Content-Disposition'), $url . ': deve restare un download');
        }
    }

    /**
     * L'esito dell'importazione mostra, per ogni documento conservato, i
     * pulsanti per scaricarlo e per aprirlo nel browser: abbinato passa dalla
     * delega, conservato in attesa passa dalla sua riga.
     */
    public function testLimportazioneMostraScaricaEVualizzaPerOgniDocumentoConservato(): void
    {
        $importo = 1234.57;
        $f24Id   = $this->delegaAperta($importo, date('Y-m-d'));

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, date('Y-m-d', strtotime('-3 days')), '24051612345678901-000008')),
        ];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString(site_url('f24/receipt/' . $f24Id) . '"', $html, 'L\'esito non offre lo scarico della quietanza abbinata');
        $this->assertStringContainsString(site_url('f24/receipt/view/' . $f24Id) . '"', $html, 'L\'esito non offre l\'apertura nel browser della quietanza abbinata');
        $this->assertStringContainsString('Visualizza nel browser', $html, 'I pulsanti del documento non hanno la loro etichetta');
    }

    /**
     * La quietanza ambigua resta in attesa: sia la sua riga nell'esito sia la
     * scheda fra quelle da abbinare offrono scarico e apertura nel browser,
     * dal file già conservato.
     */
    public function testLaQuietanzaInAttesaMostraScaricaEVualizzaPerIlSuoFile(): void
    {
        $importo = 4322.98;

        $this->delegaAperta($importo, date('Y-m-d', strtotime('-11 days')));
        $this->delegaAperta($importo, date('Y-m-d', strtotime('+9 days')));

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, date('Y-m-d', strtotime('-1 day')), '24051612345678901-000009')),
        ];

        $html = (string) $this->postImport()->response()->getBody();

        $pending = $this->pending();
        $this->assertCount(1, $pending, 'La quietanza ambigua non è in attesa');
        $pendingId = (int) $pending[0]['receipt_id'];

        $this->assertStringContainsString(site_url('f24/import/file/' . $pendingId) . '"', $html, 'La quietanza in attesa non si può scaricare dall\'importazione');
        $this->assertStringContainsString(site_url('f24/import/file/view/' . $pendingId) . '"', $html, 'La quietanza in attesa non si può aprire nel browser dall\'importazione');
    }

    /**
     * L'apertura nel browser resta dentro il perimetro dell'azienda attiva,
     * come lo scarico: l'id di un'altra azienda nell'URL non deve consegnare
     * il suo documento.
     */
    public function testLDocumentoDiUnAltraAziendaNonSiApreNelBrowser(): void
    {
        $pdf = $this->quietanzaPdf(1234.56, date('Y-m-d'), '24051612345678901-000011');

        $this->testDb->query(
            'INSERT INTO ip_f24 (company_id, f24_due_date, f24_amount, f24_file) VALUES (2, ?, ?, ?)',
            [date('Y-m-d'), 1234.56, $this->allegatoDiProva($pdf)]
        );

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);

        $this->withSession($this->sessione())->get('/f24/view/' . (int) $this->testDb->insertID());
    }

    /** La scheda della delega mostra scarico e apertura per modello e quietanza. */
    public function testLaSchedaDellaDelegaMostraScaricaEVualizzaPerModelloEQuietanza(): void
    {
        $pdf = $this->quietanzaPdf(1234.56, date('Y-m-d'), '24051612345678901-000010');

        $f24Id = $this->delegaAperta(1234.56, date('Y-m-d'));
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_file'         => $this->allegatoDiProva($pdf),
            'f24_receipt_file' => $this->allegatoDiProva($pdf),
        ]);

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();

        $this->assertStringContainsString(site_url('f24/download/' . $f24Id) . '"', $html, 'La scheda non offre lo scarico del modello');
        $this->assertStringContainsString(site_url('f24/view/' . $f24Id) . '"', $html, 'La scheda non offre l\'apertura nel browser del modello');
        $this->assertStringContainsString(site_url('f24/receipt/' . $f24Id) . '"', $html, 'La scheda non offre lo scarico della quietanza');
        $this->assertStringContainsString(site_url('f24/receipt/view/' . $f24Id) . '"', $html, 'La scheda non offre l\'apertura nel browser della quietanza');
    }

    /**
     * La lettura dal vivo della quietanza scelta nel modulo: totale, data,
     * protocollo e righe dei tributi con i loro importi, già formattati come
     * li vuole il modulo. È la stessa lettura dell'importazione, senza
     * scrivere niente.
     */
    public function testLaQuietanzaSceltaNelModuloVieneLettaPerCompilareICampi(): void
    {
        $versamento = '2041-06-16';
        $protocollo = '41061612345678901-000010';
        $righe      = "SEZIONE ERARIO   codice tributo  anno     importi a debito   importi a credito\n"
                    . "ERARIO   1040    2041         1.250,50              0,00\n"
                    . "ERARIO   6099    2040             0,00            250,50\n";

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/parse_receipt', '\F24ImportazioneDiProva::parseReceipt'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf(1000.0, $versamento, $protocollo, $righe)),
        ];

        $risposta = $this->withSession($this->sessione())->post('/f24/parse_receipt', [
            'csrf_test_name' => $this->token(),
        ]);

        $this->assertSame(200, $risposta->response()->getStatusCode(), 'La lettura della quietanza deve rispondere');
        $dati = json_decode((string) $risposta->response()->getBody(), true);

        $this->assertEqualsWithDelta(1000.0, (float) ($dati['amount'] ?? 0), 0.005, 'Il totale letto non è quello della quietanza');
        $this->assertSame($versamento, $dati['date'] ?? null, 'La data di versamento letta non torna');
        $this->assertSame(date_from_mysql($versamento), $dati['date_display'] ?? null, 'La data nel formato del modulo non torna');
        $this->assertSame($protocollo, $dati['protocol'] ?? null, 'Il protocollo letto non torna');
        $this->assertCount(2, $dati['lines'] ?? [], 'I tributi letti non sono due');

        $this->assertSame('1040', $dati['lines'][0]['code']);
        $this->assertSame(2041, (int) $dati['lines'][0]['year']);
        $this->assertSame('1.250,50', $dati['lines'][0]['debit'], 'L\'importo a debito non è formattato per il modulo');
        $this->assertSame('', $dati['lines'][0]['credit'], 'Il credito zero deve restare vuoto, come nelle righe scritte a mano');
        $this->assertSame('6099', $dati['lines'][1]['code']);
        $this->assertSame('250,50', $dati['lines'][1]['credit']);
    }

    /** Un file che non è un PDF non viene letto: errore detto, nessun campo compilato. */
    public function testLaLetturaRifiutaUnFileCheNonÈUnPdf(): void
    {
        $percorso = tempnam(sys_get_temp_dir(), 'quietanza');
        $this->assertNotFalse($percorso, 'Non riesco a creare il file temporaneo');
        file_put_contents($percorso, 'questo non è un PDF');
        $this->daCancellare[] = $percorso;

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/parse_receipt', '\F24ImportazioneDiProva::parseReceipt'],
        ]);

        F24ImportazioneDiProva::$file = [
            new QuietanzaDiProva($percorso, 'quietanza.txt', 'text/plain', (int) filesize($percorso), UPLOAD_ERR_OK),
        ];

        $risposta = $this->withSession($this->sessione())->post('/f24/parse_receipt', [
            'csrf_test_name' => $this->token(),
        ]);

        $this->assertSame(422, $risposta->response()->getStatusCode(), 'Un file non PDF deve essere rifiutato');
        $this->assertStringContainsString('Quietanza non valida', (string) $risposta->response()->getBody());
    }

    /**
     * Salvare il modulo con la quietanza appena caricata e i campi vuoti:
     * tributi, importo, data e protocollo arrivano dal documento, senza
     * trascriverli. È il ripiego per chi salva senza la lettura dal vivo.
     */
    public function testIlModuloSiSalvaConTributiImportoDataEProtocolloLettiDallaQuietanza(): void
    {
        $versamento = '2041-06-16';
        $protocollo = '41061612345678901-000011';
        $righe      = "SEZIONE ERARIO   codice tributo  anno     importi a debito   importi a credito\n"
                    . "ERARIO   1040    2041         1.250,50              0,00\n"
                    . "ERARIO   6099    2040             0,00            250,50\n";

        $this->withRoutes([
            ['GET', 'f24/form', '\F24ImportazioneDiProva::form'],
            ['POST', 'f24/form', '\F24ImportazioneDiProva::form'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf(1000.0, $versamento, $protocollo, $righe)),
        ];

        $pagina = (string) $this->withSession($this->sessione())->get('/f24/form')->response()->getBody();
        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $trovato);
        $this->assertNotSame('', $trovato[1] ?? '', 'Nessun token CSRF nel modulo F24');

        $risposta = $this->withSession($this->sessione())->post('/f24/form', [
            'csrf_test_name'       => $trovato[1],
            'f24_due_date'         => date_from_mysql('2041-06-16'),
            'f24_amount'           => '',
            'f24_paid_date'        => '',
            'f24_receipt_protocol' => '',
            'f24_period'           => '06/2041',
            'f24_note'             => 'Collaudo lettura quietanza nel modulo',
        ]);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Il modulo con la quietanza letta deve salvarsi, non riaprirsi con errori');

        $riga = $this->testDb->query(
            'SELECT f24_id, f24_amount, f24_paid_date, f24_receipt_file, f24_receipt_protocol FROM ip_f24 WHERE f24_receipt_protocol = ?',
            [$protocollo]
        )->getRowArray();

        $this->assertNotNull($riga, 'La delega non è stata salvata');
        $this->assertSame(1000.0, round((float) $riga['f24_amount'], 2), 'L\'importo non è il saldo dei tributi letti');
        $this->assertSame($versamento, substr((string) $riga['f24_paid_date'], 0, 10), 'La data di versamento non è quella della quietanza');
        $this->assertNotSame('', (string) $riga['f24_receipt_file'], 'La quietanza letta non è stata allegata');
        $this->assertFileExists(WRITEPATH . 'uploads/f24/' . $riga['f24_receipt_file'], 'Il file della quietanza non c\'è');

        $lines = (new App\Models\F24LineModel())->forF24((int) $riga['f24_id']);
        $this->assertCount(2, $lines, 'I tributi letti dalla quietanza non sono stati salvati');
        $this->assertSame('1040', $lines[0]['f24_line_code']);
        $this->assertSame(2041, (int) $lines[0]['f24_line_year']);
        $this->assertSame(1250.5, round((float) $lines[0]['f24_line_debit'], 2));
        $this->assertSame('6099', $lines[1]['f24_line_code']);
        $this->assertSame(250.5, round((float) $lines[1]['f24_line_credit'], 2));
    }

    /**
     * Una quietanza allegata prima che il modulo la leggesse: aprendo la
     * delega, i tributi si mostrano compilati dal PDF già conservato, con
     * data e protocollo — senza ricaricare il file.
     */
    public function testLaSchedaCompilaITributiDallaQuietanzaGiàAllegata(): void
    {
        $versamento = '2041-06-16';
        $protocollo = '41061612345678901-000012';
        $righe      = "SEZIONE ERARIO   codice tributo  anno     importi a debito   importi a credito\n"
                    . "ERARIO   1040    2041         1.250,50              0,00\n"
                    . "ERARIO   6099    2040             0,00            250,50\n";

        $f24Id = $this->delegaAperta(555.55, date('Y-m-d'));
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_receipt_file' => $this->allegatoDiProva($this->quietanzaPdf(1000.0, $versamento, $protocollo, $righe)),
        ]);

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();

        $this->assertStringContainsString('value="1040"', $html, 'Il codice tributo letto dalla quietanza allegata non compare');
        $this->assertStringContainsString('value="2041"', $html, 'L\'anno letto dalla quietanza allegata non compare');
        $this->assertStringContainsString('value="1.250,50"', $html, 'L\'importo a debito letto dalla quietanza allegata non compare');
        $this->assertStringContainsString('value="6099"', $html, 'Il secondo tributo letto non compare');
        $this->assertStringContainsString('value="250,50"', $html, 'L\'importo a credito letto non compare');
        $this->assertStringContainsString('value="' . $protocollo . '"', $html, 'Il protocollo letto non è nel campo nascosto');
        $this->assertStringContainsString('value="' . date_from_mysql($versamento) . '"', $html, 'La data di versamento letta non è nel campo');
        $this->assertStringContainsString('2 tributi letti dalla quietanza', $html, 'La scheda non dice che le righe vengono dal PDF');
    }

    /** I tributi già salvati vincono sulla quietanza allegata: non si rileggono. */
    public function testLaSchedaConRigheGiàSalvateNonLeRileggeDallaQuietanza(): void
    {
        $righe = "SEZIONE ERARIO   codice tributo  anno     importi a debito   importi a credito\n"
               . "ERARIO   1040    2041         1.250,50              0,00\n";

        $f24Id = $this->delegaAperta(555.55, date('Y-m-d'));
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_receipt_file' => $this->allegatoDiProva($this->quietanzaPdf(1250.50, '2041-06-16', '41061612345678901-000013', $righe)),
        ]);

        $this->assertTrue((new App\Models\F24LineModel())->replaceFor($f24Id, [[
            'f24_line_code' => '1040', 'f24_line_year' => 2041,
            'f24_line_debit' => 555.50, 'f24_line_credit' => 0.0, 'f24_line_order' => 1,
        ]]), 'Le righe di prova non si sono salvate');

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();

        $this->assertStringContainsString('value="555,50"', $html, 'La scheda non mostra il tributo già salvato');
        $this->assertStringNotContainsString('value="1.250,50"', $html, 'La scheda ha riletto il PDF invece di tenere le righe salvate');
        // La frase sta anche nello script della pagina ('%d tributi…'): si
        // guarda il testo reso nell'avviso, non il sorgente.
        $this->assertStringNotContainsString('>1 tributi letti dalla quietanza<', $html, 'La scheda dice di aver letto righe che non ha letto');
    }

    /** Quietanza allegata senza testo (scansione): la sezione Tributi vuota porta il motivo. */
    public function testLaSchedaConQuietanzaSenzaTestoDicePerchéITributiMancano(): void
    {
        $percorso = tempnam(sys_get_temp_dir(), 'quietanza');
        $this->assertNotFalse($percorso, 'Non riesco a creare il PDF temporaneo');
        file_put_contents($percorso, pdf_render('<p></p>'));
        $this->daCancellare[] = $percorso;

        $f24Id = $this->delegaAperta(555.55, date('Y-m-d'));
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_receipt_file' => $this->allegatoDiProva($percorso),
        ]);

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();

        $this->assertStringContainsString('Il PDF non contiene testo', $html, 'La scheda non spiega perché i tributi sono vuoti');
    }

    /**
     * Salvare la scheda senza righe, con una quietanza allegata il cui PDF
     * non si lascia leggere, non deve marcare le righe come «ignorate»:
     * nessuna riga è mai comparsa da togliere, e col flag acceso la scheda
     * non rileggerebbe più il documento né avviserebbe — una correzione del
     * parser non recupererebbe quei tributi. Qui le righe non tornano col
     * saldo, prima e dopo il salvataggio.
     */
    public function testIlSalvataggioSenzaRigheNonMarcaIgnorateSeIlPdfNonLeSaLeggere(): void
    {
        F24ImportazioneDiProva::$file = [];

        $protocollo = '41061612345678901-000017';
        $righe      = "ERARIO   1040    2041         999,99              0,00\n";

        $f24Id = $this->delegaAperta(555.55, '2041-06-16');
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_receipt_file'     => $this->allegatoDiProva($this->quietanzaPdf(1000.0, '2041-06-16', $protocollo, $righe)),
            'f24_receipt_protocol' => $protocollo,
        ]);

        $this->withRoutes([
            ['GET', 'f24/form', '\F24ImportazioneDiProva::form'],
            ['POST', 'f24/form', '\F24ImportazioneDiProva::form'],
        ]);

        $pagina = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();
        $this->assertStringContainsString('Tributi non riconosciuti nel PDF allegato', $pagina, 'La scheda deve avvisare prima del salvataggio');

        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $trovato);
        $risposta = $this->withSession($this->sessione())->post('/f24/form/' . $f24Id, [
            'csrf_test_name'       => $trovato[1],
            'f24_due_date'         => date_from_mysql('2041-06-16'),
            'f24_amount'           => '555,55',
            'f24_paid_date'        => date_from_mysql('2041-06-16'),
            'f24_receipt_protocol' => $protocollo,
            'f24_period'           => '06/2041',
            'f24_note'             => 'Modifica salvata senza righe',
        ]);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Il salvataggio senza righe deve riuscire');

        $riga = $this->testDb->query('SELECT f24_lines_ignored FROM ip_f24 WHERE f24_id = ?', [$f24Id])->getRowArray();
        $this->assertFalse(db_bool($riga['f24_lines_ignored']), 'Un PDF illeggibile non deve accendere «righe ignorate»');

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();
        $this->assertStringContainsString('Tributi non riconosciuti nel PDF allegato', $html, 'Dopo il salvataggio la scheda deve ancora avvisare, non tacere');
    }

    /**
     * Il rovescio: con quietanza allegata le cui righe il PDF sa leggere e
     * che la scheda mostra compilate, toglierle e salvare resta una scelta
     * da rispettare — il flag si accende e alla riapertura le righe non
     * ricompaiono dal documento.
     */
    public function testIlSalvataggioSenzaRigheConPdfLeggibileLeMarcaIgnorate(): void
    {
        F24ImportazioneDiProva::$file = [];

        $protocollo = '41061612345678901-000018';
        $righe      = "SEZIONE ERARIO   codice tributo  anno     importi a debito   importi a credito\n"
                    . "ERARIO   1040    2041         1.250,50              0,00\n"
                    . "ERARIO   6099    2040             0,00            250,50\n";

        $f24Id = $this->delegaAperta(555.55, '2041-06-16');
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_receipt_file'     => $this->allegatoDiProva($this->quietanzaPdf(1000.0, '2041-06-16', $protocollo, $righe)),
            'f24_receipt_protocol' => $protocollo,
        ]);

        $this->withRoutes([
            ['GET', 'f24/form', '\F24ImportazioneDiProva::form'],
            ['POST', 'f24/form', '\F24ImportazioneDiProva::form'],
        ]);

        $pagina = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();
        $this->assertStringContainsString('2 tributi letti dalla quietanza', $pagina, 'La scheda deve mostrare le righe lette dal PDF allegato');

        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $trovato);
        $risposta = $this->withSession($this->sessione())->post('/f24/form/' . $f24Id, [
            'csrf_test_name'       => $trovato[1],
            'f24_due_date'         => date_from_mysql('2041-06-16'),
            'f24_amount'           => '555,55',
            'f24_paid_date'        => date_from_mysql('2041-06-16'),
            'f24_receipt_protocol' => $protocollo,
            'f24_period'           => '06/2041',
            'f24_note'             => 'Righe tolte di proposito',
        ]);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Il salvataggio senza righe deve riuscire');

        $riga = $this->testDb->query('SELECT f24_lines_ignored FROM ip_f24 WHERE f24_id = ?', [$f24Id])->getRowArray();
        $this->assertTrue(db_bool($riga['f24_lines_ignored']), 'Le righe tolte da una scheda che le mostrava vanno ricordate come ignorate');

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();
        $this->assertStringNotContainsString('value="1040"', $html, 'Le righe tolte non devono ricomparire dal PDF');
        $this->assertStringNotContainsString('>2 tributi letti dalla quietanza<', $html, 'La scheda non deve annunciare righe che non ha letto');
    }

    /**
     * La scheda mostra i tributi in blocchi per sezione, come nel dettaglio
     * della quietanza: INPS prima di INAIL, ognuno col suo titolo, e la
     * sezione nascosta in ogni riga così il salvataggio la conserva.
     */
    public function testLaSchedaRaggruppaITributiPerSezione(): void
    {
        $f24Id = $this->delegaAperta(1000.0, date('Y-m-d'));

        $this->assertTrue((new App\Models\F24LineModel())->replaceFor($f24Id, [
            ['f24_line_code' => '801234|D', 'f24_line_year' => 2041, 'f24_line_debit' => 254.8, 'f24_line_credit' => 0.0, 'f24_line_section' => 'INAIL', 'f24_line_order' => 1],
            ['f24_line_code' => 'CF', 'f24_line_year' => 2041, 'f24_line_debit' => 745.2, 'f24_line_credit' => 0.0, 'f24_line_section' => 'INPS', 'f24_line_order' => 2],
        ]));

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();

        $this->assertStringContainsString('data-f24-section="INAIL"', $html, 'Manca il blocco INAIL');
        $this->assertStringContainsString('data-f24-section="INPS"', $html, 'Manca il blocco INPS');
        $this->assertStringContainsString('value="801234|D"', $html, 'La causale INAIL completa non compare');
        $this->assertStringContainsString('name="line_section[]" value="INAIL"', $html, 'La sezione non viaggia nascosta nella riga');
        $this->assertLessThan(
            strpos($html, 'data-f24-section="INAIL"'),
            strpos($html, 'data-f24-section="INPS"'),
            'I blocchi seguono l’ordine del dettaglio Agenzia, non quello di salvataggio'
        );
    }

    /**
     * Gli estremi identificativi non sono più testo in sola lettura: sono
     * un campo col valore salvato, così una matricola letta male dalla
     * quietanza si corregge prima di salvare.
     */
    public function testGliEstremiIdentificativiSonoUnCampoModificabile(): void
    {
        $f24Id = $this->delegaAperta(1000.0, date('Y-m-d'));

        $this->assertTrue((new App\Models\F24LineModel())->replaceFor($f24Id, [[
            'f24_line_code' => 'CF', 'f24_line_year' => 2041,
            'f24_line_debit' => 745.20, 'f24_line_credit' => 0.0,
            'f24_line_section' => 'INPS', 'f24_line_details' => '01234567890123456',
            'f24_line_order' => 1,
        ]]), 'La riga di prova non si è salvata');

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();

        $this->assertMatchesRegularExpression(
            '/<input type="text" name="line_details\[\]" [^>]*value="01234567890123456"/',
            $html,
            'Gli estremi non sono un campo modificabile col valore salvato'
        );
        $this->assertStringNotContainsString('type="hidden" name="line_details[]"', $html, 'Gli estremi sono ancora un campo nascosto');
    }

    /**
     * Salvare il modulo con righe di sezioni diverse: sezione, causale col
     * suffisso e anno finiscono in tabella come sono stati mostrati, e alla
     * riapertura le righe tornano nei loro blocchi.
     */
    public function testIlSalvataggioConservaSezioneECausaleInail(): void
    {
        F24ImportazioneDiProva::$file = [];

        $f24Id = $this->delegaAperta(555.55, '2041-06-16');

        $this->withRoutes([
            ['GET', 'f24/form', '\F24ImportazioneDiProva::form'],
            ['POST', 'f24/form', '\F24ImportazioneDiProva::form'],
        ]);

        $pagina = (string) $this->withSession($this->sessione())->get('/f24/form')->response()->getBody();
        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $trovato);

        $risposta = $this->withSession($this->sessione())->post('/f24/form/' . $f24Id, [
            'csrf_test_name'       => $trovato[1],
            'f24_due_date'         => date_from_mysql('2041-06-16'),
            'f24_amount'           => '1.000,00',
            'f24_period'           => '06/2041',
            'line_section'         => ['INPS', 'INAIL'],
            'line_code'            => ['CF', '801234|D'],
            'line_year'            => ['2041', '2041'],
            'line_debit'           => ['745,20', '254,80'],
            'line_credit'          => ['', ''],
            'line_details'         => ['01234567890123456', '0101198001234567|41'],
        ]);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Il modulo con causale INAIL col suffisso deve salvarsi');

        $lines = (new App\Models\F24LineModel())->forF24($f24Id);

        $this->assertCount(2, $lines);
        $this->assertSame('INPS', $lines[0]['f24_line_section']);
        $this->assertSame('INAIL', $lines[1]['f24_line_section']);
        $this->assertSame('801234|D', $lines[1]['f24_line_code']);
        $this->assertSame('01234567890123456', $lines[0]['f24_line_details'], 'La matricola INPS corretta nel campo non si salva');
        $this->assertSame('0101198001234567|41', $lines[1]['f24_line_details'], 'Gli estremi INAIL corretti nel campo non si salvano');

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $f24Id)->response()->getBody();
        $this->assertStringContainsString('data-f24-section="INAIL"', $html, 'Alla riapertura la riga INAIL deve tornare nel suo blocco');
    }

    /**
     * L'elenco F24 mostra per ogni delega i totali a debito e a credito
     * delle sue righe tributi, e in piè di tabella quelli dell'elenco:
     * quanto versato e quanto compensato senza aprire la scheda. Una
     * delega senza righe resta col tratto, come per i documenti assenti.
     */
    public function testLelencoMostraDebitoCreditoDelleRigheETotali(): void
    {
        $conRighe = $this->delegaAperta(1000.0, date('Y-m-d', strtotime('-1 day')));

        $this->assertTrue((new App\Models\F24LineModel())->replaceFor($conRighe, [
            ['f24_line_code' => '1040', 'f24_line_year' => 2041, 'f24_line_debit' => 1250.5, 'f24_line_credit' => 0.0, 'f24_line_section' => 'ERARIO', 'f24_line_order' => 1],
            ['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_debit' => 0.0, 'f24_line_credit' => 250.5, 'f24_line_section' => 'ERARIO', 'f24_line_order' => 2],
        ]));

        $html = (string) $this->withSession($this->sessione())->get('/f24')->response()->getBody();

        $this->assertStringContainsString('A debito', $html);
        $this->assertStringContainsString('A credito', $html);
        $this->assertStringContainsString('1.250,50', $html, 'Il totale a debito della delega non compare');
        $this->assertStringContainsString('250,50', $html, 'Il totale a credito della delega non compare');

        // I totali in piè di tabella sono quelli delle deleghe mostrate
        // (azienda attiva, scadenza nell'anno in contesto): si ricalcolano
        // qui dalle stesse righe, senza dipendere da cosa la copia contiene.
        $anno = date('Y');
        $ids  = array_column(
            $this->testDb->query(
                'SELECT f24_id FROM ip_f24 WHERE company_id = 1 AND f24_due_date >= ? AND f24_due_date <= ?',
                [$anno . '-01-01', $anno . '-12-31']
            )->getResultArray(),
            'f24_id'
        );
        $totali = (new App\Models\F24LineModel())->totalsByF24(array_map('intval', $ids));

        $debito  = array_sum(array_column($totali, 'debit'));
        $credito = array_sum(array_column($totali, 'credit'));

        $this->assertStringContainsString(format_currency($debito), $html, 'Il totale a debito in piè di tabella non torna');
        $this->assertStringContainsString(format_currency($credito), $html, 'Il totale a credito in piè di tabella non torna');
    }

    /**
     * La delega creata dalla quietanza prende il conto di addebito dalla
     * filiale ABI/CAB che il documento stampa, quando in azienda c'è un
     * unico conto con quell'IBAN. Con due conti alla stessa filiale non si
     * sceglie: resta vuoto e lo decide chi guarda la scheda.
     */
    public function testLaDelegaCreataDallaQuietanzaPrendeIlContoDaAbiCab(): void
    {
        $conto = $this->contoDiProva('12345', '67890');
        $righe = "ABI 12345 CAB 67890\n"
               . "ERARIO   1040    2041         1.000,00              0,00\n";

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf(1000.0, '2041-06-16', '41061612345678901-000021', $righe)),
        ];
        $this->postImport();

        $riga = $this->testDb->query('SELECT bank_account_id FROM ip_f24 WHERE f24_receipt_protocol = ?', ['41061612345678901-000021'])->getRowArray();
        $this->assertNotNull($riga, 'La delega creata non esiste');
        $this->assertSame($conto, (int) $riga['bank_account_id'], 'Il conto unico con ABI/CAB della quietanza va sulla delega creata');

        $this->contoDiProva('12345', '67890', 'Conto gemello stessa filiale');

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf(2000.0, '2041-06-16', '41061612345678901-000022', "ABI 12345 CAB 67890\nERARIO   1040    2041         2.000,00              0,00\n")),
        ];
        $this->postImport();

        $riga = $this->testDb->query('SELECT bank_account_id FROM ip_f24 WHERE f24_receipt_protocol = ?', ['41061612345678901-000022'])->getRowArray();
        $this->assertNotNull($riga, 'La seconda delega creata non esiste');
        $this->assertEmpty($riga['bank_account_id'], 'Con due conti alla stessa filiale il conto resta vuoto');
    }

    /**
     * Salvare il modulo con la quietanza appena caricata e i campi dei dati
     * delega vuoti: scadenza presunta, periodo, conto di addebito e gli
     * estremi delle righe arrivano dal documento. Chi li ha già scritti
     * non viene sovrascritto (seconda delega, conto e periodo suoi).
     */
    public function testIlModuloCompilaDatiMancantiDallaQuietanzaCaricata(): void
    {
        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf(1000.0, '2041-06-16', '41061612345678901-000023',
                "ABI 12345 CAB 67890\n"
                . "ERARIO   1040    2041         1.250,50              0,00\n"
                . "ERARIO   6099    2040             0,00            250,50\n")),
        ];

        $conto = $this->contoDiProva('12345', '67890');

        $this->withRoutes([
            ['GET', 'f24/form', '\F24ImportazioneDiProva::form'],
            ['POST', 'f24/form', '\F24ImportazioneDiProva::form'],
        ]);

        $pagina = (string) $this->withSession($this->sessione())->get('/f24/form')->response()->getBody();
        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $trovato);

        $risposta = $this->withSession($this->sessione())->post('/f24/form', [
            'csrf_test_name'       => $trovato[1],
            'f24_due_date'         => '',
            'f24_amount'           => '',
            'f24_period'           => '',
            'f24_paid_date'        => '',
            'f24_receipt_protocol' => '',
            'bank_account_id'      => '',
        ]);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'Il modulo compilato dalla quietanza deve salvarsi');

        $riga = $this->testDb->query(
            'SELECT f24_due_date, f24_period, f24_paid_date, f24_amount, bank_account_id FROM ip_f24 WHERE f24_receipt_protocol = ?',
            ['41061612345678901-000023']
        )->getRowArray();

        $this->assertNotNull($riga, 'La delega non è stata salvata');
        $this->assertSame('2041-06-16', substr((string) $riga['f24_due_date'], 0, 10), 'La scadenza presunta è la data del versamento');
        $this->assertSame('06/2041', $riga['f24_period'], 'Il periodo è il mese del versamento');
        $this->assertSame('2041-06-16', substr((string) $riga['f24_paid_date'], 0, 10));
        $this->assertSame(1000.0, round((float) $riga['f24_amount'], 2));
        $this->assertSame($conto, (int) $riga['bank_account_id'], 'Il conto viene dalla filiale ABI/CAB della quietanza');
    }

    /**
     * Aprendo una delega con quietanza già allegata e campi mancanti, la
     * scheda li mostra compilati dal PDF (periodo e conto); quelli già
     * scritti restano i suoi.
     */
    public function testLaSchedaCompilaPeriodoEContoDallaQuietanzaGiàAllegata(): void
    {
        $conto  = $this->contoDiProva('12345', '67890');
        $pdf    = $this->quietanzaPdf(1000.0, '2041-06-16', '41061612345678901-000024',
            "ABI 12345 CAB 67890\nERARIO   1040    2041         1.000,00              0,00\n");

        $vuota = $this->delegaAperta(555.55, '2041-06-16');
        $this->testDb->table('ip_f24')->where('f24_id', $vuota)->update([
            'f24_receipt_file' => $this->allegatoDiProva($pdf),
        ]);

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $vuota)->response()->getBody();

        $this->assertStringContainsString('value="06/2041"', $html, 'Il periodo mancante si compila dal versamento');
        $this->assertStringContainsString('<option value="' . $conto . '" selected>', $html, 'Il conto mancante si compila dalla filiale ABI/CAB');

        $altra = $this->contoDiProva('99999', '88888', 'Altro conto già scelto');
        $piena = $this->delegaAperta(555.55, '2041-06-16', '01/2041');
        $this->testDb->table('ip_f24')->where('f24_id', $piena)->update([
            'f24_receipt_file' => $this->allegatoDiProva($pdf),
            'bank_account_id'  => $altra,
        ]);

        $html = (string) $this->withSession($this->sessione())->get('/f24/form/' . $piena)->response()->getBody();

        $this->assertStringContainsString('value="01/2041"', $html, 'Il periodo già scritto non si sovrascrive');
        $this->assertStringNotContainsString('value="06/2041"', $html);
        $this->assertStringContainsString('<option value="' . $altra . '" selected>', $html, 'Il conto già scelto non si sovrascrive');
    }

    /** Un conto bancario di prova con l'IBAN che contiene ABI e CAB dati. */
    private function contoDiProva(string $abi, string $cab, string $nome = 'Conto prova ABI/CAB'): int
    {
        $this->testDb->table('ip_bank_accounts')->insert([
            'bank_account_name' => $nome,
            'bank_account_iban' => 'IT00X' . $abi . $cab . '000000000001',
            'company_id'        => 1,
        ]);

        return (int) $this->testDb->insertID();
    }

    /**
     * Una quietanza rifiutata non ferma quelle caricate con lei: quella buona
     * si scrive, quella rifiutata resta senza protocollo e senza allegato con
     * il motivo in pagina, e il suo file viene cancellato.
     *
     * Le regole del modello non possono rifiutare questo update: il parser
     * non produce protocolli oltre i 59 caratteri, quindi il limite di 60 non
     * scatta mai. Il rifiuto che resta è quello del database, che non lascia
     * messaggi di validazione: il motivo è quindi il riepilogo di ripiego.
     */
    public function testAbbinamentoRifiutatoRestaNonAbbinatoConIlMotivo(): void
    {
        $rifiutataId = $this->delegaAperta(1234.56, date('Y-m-d'));
        $accoltaId   = $this->delegaAperta(2345.67, date('Y-m-d', strtotime('+5 days')));
        $versamento  = date('Y-m-d', strtotime('-3 days'));

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneRifiutata::import'],
            ['POST', 'f24/import', '\F24ImportazioneRifiutata::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf(1234.56, $versamento, F24ModelCheRifiuta::PROTOCOLLO)),
            $this->uploadDiProva($this->quietanzaPdf(2345.67, $versamento, '24051612345678901-000002')),
        ];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString('1 / 2', $html, 'L\'esito conta come registrate le quietanze che non lo sono');
        $this->assertStringContainsString(esc('Da abbinare a mano'), $html, 'La quietanza rifiutata risulta abbinata');
        $this->assertStringContainsString('Abbinamento non registrato: salvataggio rifiutato dal database', $html, 'L\'esito non spiega perché la quietanza è rimasta fuori');

        $rifiutata = $this->riga($rifiutataId);

        $this->assertNotNull($rifiutata, 'La delega rifiutata non esiste più');
        $this->assertNull($rifiutata['f24_receipt_protocol'], 'Il protocollo è stato scritto nonostante il rifiuto');
        $this->assertNull($rifiutata['f24_receipt_file'], 'L\'allegato è stato scritto nonostante il rifiuto');
        $this->assertNull($rifiutata['f24_paid_date'], 'La data di versamento è stata scritta nonostante il rifiuto');

        $accolta = $this->riga($accoltaId);

        $this->assertNotNull($accolta, 'La delega da abbinare non esiste più');
        $this->assertSame('24051612345678901-000002', $accolta['f24_receipt_protocol'], 'La quietanza buona non è stata abbinata dopo quella rifiutata');
        $this->assertSame($versamento, substr((string) $accolta['f24_paid_date'], 0, 10), 'La data di versamento della quietanza buona non è stata scritta');
        $this->assertNotSame('', (string) $accolta['f24_receipt_file'], 'La quietanza buona risulta abbinata senza allegato');
        $this->assertFileExists(WRITEPATH . 'uploads/f24/' . $accolta['f24_receipt_file'], 'L\'allegato della quietanza buona non c\'è');

        // Due file: l'allegato della quietanza accolta e quello della
        // rifiutata, che ora resta in attesa invece di essere cancellato.
        $this->assertCount(
            2,
            array_diff($this->allegatiSalvati(), $this->allegatiPrima),
            'La quietanza rifiutata non è stata conservata con il suo file'
        );

        $pending = $this->pending();
        $this->assertCount(1, $pending, 'La quietanza rifiutata non è finita fra quelle da abbinare');
        $this->assertSame(F24ModelCheRifiuta::PROTOCOLLO, $pending[0]['receipt_protocol']);
    }

    /**
     * Due deleghe con lo stesso importo e scadenze equidistanti dalla data del
     * versamento: non c'è un criterio per scegliere. La quietanza resta da
     * abbinare a mano con l'elenco delle candidate, e non nasce un terzo F24
     * — che segnerebbe pagato un debito in più lasciando aperte le due vere.
     */
    public function testRateEquidistantiRestanoDaAbbinareSenzaCrearneUnaNuova(): void
    {
        $importo    = 4321.98;
        $versamento = date('Y-m-d', strtotime('-1 day'));

        $prima   = $this->delegaAperta($importo, date('Y-m-d', strtotime('-11 days')));
        $seconda = $this->delegaAperta($importo, date('Y-m-d', strtotime('+9 days')));

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, $versamento, '24051612345678903-000003')),
        ];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString('0 / 1', $html, 'La quietanza ambigua è contata come registrata');
        $this->assertStringContainsString(esc('Da abbinare a mano'), $html, 'La quietanza ambigua non risulta da abbinare');
        $this->assertStringContainsString('Più deleghe con lo stesso importo', $html, 'L\'esito non dice perché la quietanza non è stata abbinata');
        // Il doppio apice ancora il collegamento all'id intero: senza,
        // «f24/form/1» passerebbe anche con un id 10 o 12 in pagina.
        $this->assertStringContainsString(site_url('f24/form/' . $prima) . '"', $html, 'L\'esito non elenca la prima delega candidata');
        $this->assertStringContainsString(site_url('f24/form/' . $seconda) . '"', $html, 'L\'esito non elenca la seconda delega candidata');
        $this->assertStringContainsString(
            'scadenza ' . date_from_mysql(date('Y-m-d', strtotime('-11 days'))),
            $html,
            'L\'elenco delle candidate non dice quale scadenza hanno le deleghe'
        );
        $this->assertStringNotContainsString('f24/form/0', $html, 'L\'esito collega un F24 che non esiste');

        $righe = (int) $this->testDb->query(
            'SELECT COUNT(*) AS n FROM ip_f24 WHERE f24_amount = ?',
            [$importo]
        )->getRow()->n;

        $this->assertSame(2, $righe, 'La quietanza ambigua ha creato un terzo F24');

        foreach ([$prima, $seconda] as $f24Id) {
            $riga = $this->riga($f24Id);

            $this->assertNotNull($riga, 'Una delle deleghe candidate non esiste più');
            $this->assertNull($riga['f24_receipt_file'], 'La quietanza è finita su una delega scelta a caso');
            $this->assertNull($riga['f24_receipt_protocol'], 'Il protocollo è finito su una delega scelta a caso');
        }

        // La quietanza ambigua non si butta più: il file resta e la riga è
        // nell'elenco da abbinare a mano, senza ricaricare il PDF.
        $this->assertCount(
            1,
            array_diff($this->allegatiSalvati(), $this->allegatiPrima),
            'La quietanza ambigua non è stata conservata'
        );

        $pending = $this->pending();
        $this->assertCount(1, $pending, 'La quietanza ambigua non è finita fra quelle da abbinare');
        $this->assertSame($importo, round((float) $pending[0]['receipt_amount'], 2));
        $this->assertFileExists(WRITEPATH . 'uploads/f24/' . $pending[0]['receipt_file'], 'Il file della quietanza in attesa non c\'è');
        $this->assertStringContainsString(esc('Quietanze da abbinare'), $html, 'L\'elenco delle quietanze in attesa non compare');
    }

    /**
     * Due importazioni che scelgono la stessa delega: la seconda non la
     * sovrascrive. La delega resta con la quietanza della prima e l'esito
     * della seconda dice che è stata presa nel frattempo, senza lasciare il
     * proprio file in writable/.
     */
    public function testDelegaAbbinataNelFrattempoNonVieneSovrascritta(): void
    {
        $importo   = 7654.32;
        $altraData = date('Y-m-d', strtotime('-40 days'));
        $f24Id     = $this->delegaAperta($importo, date('Y-m-d'), '06/2026');

        F24ModelConcorrente::$vintaDa       = $f24Id;
        F24ModelConcorrente::$dataDellAltra = $altraData;
        F24ModelConcorrente::$elimina       = false;

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneConcorrente::import'],
            ['POST', 'f24/import', '\F24ImportazioneConcorrente::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, date('Y-m-d', strtotime('-3 days')), '24051612345678904-000004')),
        ];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString('0 / 1', $html, 'La quietanza non allegata è contata come registrata');
        $this->assertStringContainsString(esc('Da abbinare a mano'), $html, 'La quietanza non allegata risulta abbinata');
        $this->assertStringContainsString('La delega scelta non è più disponibile', $html, 'L\'esito non dice che la delega non era più libera');
        $this->assertStringContainsString(site_url('f24/form/' . $f24Id) . '"', $html, 'L\'esito non collega la delega che ha preso la quietanza');
        $this->assertStringContainsString(
            'scadenza ' . date_from_mysql(date('Y-m-d')) . ' · 06/2026',
            $html,
            'L\'esito non dice quale delega era in gioco, con il suo periodo'
        );

        $riga = $this->riga($f24Id);

        $this->assertNotNull($riga, 'La delega non esiste più');
        $this->assertSame('quietanza-dell-altra.pdf', $riga['f24_receipt_file'], 'La seconda importazione ha sovrascritto la quietanza della prima');
        $this->assertSame('24051612345678909-000009', $riga['f24_receipt_protocol'], 'Il protocollo della prima importazione è stato sovrascritto');
        $this->assertSame($altraData, substr((string) $riga['f24_paid_date'], 0, 10), 'La data di versamento della prima importazione è stata sovrascritta');

        $this->assertCount(
            1,
            array_diff($this->allegatiSalvati(), $this->allegatiPrima),
            'La quietanza lasciata fuori non è stata conservata'
        );

        $this->assertCount(1, $this->pending(), 'La quietanza lasciata fuori non è finita fra quelle da abbinare');
    }

    /**
     * Zero righe toccate può voler dire anche che la delega non esiste più:
     * il messaggio resta neutro e non si collega una pagina che non c'è.
     */
    public function testDelegaEliminataNelFrattempoRestaSenzaCollegamento(): void
    {
        $importo = 8765.43;
        $f24Id   = $this->delegaAperta($importo, date('Y-m-d'));

        F24ModelConcorrente::$vintaDa = $f24Id;
        F24ModelConcorrente::$elimina = true;

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneConcorrente::import'],
            ['POST', 'f24/import', '\F24ImportazioneConcorrente::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, date('Y-m-d', strtotime('-3 days')), '24051612345678905-000005')),
        ];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString('0 / 1', $html, 'La quietanza senza delega è contata come registrata');
        $this->assertStringContainsString(esc('Da abbinare a mano'), $html, 'La quietanza senza delega risulta abbinata');
        $this->assertStringContainsString('La delega scelta non è più disponibile', $html, 'L\'esito non spiega perché la quietanza è rimasta fuori');
        $this->assertStringNotContainsString(site_url('f24/form/' . $f24Id) . '"', $html, 'L\'esito collega una delega che non esiste più');

        $this->assertNull($this->riga($f24Id), 'La delega eliminata è ricomparsa');

        $this->assertCount(
            1,
            array_diff($this->allegatiSalvati(), $this->allegatiPrima),
            'La quietanza rimasta senza delega non è stata conservata'
        );

        $this->assertCount(1, $this->pending(), 'La quietanza rimasta senza delega non è finita fra quelle da abbinare');
    }

    /**
     * La quietanza ambigua resta in attesa; da lì si abbina alla delega giusta
     * con un POST, senza ricaricare il PDF. Il file passa alla delega, la riga
     * in attesa sparisce e l'altra candidata resta aperta.
     */
    public function testLaQuietanzaInAttesaSiAbbinaConUnClic(): void
    {
        $importo    = 4322.97;
        $versamento = date('Y-m-d', strtotime('-1 day'));
        $protocollo = '24051612345678906-000006';

        $prima   = $this->delegaAperta($importo, date('Y-m-d', strtotime('-11 days')));
        $seconda = $this->delegaAperta($importo, date('Y-m-d', strtotime('+9 days')));

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, $versamento, $protocollo)),
        ];

        $this->postImport();

        $pending = $this->pending();
        $this->assertCount(1, $pending, 'La quietanza ambigua non è in attesa');

        $file    = (string) $pending[0]['receipt_file'];
        $risposta = $this->withSession($this->sessione())->post('/f24/import/attach/' . (int) $pending[0]['receipt_id'], [
            'csrf_test_name' => $this->token(),
            'f24_id'         => (string) $seconda,
        ]);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'L\'abbinamento non torna all\'elenco');

        $riga = $this->riga($seconda);
        $this->assertSame($protocollo, $riga['f24_receipt_protocol'], 'Il protocollo non è finito sulla delega');
        $this->assertSame($versamento, substr((string) $riga['f24_paid_date'], 0, 10), 'La data di versamento non è finita sulla delega');
        $this->assertSame($file, $riga['f24_receipt_file'], 'Il file della quietanza non è finito sulla delega');
        $this->assertFileExists(WRITEPATH . 'uploads/f24/' . $file, 'Il file della quietanza è sparito');

        $this->assertCount(0, $this->pending(), 'La quietanza abbinata è rimasta in elenco');
        $this->assertNull($this->riga($prima)['f24_receipt_file'], 'La quietanza è finita sulla delega sbagliata');
    }

    /** Scartare una quietanza in attesa toglie anche il suo file. */
    public function testLaQuietanzaInAttesaSiScartaConIlFile(): void
    {
        $importo = 4323.96;

        $this->delegaAperta($importo, date('Y-m-d', strtotime('-11 days')));
        $this->delegaAperta($importo, date('Y-m-d', strtotime('+9 days')));

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneDiProva::import'],
            ['POST', 'f24/import', '\F24ImportazioneDiProva::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, date('Y-m-d', strtotime('-1 day')), '')),
        ];

        $this->postImport();

        $pending = $this->pending();
        $this->assertCount(1, $pending);
        $file = (string) $pending[0]['receipt_file'];

        $this->withSession($this->sessione())->post('/f24/import/discard/' . (int) $pending[0]['receipt_id'], [
            'csrf_test_name' => $this->token(),
        ]);

        $this->assertCount(0, $this->pending(), 'La quietanza scartata è ancora in elenco');
        $this->assertFileDoesNotExist(WRITEPATH . 'uploads/f24/' . $file, 'Il file della quietanza scartata è rimasto in writable/');
    }

    /**
     * Copia un PDF nella cartella vera degli allegati F24 e torna il nome
     * salvato: i file nati nel test li toglie il tearDown, confrontando la
     * cartella con com'era all'inizio.
     */
    private function allegatoDiProva(string $percorso): string
    {
        $nome = 'test-f24-' . bin2hex(random_bytes(6)) . '.pdf';

        copy($percorso, WRITEPATH . 'uploads/f24/' . $nome);

        return $nome;
    }

    /** @return list<array<string, mixed>> */
    private function pending(): array
    {
        return $this->testDb->table('ip_f24_receipts')->orderBy('receipt_id', 'ASC')->get()->getResultArray();
    }

    /** Token CSRF della pagina di importazione, per i POST che non hanno file. */
    private function token(): string
    {
        $pagina = (string) $this->withSession($this->sessione())->get('/f24/import')->response()->getBody();

        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $trovato);

        $this->assertNotSame('', $trovato[1] ?? '', 'Nessun token CSRF nella pagina di importazione');

        return $trovato[1];
    }

    /** I campi della quietanza di una delega, per le asserzioni sul rifiuto. */
    private function riga(int $f24Id): ?array
    {
        return $this->testDb->query(
            'SELECT f24_paid_date, f24_receipt_file, f24_receipt_protocol FROM ip_f24 WHERE f24_id = ?',
            [$f24Id]
        )->getRowArray();
    }

    /**
     * Se la creazione dell'F24 dalla quietanza viene rifiutata, l'esito non
     * deve dire «F24 creato» con un collegamento a un id 0: la quietanza
     * resta da abbinare a mano, con il motivo, e il file appena salvato non
     * rimane orfano in writable/.
     */
    public function testCreazioneRifiutataRestaNonAbbinataConIlMotivo(): void
    {
        // Importo che nessuna delega della copia può avere: la quietanza non
        // trova un F24 corrispondente e passa dal ramo di creazione.
        $importo = 998877.61;

        $this->withRoutes([
            ['GET', 'f24/import', '\F24ImportazioneCreazioneRifiutata::import'],
            ['POST', 'f24/import', '\F24ImportazioneCreazioneRifiutata::import'],
        ]);

        F24ImportazioneDiProva::$file = [
            $this->uploadDiProva($this->quietanzaPdf($importo, date('Y-m-d', strtotime('-3 days')), '24051612345678902-000002')),
        ];

        $html = (string) $this->postImport()->response()->getBody();

        $this->assertStringContainsString(esc('Da abbinare a mano'), $html, 'La quietanza non registrata risulta creata');
        $this->assertStringNotContainsString(esc('F24 creato'), $html, 'La quietanza non registrata porta il badge della creazione');
        $this->assertStringContainsString('La scadenza non è una data valida', $html, 'L\'esito non spiega perché la quietanza è rimasta fuori');
        $this->assertStringContainsString('0 / 1', $html, 'L\'esito conta come registrata una quietanza che non lo è');
        $this->assertStringNotContainsString('f24/form/0', $html, 'L\'esito collega un id 0');

        $righe = (int) $this->testDb->query(
            'SELECT COUNT(*) AS n FROM ip_f24 WHERE f24_amount = ?',
            [$importo]
        )->getRow()->n;

        $this->assertSame(0, $righe, 'La quietanza rifiutata ha comunque creato un F24');

        $this->assertCount(
            1,
            array_values(array_diff($this->allegatiSalvati(), $this->allegatiPrima)),
            'La quietanza non registrata non è stata conservata'
        );

        $pending = $this->pending();
        $this->assertCount(1, $pending, 'La quietanza non registrata non è finita fra quelle da abbinare');
        $this->assertSame($importo, round((float) $pending[0]['receipt_amount'], 2));
    }

    /**
     * Una quietanza in attesa porta in cima le deleghe con lo stesso importo
     * e ne preseleziona una: quella più vicina al versamento. Sono le
     * candidate che l'abbinamento automatico non ha saputo distinguere, e
     * cercarle fra tutte le deleghe aperte era il lavoro da fare a mano.
     */
    public function testLaQuietanzaInAttesaPreselezionaLaDelegaPiuVicina(): void
    {
        $importo = 7632.19;
        $vicina  = $this->delegaAperta($importo, date('Y-m-d', strtotime('-4 days')));
        $lontana = $this->delegaAperta($importo, date('Y-m-d', strtotime('+40 days')));
        $altra   = $this->delegaAperta(111.11, date('Y-m-d'));

        $this->testDb->query(
            'INSERT INTO ip_f24_receipts (company_id, receipt_amount, receipt_date, receipt_file, receipt_original, receipt_created) VALUES (1, ?, ?, ?, ?, ?)',
            [$importo, date('Y-m-d', strtotime('-1 day')), 'quietanza-in-attesa.pdf', 'quietanza.pdf', date('Y-m-d H:i:s')]
        );

        // esc(..., 'attr') codifica anche lo spazio nel label del gruppo:
        // si confronta il testo che il browser mostra, non l'HTML grezzo.
        $html = html_entity_decode(
            (string) $this->withSession($this->sessione())->get('/f24/import')->response()->getBody(),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $this->assertStringContainsString('Stesso importo', $html, 'Le deleghe di pari importo non sono raggruppate');
        $this->assertMatchesRegularExpression(
            '/<option value="' . $vicina . '" selected>/',
            $html,
            'La delega più vicina al versamento non è preselezionata'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<option value="' . $lontana . '" selected>/',
            $html,
            'La delega lontana dal versamento è stata preselezionata'
        );

        // Le deleghe di importo diverso restano raggiungibili, ma dopo.
        $this->assertLessThan(
            strpos($html, 'value="' . $altra . '"'),
            strpos($html, 'value="' . $vicina . '"'),
            'La delega di pari importo deve venire prima delle altre'
        );
    }

    /**
     * La lettura dal vivo della quietanza rinnova il token CSRF e lo
     * restituisce: il modulo aperto salva con quello nuovo, altrimenti il
     * salvataggio subito dopo verrebbe rifiutato.
     */
    public function testParseReceiptRestituisceIlTokenPerIlSalvataggio(): void
    {
        $pagina = (string) $this->withSession($this->sessione())->get('/f24/form')->response()->getBody();
        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $m);
        $token = $m[1] ?? '';
        $this->assertNotSame('', $token, 'Nessun token CSRF nel modulo F24');

        // Il token viaggia nel cookie come nel browser, che lo rimanda a ogni
        // POST della stessa pagina.
        $cookieNome      = config('Security')->cookieName;
        $cookiePrecedente = $_COOKIE[$cookieNome] ?? null;
        $_COOKIE[$cookieNome] = $token;

        try {
            // La deroga al rinnovo vale per la richiesta sola: dopo, il
            // rinnovo deve essere di nuovo acceso, altrimenti il primo POST
            // che lo spegne lo toglie a tutto il processo.
            $this->assertTrue(config('Security')->regenerate, 'Il rinnovo del token era già spento prima della prova');

            $risposta = $this->withSession($this->sessione())
                ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->post('/f24/parse_receipt', ['csrf_test_name' => $token]);

            // Senza file la risposta è 422, ma non deve essere un rifiuto CSRF.
            $this->assertNotSame(403, $risposta->response()->getStatusCode(), 'parse_receipt non deve rifiutare il token per CSRF');
            $this->assertTrue(config('Security')->regenerate, 'parse_receipt lascia spento il rinnovo del token');

            // La lettura rinnova il token e lo restituisce: il modulo aperto
            // salva con quello, non con il token vecchio.
            $letta = json_decode((string) $risposta->response()->getBody(), true);
            $nuovo = is_array($letta) ? (string) ($letta['csrf'] ?? '') : '';
            $this->assertNotSame('', $nuovo, 'La lettura della quietanza non restituisce il token nuovo');
            $_COOKIE[$cookieNome] = $nuovo;

            $salva = $this->withSession($this->sessione())->post('/f24/form', [
                'csrf_test_name' => $nuovo,
                'f24_due_date'   => date_from_mysql('2026-04-16'),
                'f24_amount'     => '100,00',
                'f24_period'     => '04/2026',
            ]);

            $this->assertNotSame(403, $salva->response()->getStatusCode(), 'Il salvataggio dopo parse_receipt non deve fallire per CSRF');
        } finally {
            if ($cookiePrecedente === null) {
                unset($_COOKIE[$cookieNome]);
            } else {
                $_COOKIE[$cookieNome] = $cookiePrecedente;
            }
        }
    }

    /**
     * La quietanza di un'altra azienda non si apre nel browser: l'id nell'URL
     * non basta.
     */
    public function testLaQuietanzaDiAltraAziendaNonSiApre(): void
    {
        $pdf = $this->quietanzaPdf(1234.56, date('Y-m-d'), '24051612345678901-000099');

        $this->testDb->query(
            'INSERT INTO ip_f24 (company_id, f24_due_date, f24_amount, f24_receipt_file) VALUES (2, ?, ?, ?)',
            [date('Y-m-d'), 1234.56, $this->allegatoDiProva($pdf)]
        );
        $idF24 = (int) $this->testDb->insertID();

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->withSession($this->sessione())->get('/f24/receipt/view/' . $idF24);
    }

    /**
     * Il POST sul form di un'altra azienda non deve modificare la delega altrui.
     */
    public function testPostFormDiAltraAziendaNonModificaLaDelega(): void
    {
        $this->testDb->query(
            'INSERT INTO ip_f24 (company_id, f24_due_date, f24_amount, f24_period) VALUES (2, ?, ?, ?)',
            ['2026-04-16', 100.00, '04/2026']
        );
        $idF24 = (int) $this->testDb->insertID();

        $pagina = (string) $this->withSession($this->sessione())->get('/f24/form')->response()->getBody();
        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $m);
        $token = $m[1] ?? '';

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->withSession($this->sessione())->post('/f24/form/' . $idF24, [
            'csrf_test_name' => $token,
            'f24_due_date'   => date_from_mysql('2026-04-16'),
            'f24_amount'     => '999,00',
            'f24_period'     => '04/2026',
        ]);
    }

    /**
     * Una quietanza in attesa di un'altra azienda non si apre: il file sta in
     * writable/ ed è servito dietro autenticazione.
     */
    public function testQuietanzaInAttesaDiAltraAziendaNonSiApre(): void
    {
        $pdf = $this->quietanzaPdf(10.0, date('Y-m-d'), '24051612345678901-000098');
        $this->testDb->table('ip_f24_receipts')->insert([
            'company_id'       => 2,
            'receipt_amount'   => 10.0,
            'receipt_date'     => date('Y-m-d'),
            'receipt_protocol' => '24051612345678901-000098',
            'receipt_file'     => $this->allegatoDiProva($pdf),
            'receipt_original' => 'quietanza.pdf',
            'receipt_reason'   => 'test',
            'receipt_created'  => date('Y-m-d H:i:s'),
        ]);
        $id = (int) $this->testDb->insertID();

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->withSession($this->sessione())->get('/f24/import/file/view/' . $id);
    }

    /**
     * Il modello e la quietanza allegati si possono rimuovere separatamente:
     * il file sparisce dal disco, il riferimento in banca dati viene azzerato
     * e l'altro documento resta.
     */
    public function testRimuovereUnDocumentoEliminaIlFileESvuotaIlRiferimento(): void
    {
        $pdf = $this->quietanzaPdf(1234.56, date('Y-m-d'), '24051612345678901-000077');

        $f24Id     = $this->delegaAperta(1234.56, date('Y-m-d'));
        $modello   = $this->allegatoDiProva($pdf);
        $quietanza = $this->allegatoDiProva($pdf);
        $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->update([
            'f24_file'         => $modello,
            'f24_receipt_file' => $quietanza,
        ]);

        $risposta = $this->withSession($this->sessione())->post('/f24/remove-document/' . $f24Id . '/receipt', [
            'csrf_test_name' => $this->token(),
        ]);

        $this->assertSame(302, $risposta->response()->getStatusCode(), 'La rimozione deve tornare alla scheda');
        $this->assertFileDoesNotExist(WRITEPATH . 'uploads/f24/' . $quietanza, 'Il file della quietanza rimosso deve sparire dal disco');
        $this->assertFileExists(WRITEPATH . 'uploads/f24/' . $modello, 'Il modello non va toccato rimuovendo la quietanza');

        $riga = $this->testDb->table('ip_f24')->where('f24_id', $f24Id)->get()->getRowArray();
        $this->assertNull($riga['f24_receipt_file'], 'Il riferimento alla quietanza deve essere azzerato');
        $this->assertSame($modello, $riga['f24_file'], 'Il riferimento al modello deve restare');
    }

    /**
     * Una delega aperta, senza quietanza, con l'importo e la scadenza dati e,
     * se serve, il periodo: è quello che compare accanto alla scadenza
     * nell'esito.
     */
    private function delegaAperta(float $importo, string $scadenza, ?string $periodo = null): int
    {
        $this->testDb->query(
            'INSERT INTO ip_f24 (company_id, f24_due_date, f24_amount, f24_period, f24_note) VALUES (1, ?, ?, ?, ?)',
            [$scadenza, $importo, $periodo, 'Collaudo quietanza']
        );

        return (int) $this->testDb->insertID();
    }

    /** Un PDF con le etichette che il parser riconosce. */
    private function quietanzaPdf(float $importo, string $versamento, string $protocollo, string $righe = ''): string
    {
        $html = '<h1>QUIETANZA DI VERSAMENTO</h1>'
            . ($righe !== '' ? '<pre>' . esc($righe) . '</pre>' : '')
            . '<p>IMPORTO VERSATO ' . number_format($importo, 2, ',', '.') . '</p>'
            . '<p>DATA DEL VERSAMENTO ' . date_from_mysql($versamento) . '</p>'
            . '<p>PROTOCOLLO TELEMATICO ' . $protocollo . '</p>';

        $percorso = tempnam(sys_get_temp_dir(), 'quietanza');
        $this->assertNotFalse($percorso, 'Non riesco a creare il PDF temporaneo');

        file_put_contents($percorso, pdf_render($html));
        $this->daCancellare[] = $percorso;

        return $percorso;
    }

    /** Il PDF come upload valido per il controller (senza upload HTTP). */
    private function uploadDiProva(string $percorso): UploadedFile
    {
        return new QuietanzaDiProva($percorso, 'quietanza.pdf', 'application/pdf', (int) filesize($percorso), UPLOAD_ERR_OK);
    }

    /** POST /f24/import con un token CSRF preso dalla pagina. */
    private function postImport()
    {
        $pagina = (string) $this->withSession($this->sessione())->get('/f24/import')->response()->getBody();

        preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"/', $pagina, $trovato);

        $this->assertNotSame('', $trovato[1] ?? '', 'Nessun token CSRF nella pagina di importazione');

        return $this->withSession($this->sessione())->post('/f24/import', ['csrf_test_name' => $trovato[1]]);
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

    /** @return list<string> */
    private function allegatiSalvati(): array
    {
        $cartella = WRITEPATH . 'uploads/f24';

        return is_dir($cartella) ? array_values(array_filter(glob($cartella . '/*') ?: [], 'is_file')) : [];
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

/**
 * Il controller vero dell'importazione, con i file presi da qui invece che dal
 * POST: la sola cosa che un test CLI non può costruire è l'upload.
 *
 * Non final: i controller di prova qui sotto lo estendono per sostituire il
 * solo modello, lasciando intatta l'importazione.
 */
class F24ImportazioneDiProva extends F24
{
    /** @var list<UploadedFile> */
    public static array $file = [];

    protected function receiptFiles(): array
    {
        return self::$file;
    }

    protected function receiptUpload(): mixed
    {
        return self::$file[0] ?? null;
    }

    protected function formReceiptFile(): mixed
    {
        return self::$file[0] ?? null;
    }
}

/**
 * Il controller dell'importazione con un modello che rifiuta una quietanza
 * sola, come il database che non scrive la riga.
 */
final class F24ImportazioneRifiutata extends F24ImportazioneDiProva
{
    public function __construct()
    {
        $this->model = new F24ModelCheRifiuta();
    }
}

/**
 * Il controller dell'importazione in cui un'altra importazione abbina la
 * delega mentre questa la sta ancora elaborando.
 */
final class F24ImportazioneConcorrente extends F24ImportazioneDiProva
{
    public function __construct()
    {
        $this->model = new F24ModelConcorrente();
    }
}

/**
 * Il modello che simula l'altra importazione: l'elenco delle deleghe libere
 * viene letto, poi la delega scelta riceve la quietanza dell'altra mentre
 * questa importazione ha già in mano il proprio file.
 */
final class F24ModelConcorrente extends F24Model
{
    /** La delega che l'altra importazione si aggiudica. */
    public static int $vintaDa = 0;

    /** La data di versamento che scrive l'altra importazione. */
    public static string $dataDellAltra = '';

    /** true per l'altro esito possibile: la delega sparisce invece di essere presa. */
    public static bool $elimina = false;

    public function withoutReceipt(): array
    {
        $elenco = parent::withoutReceipt();

        // L'altra importazione arriva mentre questa sta elaborando il POST:
        // la lettura della pagina (GET) non è una seconda importazione, e
        // agire lì sposterebbe il conflitto prima del caricamento vero.
        if (strtoupper(service('request')->getMethod()) !== 'POST') {
            return $elenco;
        }

        if (self::$elimina) {
            $this->db->table($this->table)->where('f24_id', self::$vintaDa)->delete();

            return $elenco;
        }

        $this->db->table($this->table)
            ->where('f24_id', self::$vintaDa)
            ->update([
                'f24_receipt_file'     => 'quietanza-dell-altra.pdf',
                'f24_receipt_protocol' => '24051612345678909-000009',
                'f24_paid_date'        => self::$dataDellAltra,
            ]);

        return $elenco;
    }
}

/**
 * Il modello che non scrive la quietanza con il protocollo indicato e lascia
 * passare le altre: così lo stesso caricamento contiene un rifiuto e un
 * successo, e si vede che il primo non ferma il secondo.
 */
final class F24ModelCheRifiuta extends F24Model
{
    public const PROTOCOLLO = '24051612345678901-000001';

    public function attachReceipt(int $f24Id, array $row): string
    {
        if (($row['f24_receipt_protocol'] ?? null) === self::PROTOCOLLO) {
            return 'rejected';
        }

        return parent::attachReceipt($f24Id, $row);
    }
}

/**
 * Il controller dell'importazione con un modello che rifiuta la creazione,
 * come farebbe una regola di validazione sulla riga nuova.
 */
final class F24ImportazioneCreazioneRifiutata extends F24ImportazioneDiProva
{
    public function __construct()
    {
        $this->model = new F24ModelCheRifiutaLaCreazione();
    }
}

/** Il modello che non inserisce: saveRecord() torna 0 e un errore lo spiega. */
final class F24ModelCheRifiutaLaCreazione extends F24Model
{
    public function insert($row = null, bool $returnID = true)
    {
        return false;
    }

    /** Come quando una regola di validazione rifiuta la riga. */
    public function errors(bool $forceDB = false): array
    {
        return ['f24_due_date' => 'La scadenza non è una data valida'];
    }
}

/**
 * Un file caricato che si lascia validare e spostare come un upload vero.
 */
final class QuietanzaDiProva extends UploadedFile
{
    public function isValid(): bool
    {
        return true;
    }

    public function move(string $targetPath, ?string $name = null, bool $overwrite = false)
    {
        $destinazione = rtrim($targetPath, '/') . '/' . ($name ?? $this->getClientName());

        copy($this->getPathname(), $destinazione);

        return $this;
    }
}
