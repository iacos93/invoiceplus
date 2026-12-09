<?php

use App\Models\BankTransactionModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Filtro di stato della Riconciliazione. «Tutti» puntava alla pagina senza
 * parametro, che il controller leggeva come «Da abbinare»: cliccarlo non
 * cambiava la lista. Qui si fissa che ogni filtro ha un valore suo e che la
 * vista e il controller parlano la stessa lingua.
 *
 * @internal
 */
final class ReconciliationStateFilterTest extends CIUnitTestCase
{
    public function testTuttiHaUnValoreDistintoDaDaAbbinare(): void
    {
        $this->assertSame('all', BankTransactionModel::stateFromQuery('all'));
        $this->assertSame('done', BankTransactionModel::stateFromQuery('done'));
        $this->assertSame('open', BankTransactionModel::stateFromQuery('open'));
    }

    public function testSenzaParametroOValoreSconosciutoMostraDaAbbinare(): void
    {
        $this->assertSame('open', BankTransactionModel::stateFromQuery(null));
        $this->assertSame('open', BankTransactionModel::stateFromQuery(''));
        $this->assertSame('open', BankTransactionModel::stateFromQuery('qualsiasi'));
        $this->assertSame('open', BankTransactionModel::stateFromQuery(['all']));
    }

    public function testOgniFiltroDellaVistaHaIlProprioIndirizzo(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Views/reconciliation/index.php');

        preg_match_all("/\\\$btn\\('([a-z]*)'/", $view, $m);
        $this->assertSame(['open', 'done', 'all'], $m[1]);

        // Ogni chiave usata dai pulsanti deve essere riconosciuta dal
        // controller, altrimenti il pulsante ricade su «Da abbinare».
        foreach ($m[1] as $key) {
            $this->assertSame($key, BankTransactionModel::stateFromQuery($key));
        }
        $this->assertStringContainsString("'?state=' . \$key", $view);
    }
}
