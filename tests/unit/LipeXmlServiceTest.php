<?php

use App\Services\LipeXmlService;
use App\Services\VatService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * LIPE: il file deve superare lo schema ufficiale e rispettare i controlli
 * delle specifiche sui righi VP.
 *
 * @internal
 */
final class LipeXmlServiceTest extends CIUnitTestCase
{
    private const PERSON  = ['tax_code' => 'RSSMRA80A01F205X', 'vat_id' => '01234567890', 'year' => 2026, 'declarant' => '', 'role' => ''];
    private const COMPANY = ['tax_code' => '01234567890', 'vat_id' => '01234567890', 'year' => 2026, 'declarant' => 'RSSMRA80A01F205X', 'role' => '1'];

    public function testMonthlyQuarterIsValidAndHasThreeModules(): void
    {
        $periods = VatService::settle(2026, VatService::MONTHLY, [
            1 => ['debit' => 100, 'credit' => 400],
            2 => ['debit' => 1000, 'credit' => 0],
            3 => ['debit' => 0, 'credit' => 0],
        ], 50);
        $modules = LipeXmlService::modules($periods, [1 => ['active' => 454.55, 'passive' => 1818.18]], 1, VatService::MONTHLY);
        $service = new LipeXmlService();
        $xml     = $service->build(self::PERSON, 1, $modules);

        $this->assertSame([], $service->validate($xml));
        $this->assertCount(3, $modules);
        // Primo mese: il credito di partenza è dell'anno precedente.
        $this->assertSame(50.0, $modules[0]['year_credit']);
        $this->assertSame(350.0, $modules[0]['to_credit']);
        // Secondo mese: 1000 meno il credito riportato.
        $this->assertSame(350.0, $modules[1]['period_credit']);
        $this->assertSame(650.0, $modules[1]['to_pay']);
        $this->assertStringContainsString('<iv:IvaCredito>300,00</iv:IvaCredito>', $xml);
        $this->assertStringContainsString('<iv:ImportoDaVersare>650,00</iv:ImportoDaVersare>', $xml);
    }

    public function testQuarterlyAddsInterestAndLastQuarterHasNoBalance(): void
    {
        $periods = VatService::settle(2026, VatService::QUARTERLY, [1 => ['debit' => 1000], 4 => ['debit' => 2000]], 0, 500);
        $service = new LipeXmlService();

        $first = LipeXmlService::modules($periods, [], 1, VatService::QUARTERLY);
        $this->assertSame(1010.0, $first[0]['to_pay']);
        $this->assertSame([], $service->validate($service->build(self::COMPANY, 1, $first)));

        $last = LipeXmlService::modules($periods, [], 4, VatService::QUARTERLY);
        $xml  = $service->build(self::COMPANY, 4, $last);

        $this->assertSame([], $service->validate($xml));
        $this->assertStringContainsString('<iv:Trimestre>5</iv:Trimestre>', $xml);
        $this->assertStringContainsString('<iv:Acconto>500,00</iv:Acconto>', $xml);
        $this->assertStringNotContainsString('ImportoDaVersare', $xml);
        $this->assertStringNotContainsString('InteressiDovuti', $xml);
    }

    public function testBadTaxCodeIsReported(): void
    {
        $periods = VatService::settle(2026, VatService::QUARTERLY, [1 => ['debit' => 200]]);
        $service = new LipeXmlService();
        $xml     = $service->build(
            ['tax_code' => 'ERRATO'] + self::PERSON,
            1,
            LipeXmlService::modules($periods, [], 1, VatService::QUARTERLY)
        );

        $this->assertNotSame([], $service->validate($xml));
    }

    public function testFilename(): void
    {
        $this->assertSame('IT01234567890_LI_26002.xml', LipeXmlService::filename('01234567890', 2026, 2));
    }
}
