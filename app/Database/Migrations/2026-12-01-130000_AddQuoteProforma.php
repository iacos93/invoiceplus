<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Numero e data della fattura proforma emessa da un preventivo. La proforma
 * non è un documento fiscale e ha una numerazione sua, per azienda e anno.
 */
class AddQuoteProforma extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('quote_proforma_number', 'ip_quotes')) {
            $this->forge->addColumn('ip_quotes', [
                'quote_proforma_number' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'quote_proforma_date'   => ['type' => 'DATE', 'null' => true],
            ]);
        }
    }

    public function down()
    {
        foreach (['quote_proforma_number', 'quote_proforma_date'] as $column) {
            if ($this->db->fieldExists($column, 'ip_quotes')) {
                $this->forge->dropColumn('ip_quotes', $column);
            }
        }
    }
}
