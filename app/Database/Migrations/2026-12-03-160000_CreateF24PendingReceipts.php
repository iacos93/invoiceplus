<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Quietanze F24 lette ma non abbinate a una delega: restano qui con il file
 * già salvato e i dati letti, così si abbinano con un clic invece di doverle
 * ricaricare.
 *
 * Prima venivano scartate: un'importazione con qualche quietanza ambigua
 * costringeva a ricaricarle una per una a mano. I dati stanno sulla riga
 * (importo, data, protocollo, righe dei tributi, motivo) perché l'elenco deve
 * mostrare che cosa si sta abbinando senza rileggere il PDF ogni volta.
 *
 * Company_id come sulle deleghe: l'elenco è per azienda, e una quietanza non
 * deve comparire dove non appartiene.
 */
class CreateF24PendingReceipts extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_f24_receipts')) {
            return;
        }

        $this->forge->addField([
            'receipt_id'       => ['type' => 'INT', 'auto_increment' => true],
            'company_id'       => ['type' => 'INT', 'null' => true],
            // Importo e data possono mancare: una quietanza illeggibile si
            // conserva lo stesso, si abbina guardando il PDF.
            'receipt_amount'   => ['type' => 'DECIMAL', 'constraint' => '20,2', 'null' => true],
            'receipt_date'     => ['type' => 'DATE', 'null' => true],
            'receipt_protocol' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'receipt_file'     => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'receipt_original' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'receipt_lines'    => ['type' => 'TEXT', 'null' => true],
            'receipt_reason'   => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'receipt_created'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('receipt_id', true);
        $this->forge->addKey('company_id', false, false, 'idx_f24_receipts_company');
        $this->forge->createTable('ip_f24_receipts');
    }

    public function down()
    {
        $this->forge->dropTable('ip_f24_receipts', true);
    }
}
