<?php

namespace Tests\Unit;

use App\Models\F24Model;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il flag «righe tolte» arriva alla colonna come booleano, non come stringa
 * vuota.
 *
 * La colonna è un intero: MariaDB in strict mode rifiuta '' («Incorrect
 * integer value»), PostgreSQL lo converte da sé. Il campo non ha una casella
 * nella vista, ma è fra quelli scrivibili, quindi un client o un importatore
 * può mandarlo vuoto e far fallire il salvataggio su un motore solo. La
 * normalizzazione sta nel modello, prima del database, e vale per tutti i
 * percorsi che passano da dbArrayFromPost().
 *
 * @internal
 */
final class F24LinesIgnoredTest extends CIUnitTestCase
{
    public function testUnFlagVuotoArrivaAllaColonnaComeFalso(): void
    {
        $model = new F24Model();

        foreach (['', null, '0', 0, false] as $valore) {
            $this->assertFalse(
                $model->dbArrayFromPost(['f24_lines_ignored' => $valore])['f24_lines_ignored'],
                'Un flag vuoto deve diventare falso, non arrivare alla colonna come stringa vuota'
            );
        }
    }

    public function testUnValoreAffermativoRestaVero(): void
    {
        $model = new F24Model();

        foreach (['1', 1, true, 't'] as $valore) {
            $this->assertTrue(
                $model->dbArrayFromPost(['f24_lines_ignored' => $valore])['f24_lines_ignored'],
                'Un valore affermativo non deve spegnere il flag'
            );
        }
    }

    public function testUnModuloCheNonMandaIlFlagNonLoScrive(): void
    {
        $this->assertArrayNotHasKey(
            'f24_lines_ignored',
            (new F24Model())->dbArrayFromPost([]),
            'Senza il campo nel modulo la colonna resta al valore che ha'
        );
    }
}
