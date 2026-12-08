<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Carico automatico dagli acquisti: quale prodotto del catalogo corrisponde a
 * una riga di un fornitore (per codice articolo o, senza, per descrizione), e
 * da quale riga della fattura ricevuta viene ogni carico, così una riga non
 * si carica due volte.
 */
class AddSupplierProductLinks extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('ip_supplier_product_links')) {
            $this->forge->addField([
                'link_id'     => ['type' => 'INT', 'auto_increment' => true],
                'company_id'  => ['type' => 'INT', 'null' => false],
                'supplier_id' => ['type' => 'INT', 'null' => false],
                'line_key'    => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
                'product_id'  => ['type' => 'INT', 'null' => false],
            ]);
            $this->forge->addKey('link_id', true);
            $this->forge->addUniqueKey(['company_id', 'supplier_id', 'line_key'], 'uq_supplier_product_links');
            $this->forge->createTable('ip_supplier_product_links');
        }

        if (!$this->db->fieldExists('expense_line', 'ip_stock_movements')) {
            $this->forge->addColumn('ip_stock_movements', [
                'expense_line' => ['type' => 'INT', 'null' => true],
            ]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('ip_supplier_product_links', true);

        if ($this->db->fieldExists('expense_line', 'ip_stock_movements')) {
            $this->forge->dropColumn('ip_stock_movements', 'expense_line');
        }
    }
}
