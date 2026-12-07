<?php

use App\Services\ReminderService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La regola dei solleciti automatici: chi parte oggi, chi aspetta, chi non
 * parte e perché. Pura, quindi la pagina di anteprima e l'invio non possono
 * dire cose diverse.
 *
 * @internal
 */
final class ReminderDecisionTest extends CIUnitTestCase
{
    private const P = ['days_after' => 7, 'repeat_days' => 14, 'max' => 3];

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function fattura(array $extra = []): array
    {
        return $extra + [
            'invoice_date_due' => '2026-11-01', 'client_email' => 'cliente@example.test',
            'invoice_reminder_count' => 0, 'invoice_last_reminder_sent' => null,
        ];
    }

    public function testIlPrimoSollecitoPartePassatiISetteGiorniDallaScadenza(): void
    {
        $r = ReminderService::decide($this->fattura(), self::P, '2026-11-08');

        $this->assertSame(ReminderService::INVIO, $r['stato']);
        $this->assertSame('2026-11-08', $r['quando']);
    }

    public function testPrimaDelTermineAspettaEDiceDaQuando(): void
    {
        $r = ReminderService::decide($this->fattura(), self::P, '2026-11-05');

        $this->assertSame(ReminderService::ATTESA, $r['stato']);
        $this->assertSame('2026-11-08', $r['quando']);
    }

    public function testIlSecondoPartePassatoLIntervalloDalPrimo(): void
    {
        $f = $this->fattura(['invoice_reminder_count' => 1, 'invoice_last_reminder_sent' => '2026-11-08']);

        $this->assertSame(ReminderService::ATTESA, ReminderService::decide($f, self::P, '2026-11-21')['stato']);

        $r = ReminderService::decide($f, self::P, '2026-11-22');
        $this->assertSame(ReminderService::INVIO, $r['stato']);
        $this->assertSame('2026-11-22', $r['quando']);
    }

    public function testUnSollecitoMandatoAManoConta(): void
    {
        // Mandato a mano il 20/11: l'automatico non lo ripete il giorno dopo.
        $f = $this->fattura(['invoice_reminder_count' => 1, 'invoice_last_reminder_sent' => '2026-11-20']);

        $this->assertSame(ReminderService::ATTESA, ReminderService::decide($f, self::P, '2026-11-25')['stato']);
        $this->assertSame('2026-12-04', ReminderService::decide($f, self::P, '2026-11-25')['quando']);
    }

    public function testNonSolleticaOltreIlMassimo(): void
    {
        $f = $this->fattura(['invoice_reminder_count' => 3, 'invoice_last_reminder_sent' => '2026-11-08']);
        $r = ReminderService::decide($f, self::P, '2027-03-01');

        $this->assertSame(ReminderService::ESCLUSA, $r['stato']);
        $this->assertStringContainsString('massimo di 3', (string) $r['motivo']);
        $this->assertNull($r['quando']);
    }

    public function testSenzaEmailNonParteEDiceIlPerche(): void
    {
        $r = ReminderService::decide($this->fattura(['client_email' => '  ']), self::P, '2026-12-01');

        $this->assertSame(ReminderService::ESCLUSA, $r['stato']);
        $this->assertStringContainsString('email', (string) $r['motivo']);
    }

    public function testIParametriCambianoLeDate(): void
    {
        $p = ['days_after' => 15, 'repeat_days' => 30, 'max' => 2];

        $this->assertSame('2026-11-16', ReminderService::decide($this->fattura(), $p, '2026-11-02')['quando']);
    }
}
