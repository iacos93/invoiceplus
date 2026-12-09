<?php

namespace App\Database\Migrations;

use App\Services\StockPendingSync;
use CodeIgniter\Database\Migration;

/**
 * Riallinea di nuovo «righe da caricare» sulle spese già salvate.
 *
 * Un «Non caricare» o un abbinamento su una fattura vale per tutto il
 * fornitore, ma il conteggio delle altre fatture dello stesso fornitore non
 * si aggiornava: l'elenco mostrava fatture con righe già scartate. Questo
 * giro rifà il conto dall'XML in archivio con le regole di oggi; le spese
 * senza XML restano come sono.
 */
class RecomputeStockPendingSupplier extends Migration
{
    public function up(): void
    {
        $stats = (new StockPendingSync())->run();

        if ($stats['changed'] > 0) {
            log_message('info', 'Righe da caricare ricalcolate su {changed} spese su {checked}; senza XML: {no_xml}.', $stats);
        }
    }

    public function down(): void
    {
        // Un conteggio ricalcolato non torna indietro.
    }
}
