<?php

namespace App\Services;

/**
 * Carico a magazzino dalle righe di una fattura ricevuta.
 *
 * La parte pura decide, riga per riga, cosa caricare: una riga si riconosce
 * dal codice articolo del fornitore (stabile anche se la descrizione cambia)
 * o, senza codice, dalla descrizione normalizzata. Sconti, premi, abbuoni e
 * spese accessorie (TipoCessionePrestazione) e righe a quantità zero non sono
 * merce. Il carico vero lo fa il controller o l'importatore, nella stessa
 * transazione che ricorda i collegamenti.
 */
class StockReceiving
{
    public const STATUS_LOADED  = 'caricata';
    public const STATUS_LINKED  = 'collegata';
    public const STATUS_UNKNOWN = 'da abbinare';
    public const STATUS_SKIP    = 'non merce';

    /** Chiave della riga per il fornitore, o '' se non si può riconoscere. */
    public static function lineKey(array $line): string
    {
        foreach ((array) ($line['codes'] ?? []) as $type => $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                return mb_substr('c:' . mb_strtoupper(trim((string) $type)) . ':' . mb_strtoupper($value), 0, 190);
            }
        }

        $desc = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($line['description'] ?? ''))));

        return $desc === '' ? '' : mb_substr('d:' . $desc, 0, 190);
    }

    public static function isGoods(array $line): bool
    {
        return empty($line['type'])
            && (float) ($line['quantity'] ?? 0) > 0
            && self::lineKey($line) !== '';
    }

    /**
     * @param list<array<string, mixed>> $lines   righe di FatturaXml::parseIssued()
     * @param array<string, int>         $links   line_key => product_id
     * @param list<int>                  $loaded  indici di riga già caricati
     *
     * @return list<array{index: int, key: string, status: string, product_id: ?int, quantity: float}>
     */
    public static function plan(array $lines, array $links, array $loaded): array
    {
        $done = array_flip($loaded);
        $out  = [];

        foreach ($lines as $i => $line) {
            $key    = self::lineKey($line);
            $status = match (true) {
                !self::isGoods($line) => self::STATUS_SKIP,
                isset($done[$i])      => self::STATUS_LOADED,
                isset($links[$key])   => self::STATUS_LINKED,
                default               => self::STATUS_UNKNOWN,
            };

            $out[] = [
                'index'      => $i,
                'key'        => $key,
                'status'     => $status,
                'product_id' => $links[$key] ?? null,
                'quantity'   => round((float) ($line['quantity'] ?? 0), 4),
            ];
        }

        return $out;
    }

    /**
     * Prodotto nuovo dalla riga: nome dalla descrizione, codice dal codice
     * articolo, costo dal prezzo unitario al netto dello sconto di riga.
     *
     * @return array<string, mixed>
     */
    public static function productFromLine(array $line, string $supplierName): array
    {
        $codes = array_filter(array_map('trim', array_map('strval', (array) ($line['codes'] ?? []))));
        $price = (float) ($line['price'] ?? 0) * (1 - (float) ($line['discount_percent'] ?? 0) / 100)
               - (float) ($line['discount_amount'] ?? 0);

        return [
            'product_name'   => mb_substr(trim((string) ($line['description'] ?? '')), 0, 255),
            'product_sku'    => mb_substr((string) (reset($codes) ?: ''), 0, 100),
            'purchase_price' => number_format(max(0, $price), 4, '.', ''),
            'product_price'  => '0',
            'provider_name'  => mb_substr($supplierName, 0, 255),
        ];
    }
}
