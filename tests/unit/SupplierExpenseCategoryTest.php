<?php

use App\Services\SupplierExpenseCategory;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SupplierExpenseCategoryTest extends CIUnitTestCase
{
    public function testLaSceltaDiChiRegistraVinceSempre(): void
    {
        $this->assertSame(['id' => 3, 'auto' => false], SupplierExpenseCategory::pick(3, 5, 6, 7));
    }

    public function testSenzaSceltaValeLaCategoriaAbitualeDelFornitore(): void
    {
        $this->assertSame(['id' => 5, 'auto' => true], SupplierExpenseCategory::pick(null, 5, 6, 7));
    }

    public function testPoiLUltimaUsataEPoiLaPredefinita(): void
    {
        $this->assertSame(['id' => 6, 'auto' => true], SupplierExpenseCategory::pick(0, null, 6, 7));
        $this->assertSame(['id' => 7, 'auto' => true], SupplierExpenseCategory::pick(null, null, null, 7));
    }

    public function testSenzaNessunaIndicazioneLaSpesaRestaSenzaCategoria(): void
    {
        $this->assertSame(['id' => null, 'auto' => false], SupplierExpenseCategory::pick(null, null, null, null));
    }
}
