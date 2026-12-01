<?php

namespace App\Services;

/**
 * Calcoli sulle rate: piano, ridistribuzione e quanto resta di ognuna.
 *
 * Puro, senza database. Gli importi si contano in centesimi: tre rate di
 * 100 € sono 33,33 + 33,33 + 33,34, e la somma torna sempre.
 *
 * Ogni rata è ['date' => 'Y-m-d', 'amount' => float].
 */
class InstallmentService
{
    public const MAX_INSTALLMENTS = 60;

    /**
     * Rate uguali a partire da una data, ogni $everyMonths mesi.
     *
     * @return list<array{date: string, amount: float}>
     */
    public static function generate(float $total, int $count, string $firstDate, int $everyMonths = 1, bool $endOfMonth = false): array
    {
        $count = max(1, min(self::MAX_INSTALLMENTS, $count));
        $cents = (int) round($total * 100);
        $share = intdiv($cents, $count);
        $first = new \DateTimeImmutable($firstDate);
        $out   = [];

        for ($i = 0; $i < $count; $i++) {
            $out[] = [
                'date'   => self::shift($first, $i * max(0, $everyMonths), $endOfMonth),
                'amount' => ($i === $count - 1 ? $cents - $share * ($count - 1) : $share) / 100,
            ];
        }

        return $out;
    }

    /**
     * Riporta le rate al nuovo totale mantenendo date e proporzioni; lo scarto
     * di arrotondamento va sull'ultima.
     *
     * @param list<array{date: string, amount: float}> $rows
     *
     * @return list<array{date: string, amount: float}>
     */
    public static function rescale(array $rows, float $total): array
    {
        if ($rows === []) {
            return [];
        }

        $cents = (int) round($total * 100);
        $sum   = array_sum(array_map(static fn(array $r): int => (int) round($r['amount'] * 100), $rows));

        if ($sum === $cents) {
            return $rows;
        }

        $left = $cents;
        $last = count($rows) - 1;

        foreach ($rows as $i => &$row) {
            if ($i === $last) {
                $share = $left;
            } else {
                $share = $sum !== 0
                    ? (int) round($cents * round($row['amount'] * 100) / $sum)
                    : intdiv($cents, $last + 1);
            }

            $left         -= $share;
            $row['amount'] = $share / 100;
        }
        unset($row);

        return $rows;
    }

    /**
     * Quanto resta di ogni rata: gli incassi coprono le rate in ordine di
     * scadenza.
     *
     * @param list<array{date: string, amount: float}> $rows
     *
     * @return list<array{date: string, amount: float, open: float}>
     */
    public static function allocate(array $rows, float $paid): array
    {
        usort($rows, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);

        $left = max(0, (int) round($paid * 100));

        foreach ($rows as &$row) {
            $amount      = (int) round($row['amount'] * 100);
            $covered     = min($left, max(0, $amount));
            $left       -= $covered;
            $row['open'] = ($amount - $covered) / 100;
        }
        unset($row);

        return $rows;
    }

    /**
     * La scadenza che conta: la prima rata non coperta, o l'ultima quando sono
     * saldate tutte. null senza rate.
     *
     * @param list<array{date: string, amount: float}> $rows
     */
    public static function nextDue(array $rows, float $paid): ?string
    {
        $allocated = self::allocate($rows, $paid);

        foreach ($allocated as $row) {
            if ($row['open'] > 0) {
                return $row['date'];
            }
        }

        return $allocated === [] ? null : $allocated[count($allocated) - 1]['date'];
    }

    /** Somma mesi senza sconfinare: 31/1 + 1 mese è il 28/2, non il 3/3. */
    private static function shift(\DateTimeImmutable $date, int $months, bool $endOfMonth): string
    {
        $month = $date->modify('first day of this month')->modify("+{$months} months");
        $last  = (int) $month->format('t');
        $day   = $endOfMonth ? $last : min((int) $date->format('j'), $last);

        return $month->format('Y-m-') . sprintf('%02d', $day);
    }
}
