<?php

use App\Libraries\SepaCreditTransfer;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Distinta di bonifici: somme di controllo, caratteri ammessi, IBAN.
 *
 * @internal
 */
final class SepaCreditTransferTest extends CIUnitTestCase
{
    public function testIbanCheck(): void
    {
        $this->assertTrue(SepaCreditTransfer::validIban('IT60X0542811101000000123456'));
        $this->assertFalse(SepaCreditTransfer::validIban('IT61X0542811101000000123456'));
        $this->assertFalse(SepaCreditTransfer::validIban(''));
    }

    public function testTextKeepsOnlySepaCharacters(): void
    {
        $this->assertSame('Societa Perche + Figli', SepaCreditTransfer::latin('Società “Perché” & Figli', 70));
        $this->assertSame('abc', SepaCreditTransfer::latin('abcdef', 3));
    }

    public function testControlSumAndStructure(): void
    {
        $xml = (new SepaCreditTransfer())->build(
            ['name' => 'Azienda', 'iban' => 'IT60X0542811101000000123456', 'bic' => null],
            [
                ['id' => 1, 'name' => 'Fornitore A', 'iban' => 'IT60X0542811101000000123456', 'amount' => 10.10, 'reference' => 'Fattura 1'],
                ['id' => 2, 'name' => 'Fornitore B', 'iban' => 'IT60X0542811101000000123456', 'amount' => 20.20, 'reference' => 'Fattura 2'],
            ],
            '2026-12-15',
            'SCT1',
            '2026-12-01T10:00:00'
        );

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $this->assertSame('30.30', $dom->getElementsByTagName('CtrlSum')->item(0)->textContent);
        $this->assertSame('2', $dom->getElementsByTagName('NbOfTxs')->item(0)->textContent);
        $this->assertSame(2, $dom->getElementsByTagName('CdtTrfTxInf')->length);
        $this->assertStringContainsString('NOTPROVIDED', $xml);
        $this->assertStringContainsString('<InstdAmt Ccy="EUR">10.10</InstdAmt>', $xml);
    }

    public function testEmptyListIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SepaCreditTransfer())->build(['name' => 'x', 'iban' => 'x'], [], '2026-12-15', 'SCT1');
    }
}
