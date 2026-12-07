<?php

namespace App\Services;

/**
 * Quando un andamento vale la pena di essere disegnato.
 *
 * Un grafico con un solo mese pieno su dodici non mostra un andamento: è una
 * barra isolata che ripete la cifra già scritta accanto, e occupa lo spazio
 * di un'informazione che non c'è. Nella Bacheca le mini-barre di un archivio
 * giovane erano due o tre tacche illeggibili; nella scheda di un cliente con
 * una fattura, un istogramma di dodici mesi con una barra e una ciambella al
 * 100%. La regola sta qui, in un punto solo, così vista e test dicono la stessa
 * cosa.
 */
final class ChartThreshold
{
    /** Periodi con un valore diverso da zero sotto cui l'andamento non si disegna. */
    public const MIN_PERIODS = 3;

    /** Quota del valore più alto sotto cui una barra non si distingue. */
    private const VISIBLE_SHARE = 0.05;

    /**
     * @param array<int|string, int|float|string|null> $values un valore per periodo
     */
    public static function hasTrend(array $values, int $min = self::MIN_PERIODS): bool
    {
        $assoluti = array_map(static fn ($v): float => abs((float) $v), $values);

        if ($assoluti === []) {
            return false;
        }

        // Conta un periodo solo se la sua barra si vede: sotto il 5% del più
        // alto è una tacca di un pixel, e tre mesi così accanto a uno pieno
        // davano un grafico «con dati» che mostrava una barra sola.
        $soglia = max(0.005, max($assoluti) * self::VISIBLE_SHARE);
        $pieni  = count(array_filter($assoluti, static fn (float $v): bool => $v >= $soglia));

        return $pieni >= $min;
    }
}
