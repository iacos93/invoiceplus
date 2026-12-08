<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Da quando un prodotto è sotto la scorta minima: serve ad avvisare una volta
 * sola quando ci scende (non ogni giorno finché resta lì) e a contare in
 * menu i prodotti da riordinare senza ricalcolare le giacenze a ogni pagina.
 */
class AddProductLowSince extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('product_low_since', 'ip_products')) {
            $this->forge->addColumn('ip_products', [
                'product_low_since' => ['type' => 'DATE', 'null' => true],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('product_low_since', 'ip_products')) {
            $this->forge->dropColumn('ip_products', 'product_low_since');
        }
    }
}
