<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Riga da non riportare nelle fatture generate da una ricorrente.
 *
 * La colonna item_is_recurring esiste dal CI3 ma nata a 0 per ogni riga: il
 * porting ha perso il comando per cambiarla, e la ricorrente è diventata la
 * copia integrale del modello (vedi Cron::generateRecurringInvoice). Riusarla
 * per «escludi» invertirebbe il significato di tutto l'archivio, quindi
 * l'esclusione ha una colonna sua: 0 = la riga si copia, 1 = resta solo nel
 * modello.
 */
class AddItemSkipRecurring extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ip_invoice_items') || $this->db->fieldExists('item_skip_recurring', 'ip_invoice_items')) {
            return;
        }

        $this->forge->addColumn('ip_invoice_items', [
            'item_skip_recurring' => ['type' => 'SMALLINT', 'null' => false, 'default' => 0],
        ]);
    }

    public function down()
    {
        if ($this->db->tableExists('ip_invoice_items') && $this->db->fieldExists('item_skip_recurring', 'ip_invoice_items')) {
            $this->forge->dropColumn('ip_invoice_items', 'item_skip_recurring');
        }
    }
}
