<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Collegamenti del magazzino: la riga di DDT può indicare un prodotto del
 * catalogo, e un carico può ricordare la spesa da cui viene.
 */
class AddStockLinks extends Migration
{
    private const COLUMNS = [
        'ip_delivery_note_items' => 'item_product_id',
        'ip_stock_movements'     => 'expense_id',
    ];

    public function up()
    {
        foreach (self::COLUMNS as $table => $column) {
            if (!$this->db->fieldExists($column, $table)) {
                $this->forge->addColumn($table, [$column => ['type' => 'INT', 'null' => true]]);
            }
        }
    }

    public function down()
    {
        foreach (self::COLUMNS as $table => $column) {
            if ($this->db->fieldExists($column, $table)) {
                $this->forge->dropColumn($table, $column);
            }
        }
    }
}
