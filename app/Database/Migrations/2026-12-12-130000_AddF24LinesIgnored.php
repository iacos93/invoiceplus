<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * «Righe non riconosciute» di un F24.
 *
 * Con la lettura della quietanza allegata, una delega senza righe salvate
 * mostrava i tributi letti dal PDF anche dopo che l'utente li aveva tolti e
 * aveva salvato: alla riapertura il PDF veniva riletto e le righe tornavano,
 * con l'importo bloccato come saldo. Il flag dice che l'utente ha deciso di
 * tenere: senza colonna non c'era modo di distinguere «non ancora
 * lette» da «lette e scartate».
 *
 * La colonna è BOOLEAN con valore predefinito false: sulle righe già presenti
 * la lettura resta come prima, e cambia solo a chi salva dopo l'aggiornamento.
 */
class AddF24LinesIgnored extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('f24_lines_ignored', 'ip_f24')) {
            $this->forge->addColumn('ip_f24', [
                'f24_lines_ignored' => [
                    'type'    => 'BOOLEAN',
                    'default' => false,
                    'null'    => false,
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('f24_lines_ignored', 'ip_f24')) {
            $this->forge->dropColumn('ip_f24', 'f24_lines_ignored');
        }
    }
}
