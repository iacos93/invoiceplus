<?php

namespace App\Database\Migrations;

use App\Libraries\FatturaXml;
use App\Libraries\FatturaXmlStore;
use App\Services\SelfInvoiceFromExpense;
use CodeIgniter\Database\Migration;

/**
 * Collega un'autofattura a ogni spesa in inversione contabile già importata.
 *
 * Le autofatture TD17/TD18 importate e gli acquisti con Natura N6.x tenevano
 * l'imposta a zero sulla spesa -- correttamente, perché non è un costo -- ma
 * l'autofattura collegata andava creata a mano spesa per spesa, e nessuna lo
 * era stata: nei registri IVA quelle operazioni non comparivano né a debito
 * né a credito. L'XML originale è archiviato accanto a ogni spesa importata
 * (FatturaXmlStore), quindi lo si rilegge e si crea ciò che manca, senza
 * toccare importi, pagato e totale della spesa.
 *
 * Le spese ordinarie e quelle fuori fattura non sono toccate, e il servizio
 * salta senza errori i documenti da cui l'autofattura non si può comporre
 * (più aliquote, fornitore senza indirizzo): per quelle resta il modulo
 * manuale di sempre.
 */
class CreateReverseChargeSelfInvoices extends Migration
{
    public function up()
    {
        $reader  = new FatturaXml();
        $store   = new FatturaXmlStore();
        $service = new SelfInvoiceFromExpense();

        $rows = $this->db->table('ip_expenses')
            ->select('expense_id, expense_date, expense_number, supplier_name, supplier_vat, supplier_id, company_id, expense_amount, expense_tax, expense_note')
            ->where('expense_source', 'xml')
            ->get()->getResultArray();

        foreach ($rows as $row) {
            $xml    = $store->get((int) $row['expense_id']);
            $parsed = $xml !== null ? $reader->parse($xml) : null;

            if ($parsed === null) {
                continue;
            }

            $service->createForExpense($row, $parsed);
        }
    }

    public function down()
    {
        // Nessun ritorno: togliere le autofatture create qui toglierebbe
        // l'IVA dai registri; chi le vuole togliere lo fa dal modulo della
        // spesa, dove la cancellazione è una scelta esplicita.
    }
}
