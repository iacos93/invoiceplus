<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Magazzino: carichi, scarichi e inventari fatti a mano, più la scorta minima
 * del prodotto. Le vendite non si copiano qui: si leggono dalle fatture, così
 * modificare o cancellare un documento non lascia la giacenza indietro.
 */
class CreateStockMovements extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('ip_stock_movements')) {
            $this->forge->addField([
                'movement_id'   => ['type' => 'INT', 'auto_increment' => true],
                'company_id'    => ['type' => 'INT', 'null' => false],
                'product_id'    => ['type' => 'INT', 'null' => false],
                'movement_date' => ['type' => 'DATE', 'null' => false],
                'movement_type' => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => false],
                'quantity'      => ['type' => 'DECIMAL', 'constraint' => '20,4', 'null' => false, 'default' => 0],
                'movement_note' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            ]);
            $this->forge->addKey('movement_id', true);
            $this->forge->addKey(['company_id', 'product_id'], false, false, 'idx_stock_movements_product');
            $this->forge->createTable('ip_stock_movements');
        }

        if (!$this->db->fieldExists('product_min_stock', 'ip_products')) {
            $this->forge->addColumn('ip_products', [
                'product_min_stock' => ['type' => 'DECIMAL', 'constraint' => '20,4', 'null' => true],
            ]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('ip_stock_movements', true);

        if ($this->db->fieldExists('product_min_stock', 'ip_products')) {
            $this->forge->dropColumn('ip_products', 'product_min_stock');
        }
    }
}
