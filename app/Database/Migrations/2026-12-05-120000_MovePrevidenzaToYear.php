<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Il versato a previdenza complementare appartiene all'anno, non all'azienda.
 *
 * Era un campo solo sull'azienda, ma è un importo annuale: cambiando anno il
 * prospetto continuava a dedurlo, e la stima usciva più bassa del vero senza
 * che nulla lo dicesse. Qui la cifra passa in una tabella per azienda e anno.
 *
 * I valori già salvati vengono spostati sull'anno in cui la migrazione gira:
 * è l'anno per cui la scheda era stata compilata, e l'unico che si può
 * dedurre da un campo che l'anno non lo registrava. La colonna vecchia si
 * toglie, così non restano due fonti per lo stesso dato (una delle due
 * destinata a essere letta per sbaglio).
 */
class MovePrevidenzaToYear extends Migration
{
    private const TABLE  = 'ip_company_previdenza';
    private const COLUMN = 'company_previdenza_complementare';

    public function up()
    {
        $this->creaTabella();

        if (! $this->db->tableExists('ip_companies') || ! $this->db->fieldExists(self::COLUMN, 'ip_companies')) {
            return;
        }

        $anno = (int) date('Y');

        $righe = $this->db->table('ip_companies')
            ->select('company_id, ' . self::COLUMN)
            ->where(self::COLUMN . ' IS NOT NULL', null, false)
            ->get()
            ->getResultArray();

        foreach ($righe as $riga) {
            $this->db->table(self::TABLE)->insert([
                'company_id'               => (int) $riga['company_id'],
                'previdenza_year'          => $anno,
                'previdenza_amount'        => $riga[self::COLUMN],
                'previdenza_date_modified' => date('Y-m-d H:i:s'),
            ]);
        }

        $this->forge->dropColumn('ip_companies', self::COLUMN);
    }

    public function down()
    {
        if (! $this->db->tableExists('ip_companies') || ! $this->db->fieldExists(self::COLUMN, 'ip_companies')) {
            if ($this->db->tableExists('ip_companies')) {
                $this->forge->addColumn('ip_companies', [
                    self::COLUMN => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
                ]);
            }
        }

        if (! $this->db->tableExists(self::TABLE)) {
            return;
        }

        $anno = (int) date('Y');

        $righe = $this->db->table(self::TABLE)
            ->select('company_id, previdenza_amount')
            ->where('previdenza_year', $anno)
            ->get()
            ->getResultArray();

        foreach ($righe as $riga) {
            $this->db->table('ip_companies')
                ->where('company_id', (int) $riga['company_id'])
                ->update([self::COLUMN => $riga['previdenza_amount']]);
        }

        $this->forge->dropTable(self::TABLE, true);
    }

    private function creaTabella(): void
    {
        if ($this->db->tableExists(self::TABLE)) {
            return;
        }

        $this->forge->addField([
            'company_previdenza_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'company_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'previdenza_year'       => ['type' => 'INT', 'constraint' => 4],
            'previdenza_amount'     => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
            'previdenza_date_modified' => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addKey('company_previdenza_id', true);
        // Un versato per azienda e anno: due righe per lo stesso anno
        // lascerebbero al caso quale delle due il prospetto legge.
        $this->forge->addKey(['company_id', 'previdenza_year'], false, true);
        $this->forge->createTable(self::TABLE, true);
    }
}
