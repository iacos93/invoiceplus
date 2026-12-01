<?php

namespace App\Services;

/**
 * Liquidazione periodica dell'IVA, mensile o trimestrale.
 *
 * Puro, senza database: riceve per ogni periodo l'IVA a debito e quella
 * detraibile e ne ricava il saldo, il credito che si riporta, gli interessi
 * dei trimestrali, scadenza e codice tributo.
 *
 * È un riepilogo per accantonare e per controllare i conti col commercialista:
 * non gestisce l'acconto di dicembre, il pro rata né il regime per cassa.
 */
class VatService
{
    public const MONTHLY   = 'mensile';
    public const QUARTERLY = 'trimestrale';

    /** Maggiorazione dei contribuenti trimestrali per opzione. */
    public const QUARTERLY_INTEREST = 0.01;

    /** Fino a questa cifra il versamento si somma al periodo successivo. */
    public const MINIMUM_PAYMENT = 100.0;

    /** @return list<array{index: int, from: string, to: string}> */
    public static function periods(int $year, string $periodicity): array
    {
        $length = $periodicity === self::QUARTERLY ? 3 : 1;
        $out    = [];

        for ($index = 1, $month = 1; $month <= 12; $index++, $month += $length) {
            $from = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));

            $out[] = [
                'index' => $index,
                'from'  => $from->format('Y-m-d'),
                'to'    => $from->modify('+' . $length . ' months')->modify('-1 day')->format('Y-m-d'),
            ];
        }

        return $out;
    }

    /** Numero del periodo (da 1) in cui cade una data. */
    public static function periodOf(string $date, string $periodicity): int
    {
        $month = (int) substr($date, 5, 2);

        return $periodicity === self::QUARTERLY ? intdiv($month - 1, 3) + 1 : $month;
    }

    /**
     * Mensili: il 16 del mese dopo. Trimestrali: 16/5, 20/8, 16/11 e 16/3
     * dell'anno dopo (saldo annuale). Le scadenze del 16 agosto slittano al
     * 20; sabato e domenica passano al lunedì.
     */
    public static function deadline(int $year, int $index, string $periodicity): string
    {
        if ($periodicity === self::QUARTERLY) {
            $date = [1 => "{$year}-05-16", 2 => "{$year}-08-20", 3 => "{$year}-11-16", 4 => ($year + 1) . '-03-16'][$index];
        } elseif ($index === 7) {
            $date = "{$year}-08-20";
        } else {
            $date = $index === 12 ? ($year + 1) . '-01-16' : sprintf('%04d-%02d-16', $year, $index + 1);
        }

        $day = new \DateTimeImmutable($date);

        while ((int) $day->format('N') > 5) {
            $day = $day->modify('+1 day');
        }

        return $day->format('Y-m-d');
    }

    public static function taxCode(int $index, string $periodicity): string
    {
        if ($periodicity === self::QUARTERLY) {
            return [1 => '6031', 2 => '6032', 3 => '6033', 4 => '6099'][$index];
        }

        return sprintf('60%02d', $index);
    }

    /** Dicitura salvata sulla delega F24: la ricollega al periodo. */
    public static function periodLabel(int $year, int $index, string $periodicity): string
    {
        return $periodicity === self::QUARTERLY
            ? "IVA T{$index} {$year}"
            : sprintf('IVA %02d/%04d', $index, $year);
    }

    /**
     * @param array<int, array{debit?: float, credit?: float}> $totals per numero di periodo
     * @param float $openingCredit credito IVA portato dall'anno precedente
     *
     * @return list<array<string, mixed>>
     */
    public static function settle(int $year, string $periodicity, array $totals, float $openingCredit = 0.0): array
    {
        $creditCarried = max(0.0, round($openingCredit, 2));
        $debtCarried   = 0.0;
        // Il rinvio per importo minimo non può superare il 16 dicembre: dal
        // periodo che scade a ridosso di quella data in poi si versa comunque.
        $lastDeferrable = $periodicity === self::QUARTERLY ? 2 : 10;
        $out            = [];

        foreach (self::periods($year, $periodicity) as $period) {
            $index  = $period['index'];
            $debit  = round((float) ($totals[$index]['debit'] ?? 0), 2);
            $credit = round((float) ($totals[$index]['credit'] ?? 0), 2);

            $previousCredit = $creditCarried;
            $previousDebt   = $debtCarried;
            $net            = round($debit - $credit - $previousCredit + $previousDebt, 2);

            $creditCarried = 0.0;
            $debtCarried   = 0.0;
            $interest      = 0.0;
            $payable       = 0.0;

            if ($net < 0) {
                $creditCarried = -$net;
            } elseif ($net > 0 && $net <= self::MINIMUM_PAYMENT && $index <= $lastDeferrable) {
                $debtCarried = $net;
            } elseif ($net > 0) {
                $interest = $periodicity === self::QUARTERLY ? round($net * self::QUARTERLY_INTEREST, 2) : 0.0;
                $payable  = round($net + $interest, 2);
            }

            $out[] = $period + [
                'debit'           => $debit,
                'credit'          => $credit,
                'previous_credit' => $previousCredit,
                'previous_debt'   => $previousDebt,
                'interest'        => $interest,
                'payable'         => $payable,
                'credit_carried'  => $creditCarried,
                'debt_carried'    => $debtCarried,
                'deadline'        => self::deadline($year, $index, $periodicity),
                'tax_code'        => self::taxCode($index, $periodicity),
                'label'           => self::periodLabel($year, $index, $periodicity),
            ];
        }

        return $out;
    }
}
