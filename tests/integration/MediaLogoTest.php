<?php

use App\Libraries\SvgRasterizer;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Il logo dell'accesso e quello dell'azienda nelle email, serviti come file
 * invece che come data URI.
 *
 * La pagina di login è pubblica e il client di posta del destinatario non ha
 * una sessione: le rotte devono rispondere a chiunque e non devono poter
 * servire un file scelto da chi chiama (il nome viene dalle impostazioni o
 * dalla scheda azienda, mai dall'URL).
 *
 * Gira sulla copia del database, in transazione: le impostazioni provvisorie
 * non restano. Stessa infrastruttura di McpKeyRevealTest.
 *
 * @internal
 */
final class MediaLogoTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    // $testDb e non $db: CIUnitTestCase dichiara già $db senza tipo.
    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    private string $file = '';

    private string $fileAzienda = '';

    private int $azienda = 0;

    private string $cacheDir = '';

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
            $this->testDb->query('SELECT count(*) AS n FROM ip_settings');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        $this->testDb->transBegin();

        // La conversione SVG → PNG non deve dipendere da Imagick o rsvg sul
        // sistema che esegue i test: un convertitore finto restituisce il PNG
        // di prova, e il test controlla che la rotta lo serva davvero.
        $this->cacheDir = WRITEPATH . 'cache/logo-test-' . uniqid('', true);
        SvgRasterizer::replaceShared(new SvgRasterizer(
            fn (string $svg): string => $this->png(),
            $this->cacheDir
        ));

        $this->file = 'logo-test-' . uniqid('', true) . '.svg';

        file_put_contents(
            WRITEPATH . 'uploads/' . $this->file,
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"></svg>'
        );

        $this->setLogo($this->file);

        // Logo dell'azienda per la testata delle email: un PNG vero, perché la
        // rotta lo legge dal disco e un file vuoto nasconderebbe un percorso
        // sbagliato.
        $azienda       = $this->testDb->query('SELECT company_id FROM ip_companies ORDER BY company_id LIMIT 1')->getRow();
        $this->azienda = (int) ($azienda->company_id ?? 0);
        $this->fileAzienda = 'logo-company-' . uniqid('', true) . '.png';

        file_put_contents(WRITEPATH . 'uploads/' . $this->fileAzienda, $this->png());

        $this->testDb->query(
            'UPDATE ip_companies SET invoice_logo = ? WHERE company_id = ?',
            [$this->fileAzienda, $this->azienda]
        );
    }

    protected function tearDown(): void
    {
        SvgRasterizer::replaceShared(null);

        if ($this->cacheDir !== '' && is_dir($this->cacheDir)) {
            foreach (glob($this->cacheDir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->cacheDir);
        }

        foreach ([$this->file, $this->fileAzienda] as $file) {
            if ($file !== '' && is_file(WRITEPATH . 'uploads/' . $file)) {
                unlink(WRITEPATH . 'uploads/' . $file);
            }
        }

        if ($this->testDb !== null) {
            $this->testDb->transRollback();
            $this->testDb->close();
        }

        config('Database')->tests = $this->originalTests;
        $this->resetConnections();

        parent::tearDown();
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

    private function setLogo(string $file): void
    {
        (new SettingModel())->setSetting('login_logo', $file);

        // La cache statica è piatta e per richiesta: il test la scrive in
        // processo, la rotta la rilegge dallo stesso.
        SettingModel::resetCache();
    }

    public function testUrlDelLogoPortaLaVersioneDelFile(): void
    {
        $url = logo_url('login');

        $this->assertStringContainsString('logo/login', $url);
        $this->assertStringNotContainsString('logo/login.svg', $url, 'Niente estensione: in produzione un nginx intercetta i percorsi con estensione e risponde 404 prima di PHP');
        $this->assertStringContainsString(
            '?v=' . substr((string) md5_file(WRITEPATH . 'uploads/' . $this->file), 0, 8),
            $url
        );
    }

    /**
     * Il motivo del passaggio all'impronta: un deploy riscrive la data di ogni
     * file scaricato, quindi con filemtime l'indirizzo del logo cambiava a
     * ogni rilascio anche restando lo stesso disegno, e i browser lo
     * riscaricavano per niente. La versione deve seguire i byte.
     */
    public function testUnaNuovaDataNonCambiaLaVersioneDelLogo(): void
    {
        $prima = logo_url('login');

        touch(WRITEPATH . 'uploads/' . $this->file, time() + 3600);
        clearstatcache(true, WRITEPATH . 'uploads/' . $this->file);

        $this->assertSame(
            $prima,
            logo_url('login'),
            'La versione del logo segue la data di modifica: un logo intatto cambierebbe indirizzo a ogni rilascio'
        );
    }

    public function testServeIlLogoCaricato(): void
    {
        $result = $this->get('logo/login');

        $result->assertOK();
        $this->assertSame('image/svg+xml', $result->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('<svg', $result->getBody() ?? '');
        $this->assertStringContainsString('immutable', $result->response()->getHeaderLine('Cache-Control'));
    }

    /**
     * Gli indirizzi con estensione restano validi per i client di posta e le
     * pagine in cache che li hanno già ricevuti; l'applicazione non li genera
     * più, perché davanti a sé ha un nginx che risponde 404 ai percorsi con
     * estensione di un asset prima di arrivare a PHP.
     */
    public function testUnVecchioIndirizzoConEstensioneContinuaAFunzionare(): void
    {
        $this->get('logo/login.svg')->assertOK();
        $this->get('logo/company/' . $this->azienda . '.png')->assertOK();
    }

    public function testConEtagRestituisceNonModificato(): void
    {
        $prima = $this->get('logo/login');
        $etag  = $prima->response()->getHeaderLine('ETag');

        $this->assertNotSame('', $etag);

        $this->withHeaders(['If-None-Match' => $etag])->get('logo/login.svg')->assertStatus(304);
    }

    public function testVarianteNonPrevista(): void
    {
        // Negli altri test l'eccezione diventa una pagina 404; qui il client di
        // test la rilancia, quindi si aspetta quella.
        $this->expectException(PageNotFoundException::class);

        $this->get('logo/passwords.svg');
    }

    public function testSenzaLogoCaricato(): void
    {
        $this->setLogo('');

        $this->expectException(PageNotFoundException::class);

        $this->get('logo/login');
    }

    public function testTentativoDiPercorsoNonEsceDallaCartella(): void
    {
        // Il nome non arriva dall'URL, ma l'impostazione è pur sempre un nome:
        // un percorso relativo non deve servire un file fuori da uploads.
        $this->setLogo('../../index.php');

        $this->expectException(PageNotFoundException::class);

        $this->get('logo/login.php');
    }

    /**
     * La testata dell'email: un client di posta non può leggere uploads, il
     * data URI lo mostrano pochi, quindi il marchio passa da qui.
     */
    public function testServeIlLogoDellAzienda(): void
    {
        $this->assertGreaterThan(0, $this->azienda, 'Nessuna azienda nella copia del database');

        $risposta = $this->get('logo/company/' . $this->azienda);

        $risposta->assertOK();
        $this->assertSame('image/png', $risposta->response()->getHeaderLine('Content-Type'));
        // response()->getBody(): TestResponse::getBody() passa dal parser HTML,
        // che riscriverebbe i byte del PNG.
        $this->assertSame($this->png(), $risposta->response()->getBody());
        $this->assertStringContainsString('immutable', $risposta->response()->getHeaderLine('Cache-Control'));
    }

    /**
     * Un logo vettoriale esce come PNG: il client di posta non disegna l'SVG,
     * la rotta sì lo sa convertire. Il Content-Type segue il file servito.
     */
    public function testUnLogoVettorialeEsceComePng(): void
    {
        $svg = 'logo-company-' . uniqid('', true) . '.svg';
        file_put_contents(
            WRITEPATH . 'uploads/' . $svg,
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"></svg>'
        );

        $this->testDb->query(
            'UPDATE ip_companies SET invoice_logo = ? WHERE company_id = ?',
            [$svg, $this->azienda]
        );

        try {
            $risposta = $this->get('logo/company/' . $this->azienda);

            $risposta->assertOK();
            $this->assertSame('image/png', $risposta->response()->getHeaderLine('Content-Type'));
            $this->assertSame($this->png(), $risposta->response()->getBody());
        } finally {
            unlink(WRITEPATH . 'uploads/' . $svg);
        }
    }

    public function testUnAziendaInesistenteNonServeNiente(): void
    {        $this->expectException(PageNotFoundException::class);

        $this->get('logo/company/999999');
    }

    public function testIlNomeDelLogoAziendaleDeveEssereUnNumero(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->get('logo/company/abc');
    }

    private function png(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
    }
}
