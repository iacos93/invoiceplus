<?php

namespace App\Services;

use App\Models\ProductModel;
use App\Models\StockMovementModel;

/**
 * Prodotti sotto la scorta minima.
 *
 * classify() è pura: decide chi è sotto (giacenza minore o uguale alla
 * scorta minima, solo per i prodotti che una scorta ce l'hanno e che sono a
 * magazzino) e chi ci è appena sceso. refresh() aggiorna product_low_since
 * per l'azienda attiva: la data resta finché il prodotto non risale, così
 * l'avviso parte una volta per discesa e non ogni giorno.
 */
class StockAlert
{
    /**
     * @param list<array<string, mixed>>                     $products con product_id, product_min_stock, product_low_since
     * @param array<int, array{level: float, movements: int}> $levels
     *
     * @return array{low: list<array<string, mixed>>, new: list<array<string, mixed>>, recovered: list<int>}
     */
    public static function classify(array $products, array $levels): array
    {
        $out = ['low' => [], 'new' => [], 'recovered' => []];

        foreach ($products as $product) {
            $id    = (int) $product['product_id'];
            $min   = $product['product_min_stock'] ?? null;
            $level = $levels[$id] ?? null;
            $since = $product['product_low_since'] ?? null;
            $isLow = $min !== null && $min !== '' && $level !== null && $level['movements'] > 0
                && $level['level'] <= (float) $min;

            if ($isLow) {
                $row          = $product + ['level' => $level['level']];
                $out['low'][] = $row;
                if ($since === null || $since === '') {
                    $out['new'][] = $row;
                }
            } elseif ($since !== null && $since !== '') {
                $out['recovered'][] = $id;
            }
        }

        return $out;
    }

    /**
     * Ricalcola lo stato dell'azienda attiva e lo salva.
     *
     * @return array{low: list<array<string, mixed>>, new: list<array<string, mixed>>, recovered: list<int>}
     */
    public function refresh(): array
    {
        $products = (new ProductModel())->scopeToCompany()
            ->select('product_id, product_sku, product_name, product_min_stock, product_low_since')
            ->where('product_min_stock IS NOT NULL')
            ->findAll();

        $ids    = array_map(static fn(array $p): int => (int) $p['product_id'], $products);
        $result = self::classify($products, (new StockMovementModel())->levels($ids));
        $model  = new ProductModel();
        $today  = date('Y-m-d');

        foreach ($result['new'] as $row) {
            $model->skipValidation(true)->update((int) $row['product_id'], ['product_low_since' => $today]);
        }
        foreach ($result['recovered'] as $id) {
            $model->skipValidation(true)->update($id, ['product_low_since' => null]);
        }

        return $result;
    }

    /** Quanti prodotti dell'azienda attiva risultano sotto scorta (per il menu). */
    public static function count(): int
    {
        try {
            return (new ProductModel())->scopeToCompany()->where('product_low_since IS NOT NULL')->countAllResults();
        } catch (\Throwable) {
            // Prima della migrazione la colonna non c'è: il menu non deve rompersi.
            return 0;
        }
    }

    /**
     * Testo dell'email: tutti i prodotti sotto scorta, con i nuovi segnati.
     *
     * @param array{low: list<array<string, mixed>>, new: list<array<string, mixed>>} $result
     */
    public static function emailBody(array $result, string $company, string $url): string
    {
        $new   = array_flip(array_map(static fn(array $r): int => (int) $r['product_id'], $result['new']));
        $lines = ['Prodotti sotto la scorta minima:', ''];

        foreach ($result['low'] as $row) {
            $lines[] = sprintf(
                '%s %s — giacenza %s, scorta minima %s',
                isset($new[(int) $row['product_id']]) ? '* NUOVO' : '-',
                trim($row['product_sku'] . ' ' . $row['product_name']),
                format_amount((float) $row['level']),
                format_amount((float) $row['product_min_stock'])
            );
        }

        return implode("\n", array_merge($lines, ['', 'Magazzino: ' . $url, '', 'Cordiali saluti, ' . $company]));
    }
}
