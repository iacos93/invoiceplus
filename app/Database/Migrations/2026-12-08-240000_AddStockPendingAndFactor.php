<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Righe di una fattura fornitore ancora da abbinare (per segnalarle invece
 * di lasciarle ferme in silenzio) e fattore di conversione dell'abbinamento,
 * per i fornitori che vendono a confezioni quello che si vende a pezzi.
 */
class AddStockPendingAndFactor extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('expense_stock_pending', 'ip_expenses')) {
            $this->forge->addColumn('ip_expenses', [
                'expense_stock_pending' => ['type' => 'INT', 'null' => true],
            ]);
        }

        if (!$this->db->fieldExists('factor', 'ip_supplier_product_links')) {
            $this->forge->addColumn('ip_supplier_product_links', [
                'factor' => ['type' => 'DECIMAL', 'constraint' => '20,4', 'null' => false, 'default' => 1],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('expense_stock_pending', 'ip_expenses')) {
            $this->forge->dropColumn('ip_expenses', 'expense_stock_pending');
        }

        if ($this->db->fieldExists('factor', 'ip_supplier_product_links')) {
            $this->forge->dropColumn('ip_supplier_product_links', 'factor');
        }
    }
}
