<?php

namespace App\Services;

use App\Libraries\RigaRifiutataException;
use App\Models\DeliveryNoteItemModel;
use App\Models\DeliveryNoteModel;
use App\Models\InvoiceModel;
use App\Models\ItemModel;

/**
 * Crea il DDT insieme alla fattura, quando il form di creazione lo chiede con
 * la spunta «Crea anche il DDT».
 *
 * Cliente, data e righe vengono dalla fattura appena salvata, non dal POST:
 * così il DDT non può riferirsi a un documento diverso da quello che lo ha
 * generato. Le righe perdono il prezzo, perché il DDT descrive cosa viaggia,
 * non quanto costa.
 *
 * Il DDT nasce senza serie. La numerazione delle fatture non va consumata da
 * un documento di trasporto (il progressivo salterebbe), e una serie propria
 * per i DDT non è una scelta che l'azienda ha già fatto: la si assegna dalla
 * scheda del DDT, e solo allora il numero viene generato.
 */
class DeliveryNoteFromInvoice
{
    /**
     * @return int id del DDT creato
     *
     * @throws RigaRifiutataException se una scrittura viene rifiutata
     */
    public function create(int $invoiceId): int
    {
        // Perimetro azienda anche qui: il DDT non deve poter nascere da una
        // fattura di un'altra società, nemmeno se un giorno il servizio venisse
        // chiamato con un id che non viene da questo form.
        $invoice = (new InvoiceModel())->getByIdScoped($invoiceId);

        if (! $invoice) {
            throw new RigaRifiutataException('DDT non creato: fattura ' . $invoiceId . ' non trovata.');
        }

        $noteModel = new DeliveryNoteModel();

        $noteId = (int) $noteModel->saveRecord(null, [
            'client_id'                  => (int) $invoice['client_id'],
            'invoice_id'                 => $invoiceId,
            'delivery_note_date'         => substr((string) $invoice['invoice_date_created'], 0, 10),
            'transport_reason'           => 'Vendita',
            'delivery_note_url_key'      => generate_key(32),
            'delivery_note_date_created' => date('Y-m-d H:i:s'),
        ]);

        if ($noteId === 0) {
            throw new RigaRifiutataException('DDT non creato: ' . $noteModel->saveErrorSummary());
        }

        $itemModel = new DeliveryNoteItemModel();
        $order     = 0;

        foreach ((new ItemModel())->getByInvoice($invoiceId) as $row) {
            $name = trim((string) ($row['item_name'] ?? ''));
            $desc = trim((string) ($row['item_description'] ?? ''));

            // Una riga senza né articolo né descrizione non è merce: la
            // stessa regola di DeliveryNoteItemModel::replaceItems().
            if ($name === '' && $desc === '') {
                continue;
            }

            $saved = $itemModel->insert([
                'delivery_note_id' => $noteId,
                'item_name'        => $name,
                'item_description' => $desc,
                'item_quantity'    => (float) ($row['item_quantity'] ?? 0),
                'item_unit'        => trim((string) ($row['item_product_unit'] ?? '')),
                'item_order'       => ++$order,
                'item_product_id'  => ! empty($row['item_product_id']) ? (int) $row['item_product_id'] : null,
            ]);

            if ($saved === false) {
                throw new RigaRifiutataException('Riga DDT non salvata: ' . $itemModel->saveErrorSummary());
            }
        }

        return $noteId;
    }
}
