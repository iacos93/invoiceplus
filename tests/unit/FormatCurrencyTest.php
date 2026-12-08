<?php

use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il segno di un importo negativo va prima del simbolo: «€-0,99» si legge
 * come un refuso e in Riconciliazione compariva su ogni uscita.
 *
 * @internal
 */
final class FormatCurrencyTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper('ip');
    }

    protected function tearDown(): void
    {
        $this->settings(null);
        parent::tearDown();
    }

    /** @param array<string, string>|null $values */
    private function settings(?array $values): void
    {
        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, $values);
    }

    private function withPlacement(string $placement): void
    {
        $this->settings([
            'currency_symbol'           => '€',
            'currency_symbol_placement' => $placement,
            'thousands_separator'       => '.',
            'decimal_point'             => ',',
        ]);
    }

    public function testIlSegnoPrecedeIlSimboloQuandoIlSimboloStaDavanti(): void
    {
        $this->withPlacement('before');
        $this->assertSame('-€1.234,50', format_currency(-1234.5));
        $this->assertSame('€0,99', format_currency(0.99));

        $this->withPlacement('beforespace');
        $this->assertSame("-€\u{00A0}0,99", format_currency(-0.99));
    }

    public function testConIlSimboloDopoIlSegnoRestaInTesta(): void
    {
        $this->withPlacement('afterspace');
        $this->assertSame("-0,99\u{00A0}€", format_currency(-0.99));
    }
}
