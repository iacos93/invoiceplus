<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Collegamento a un documento già saldato: se il pagamento (o la spesa) non
 * aveva un conto, l'abbinamento gli dà quello del movimento, perché entri in
 * Prima nota. Il segno ricorda che il conto l'ha messo l'abbinamento, così
 * annullandolo si toglie solo quello che si era aggiunto.
 */
class AddLinkAccountSet extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('link_account_set', 'ip_bank_transaction_links')) {
            $this->forge->addColumn('ip_bank_transaction_links', [
                'link_account_set' => ['type' => 'SMALLINT', 'default' => 0, 'null' => false],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('link_account_set', 'ip_bank_transaction_links')) {
            $this->forge->dropColumn('ip_bank_transaction_links', 'link_account_set');
        }
    }
}
