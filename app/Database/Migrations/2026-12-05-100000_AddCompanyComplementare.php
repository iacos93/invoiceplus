<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Versamenti a previdenza complementare sulla scheda azienda.
 *
 * È l'unica voce della scheda che non si può ricavare dai documenti: il fondo
 * pensione lo paga il titolare o l'azienda fuori dall'applicazione, e solo chi
 * compila la scheda sa quanto ha versato nell'anno. Senza, la stima IRPEF
 * resta più alta del vero di qualche centinaio di euro — e chi accantona su
 * quella cifra mette da parte soldi che non deve.
 *
 * Vuoto invece di zero: un'azienda che non versa niente e una che non ha
 * ancora compilato la scheda non sono la stessa cosa, e con NULL la seconda
 * resta distinguibile.
 */
class AddCompanyComplementare extends Migration
{
    public function up()
    {
        $this->forge->addColumn('ip_companies', [
            'company_previdenza_complementare' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
                'null'       => true,
                'after'      => 'company_add_comunale',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('ip_companies', ['company_previdenza_complementare']);
    }
}
