<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Note libere della fattura, stampate nel PDF.
 *
 * Finora l'unico testo libero era invoice_terms, che però nasce dalle
 * condizioni predefinite dell'azienda: chi voleva scrivere una nota per quel
 * documento doveva mischiarla alle condizioni di pagamento, e alla fattura
 * successiva ritrovava il predefinito. Il preventivo ha già le sue note
 * (ip_quotes.notes), che nella conversione arrivano qui.
 */
class AddInvoiceNotes extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ip_invoices') || $this->db->fieldExists('invoice_notes', 'ip_invoices')) {
            return;
        }

        $this->forge->addColumn('ip_invoices', [
            'invoice_notes' => ['type' => 'TEXT', 'null' => true],
        ]);
    }

    public function down()
    {
        if ($this->db->tableExists('ip_invoices') && $this->db->fieldExists('invoice_notes', 'ip_invoices')) {
            $this->forge->dropColumn('ip_invoices', 'invoice_notes');
        }
    }
}
