<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Rate di una fattura: date e importi con cui il cliente la salda.
 *
 * Una fattura senza righe qui si paga in un'unica soluzione alla sua scadenza,
 * come prima. Nessun company_id: la rata appartiene alla fattura e il
 * perimetro si legge da lì.
 */
class CreateInvoiceInstallments extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_invoice_installments')) {
            return;
        }

        $this->forge->addField([
            'installment_id'     => ['type' => 'INT', 'auto_increment' => true],
            'invoice_id'         => ['type' => 'INT', 'null' => false],
            'installment_date'   => ['type' => 'DATE', 'null' => false],
            'installment_amount' => ['type' => 'DECIMAL', 'constraint' => '20,2', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('installment_id', true);
        $this->forge->addKey('invoice_id', false, false, 'idx_installments_invoice');
        $this->forge->createTable('ip_invoice_installments');
    }

    public function down()
    {
        $this->forge->dropTable('ip_invoice_installments', true);
    }
}
