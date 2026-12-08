<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Le regole dei movimenti bancari possono registrare una spesa invece di
 * mettere solo un'etichetta: il pedaggio, la farmacia, l'abbonamento pagati
 * con la carta diventano costi senza passare dalla riconciliazione a mano.
 */
class AddBankRuleExpense extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ip_bank_rules')) {
            return;
        }

        $columns = [
            'rule_creates_expense' => ['type' => 'BOOLEAN', 'null' => false, 'default' => false],
            'expense_category_id'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
        ];

        foreach ($columns as $name => $definition) {
            if (! $this->db->fieldExists($name, 'ip_bank_rules')) {
                $this->forge->addColumn('ip_bank_rules', [$name => $definition]);
            }
        }
    }

    public function down()
    {
        foreach (['rule_creates_expense', 'expense_category_id'] as $name) {
            if ($this->db->tableExists('ip_bank_rules') && $this->db->fieldExists($name, 'ip_bank_rules')) {
                $this->forge->dropColumn('ip_bank_rules', $name);
            }
        }
    }
}
