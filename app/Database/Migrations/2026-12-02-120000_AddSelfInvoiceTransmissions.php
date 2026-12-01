<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Le autofatture si trasmettono come le fatture: stesso registro, così le
 * ricevute dello SdI trovano la loro riga. Per queste invoice_id vale 0.
 */
class AddSelfInvoiceTransmissions extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('self_invoice_id', 'ip_sdi_transmissions')) {
            $this->forge->addColumn('ip_sdi_transmissions', [
                'self_invoice_id' => ['type' => 'INT', 'null' => true],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('self_invoice_id', 'ip_sdi_transmissions')) {
            $this->forge->dropColumn('ip_sdi_transmissions', 'self_invoice_id');
        }
    }
}
