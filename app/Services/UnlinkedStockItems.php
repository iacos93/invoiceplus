<?php

namespace App\Services;

use App\Models\ProductModel;
use App\Models\StockMovementModel;

/**
 * Righe di fattura scritte a mano che sembrano un prodotto a magazzino.
 *
 * Lo scarico segue il collegamento della riga al prodotto, non il nome: una
 * riga digitata con lo stesso nome o lo stesso codice di un prodotto a
 * magazzino, ma senza collegamento, non scarica nulla. Dopo il salvataggio si
 * avvisa, senza bloccare: può essere voluto (un servizio con un nome simile).
 */
class UnlinkedStockItems
{
    /**
     * @param list<array<string, mixed>> $items    righe con item_name, item_code, item_product_id
     * @param list<array<string, mixed>> $products prodotti a magazzino con product_name, product_sku
     *
     * @return list<string> nomi delle righe da collegare
     */
    public static function match(array $items, array $products): array
    {
        $keys = [];
        foreach ($products as $p) {
            foreach ([$p['product_name'] ?? '', $p['product_sku'] ?? ''] as $v) {
                $k = self::key((string) $v);
                if ($k !== '') {
                    $keys[$k] = true;
                }
            }
        }

        $out = [];
        foreach ($items as $item) {
            if (!empty($item['item_product_id'])) {
                continue;
            }
            $name = trim((string) ($item['item_name'] ?? ''));
            if (isset($keys[self::key($name)]) || isset($keys[self::key((string) ($item['item_code'] ?? ''))])) {
                $out[] = $name !== '' ? $name : (string) $item['item_code'];
            }
        }

        return array_values(array_unique($out));
    }

    /** @return list<string> */
    public function forInvoice(int $invoiceId): array
    {
        $ids = (new StockMovementModel())->productIdsWithMovements();
        if ($ids === []) {
            return [];
        }

        $products = (new ProductModel())->scopeToCompany()->select('product_name, product_sku')->whereIn('product_id', $ids)->findAll();
        $items    = db_connect()->table('ip_invoice_items')
            ->select('item_name, item_code, item_product_id')
            ->where('invoice_id', $invoiceId)
            ->get()->getResultArray();

        return self::match($items, $products);
    }

    /** Messaggio per il flash, o null se non c'è niente da dire. */
    public static function warning(array $names): ?string
    {
        if ($names === []) {
            return null;
        }

        return sprintf(
            trans('items_unlinked_warning', '', 'Queste righe hanno il nome di un prodotto a magazzino ma non sono collegate, quindi non lo scaricano: %s. Scegli il prodotto nella riga se va scaricato.'),
            implode(', ', array_slice($names, 0, 5)) . (count($names) > 5 ? ', …' : '')
        );
    }

    private static function key(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
