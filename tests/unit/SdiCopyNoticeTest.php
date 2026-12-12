<?php

use App\Models\SdiTransmissionModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Quando il PDF di una fattura è la copia di un originale telematico.
 *
 * La nota «Documento privo di valenza fiscale…» si stampa solo se lo SdI ha
 * davvero la fattura. La regola è quella del blocco (lockEffect): uno scarto
 * no, perché la fattura è tornata da correggere, e nemmeno un "pending" sul
 * canale manuale, dove l'app sa soltanto di aver generato l'XML.
 *
 * @internal
 */
final class SdiCopyNoticeTest extends CIUnitTestCase
{
    private BaseConnection $conn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->conn = \Config\Database::connect();

        $this->conn->query('CREATE TABLE IF NOT EXISTS ' . $this->conn->prefixTable('ip_sdi_transmissions') . ' (
            sdi_transmission_id INTEGER PRIMARY KEY AUTOINCREMENT,
            invoice_id INTEGER NOT NULL,
            esito VARCHAR(10) NULL,
            channel VARCHAR(20) NULL
        )');
        $this->conn->table('ip_sdi_transmissions')->emptyTable();
    }

    public function testUnaConsegnaUnImportOUnInvioAutomaticoInAttesaContanoComeOriginale(): void
    {
        $model = new SdiTransmissionModel();

        $this->trasmetti(1, 'RC', 'pec');
        $this->assertTrue($model->sdiHoldsInvoice(1));

        $this->trasmetti(2, 'IMP', 'import');
        $this->assertTrue($model->sdiHoldsInvoice(2), 'Importata: già trasmessa con un altro gestionale');

        $this->trasmetti(3, 'pending', 'sdicoop');
        $this->assertTrue($model->sdiHoldsInvoice(3), 'In attesa su un canale automatico: il file è partito');
    }

    public function testLoScartoELaTrasmissioneManualeInAttesaNonBastano(): void
    {
        $model = new SdiTransmissionModel();

        $this->trasmetti(10, 'NS', 'pec');
        $this->assertFalse($model->sdiHoldsInvoice(10));

        $this->trasmetti(11, 'pending', 'manual');
        $this->assertFalse($model->sdiHoldsInvoice(11), 'Con il canale manuale l\'app ha solo generato l\'XML');

        $this->assertFalse($model->sdiHoldsInvoice(999), 'Nessuna trasmissione');
        $this->assertFalse($model->sdiHoldsInvoice(0), 'Fattura inesistente');
    }

    public function testUnSecondoInvioScartatoNonCancellaLaConsegna(): void
    {
        $this->trasmetti(20, 'RC', 'pec');
        $this->trasmetti(20, 'NS', 'pec');

        $this->assertTrue((new SdiTransmissionModel())->sdiHoldsInvoice(20));
    }

    private function trasmetti(int $invoiceId, ?string $esito, string $channel): void
    {
        $this->conn->table('ip_sdi_transmissions')->insert([
            'invoice_id' => $invoiceId,
            'esito'      => $esito,
            'channel'    => $channel,
        ]);
    }
}
