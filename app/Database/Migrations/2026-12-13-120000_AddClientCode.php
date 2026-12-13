<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Codice cliente vero e proprio, al posto dell'id grezzo mostrato finora
 * nella scheda: fino a qui il «codice cliente» era client_id così com'era,
 * quindi due aziende non potevano nemmeno dirsi «cliente 1» riferendosi
 * alla stessa cosa, e nessuno poteva scriverlo in un elenco o in una
 * ricerca.
 *
 * Il codice si genera alla creazione dentro ClientModel::saveRecord():
 * prefisso CLI per aziende e persone fisiche, PA per le pubbliche
 * amministrazioni, poi un progressivo con almeno tre cifre (CLI001,
 * PA001), unico dentro la stessa azienda. Qui si assegna a chi esiste
 * già, nello stesso schema e nell'ordine di client_id dentro ogni gruppo
 * (azienda, prefisso): la sequenza parte da 1 per azienda, come ci si
 * aspetta da un codice che si legge in contabilità.
 *
 * La logica è ripetuta qui invece di chiamare il model: una migrazione
 * deve restare quella che era, anche se un domani il formato cambia.
 */
class AddClientCode extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ip_clients') || $this->db->fieldExists('client_code', 'ip_clients')) {
            return;
        }

        $this->forge->addColumn('ip_clients', [
            'client_code' => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true, 'default' => null],
        ]);

        // I contatori vivono per (azienda, prefisso): un comune e una ditta
        // della stessa azienda hanno sequenze separate (PA001, CLI001),
        // e le aziende non si rubano i numeri a vicenda.
        $contatori = [];

        $rows = $this->db->table('ip_clients')
            ->select('client_id, client_type, company_id')
            ->orderBy('client_id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $prefix = (($row['client_type'] ?? '') === 'pa') ? 'PA' : 'CLI';
            $group  = (($row['company_id'] ?? '') === '' || $row['company_id'] === null ? 'null' : (string) $row['company_id']) . '|' . $prefix;

            $contatori[$group] = ($contatori[$group] ?? 0) + 1;
            $code              = $prefix . str_pad((string) $contatori[$group], 3, '0', STR_PAD_LEFT);

            $this->db->table('ip_clients')
                ->where('client_id', (int) $row['client_id'])
                ->update(['client_code' => $code]);
        }

        // Indice unico dopo il backfill: prima sarebbe stato rifiutato da
        // tutte le righe a NULL. Niente IF NOT EXISTS: MariaDB non lo
        // accetta e la migrazione gira una volta sola, come le altre.
        $this->db->query('CREATE UNIQUE INDEX uq_ip_clients_company_code ON ip_clients (company_id, client_code)');
    }

    public function down()
    {
        if ($this->db->tableExists('ip_clients') && $this->db->fieldExists('client_code', 'ip_clients')) {
            // Cade anche l'indice unico: su entrambi i motori un indice
            // sulle colonne rimosse non sopravvive alla colonna.
            $this->forge->dropColumn('ip_clients', 'client_code');
        }
    }
}
