<?php

use App\Models\ClientModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Codifica del codice cliente: generato alla creazione con prefisso dal
 * tipo (PA001 per le pubbliche amministrazioni, CLI001 per gli altri),
 * unico dentro la stessa azienda, modificabile a mano.
 *
 * Le parti pure (prefisso, prossimo numero, normalizzazione, ripiego in
 * visualizzazione) si verificano senza database, come in
 * ClientSplitPaymentTest; la generazione e l'unicità su una tabella
 * minima in SQLite in memoria, con la connessione iniettata nel model.
 *
 * @internal
 */
final class ClientCodeTest extends CIUnitTestCase
{
    private BaseConnection $conn;

    private ClientModel $model;

    protected function setUp(): void
    {
        parent::setUp();

        helper('ip_helpers');

        $this->conn = \Config\Database::connect([
            'DBDriver'    => 'SQLite3',
            'database'    => ':memory:',
            'DBPrefix'    => '',
            'DBDebug'     => true,
            'foreignKeys' => false,
        ], false);

        $this->conn->initialize();

        $this->conn->query('CREATE TABLE ip_clients (
            client_id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_name TEXT, client_surname TEXT, client_type TEXT, client_code TEXT,
            client_email TEXT, client_active INTEGER, company_id INTEGER,
            client_date_created TEXT, client_date_modified TEXT)');

        $this->model = new ClientModel($this->conn);

        session()->set('active_company_id', 7);
    }

    protected function tearDown(): void
    {
        $this->conn->close();

        parent::tearDown();
    }

    // --- Parti pure -----------------------------------------------------

    public function testIlPrefissoSegueIlTipo(): void
    {
        $this->assertSame('PA', ClientModel::codePrefixForType('pa'));
        $this->assertSame('CLI', ClientModel::codePrefixForType('company'));
        $this->assertSame('CLI', ClientModel::codePrefixForType('person'));
        $this->assertSame('CLI', ClientModel::codePrefixForType(null));
        $this->assertSame('CLI', ClientModel::codePrefixForType(''));
    }

    public function testIlProssimoCodiceRiparteDaUnoPerSerie(): void
    {
        $this->assertSame('CLI001', ClientModel::nextCodeFromCodes([], 'CLI'));
        $this->assertSame('PA001', ClientModel::nextCodeFromCodes([], 'PA'));
        $this->assertSame('CLI003', ClientModel::nextCodeFromCodes(['CLI001', 'CLI002'], 'CLI'));
        // Le due serie non si rubano i numeri.
        $this->assertSame('PA002', ClientModel::nextCodeFromCodes(['CLI009', 'PA001'], 'PA'));
    }

    public function testIlProssimoCodiceSegueAncheICodiciScrittiAMano(): void
    {
        // Un codice manuale più avanti spinge la serie oltre sé, e chi
        // scrive in minuscolo non crea una seconda serie parallela.
        $this->assertSame('CLI051', ClientModel::nextCodeFromCodes(['CLI001', 'cli050'], 'CLI'));
        // Oltre le tre cifre il numero cresce, non tronca.
        $this->assertSame('CLI1000', ClientModel::nextCodeFromCodes(['CLI999'], 'CLI'));
        // Formati diversi dal generato non contano per la serie.
        $this->assertSame('CLI001', ClientModel::nextCodeFromCodes(['CLI-009', 'ALTRO7'], 'CLI'));
    }

    public function testNormalizzazioneInDbArrayFromPost(): void
    {
        $this->assertSame('CLI7', ClientModel::normalizeCode('  cli7 '));

        $dbArray = $this->model->dbArrayFromPost([
            'client_name' => 'Rossi Srl',
            'client_code' => ' cli7 ',
        ]);

        $this->assertSame('CLI7', $dbArray['client_code']);

        // Vuoto: la chiave sparisce, così in modifica non cancella il
        // codice esistente e in creazione lo genera saveRecord().
        $dbArray = $this->model->dbArrayFromPost([
            'client_name' => 'Rossi Srl',
            'client_code' => '  ',
        ]);

        $this->assertArrayNotHasKey('client_code', $dbArray);
    }

    public function testIlCodiceDaMostrareRipiegaSullIdPerLeRigheStoriche(): void
    {
        $this->assertSame('CLI050', ClientModel::displayCode([
            'client_id' => 42, 'client_type' => 'company', 'client_code' => 'cli050',
        ]));
        $this->assertSame('CLI042', ClientModel::displayCode([
            'client_id' => 42, 'client_type' => 'company', 'client_code' => '',
        ]));
        $this->assertSame('PA042', ClientModel::displayCode([
            'client_id' => 42, 'client_type' => 'pa', 'client_code' => null,
        ]));
        $this->assertSame('', ClientModel::displayCode(['client_type' => 'company']));
    }

    public function testLaValidazioneAccettaTrattiniEPuntiMaNonGliSpazi(): void
    {
        $this->assertTrue($this->model->validate(['client_name' => 'Rossi Srl', 'client_code' => 'CLI-2024.1']));
        $this->assertFalse($this->model->validate(['client_name' => 'Rossi Srl', 'client_code' => 'CLI 001']));
        $this->assertFalse($this->model->validate(['client_name' => 'Rossi Srl', 'client_code' => str_repeat('A', 33)]));
    }

    // --- Generazione e unicità su database ------------------------------

    /** @return array<string, mixed> */
    private function createClient(string $name, string $type, ?string $code = null): array
    {
        $data = [
            'client_name'   => $name,
            'client_type'   => $type,
            'client_email'  => 'cliente@example.test',
            'client_active' => 1,
        ];

        if ($code !== null) {
            $data['client_code'] = $code;
        }

        $id = (int) $this->model->saveRecord(null, $data);

        $this->assertGreaterThan(0, $id, 'Creazione rifiutata per ' . $name);

        return $this->conn->table('ip_clients')->where('client_id', $id)->get()->getRowArray();
    }

    public function testLaCreazioneGeneraIlCodiceDalTipo(): void
    {
        $this->assertSame('CLI001', $this->createClient('Rossi Srl', 'company')['client_code']);
        $this->assertSame('CLI002', $this->createClient('Bianchi Srl', 'person')['client_code']);
        $this->assertSame('PA001', $this->createClient('Comune di Esempio', 'pa')['client_code']);
    }

    public function testIlCodiceManualeVinceESpostaLaSerie(): void
    {
        $this->assertSame('CLI050', $this->createClient('Rossi Srl', 'company', ' cli050 ')['client_code']);
        $this->assertSame('CLI051', $this->createClient('Bianchi Srl', 'company')['client_code']);
    }

    public function testLoStessoCodiceNellaStessaAziendaSiRifiuta(): void
    {
        $this->createClient('Rossi Srl', 'company', 'CLI010');

        $id = (int) $this->model->saveRecord(null, [
            'client_name'   => 'Bianchi Srl',
            'client_type'   => 'company',
            'client_email'  => 'bianchi@example.test',
            'client_active' => 1,
            'client_code'   => 'cli010',
        ]);

        $this->assertSame(0, $id);
        $this->assertSame(1, $this->conn->table('ip_clients')->countAllResults());
    }

    public function testLoStessoCodiceInUnAltraAziendaNonSiRifiuta(): void
    {
        $this->createClient('Rossi Srl', 'company', 'CLI010');

        session()->set('active_company_id', 8);

        $this->assertSame('CLI010', $this->createClient('Rossi Altrove Srl', 'company', 'CLI010')['client_code']);
    }

    public function testInModificaIlCodiceNonSiDuplicaENonSiCancellaColVuoto(): void
    {
        $uno  = $this->createClient('Rossi Srl', 'company');
        $due  = $this->createClient('Bianchi Srl', 'company');

        // Prendere il codice del vicino si rifiuta.
        $this->assertSame(0, (int) $this->model->saveRecord((int) $due['client_id'], [
            'client_code' => $uno['client_code'],
        ]));

        // Tenere il proprio va bene, vuoto non tocca niente.
        $this->assertSame((int) $due['client_id'], (int) $this->model->saveRecord((int) $due['client_id'], [
            'client_code' => $due['client_code'],
        ]));
        $this->assertSame((int) $due['client_id'], (int) $this->model->saveRecord((int) $due['client_id'], [
            'client_code' => '',
        ]));

        $row = $this->conn->table('ip_clients')->where('client_id', (int) $due['client_id'])->get()->getRowArray();

        $this->assertSame($due['client_code'], $row['client_code']);
    }
}
