<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Regime fiscale dell'azienda nella fattura elettronica (<RegimeFiscale>).
 *
 * Finora il codice veniva da un campo personalizzato dell'utente collegato con
 * una variabile d'ambiente (IT_UTENTE_REGIMEFISC_ID), retaggio di CI3: senza
 * quella configurazione ogni fattura usciva come RF01, anche per un forfettario
 * o per un ente con il regime RF21 introdotto dalle specifiche 1.10.
 * Il valore sta ora sull'azienda, che è il cedente del documento. Vuoto =
 * si deduce dalla forma aziendale (vedi RegimeFiscale::resolve()).
 */
class AddCompanyRegimeFiscale extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ip_companies') || $this->db->fieldExists('company_regime_fiscale', 'ip_companies')) {
            return;
        }

        $this->forge->addColumn('ip_companies', [
            'company_regime_fiscale' => ['type' => 'VARCHAR', 'constraint' => 4, 'null' => true],
        ]);
    }

    public function down()
    {
        if ($this->db->tableExists('ip_companies') && $this->db->fieldExists('company_regime_fiscale', 'ip_companies')) {
            $this->forge->dropColumn('ip_companies', 'company_regime_fiscale');
        }
    }
}
