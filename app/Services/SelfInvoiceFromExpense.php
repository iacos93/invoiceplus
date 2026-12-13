<?php

namespace App\Services;

use App\Models\SelfInvoiceModel;
use App\Models\SupplierModel;

/**
 * Autofattura collegata a una spesa in inversione contabile, creata dall'app.
 *
 * Sulla spesa l'imposta resta zero: non è un costo e il totale da pagare al
 * fornitore non la comprende. Ma quell'IVA va autoliquidata, a debito e a
 * credito insieme, e finora andava cercata a mano spesa per spesa dal menu
 * «Autofattura» della scheda: le spese in inversione entravano nei costi con
 * l'imposta a zero e nei registri non compariva né il debito né il credito.
 * Chi ha già in archivio un TD17/TD18 emesso altrove, o un acquisto con
 * Natura N6.x, se la ritrova quindi già collegata; quella bozza si corregge
 * e si trasmette dalla scheda solita, come una creata a mano.
 *
 * Due casi, due documenti:
 *  - TD17/TD18/TD19 importati: sono autofatture già emesse e trasmesse dallo
 *    SdI, quindi la collegata nasce segnata come inviata alla data del
 *    documento, con imponibile e imposta letti dall'XML -- non ricalcolati.
 *    La TD28 di San Marino resta fuori: il modello accetta solo TD16-TD19.
 *  - Acquisto ordinario con Natura N6.x (imposta zero nell'XML del
 *    fornitore): nasce una bozza TD16 di integrazione, con l'aliquota
 *    ordinaria del 22% come già propone il modulo a mano; da trasmettere.
 *    Vale solo se la spesa non porta già imposta propria: un documento con
 *    una parte in inversione e una ordinaria ha entrambe e va integrato a
 *    mano, perché qui conterebbe due volte la parte ordinaria.
 *
 * Ogni creazione è protetta da un controllo sull'esistente: richiamarla --
 * migrazione dei dati vecchi, reimporto, doppio passaggio -- non raddoppia
 * l'autofattura, e VatReport sostituisce la spesa con quella (mai entrambe).
 */
class SelfInvoiceFromExpense
{
    /** @var list<string> Tipi di autofattura già emessa che l'import registra come spesa. */
    private const CREATED_TYPES = ['TD17', 'TD18', 'TD19'];

    /** Aliquota proposta per l'integrazione di un acquisto N6.x senza aliquota nel documento del fornitore. */
    private const DEFAULT_RATE = 22.0;

    /**
     * Crea l'autofattura collegata alla spesa, se il documento lo richiede.
     *
     * @param array<string, mixed> $expense riga di ip_expenses
     * @param array<string, mixed> $parsed  uscita di FatturaXml::parse()
     *
     * @return int|null id dell'autofattura creata (o già esistente), null se la spesa non ne richiede una
     */
    public function createForExpense(array $expense, array $parsed): ?int
    {
        $expenseId = (int) ($expense['expense_id'] ?? 0);

        if ($expenseId <= 0) {
            return null;
        }

        $model   = new SelfInvoiceModel();
        $existing = $model->where('expense_id', $expenseId)->first();

        if ($existing) {
            return (int) $existing['self_invoice_id'];
        }

        $type        = strtoupper((string) ($parsed['document_type'] ?? ''));
        $isCreated   = in_array($type, self::CREATED_TYPES, true);
        $isReverse = ! $isCreated
            && (float) ($expense['expense_tax'] ?? 0) == 0.0
            && self::hasReverseChargeNature($parsed['nature'] ?? []);

        if (! $isCreated && ! $isReverse) {
            return null;
        }

        $companyId = (int) ($expense['company_id'] ?? 0);

        if ($companyId <= 0) {
            // Senza azienda non c'è una sequenza a cui assegnare il numero:
            // meglio nessuna autofattura che una invisibile a ogni perimetro.
            return null;
        }

        $expenseDate = substr((string) ($expense['expense_date'] ?? ''), 0, 10);

        if ($isCreated) {
            $docType  = $type;
            $taxable  = (float) ($parsed['vat_taxable'] ?? $expense['expense_amount'] ?? 0);
            $tax      = (float) ($parsed['vat_tax'] ?? 0);
            $rate     = $parsed['vat_rate'] ?? null;
            $docDate  = substr((string) ($parsed['date'] ?? $expenseDate), 0, 10);
            $sentDate = $docDate === '' ? null : $docDate;

            // Più aliquote in un documento, o imposta nulla: non c'è un
            // valore unico da collegare, e inventarlo sbaglia i registri.
            if ($rate === null || $tax == 0.0) {
                return null;
            }
        } else {
            $docType  = 'TD16';
            $taxable  = (float) ($expense['expense_amount'] ?? 0);
            $rate     = self::DEFAULT_RATE;
            $tax      = round($taxable * $rate / 100, 2);
            $docDate  = $expenseDate;
            $sentDate = null;
        }

        if ($docDate === '') {
            return null;
        }

        $data = $this->dataFor($expense, $parsed, $docType, $docDate, $taxable, (float) $rate, $tax, $sentDate, $companyId, $model);

        if (! $model->validate($data)) {
            log_message('warning', 'Autofattura non creata per la spesa #' . $expenseId
                . ' (' . implode(' ', $model->errors()) . ')');

            return null;
        }

        $model->insert($data);
        $id = (int) $model->getInsertID();

        return $id > 0 ? $id : null;
    }

    /**
     * I campi dell'autofattura: l'anagrafica del fornitore se collegata,
     * altrimenti i dati letti dal documento della spesa -- gli stessi valori
     * da cui parte il modulo compilato a mano (SelfInvoices::defaults()).
     *
     * @param array<string, mixed> $expense
     * @param array<string, mixed> $parsed
     *
     * @return array<string, mixed>
     */
    private function dataFor(array $expense, array $parsed, string $docType, string $docDate, float $taxable, float $rate, float $tax, ?string $sentDate, int $companyId, SelfInvoiceModel $model): array
    {
        $supplier = ! empty($expense['supplier_id'])
            ? ((new SupplierModel())->find((int) $expense['supplier_id']) ?: [])
            : [];

        $vat = (string) ($supplier['supplier_vat_id'] ?? ($expense['supplier_vat'] ?? ($parsed['supplier_vat'] ?? '')));
        $country = strtoupper(trim((string) ($supplier['supplier_country'] ?? '')));

        if (strlen($country) !== 2) {
            $country = strtoupper(trim((string) ($parsed['supplier_country'] ?? '')));
        }

        if (strlen($country) !== 2) {
            $country = preg_match('/^([A-Za-z]{2})/', $vat, $m) ? strtoupper($m[1]) : '';
        }

        $number = mb_substr(trim((string) ($expense['expense_number'] ?? '')), 0, 20);
        $note   = trim((string) ($expense['expense_note'] ?? ''));
        $description = $note !== ''
            ? $note
            : 'Integrazione fattura ' . $number . ' del ' . substr((string) ($expense['expense_date'] ?? ''), 0, 10);

        // La Natura serve solo quando non c'è imposta, come nel modulo: qui
        // l'aliquota c'è sempre, quindi resta vuota.
        $natura = $rate > 0 || empty($parsed['nature'][0]) ? null : (string) $parsed['nature'][0];

        return [
            'company_id'       => $companyId,
            'expense_id'       => (int) $expense['expense_id'],
            'doc_type'         => $docType,
            'sequence_year'    => (int) substr($docDate, 0, 4),
            'sequence_number'  => $model->nextSequence($companyId, (int) substr($docDate, 0, 4)),
            'doc_date'         => $docDate,
            'original_number'  => $number,
            'original_date'    => substr((string) ($expense['expense_date'] ?? ''), 0, 10),
            'supplier_name'    => mb_substr(trim((string) ($expense['supplier_name'] ?? '')), 0, 80),
            'supplier_vat'     => mb_substr($vat, 0, 30),
            'supplier_country' => $country,
            'supplier_address' => mb_substr((string) ($supplier['supplier_address_1'] ?? ($parsed['supplier_address'] ?? '')), 0, 60),
            'supplier_zip'     => mb_substr((string) ($supplier['supplier_zip'] ?? ($parsed['supplier_zip'] ?? '')), 0, 10),
            'supplier_city'    => mb_substr((string) ($supplier['supplier_city'] ?? ($parsed['supplier_city'] ?? '')), 0, 60),
            'supplier_state'   => $country === 'IT'
                ? mb_substr((string) ($supplier['supplier_state'] ?? ($parsed['supplier_state'] ?? '')), 0, 2)
                : '',
            'description'      => mb_substr($description, 0, 1000),
            'taxable'          => number_format(round($taxable, 2), 2, '.', ''),
            'tax_rate'         => number_format($rate, 2, '.', ''),
            'tax'              => number_format(round($tax, 2), 2, '.', ''),
            'natura'           => $natura,
            'sent_date'        => $sentDate,
        ];
    }

    /**
     * Se fra le Nature del documento ce n'è una di inversione contabile.
     *
     * @param mixed $nature uscita 'nature' di FatturaXml::parse()
     */
    private static function hasReverseChargeNature($nature): bool
    {
        foreach ((array) $nature as $value) {
            $value = strtoupper(trim((string) $value));

            if (str_starts_with($value, 'N6.') || $value === 'N6') {
                return true;
            }
        }

        return false;
    }
}
