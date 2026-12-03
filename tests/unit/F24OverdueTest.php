<?php

use App\Services\F24Overdue;

/**
 * Giorni di ritardo di una delega F24 non pagata, e totale delle scadute.
 * La regola che conta: il giorno della scadenza non è ritardo, e una delega
 * pagata non lo è mai.
 *
 * @internal
 */
final class F24OverdueTest extends \CodeIgniter\Test\CIUnitTestCase
{
    private const OGGI = '2026-12-03';

    public function testUnaDelegaScadutaContaIGiorniDiRitardo(): void
    {
        $this->assertSame(40, F24Overdue::daysLate('2026-10-24', false, self::OGGI));
    }

    public function testUnaDelegaCheScadeOggiNonERitardo(): void
    {
        $this->assertNull(F24Overdue::daysLate(self::OGGI, false, self::OGGI));
    }

    public function testUnaDelegaFuturaNonERitardo(): void
    {
        $this->assertNull(F24Overdue::daysLate('2027-03-16', false, self::OGGI));
    }

    public function testUnaDelegaPagataNonERitardoAncheSeLaDataEPassata(): void
    {
        $this->assertNull(F24Overdue::daysLate('2026-10-24', true, self::OGGI));
    }

    public function testUnaDataNonValidaNonProduceUnRitardoInventato(): void
    {
        $this->assertNull(F24Overdue::daysLate('2026-02-31', false, self::OGGI));
        $this->assertNull(F24Overdue::daysLate('', false, self::OGGI));
    }

    public function testIlTotaleContaSoloLeScaduteNonPagate(): void
    {
        $totali = F24Overdue::totals([
            ['f24_due_date' => '2026-11-30', 'f24_paid_date' => null, 'f24_amount' => '100.10'],
            ['f24_due_date' => '2026-10-01', 'f24_paid_date' => null, 'f24_amount' => '250.00'],
            ['f24_due_date' => '2026-09-01', 'f24_paid_date' => '2026-09-02', 'f24_amount' => '999.00'],
            ['f24_due_date' => '2027-01-16', 'f24_paid_date' => null, 'f24_amount' => '500.00'],
        ], self::OGGI);

        $this->assertSame(2, $totali['count']);
        $this->assertSame(350.1, $totali['amount']);
    }
}
