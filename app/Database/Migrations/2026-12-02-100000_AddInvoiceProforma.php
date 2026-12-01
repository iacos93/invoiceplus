<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Proforma anche dalle fatture in bozza: stessa numerazione di quella dai
 * preventivi.
 */
class AddInvoiceProforma extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('invoice_proforma_number', 'ip_invoices')) {
            $this->forge->addColumn('ip_invoices', [
                'invoice_proforma_number' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'invoice_proforma_date'   => ['type' => 'DATE', 'null' => true],
            ]);
        }
    }

    public function down()
    {
        foreach (['invoice_proforma_number', 'invoice_proforma_date'] as $column) {
            if ($this->db->fieldExists($column, 'ip_invoices')) {
                $this->forge->dropColumn('ip_invoices', $column);
            }
        }
    }
}
