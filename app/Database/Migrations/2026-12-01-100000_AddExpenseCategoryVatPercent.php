<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Quota di IVA detraibile per categoria di spesa.
 *
 * La deducibilità del costo (imposte sui redditi) e la detraibilità dell'IVA
 * sono due cose diverse: il carburante di un'auto aziendale, per esempio, ha
 * l'IVA detraibile solo in parte. Le categorie esistenti partono al 100%, che
 * è il conto fatto finora in Bacheca.
 */
class AddExpenseCategoryVatPercent extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('expense_category_vat_percent', 'ip_expense_categories')) {
            $this->forge->addColumn('ip_expense_categories', [
                'expense_category_vat_percent' => [
                    'type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 100,
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('expense_category_vat_percent', 'ip_expense_categories')) {
            $this->forge->dropColumn('ip_expense_categories', 'expense_category_vat_percent');
        }
    }
}
