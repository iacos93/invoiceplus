<?php

namespace App\Services;

/**
 * Carico a magazzino dalle righe di una fattura ricevuta.
 *
 * La parte pura decide, riga per riga, cosa caricare: una riga si riconosce
 * dal codice articolo del fornitore (stabile anche se la descrizione cambia)
 * o, senza codice, dalla descrizione normalizzata. Sconti, premi, abbuoni,
 * spese accessorie (TipoCessionePrestazione), righe a importo zero e righe a
 * quantità zero non sono merce; una riga collegata al prodotto 0 è stata
 * segnata «Non caricare» e non si propone più. Il fattore converte l'unità del fornitore in quella del
 * magazzino (1 confezione = 12 pezzi). Il carico vero lo fa il controller o l'importatore, nella stessa
 * transazione che ricorda i collegamenti.
 */
class StockReceiving
{
    public const STATUS_LOADED  = 'caricata';
    public const STATUS_LINKED  = 'collegata';
    public const STATUS_UNKNOWN = 'da abbinare';
    public const STATUS_SKIP    = 'non merce';
    public const STATUS_IGNORED = 'non caricare';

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
        // Una riga senza importo non è un acquisto. I gestionali dei fornitori
        // ci scrivono i riferimenti a DDT e ordini («** Rif. …») e il
        // riempitivo «-»: il tracciato non porta la Quantita su quelle righe e
        // il parser la legge come 1, quindi senza questo controllo il
        // magazzino chiedeva un prodotto per un rimando a un altro documento.
        $amount = abs((float) ($line['total'] ?? 0)) + abs((float) ($line['price'] ?? 0));

        return empty($line['type'])
            && $amount > 0
            && abs((float) ($line['quantity'] ?? 0)) > 0
            && self::lineKey($line) !== '';
    }

    /**
     * Divide le righe fra quelle da abbinare e quelle che non passano dal
     * magazzino, che la pagina nomina sotto la tabella invece di mostrare con
     * un selettore e una quantità: non c'è niente da scegliere su un
     * riferimento a un DDT.
     *
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, mixed>> $plan
     *
     * @return array{goods: array<int, array<string, mixed>>, skipped: list<string>}
     */
    public static function split(array $lines, array $plan): array
    {
        $goods   = [];
        $skipped = [];

        foreach ($lines as $i => $line) {
            if (($plan[$i]['status'] ?? null) === self::STATUS_SKIP) {
                $name = trim((string) ($line['description'] ?? ''));

                if ($name !== '') {
                    $skipped[] = mb_substr($name, 0, 120);
                }

                continue;
            }

            $goods[$i] = $line;
        }

        return ['goods' => $goods, 'skipped' => $skipped];
    }

    /**
     * @param list<array<string, mixed>>                          $lines  righe di FatturaXml::parseIssued()
     * @param array<string, array{product_id: int, factor: float}> $links  line_key => collegamento
     * @param list<int>                                           $loaded indici di riga già caricati
     *
     * @return list<array{index: int, key: string, status: string, product_id: ?int, factor: float, quantity: float, load: float}>
     */
    public static function plan(array $lines, array $links, array $loaded): array
    {
        $done = array_flip($loaded);
        $out  = [];

        foreach ($lines as $i => $line) {
            $key    = self::lineKey($line);
            $link   = $links[$key] ?? null;
            $status = match (true) {
                !self::isGoods($line)       => self::STATUS_SKIP,
                isset($done[$i])            => self::STATUS_LOADED,
                $link === null              => self::STATUS_UNKNOWN,
                $link['product_id'] === 0   => self::STATUS_IGNORED,
                default                     => self::STATUS_LINKED,
            };
            $factor   = $link !== null && $link['factor'] > 0 ? $link['factor'] : 1.0;
            // Alcuni emittenti scrivono la nota di credito in negativo: il
            // verso lo decide il documento, qui conta solo quanto.
            $quantity = round(abs((float) ($line['quantity'] ?? 0)), 4);

            $out[] = [
                'index'      => $i,
                'key'        => $key,
                'status'     => $status,
                'product_id' => $link !== null && $link['product_id'] > 0 ? $link['product_id'] : null,
                'factor'     => $factor,
                'quantity'   => $quantity,
                'load'       => round($quantity * $factor, 4),
            ];
        }

        return $out;
    }

    /** Righe ancora da abbinare: quelle che la pagina deve segnalare. */
    public static function pending(array $plan): int
    {
        return count(array_filter($plan, static fn(array $r): bool => $r['status'] === self::STATUS_UNKNOWN));
    }

    /**
     * Prodotto nuovo dalla riga: nome dalla descrizione, codice dal codice
     * articolo, costo dal prezzo unitario al netto dello sconto di riga, diviso
     * per il fattore: il costo è quello di un pezzo, non della confezione.
     *
     * @return array<string, mixed>
     */
    public static function productFromLine(array $line, string $supplierName, float $factor = 1.0): array
    {
        $codes = array_filter(array_map('trim', array_map('strval', (array) ($line['codes'] ?? []))));
        $price = (float) ($line['price'] ?? 0) * (1 - (float) ($line['discount_percent'] ?? 0) / 100)
               - (float) ($line['discount_amount'] ?? 0);

        return [
            'product_name'   => mb_substr(trim((string) ($line['description'] ?? '')), 0, 255),
            'product_sku'    => mb_substr((string) (reset($codes) ?: ''), 0, 100),
            'purchase_price' => number_format(max(0, $price) / ($factor > 0 ? $factor : 1), 4, '.', ''),
            'product_price'  => '0',
            'provider_name'  => mb_substr($supplierName, 0, 255),
        ];
    }
}
