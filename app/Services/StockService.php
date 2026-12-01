<?php

namespace App\Services;

/**
 * Giacenza di un prodotto: movimenti a mano meno quanto venduto in fattura.
 *
 * Il conto parte dal primo movimento: le vendite precedenti stanno già nella
 * quantità con cui si è aperto il magazzino, e senza questa soglia l'archivio
 * delle fatture importate manderebbe tutto sotto zero.
 *
 * Puro: movimenti e vendite sono ['date' => 'Y-m-d', 'quantity' => float].
 */
class StockService
{
    public const LOAD      = 'carico';
    public const UNLOAD    = 'scarico';
    public const INVENTORY = 'inventario';

    /**
     * @param list<array{date: string, quantity: float}> $movements
     * @param list<array{date: string, quantity: float}> $sales
     * @param string|null $upTo  giacenza a questa data compresa
     * @param string|null $start apertura del magazzino, se precede il primo movimento
     */
    public static function level(array $movements, array $sales, ?string $upTo = null, ?string $start = null): float
    {
        $dates = array_column($movements, 'date');

        if ($start !== null) {
            $dates[] = $start;
        }

        if ($dates === []) {
            return 0.0;
        }

        $first = min($dates);
        $level = 0.0;

        foreach ($movements as $row) {
            if ($upTo === null || $row['date'] <= $upTo) {
                $level += $row['quantity'];
            }
        }

        foreach ($sales as $row) {
            if ($row['date'] >= $first && ($upTo === null || $row['date'] <= $upTo)) {
                $level -= $row['quantity'];
            }
        }

        return round($level, 4);
    }

    /**
     * Quantità con segno da registrare. Per l'inventario è la differenza fra
     * quanto contato e quanto risultava a quella data.
     */
    public static function signedQuantity(string $type, float $quantity, array $movements, array $sales, string $date): float
    {
        return match ($type) {
            self::LOAD      => abs($quantity),
            self::UNLOAD    => -abs($quantity),
            self::INVENTORY => round($quantity - self::level($movements, $sales, $date, $date), 4),
            default         => throw new \InvalidArgumentException('Tipo di movimento non valido'),
        };
    }
}
