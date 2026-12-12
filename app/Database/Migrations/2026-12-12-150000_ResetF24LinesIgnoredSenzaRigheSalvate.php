<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Resetta «righe ignorate» ovunque non ci siano righe salvate.
 *
 * La migrazione precedente chiedeva anche la quietanza allegata: una delega
 * a cui il documento sia stato poi tolto (o sostituito) restava col flag
 * acceso, e al successivo allegato la scheda avrebbe taciuto invece di
 * rileggere o avvisare. Il salvataggio corretto accende il flag solo se le
 * righe c'erano davvero, quindi un flag acceso senza righe salvate è
 * sempre un residuo del comportamento vecchio: si azzera comunque.
 */
class ResetF24LinesIgnoredSenzaRigheSalvate extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('ip_f24')
            || !$this->db->fieldExists('f24_lines_ignored', 'ip_f24')
            || !$this->db->tableExists('ip_f24_lines')) {
            return;
        }

        $rows = $this->db->table('ip_f24')
            ->select('f24_id')
            ->where('f24_lines_ignored', true)
            ->get()->getResultArray();

        foreach ($rows as $row) {
            $conRighe = $this->db->table('ip_f24_lines')
                ->where('f24_id', $row['f24_id'])
                ->countAllResults() > 0;

            if (!$conRighe) {
                $this->db->table('ip_f24')
                    ->where('f24_id', $row['f24_id'])
                    ->update(['f24_lines_ignored' => false]);
            }
        }
    }

    public function down(): void
    {
        // Nessun ritorno: rimarcare «ignorate» deleghe senza righe era il difetto.
    }
}
