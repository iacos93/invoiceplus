<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Distinta di bonifico in cui una spesa è stata inserita: evita di ordinare
 * due volte lo stesso pagamento. Non dice che la spesa è pagata: quello lo
 * dicono l'incasso in banca e la riconciliazione.
 */
class AddExpenseSepaFlow extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('sepa_flow_ref', 'ip_expenses')) {
            $this->forge->addColumn('ip_expenses', [
                'sepa_flow_ref'  => ['type' => 'VARCHAR', 'constraint' => 35, 'null' => true],
                'sepa_flow_date' => ['type' => 'DATE', 'null' => true],
            ]);
        }
    }

    public function down()
    {
        foreach (['sepa_flow_ref', 'sepa_flow_date'] as $column) {
            if ($this->db->fieldExists($column, 'ip_expenses')) {
                $this->forge->dropColumn('ip_expenses', $column);
            }
        }
    }
}
