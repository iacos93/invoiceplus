<?php

use App\Database\Migrations\AddClientCode;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Backfill della migrazione del codice cliente: sequenze separate per
 * azienda e per prefisso (CLI per aziende/persone, PA per le PA), e
 * indice unico che rende davvero impossibile il doppione nella stessa
 * azienda anche scavalcando il model.
 *
 * Solo SQLite in memoria: sintassi e logica sono quelle portabili dei
 * due motori di produzione, non le loro particolarità.
 *
 * @internal
 */
final class ClientCodeMigrationTest extends CIUnitTestCase
{
    private BaseConnection $conn;

    protected function setUp(): void
    {
        parent::setUp();

        // Le migrazioni hanno il timestamp nel nome file, quindi non sono
        // caricabili dall'autoloader PSR-4: si includono a mano.
        require_once APPPATH . 'Database/Migrations/2026-12-13-120000_AddClientCode.php';

        $this->conn = Database::connect([
            'DBDriver'    => 'SQLite3',
            'database'    => ':memory:',
            'DBPrefix'    => '',
            'DBDebug'     => true,
            'foreignKeys' => false,
        ], false);

        $this->conn->initialize();

        $this->conn->query('CREATE TABLE ip_clients (
            client_id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_name TEXT, client_type TEXT, company_id INTEGER)');

        // Ordine volutamente intrecciato fra aziende e tipi: la sequenza
        // deve seguire l'ordine degli id dentro ogni gruppo, non l'ordine
        // fisico delle righe.
        $rows = [
            ['Azienda Uno', 'company', 1],
            ['Comune Uno', 'pa', 1],
            ['Azienda Due', 'company', 2],
            ['Azienda Uno Bis', 'company', 1],
            ['Persona', 'person', 1],
            ['Comune Due', 'pa', 2],
            ['Comune Uno Bis', 'pa', 1],
            ['Senza Azienda', 'company', null],
        ];

        foreach ($rows as [$name, $type, $company]) {
            $this->conn->table('ip_clients')->insert([
                'client_name' => $name,
                'client_type' => $type,
                'company_id'  => $company,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->conn->close();

        parent::tearDown();
    }

    /** @return array<int, string|null> client_id => client_code */
    private function codesById(): array
    {
        $codes = [];

        foreach ($this->conn->table('ip_clients')->orderBy('client_id', 'ASC')->get()->getResultArray() as $row) {
            $codes[(int) $row['client_id']] = $row['client_code'] ?? null;
        }

        return $codes;
    }

    public function testIlBackfillAssegnaSequenzePerAziendaEPrefisso(): void
    {
        $migration = new AddClientCode(Database::forge($this->conn));
        $migration->up();

        $this->assertSame([
            1 => 'CLI001',
            2 => 'PA001',
            3 => 'CLI001',
            4 => 'CLI002',
            5 => 'CLI003',
            6 => 'PA001',
            7 => 'PA002',
            8 => 'CLI001',
        ], $this->codesById());
    }

    public function testLIndiceUnicoRifiutaIlDoppioneNellaStessaAzienda(): void
    {
        (new AddClientCode(Database::forge($this->conn)))->up();

        $this->expectException(Exception::class);

        // Inserimento grezzo, fuori dal model: è l'indice a fermarlo.
        $this->conn->query(
            "INSERT INTO ip_clients (client_name, client_type, company_id, client_code)
             VALUES ('Doppione', 'company', 1, 'CLI001')"
        );
    }

    public function testLaMigrazioneSiPuoAnnullare(): void
    {
        $migration = new AddClientCode(Database::forge($this->conn));
        $migration->up();
        $migration->down();

        $this->assertFalse($this->conn->fieldExists('client_code', 'ip_clients'));
    }
}
