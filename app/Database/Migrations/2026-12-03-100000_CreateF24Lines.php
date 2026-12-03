<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Righe dei tributi di una delega F24: codice tributo, anno di riferimento,
 * importo a debito e importo a credito compensato.
 *
 * Facoltative: una delega senza righe resta un totale con il modello
 * allegato, come prima. Servono quando si vuole che l'app sappia che cosa si
 * è versato o compensato, per esempio il credito IVA annuale usato in F24
 * (codice 6099), che la liquidazione toglie dal credito riportato.
 * Nessun company_id: l'azienda è quella della delega.
 */
class CreateF24Lines extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_f24_lines')) {
            return;
        }

        $this->forge->addField([
            'f24_line_id'     => ['type' => 'INT', 'auto_increment' => true],
            'f24_id'          => ['type' => 'INT', 'null' => false],
            'f24_line_code'   => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'f24_line_year'   => ['type' => 'INT', 'null' => true],
            'f24_line_debit'  => ['type' => 'DECIMAL', 'constraint' => '20,2', 'null' => false, 'default' => 0],
            'f24_line_credit' => ['type' => 'DECIMAL', 'constraint' => '20,2', 'null' => false, 'default' => 0],
            'f24_line_order'  => ['type' => 'INT', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('f24_line_id', true);
        $this->forge->addKey('f24_id', false, false, 'idx_f24_lines_f24');
        $this->forge->createTable('ip_f24_lines');
    }

    public function down()
    {
        $this->forge->dropTable('ip_f24_lines', true);
    }
}
