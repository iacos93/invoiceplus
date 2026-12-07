<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Livelli di accesso per area degli utenti «Consultazione».
 *
 * Un JSON area => none | read | write: l'utente di tipo 3 può vedere e
 * modificare solo le aree che gli si assegnano (vedi ReadOnlyPolicy). Nullo
 * significa la configurazione predefinita — legge tutto, non scrive —, che è
 * quella degli utenti già creati: nessun comportamento cambia da solo.
 */
class AddUserAccess extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ip_users') || $this->db->fieldExists('user_access', 'ip_users')) {
            return;
        }

        $this->forge->addColumn('ip_users', [
            'user_access' => ['type' => 'TEXT', 'null' => true],
        ]);
    }

    public function down()
    {
        if ($this->db->tableExists('ip_users') && $this->db->fieldExists('user_access', 'ip_users')) {
            $this->forge->dropColumn('ip_users', 'user_access');
        }
    }
}
