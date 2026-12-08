<?php

use App\Models\SettingModel;
use App\Services\MepaCatalog;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Controllo delle categorie MePA sul database vero: la voce rinominata da
 * Consip rinomina la famiglia (i prodotti restano agganciati), l'elenco nuovo
 * prende il posto di quello incluso, una pagina monca non tocca nulla.
 *
 * Transazione chiusa con rollback; dati fittizi.
 *
 * @internal
 */
final class MepaCatalogCheckTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private ?BaseConnection $testDb = null;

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
            $this->testDb->query('SELECT family_id FROM ip_families LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        helper(['ip_helpers', 'setting']);
        $this->testDb->transBegin();
        $this->testDb->table('ip_settings')->whereIn('setting_key', [MepaCatalog::KEY_CATALOG, MepaCatalog::KEY_CHANGES])->delete();
        SettingModel::resetCache();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null && $this->testDb->transDepth > 0) {
            $this->testDb->transRollback();
        }
        SettingModel::resetCache();

        $this->restoreConnections();
        parent::tearDown();
    }

    public function testUnaVoceRinominataRinominaLaFamiglia(): void
    {
        $vecchia = 'Arredi per ufficio-Mepa Esempio';
        $nuova   = 'Arredi per uffici-Mepa Esempio';
        $this->testDb->table('ip_families')->insert(['family_name' => $vecchia]);
        $id = (int) $this->testDb->insertID();

        $service = new MepaCatalog();
        $base    = $service->current();
        $base['Beni'][] = $vecchia;
        $this->testDb->table('ip_settings')->insert(['setting_key' => MepaCatalog::KEY_CATALOG, 'setting_value' => json_encode($base)]);
        SettingModel::resetCache();

        $nuovo = $base;
        $nuovo['Beni'] = array_values(array_diff($nuovo['Beni'], [$vecchia]));
        $nuovo['Beni'][] = $nuova;

        $esito = $service->check($this->pagina($nuovo));

        $this->assertTrue($esito['ok']);
        $this->assertSame([$vecchia => $nuova], $esito['renamed']);
        $this->assertSame($nuova, $this->testDb->table('ip_families')->where('family_id', $id)->get()->getRow()->family_name);
        SettingModel::resetCache();
        $this->assertContains($nuova, $service->current()['Beni']);
    }

    public function testUnaPaginaMoncaLasciaTuttoComEra(): void
    {
        $esito = (new MepaCatalog())->check('<html><body>In manutenzione</body></html>');

        $this->assertFalse($esito['ok']);
        SettingModel::resetCache();
        $this->assertSame(\Config\MepaCategories::BANDI, (new MepaCatalog())->current());
    }

    /** @param array<string, list<string>> $catalogo */
    private function pagina(array $catalogo): string
    {
        $html = '<h2>Elenco delle categorie del Mercato Elettronico</h2>';
        foreach ($catalogo as $bando => $voci) {
            $html .= '<details class="catg"><summary>' . htmlspecialchars($bando) . ' <span class="n">n</span></summary><ul>'
                . implode('', array_map(static fn(string $v): string => '<li>' . htmlspecialchars($v) . '</li>', $voci)) . '</ul></details>';
        }

        return $html . '<h2>Elenco delle categorie del Sistema Dinamico</h2>';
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
