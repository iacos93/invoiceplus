<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Categoria abituale del fornitore: le spese che arrivano senza una scelta
 * esplicita (fattura dallo SdI, import senza categoria, spesa da movimento
 * bancario) la prendono da qui invece di restare scoperte o finire tutte
 * nella categoria predefinita. expense_category_auto ricorda che la
 * categoria l'ha messa l'app, così l'elenco spese la mostra come da
 * verificare finché qualcuno non la conferma salvando la spesa.
 */
class AddSupplierExpenseCategory extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_suppliers') && ! $this->db->fieldExists('supplier_expense_category_id', 'ip_suppliers')) {
            $this->forge->addColumn('ip_suppliers', [
                'supplier_expense_category_id' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            ]);
        }

        if ($this->db->tableExists('ip_expenses') && ! $this->db->fieldExists('expense_category_auto', 'ip_expenses')) {
            $this->forge->addColumn('ip_expenses', [
                'expense_category_auto' => ['type' => 'BOOLEAN', 'null' => false, 'default' => false],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('ip_suppliers') && $this->db->fieldExists('supplier_expense_category_id', 'ip_suppliers')) {
            $this->forge->dropColumn('ip_suppliers', 'supplier_expense_category_id');
        }
        if ($this->db->tableExists('ip_expenses') && $this->db->fieldExists('expense_category_auto', 'ip_expenses')) {
            $this->forge->dropColumn('ip_expenses', 'expense_category_auto');
        }
    }
}
