<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Estremi identificativi sulle righe dei tributi F24.
 *
 * La quietanza li stampa per riga (la matricola INPS o INAIL, la posizione
 * assicurativa): finora restavano nel PDF e nel modulo si vedeva solo la
 * causale, che senza la matricola non dice su quale posizione si è pagato.
 * La colonna li conserva accanto alla riga; le righe già salvate restano
 * senza finché la delega non viene risalvata da una quietanza riletta,
 * perché gli estremi delle vecchie non sono più da nessuna parte in tabella.
 */
class AddF24LineDetails extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('ip_f24_lines')) {
            return;
        }

        if (!$this->db->fieldExists('f24_line_details', 'ip_f24_lines')) {
            $this->forge->addColumn('ip_f24_lines', [
                'f24_line_details' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 60,
                    'null'       => true,
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('f24_line_details', 'ip_f24_lines')) {
            $this->forge->dropColumn('ip_f24_lines', 'f24_line_details');
        }
    }
}
