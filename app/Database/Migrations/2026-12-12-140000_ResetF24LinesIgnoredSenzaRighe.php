<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Resetta «righe ignorate» sulle deleghe che non hanno righe salvate.
 *
 * Il flag nasce per non far ricomparire i tributi che l'utente ha tolto
 * dalla scheda, ma il salvataggio lo accendeva anche quando nessuna riga
 * era mai comparsa — per esempio con una quietanza il cui PDF il parser
 * non sapeva leggere del tutto (sezione INAIL). Da quel momento la scheda
 * non rileggeva più il documento e non avvisava più, e nessuna correzione
 * del parser avrebbe recuperato quei tributi. Il salvataggio ora marca il
 * flag solo se le righe c'erano davvero; qui si ripara il passato.
 *
 * Chi le righe le ha tolte di proposito si ritrova, alla prossima apertura
 * con quietanza allegata, i tributi letti dal PDF: può toglierli di nuovo
 * e salvarli, e il salvataggio corretto li marca di nuovo come ignorati.
 * È un fastidio una tantum; il silenzio permanente no.
 */
class ResetF24LinesIgnoredSenzaRighe extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('ip_f24')
            || !$this->db->fieldExists('f24_lines_ignored', 'ip_f24')
            || !$this->db->tableExists('ip_f24_lines')) {
            return;
        }

        // Il filtro sul flag sta nella query, non in un confronto PHP sul
        // valore letto: la rappresentazione cambia col motore (1/0, 't'/'f'),
        // il builder la adatta da sé.
        $rows = $this->db->table('ip_f24')
            ->select('f24_id')
            ->where('f24_lines_ignored', true)
            ->where('f24_receipt_file IS NOT NULL', null, false)
            ->where('f24_receipt_file !=', '')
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
