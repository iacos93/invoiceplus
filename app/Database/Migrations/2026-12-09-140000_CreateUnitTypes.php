<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tipologie di unità di misura come dati (Pezzi, Peso, Lunghezza, ...) invece
 * che come elenco scritto nel modello: l'utente le rinomina e le ordina come
 * vuole, e le unità restano legate al codice, che non cambia mai.
 *
 * I codici sono quelli già salvati in ip_units.unit_type dall'utente che aveva
 * introdotto il tipo: le righe create qui sono le stesse, così le unità
 * esistenti restano nel loro gruppo.
 */
class CreateUnitTypes extends Migration
{
    /** Codice, nome e posizione delle tipologie di partenza. */
    private const DEFAULT_TYPES = [
        ['pezzi', 'Pezzi', 10],
        ['peso', 'Peso', 20],
        ['lunghezza', 'Lunghezza', 30],
        ['superficie', 'Superficie', 40],
        ['volume', 'Volume', 50],
        ['tempo', 'Tempo', 60],
        ['altro', 'Altro', 70],
    ];

    public function up()
    {
        if (! $this->db->tableExists('ip_unit_types')) {
            $this->forge->addField([
                'unit_type_id' => [
                    'type'           => 'INT',
                    'constraint'     => 11,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'unit_type_code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 32,
                ],
                'unit_type_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                ],
                'unit_type_order' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'default'    => 0,
                ],
            ]);

            $this->forge->addKey('unit_type_id', true);
            $this->forge->addUniqueKey('unit_type_code');
            $this->forge->createTable('ip_unit_types', true);
        }

        $this->seedDefaults();
    }

    public function down()
    {
        $this->forge->dropTable('ip_unit_types', true);
    }

    /**
     * Inserisce le tipologie che mancano, una per una: su un database dove la
     * tabella esiste già non si creano doppioni e non si sovrascrive il nome
     * scelto nel frattempo.
     */
    private function seedDefaults(): void
    {
        foreach (self::DEFAULT_TYPES as [$code, $name, $order]) {
            if ($this->db->table('ip_unit_types')->where('unit_type_code', $code)->countAllResults() > 0) {
                continue;
            }

            $this->db->table('ip_unit_types')->insert([
                'unit_type_code'  => $code,
                'unit_type_name'  => $name,
                'unit_type_order' => $order,
            ]);
        }
    }
}
