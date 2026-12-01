<?php

use App\Models\ItemModel;
use App\Models\QuoteItemModel;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Che cosa rende valida una riga di fattura o preventivo: un nome o una
 * descrizione. Con "item_name obbligatorio" le righe di sola descrizione, che
 * i controller lasciavano passare, sparivano al salvataggio.
 *
 * @internal
 */
final class RigaDocumentoValidazioneTest extends CIUnitTestCase
{
    /** @return iterable<string, array{class-string<ItemModel|QuoteItemModel>, array<string, string>, bool}> */
    public static function righe(): iterable
    {
        foreach ([ItemModel::class => 'invoice_id', QuoteItemModel::class => 'quote_id'] as $model => $chiave) {
            $base = [$chiave => '1', 'item_quantity' => '1', 'item_price' => '0'];

            yield $chiave . ' solo nome' => [$model, $base + ['item_name' => 'A', 'item_description' => ''], true];
            yield $chiave . ' solo descrizione' => [$model, $base + ['item_name' => '', 'item_description' => 'Testo'], true];
            yield $chiave . ' vuota' => [$model, $base + ['item_name' => '', 'item_description' => ''], false];
            yield $chiave . ' codice lungo' => [$model, $base + ['item_name' => 'A', 'item_code' => str_repeat('x', 61)], false];
        }
    }

    /**
     * @param class-string<ItemModel|QuoteItemModel> $model
     * @param array<string, string>                  $riga
     */
    #[DataProvider('righe')]
    public function testValidazioneDellaRiga(string $model, array $riga, bool $valida): void
    {
        // Le regole del model passate al servizio: Model::validate() aprirebbe
        // una connessione, che per queste regole non serve.
        $validazione = service('validation')->reset()->setRules((new $model())->getValidationRules());

        $this->assertSame($valida, $validazione->run($riga), implode(' ', $validazione->getErrors()));
    }
}
