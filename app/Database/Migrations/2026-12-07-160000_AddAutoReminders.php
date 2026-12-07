<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Solleciti automatici, opzionali.
 *
 * Il cliente li attiva con `client_auto_reminders` ('yes'/'no', predefinito
 * 'no': un cliente che nessuno ha scelto non riceve niente, e una scuola che
 * paga a 90 giorni non va trattata come un privato in ritardo). La fattura
 * tiene il conto di quanti ne ha ricevuti, anche a mano, per fermarsi al
 * massimo configurato.
 */
class AddAutoReminders extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_clients') && ! $this->db->fieldExists('client_auto_reminders', 'ip_clients')) {
            $this->forge->addColumn('ip_clients', [
                'client_auto_reminders' => ['type' => 'VARCHAR', 'constraint' => 3, 'null' => false, 'default' => 'no'],
            ]);
        }

        if ($this->db->tableExists('ip_invoices') && ! $this->db->fieldExists('invoice_reminder_count', 'ip_invoices')) {
            $this->forge->addColumn('ip_invoices', [
                'invoice_reminder_count' => ['type' => 'INT', 'null' => false, 'default' => 0],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('ip_clients') && $this->db->fieldExists('client_auto_reminders', 'ip_clients')) {
            $this->forge->dropColumn('ip_clients', 'client_auto_reminders');
        }

        if ($this->db->tableExists('ip_invoices') && $this->db->fieldExists('invoice_reminder_count', 'ip_invoices')) {
            $this->forge->dropColumn('ip_invoices', 'invoice_reminder_count');
        }
    }
}
