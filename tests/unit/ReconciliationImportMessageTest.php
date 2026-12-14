<?php

namespace Tests\Unit;

use App\Controllers\Reconciliation;
use CodeIgniter\Test\CIUnitTestCase;
use ReflectionMethod;

/**
 * Il messaggio dopo l'import: i movimenti tenuti fuori come doppioni vanno
 * elencati, non solo contati, altrimenti resta il dubbio di aver perso un
 * movimento vero.
 *
 * @internal
 */
final class ReconciliationImportMessageTest extends CIUnitTestCase
{
    private function messaggio(array $esito): string
    {
        helper(['ip_helpers', 'setting']);
        $metodo = new ReflectionMethod(Reconciliation::class, 'importMessage');

        return $metodo->invoke(null, $esito + ['imported' => 0, 'skipped' => 0, 'classified' => 0, 'auto' => 0, 'auto_failed' => 0, 'lookalikes' => []]);
    }

    public function testSenzaDoppioniIlMessaggioNonNeParla(): void
    {
        $this->assertSame('3 movimenti importati, 1 già presenti (saltati).', $this->messaggio(['imported' => 3, 'skipped' => 1]));
    }

    public function testIlDoppioneConUnAltraCausaleSiNomina(): void
    {
        $messaggio = $this->messaggio(['imported' => 1, 'lookalikes' => [[
            'date' => '2026-01-14', 'amount' => -500.0,
            'description' => 'CARBURANTI ESEMPIO SPA — Acquisto online', 'existing' => 'CARBURANTI ESEMPIO SPA - MILANO',
        ]]]);

        $this->assertStringStartsWith('1 movimento importato. ', $messaggio);
        $this->assertStringContainsString('1 movimento non importato perché già presente con un\'altra causale', $messaggio);
        $this->assertStringContainsString('«CARBURANTI ESEMPIO SPA — Acquisto online», già presente come «CARBURANTI ESEMPIO SPA - MILANO»', $messaggio);
    }

    public function testOltreTreDoppioniDiceQuantiAltri(): void
    {
        $uno = ['date' => '2026-01-19', 'amount' => -0.99, 'description' => 'ABBONAMENTO PROVA', 'existing' => 'ABBONAMENTO PROVA - NEGOZIO'];

        $messaggio = $this->messaggio(['lookalikes' => [$uno, $uno, $uno, $uno, $uno]]);

        $this->assertStringContainsString('5 movimenti non importati', $messaggio);
        $this->assertStringContainsString(' e altri 2.', $messaggio);
        $this->assertSame(3, substr_count($messaggio, 'già presente come'));
    }
}
