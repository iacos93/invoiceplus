<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sezione di appartenenza sulle righe dei tributi F24.
 *
 * Le righe lette dalla quietanza arrivano raggruppate per tipologia
 * (Erario, INPS, INAIL, Regioni, IMU) come nel dettaglio dell'Agenzia, ma
 * la sezione non si salvava: alla riapertura «CF» non diceva INPS e una
 * causale numerica non diceva INAIL. La colonna la conserva.
 *
 * Le righe già salvate vengono classificate dal codice, che è l'unico
 * indizio rimasto: quattro cifre sono un codice tributo dell'Erario (o
 * delle Regioni/IMU, indistinguibili a posteriori), una causale in sole
 * lettere è dell'INPS, cinque o sei cifre — col suffisso dopo «|» o senza —
 * sono le causali INAIL. Chi
 * aveva scritto a mano una riga IMU o regionale la ritrova sotto Erario:
 * resta modificabile dalla scheda al primo salvataggio.
 */
class AddF24LineSection extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('ip_f24_lines')) {
            return;
        }

        if (!$this->db->fieldExists('f24_line_section', 'ip_f24_lines')) {
            $this->forge->addColumn('ip_f24_lines', [
                'f24_line_section' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'null'       => true,
                ],
            ]);
        }

        $rows = $this->db->table('ip_f24_lines')
            ->select('f24_line_id, f24_line_code')
            ->get()->getResultArray();

        foreach ($rows as $row) {
            $code = strtoupper(trim((string) $row['f24_line_code']));

            $section = match (true) {
                str_contains($code, '|')                                     => 'INAIL',
                (bool) preg_match('/^\d{5,6}$/', $code)                      => 'INAIL',
                (bool) preg_match('/^[A-Z]+$/', $code)                       => 'INPS',
                default                                                      => 'ERARIO',
            };

            $this->db->table('ip_f24_lines')
                ->where('f24_line_id', $row['f24_line_id'])
                ->update(['f24_line_section' => $section]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('f24_line_section', 'ip_f24_lines')) {
            $this->forge->dropColumn('ip_f24_lines', 'f24_line_section');
        }
    }
}
