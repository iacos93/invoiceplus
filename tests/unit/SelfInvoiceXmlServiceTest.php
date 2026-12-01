<?php

use App\Libraries\FatturaXml;
use App\Services\SelfInvoiceXmlService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il tracciato delle autofatture deve superare lo schema ufficiale.
 *
 * @internal
 */
final class SelfInvoiceXmlServiceTest extends CIUnitTestCase
{
    private const COMPANY = [
        'company_name' => 'Azienda di Prova', 'company_address_1' => 'Via Roma 1', 'company_zip' => '28100',
        'company_city' => 'Novara', 'company_state' => 'NO', 'company_vat_id' => 'IT01234567890',
        'company_tax_code' => '01234567890', 'company_sdi_code' => '',
    ];

    private function doc(array $override = []): array
    {
        return array_replace([
            'self_invoice_id' => 7, 'doc_type' => 'TD17', 'sequence_year' => 2026, 'sequence_number' => 3,
            'doc_date' => '2026-03-31', 'original_number' => 'INV-55', 'original_date' => '2026-03-02',
            'supplier_name' => 'Cloud Vendor Ltd', 'supplier_vat' => 'IE 1234567 AB', 'supplier_country' => 'IE',
            'supplier_address' => '1 Main Street', 'supplier_zip' => '', 'supplier_city' => 'Dublin',
            'supplier_state' => '', 'description' => 'Servizi cloud', 'taxable' => '100.00',
            'tax_rate' => '22.00', 'tax' => '22.00', 'natura' => null,
        ], $override);
    }

    public function testForeignServiceIsValidAgainstTheSchema(): void
    {
        $result = (new SelfInvoiceXmlService())->build(self::COMPANY, $this->doc());
        $check  = (new FatturaXml())->validate($result['xml']);

        $this->assertSame([], $check['errors']);
        $this->assertStringContainsString('<TipoDocumento>TD17</TipoDocumento>', $result['xml']);
        $this->assertStringContainsString('<SoggettoEmittente>CC</SoggettoEmittente>', $result['xml']);
        $this->assertStringContainsString('<IdCodice>1234567AB</IdCodice>', $result['xml']);
        $this->assertSame('IT01234567890_Z0007.xml', $result['filename']);
    }

    public function testDomesticReverseChargeAndMissingVatId(): void
    {
        $service = new SelfInvoiceXmlService();
        $xml     = new FatturaXml();

        $domestic = $service->build(self::COMPANY, $this->doc([
            'doc_type' => 'TD16', 'supplier_country' => 'IT', 'supplier_vat' => '09876543210',
            'supplier_zip' => '20100', 'supplier_state' => 'MI',
        ]));
        $unknown = $service->build(self::COMPANY, $this->doc([
            'doc_type' => 'TD19', 'supplier_country' => 'US', 'supplier_vat' => '',
            'tax_rate' => '0.00', 'tax' => '0.00', 'natura' => 'N3.6',
        ]));

        $this->assertSame([], $xml->validate($domestic['xml'])['errors']);
        $this->assertSame([], $xml->validate($unknown['xml'])['errors']);
        $this->assertStringContainsString('OO99999999999', $unknown['xml']);
    }
}
