<?php

use App\Services\DocumentPicker;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * L'ordine dei documenti in «Scegli documento»: il primo della lista deve
 * essere quello che con più probabilità si sta cercando.
 *
 * @internal
 */
final class DocumentPickerTest extends CIUnitTestCase
{
    private static function documento(int $id, array $diverso = []): array
    {
        return $diverso + [
            'id' => $id, 'type' => 'invoice', 'reason' => 'testo', 'date' => '2026-01-01',
            'same_amount' => false, 'settled' => false, 'linked' => false,
        ];
    }

    public function testApertaPrimaDellaSaldataEGiaAbbinataInFondo(): void
    {
        $ordinati = DocumentPicker::sort([
            self::documento(1, ['settled' => true, 'linked' => true, 'same_amount' => true]),
            self::documento(2, ['settled' => true, 'date' => '2026-03-01']),
            self::documento(3),
        ], false);

        $this->assertSame([3, 2, 1], array_column($ordinati, 'id'));
    }

    public function testImportoUgualePrimaDelPiuRecente(): void
    {
        $ordinati = DocumentPicker::sort([
            self::documento(1, ['date' => '2026-05-01']),
            self::documento(2, ['same_amount' => true]),
        ], false);

        $this->assertSame([2, 1], array_column($ordinati, 'id'));
    }

    public function testLaRicercaScrittaValePiuDelSoloImporto(): void
    {
        $ordinati = DocumentPicker::sort([
            self::documento(1, ['reason' => 'importo', 'same_amount' => true]),
            self::documento(2),
        ], false);

        $this->assertSame([2, 1], array_column($ordinati, 'id'));
    }

    public function testUnUscitaMetteDavantiLeSpese(): void
    {
        $documenti = [self::documento(1), self::documento(2, ['type' => 'expense'])];

        $this->assertSame([2, 1], array_column(DocumentPicker::sort($documenti, true), 'id'));
        $this->assertSame([1, 2], array_column(DocumentPicker::sort($documenti, false), 'id'));
    }
}
