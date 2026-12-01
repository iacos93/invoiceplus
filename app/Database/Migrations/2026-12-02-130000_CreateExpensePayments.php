<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Quando è stata pagata una spesa. expense_paid dice quanto, non quando: per
 * l'IVA per cassa serve la data. Le spese già pagate restano senza righe e
 * contano alla data del documento.
 */
class CreateExpensePayments extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_expense_payments')) {
            return;
        }

        $this->forge->addField([
            'expense_payment_id' => ['type' => 'INT', 'auto_increment' => true],
            'expense_id'         => ['type' => 'INT', 'null' => false],
            'payment_date'       => ['type' => 'DATE', 'null' => false],
            'payment_amount'     => ['type' => 'DECIMAL', 'constraint' => '20,2', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('expense_payment_id', true);
        $this->forge->addKey('expense_id', false, false, 'idx_expense_payments_expense');
        $this->forge->createTable('ip_expense_payments');
    }

    public function down()
    {
        $this->forge->dropTable('ip_expense_payments', true);
    }
}
