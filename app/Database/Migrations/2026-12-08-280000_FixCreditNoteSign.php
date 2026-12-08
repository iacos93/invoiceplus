<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Segno -1 sulle note di credito già salvate. Solo «Crea nota di credito» lo
 * scriveva: quelle arrivate da import XML o dall'archivio restavano a 1 e in
 * elenco sembravano fatture da incassare, con saldo negativo e scadenza in
 * rosso. Da qui in avanti lo fissa il ricalcolo degli importi.
 */
class FixCreditNoteSign extends Migration
{
    public function up(): void
    {
        $ids = array_column(
            $this->db->table('ip_invoices')
                ->select('invoice_id')
                ->groupStart()
                    ->where('creditinvoice_parent_id >', 0)
                    ->orWhereIn('invoice_doc_type', ['TD04', 'TD08'])
                ->groupEnd()
                ->get()->getResultArray(),
            'invoice_id'
        );

        foreach (array_chunk($ids, 500) as $chunk) {
            $this->db->table('ip_invoice_amounts')
                ->whereIn('invoice_id', $chunk)
                ->update(['invoice_sign' => '-1']);
        }
    }

    public function down(): void
    {
        // Nessun ritorno: il segno 1 su una nota di credito era il difetto.
    }
}
