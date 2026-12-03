<?php

namespace App\Services;

/**
 * Deleghe F24 in ritardo: quelle non pagate la cui scadenza è già passata.
 *
 * «Da pagare» dice che manca il versamento, non che è tardi: una delega che
 * scade fra due mesi e una scaduta il mese scorso hanno lo stesso stato. Qui
 * si contano i giorni di ritardo, così l'elenco può distinguerle.
 *
 * Puro: prende le righe e la data di oggi, non legge database né sessione.
 */
final class F24Overdue
{
    /**
     * Giorni di ritardo di una delega non pagata, null se non è in ritardo.
     *
     * Il giorno della scadenza non è ritardo: si può versare fino a quel
     * giorno, e un F24 che scade oggi è da pagare, non scaduto.
     */
    public static function daysLate(string $dueDate, bool $paid, string $today): ?int
    {
        if ($paid) {
            return null;
        }

        $due = self::isoDate($dueDate);
        $now = self::isoDate($today);

        if ($due === null || $now === null || $due >= $now) {
            return null;
        }

        return (int) $due->diff($now)->days;
    }

    /**
     * Quante deleghe sono in ritardo e quanto valgono, fra quelle elencate.
     *
     * Il totale accompagna il conteggio accanto al saldo: la cifra da versare
     * da sola non dice se è tutta in ritardo o quasi tutta futura.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return array{count: int, amount: float}
     */
    public static function totals(array $items, string $today): array
    {
        $count  = 0;
        $amount = 0.0;

        foreach ($items as $item) {
            $days = self::daysLate(
                (string) ($item['f24_due_date'] ?? ''),
                !empty($item['f24_paid_date']),
                $today
            );

            if ($days === null) {
                continue;
            }

            $count++;
            $amount += (float) ($item['f24_amount'] ?? 0);
        }

        return ['count' => $count, 'amount' => round($amount, 2)];
    }

    /**
     * Data ISO o null: createFromFormat() accetta anche «2026-02-31» e la
     * arrotola al 2 marzo, quindi si ricontrolla che torni uguale.
     */
    private static function isoDate(string $value): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }
}
