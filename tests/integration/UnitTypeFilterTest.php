<?php

use App\Models\UnitModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il filtro «Altro» delle unità deve prendere le stesse righe che la colonna
 * Tipo mostra sotto «Altro»: unità senza tipo, con tipo vuoto o con un tipo
 * che l'app non conosce (i gruppi di UnitTypeCatalog le mettono lì).
 *
 * Prima il filtro cercava solo unit_type = 'altro', quindi la lista filtrata
 * era più corta di quella che si leggeva nella colonna — e le righe da
 * sistemare restavano fuori proprio dal filtro fatto per trovarle.
 *
 * Gira sulla copia del database e scrive in una transazione annullata alla
 * fine; senza la copia si salta, come gli altri test d'integrazione.
 *
 * @internal
 */
final class UnitTypeFilterTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?\CodeIgniter\Database\BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config                    = config('Database');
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
    }

    protected function tearDown(): void
    {
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testAltroPrendeLeStesseRigheCheLaColonnaMostraSottoAltro(): void
    {
        $this->testDb->transBegin();

        try {
            $righe = [
                ['unit_name' => 'Prova tipo pz', 'unit_type' => 'pezzi'],
                ['unit_name' => 'Prova tipo null', 'unit_type' => null],
                ['unit_name' => 'Prova tipo vuoto', 'unit_type' => ''],
                ['unit_name' => 'Prova tipo ignoto', 'unit_type' => 'sconosciuto'],
                ['unit_name' => 'Prova tipo altro', 'unit_type' => 'altro'],
            ];

            foreach ($righe as $riga) {
                $this->testDb->table('ip_units')->insert($riga + ['unit_name_plrl' => $riga['unit_name']]);
            }

            $altro = $this->nomi('altro');

            $this->assertContains('Prova tipo null', $altro, 'Il filtro «Altro» non prende le unità senza tipo, che la colonna mostra sotto Altro');
            $this->assertContains('Prova tipo vuoto', $altro, 'Il filtro «Altro» non prende le unità con tipo vuoto');
            $this->assertContains('Prova tipo ignoto', $altro, 'Il filtro «Altro» non prende i tipi che l\'app non conosce');
            $this->assertContains('Prova tipo altro', $altro);
            $this->assertNotContains('Prova tipo pz', $altro, 'Il filtro «Altro» prende un tipo noto');

            // Il tipo noto resta il suo: il taglio non è diventato «tutto».
            $pezzi = $this->nomi('pezzi');

            $this->assertContains('Prova tipo pz', $pezzi);
            $this->assertNotContains('Prova tipo null', $pezzi);
        } finally {
            $this->testDb->transRollback();
        }
    }

    /**
     * I nomi che il filtro restituisce.
     *
     * @return list<string>
     */
    private function nomi(string $tipo): array
    {
        $righe = (new UnitModel())->getAllOrdered(null, 1, ['type' => $tipo]);

        return array_column($righe, 'unit_name');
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
