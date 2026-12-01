<?php

namespace App\Services;

use App\Libraries\fatturapa\FatturaPA;
use App\Models\SelfInvoiceModel;

/**
 * Tracciato FatturaPA di un'autofattura (TD16–TD19).
 *
 * Le parti sono rovesciate rispetto a una fattura emessa: il cedente è il
 * fornitore, il committente è l'azienda, che è anche chi trasmette e riceve
 * (SoggettoEmittente CC). Puro: riceve la riga dell'azienda e quella
 * dell'autofattura.
 */
class SelfInvoiceXmlService
{
    /**
     * @param int $attempt tentativi di invio precedenti: un file scartato si
     *                     rimanda con un nome nuovo
     *
     * @return array{xml: string, filename: string}
     */
    public function build(array $company, array $doc, int $attempt = 0): array
    {
        $fattura = new FatturaPA('FPR12');
        $country = strtoupper((string) $doc['supplier_country']);
        $foreign = $country !== 'IT';
        $vat     = self::vatCode((string) $doc['supplier_vat'], $country);

        $fattura->set_mittente(array_filter([
            'ragsoc'     => $doc['supplier_name'],
            'indirizzo'  => $doc['supplier_address'],
            'cap'        => $doc['supplier_zip'] ?: '00000',
            'comune'     => $doc['supplier_city'],
            'prov'       => $doc['supplier_state'] ?: null,
            'paese'      => $country,
            // Un fornitore estero senza identificativo si indica con il
            // codice convenzionale previsto dalle specifiche.
            'piva'       => $vat !== '' ? $vat : 'OO99999999999',
            'regimefisc' => $foreign ? 'RF18' : 'RF01',
        ], static fn($value) => $value !== null));

        $own     = self::vatCode((string) ($company['company_vat_id'] ?? ''), 'IT');
        $taxCode = trim((string) ($company['company_tax_code'] ?? ''));

        $fattura->set_destinatario(array_filter([
            'ragsoc'     => $company['company_name'],
            'indirizzo'  => $company['company_address_1'],
            'cap'        => $company['company_zip'],
            'comune'     => $company['company_city'],
            'prov'       => $company['company_state'] ?: null,
            'paese'      => 'IT',
            'piva'       => $own ?: null,
            'codfisc'    => $taxCode ?: null,
            'sdi_codice' => ($company['company_sdi_code'] ?? '') ?: '0000000',
        ], static fn($value) => $value !== null));

        $fattura->set_trasmittente(['paese' => 'IT', 'codice' => $taxCode ?: $own]);

        // Cinque caratteri: Z, tre per il documento, uno per il tentativo.
        // La Z iniziale non si sovrappone ai progressivi delle fatture, che
        // nascono dal numero.
        $progressive = 'Z' . str_pad(strtoupper(base_convert((string) $doc['self_invoice_id'], 10, 36)), 3, '0', STR_PAD_LEFT)
            . strtoupper(base_convert((string) ($attempt % 36), 10, 36));

        $fattura->set_intestazione([
            'tipodoc'     => $doc['doc_type'],
            'valuta'      => 'EUR',
            'data'        => substr((string) $doc['doc_date'], 0, 10),
            'numero'      => SelfInvoiceModel::number($doc),
            'progressivo' => $progressive,
        ]);

        $fattura->set_node('FatturaElettronicaHeader/SoggettoEmittente', 'CC');
        $fattura->add_node('FatturaElettronicaBody/DatiGenerali/DatiFattureCollegate', [
            'IdDocumento' => $doc['original_number'],
            'Data'        => substr((string) $doc['original_date'], 0, 10),
        ]);

        $taxable = (float) $doc['taxable'];
        $rate    = (float) $doc['tax_rate'];
        $tax     = (float) $doc['tax'];
        $natura  = trim((string) $doc['natura']) ?: null;

        $fattura->add_riga([
            'num'         => 1,
            'descrizione' => $doc['description'],
            'qta'         => FatturaPA::decUnit(1),
            'prezzo'      => FatturaPA::decUnit($taxable),
            'importo'     => FatturaPA::dec($taxable),
            'perciva'     => FatturaPA::dec($rate),
            'natura_iva0' => $natura,
        ]);

        $fattura->add_totali(array_filter([
            'perciva'     => FatturaPA::dec($rate),
            'natura_iva0' => $natura,
            'importo'     => FatturaPA::dec($taxable),
            'iva'         => FatturaPA::dec($tax),
        ], static fn($value) => $value !== null));

        $fattura->set_node(
            'FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/ImportoTotaleDocumento',
            FatturaPA::dec($taxable + $tax)
        );

        return ['xml' => $fattura->get_xml(), 'filename' => $fattura->filename($progressive)];
    }

    /** Partita IVA senza prefisso del paese né spazi. */
    private static function vatCode(string $vat, string $country): string
    {
        $vat = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vat) ?? '');

        // La Grecia usa il prefisso EL nella partita IVA.
        foreach ([$country, $country === 'GR' ? 'EL' : $country] as $prefix) {
            if (str_starts_with($vat, $prefix)) {
                return substr($vat, strlen($prefix));
            }
        }

        return $vat;
    }
}
