<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Collegamento «senza pagamento»: un movimento di estratto può essere
 * collegato a un documento già saldato (fattura importata come pagata, spesa
 * chiusa) senza registrare un secondo incasso. Il segno serve
 * all'annullamento, che non deve cercare un pagamento da togliere.
 */
class AddLinkSettled extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('link_settled', 'ip_bank_transaction_links')) {
            $this->forge->addColumn('ip_bank_transaction_links', [
                'link_settled' => ['type' => 'SMALLINT', 'default' => 0, 'null' => false],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('link_settled', 'ip_bank_transaction_links')) {
            $this->forge->dropColumn('ip_bank_transaction_links', 'link_settled');
        }
    }
}
