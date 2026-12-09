<?php

namespace App\Database\Migrations;

use App\Services\StockPendingSync;
use CodeIgniter\Database\Migration;

/**
 * Riallinea «righe da caricare» sulle spese già salvate.
 *
 * Una riga a importo zero (i riferimenti a DDT e ordini che molti fornitori
 * scrivono come righe, il riempitivo «-») non è più merce, ma il conteggio
 * scritto sulla spesa all'import è quello di prima: quelle spese restavano
 * segnate «da caricare» per righe che oggi non chiedono nessun prodotto.
 * Il conto si rifà dall'XML in archivio; le spese senza XML restano come sono.
 */
class RecomputeStockPending extends Migration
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
        // Un conteggio ricalcolato non torna indietro: quello di prima contava
        // righe che non erano merce.
    }
}
