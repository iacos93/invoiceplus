<?php

use App\Models\PaymentModel;
use App\Models\ProductModel;
use App\Models\SettingModel;
use App\Models\TaskModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Un importo con del testo va rifiutato dalla validazione: se la supera,
 * arriva a una colonna numerica e la pagina risponde 500. Si legge il database
 * perché i separatori accettati stanno nelle impostazioni.
 *
 * @internal
 */
final class AmountValidationTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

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
            \Config\Database::connect()->query('SELECT 1 FROM ip_products LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();
            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);
    }

    protected function tearDown(): void
    {
        $this->restoreConnections();

        parent::tearDown();
    }

    public function testIlTestoInUnImportoVieneRifiutato(): void
    {
        $casi = [
            [new ProductModel(), 'product_price', ['product_name' => 'Prova']],
            [new ProductModel(), 'purchase_price', ['product_name' => 'Prova', 'product_price' => '1']],
            [new TaskModel(), 'task_price', ['task_name' => 'Prova', 'task_finish_date' => date('Y-m-d'), 'project_id' => '1']],
            [new PaymentModel(), 'payment_amount', ['invoice_id' => '1', 'payment_date' => date('Y-m-d')]],
        ];

        foreach ($casi as [$model, $campo, $dati]) {
            $model->setValidationRules($model->validationRulesLegacy());

            $this->assertFalse($model->validate($dati + [$campo => 'abc']), $campo);
            $this->assertStringContainsString('non è un numero', $model->errors()[$campo] ?? '', $campo);
        }
    }

    public function testUnImportoNelFormatoLocaleResta(): void
    {
        $model = new ProductModel();
        $model->setValidationRules($model->validationRulesLegacy());

        $this->assertTrue($model->validate([
            'product_name'   => 'Prova',
            'product_price'  => '1.250,50',
            'purchase_price' => '',
        ]), implode(' ', $model->errors()));
    }

    private function resetConnections(): void
    {
        $instances = new ReflectionProperty(\Config\Database::class, 'instances');
        $instances->setValue(null, []);
    }

    private function restoreConnections(): void
    {
        config('Database')->tests = $this->originalTests;
        $this->resetConnections();
    }
}
