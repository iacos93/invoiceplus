<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Registro delle modifiche: chi ha cambiato cosa, quando e da dove.
 *
 * Una sola tabella per tutte le entità, con le differenze in JSON: un registro
 * per tabella obbligherebbe a cercare in dieci posti la stessa domanda («chi ha
 * toccato questa fattura?»). L'etichetta dell'utente e quella del record si
 * copiano al momento: un utente eliminato o una fattura rinumerata non devono
 * rendere illeggibile la riga di tre anni fa.
 */
class CreateAuditLog extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_audit_log')) {
            return;
        }

        $this->forge->addField([
            'audit_id'     => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'company_id'   => ['type' => 'INT', 'null' => true],
            'user_id'      => ['type' => 'INT', 'null' => true],
            'user_label'   => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'source'       => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'web'],
            'action'       => ['type' => 'VARCHAR', 'constraint' => 10],
            'entity_table' => ['type' => 'VARCHAR', 'constraint' => 64],
            'entity_id'    => ['type' => 'BIGINT', 'null' => true],
            'entity_label' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'changes'      => ['type' => 'TEXT', 'null' => true],
            'created_at'   => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('audit_id', true);
        $this->forge->addKey(['company_id', 'created_at']);
        $this->forge->addKey(['entity_table', 'entity_id']);
        $this->forge->addKey('user_id');
        $this->forge->createTable('ip_audit_log');
    }

    public function down()
    {
        $this->forge->dropTable('ip_audit_log', true);
    }
}
