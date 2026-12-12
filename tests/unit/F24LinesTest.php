<?php

use App\Services\F24Lines;
use PHPUnit\Framework\TestCase;

/**
 * Le righe dei tributi come arrivano dal modulo: righe vuote scartate, ogni
 * riga controllata, saldo mai negativo e calcolato in centesimi.
 *
 * @internal
 */
final class F24LinesTest extends TestCase
{
    /** @param array<string, list<string>> $post */
    private function parse(array $post): array
    {
        return F24Lines::fromPost($post, static fn (string $v): string => str_replace(',', '.', str_replace('.', '', $v)));
    }

    public function testRigheValideERigheVuoteScartate(): void
    {
        $r = $this->parse([
            'line_code'   => ['1040', '', '6099'],
            'line_year'   => ['2041', '', '2040'],
            'line_debit'  => ['1.200,10', '', ''],
            'line_credit' => ['', '', '200,10'],
        ]);

        $this->assertSame([], $r['errors']);
        $this->assertCount(2, $r['lines']);
        $this->assertSame(['f24_line_code' => '6099', 'f24_line_year' => 2040, 'f24_line_debit' => 0.0, 'f24_line_credit' => 200.1, 'f24_line_section' => 'ERARIO', 'f24_line_details' => null, 'f24_line_order' => 2], $r['lines'][1]);
        $this->assertSame(1000.0, F24Lines::balance($r['lines']));
    }

    public function testRigheSbagliate(): void
    {
        $r = $this->parse([
            'line_code'   => ['1?', '1040', '1040', '1040'],
            'line_year'   => ['', '41', '', ''],
            'line_debit'  => ['10', '10', 'abc', ''],
            'line_credit' => ['', '', '', ''],
        ]);

        $this->assertCount(4, $r['errors']);
        $this->assertStringContainsString('Riga 1', $r['errors'][0]);
        $this->assertStringContainsString('Riga 4: manca', $r['errors'][3]);
    }

    /**
     * La sezione arriva col blocco in cui la riga sta: causale INAIL col
     * suffisso dopo «|» che la validazione accetta, sezione fuori elenco
     * che ricade sull'Erario invece di inventare una tipologia.
     */
    public function testSezioniECodiceInailColSuffisso(): void
    {
        $r = $this->parse([
            'line_section' => ['INPS', 'INAIL', 'BOH'],
            'line_code'    => ['CF', '801234|D', '1040'],
            'line_year'    => ['2041', '2041', '2041'],
            'line_debit'   => ['700,00', '200,00', '100,00'],
            'line_credit'  => ['', '', ''],
            'line_details' => ['01234567890123456', '0101198001234567|41', ''],
        ]);

        $this->assertSame([], $r['errors']);
        $this->assertSame(['INPS', 'INAIL', 'ERARIO'], array_column($r['lines'], 'f24_line_section'));
        $this->assertSame('801234|D', $r['lines'][1]['f24_line_code']);
        $this->assertSame(
            ['01234567890123456', '0101198001234567|41', null],
            array_column($r['lines'], 'f24_line_details'),
            'Gli estremi identificativi viaggiano con la riga e si conservano'
        );
    }

    public function testICreditiNonSuperanoIDebiti(): void
    {
        $r = $this->parse(['line_code' => ['1040', '6099'], 'line_year' => ['', ''], 'line_debit' => ['100', ''], 'line_credit' => ['', '100,01']]);

        $this->assertCount(1, $r['errors']);
        $this->assertStringContainsString('superano', $r['errors'][0]);
    }

    public function testSaldoInCentesimi(): void
    {
        $lines = [
            ['f24_line_debit' => 0.1, 'f24_line_credit' => 0.0],
            ['f24_line_debit' => 0.2, 'f24_line_credit' => 0.0],
        ];

        $this->assertSame(0.3, F24Lines::balance($lines));
    }
}
