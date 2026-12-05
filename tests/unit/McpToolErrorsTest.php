<?php

use App\Libraries\Mcp\McpTools;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Un rifiuto previsto dal tool deve arrivare al client con il suo messaggio:
 * è la spiegazione che serve all'agente per correggere la chiamata. Solo gli
 * errori imprevisti restano generici e prendono un identificativo.
 *
 * @internal
 */
final class McpToolErrorsTest extends CIUnitTestCase
{
    public function testUnParametroMancanteArrivaAlClientSenzaIdentificativo(): void
    {
        $esito = McpTools::call('create_client', []);
        $testo = $esito['content'][0]['text'];

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('client_name è obbligatorio', $testo);
        $this->assertStringNotContainsString('Errore interno', $testo);
        $this->assertStringNotContainsString('Identificativo', $testo);
    }

    public function testIlGruppoFattureMancanteSpiegaComeSceglierlo(): void
    {
        $esito = McpTools::call('create_invoice', ['invoice_group_id' => 0, 'client_id' => 1]);
        $testo = $esito['content'][0]['text'];

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('invoice_group_id è obbligatorio', $testo);
        $this->assertStringContainsString('list_invoice_groups', $testo);
        $this->assertStringNotContainsString('Identificativo', $testo);
    }

    public function testUnaRigaCheNonEUnOggettoVieneRifiutataPrimaDiScrivere(): void
    {
        foreach (['create_invoice', 'create_quote'] as $tool) {
            $esito = McpTools::call($tool, ['items' => ['non un oggetto']]);
            $testo = $esito['content'][0]['text'];

            $this->assertTrue($esito['isError'], $tool);
            $this->assertStringContainsString('items[0] deve essere un oggetto', $testo, $tool);
        }
    }

    public function testUnElencoRigheCheNonEUnElencoVieneRifiutato(): void
    {
        $esito = McpTools::call('create_invoice', ['items' => ['prima' => ['item_name' => 'A']]]);

        $this->assertTrue($esito['isError']);
        $this->assertStringContainsString('items deve essere un elenco di righe', $esito['content'][0]['text']);
    }
}
