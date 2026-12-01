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

    /**
     * Righe di scadenzario: una fattura con rate diventa una riga per ogni
     * rata aperta, con la sua data e il suo residuo; senza rate resta com'è.
     *
     * @param list<array<string, mixed>>                        $invoices con invoice_id, invoice_date_due, invoice_balance
     * @param array<int, list<array{date: string, amount: float}>> $plans  rate per invoice_id
     *
     * @return list<array<string, mixed>> ordinate per data di scadenza
     */
    public static function expand(array $invoices, array $plans, string $today): array
    {
        $out = [];

        foreach ($invoices as $invoice) {
            $plan = $plans[(int) $invoice['invoice_id']] ?? [];

            if ($plan === []) {
                $out[] = $invoice;

                continue;
            }

            // L'incassato è ciò che manca al piano rispetto al saldo.
            $paid = array_sum(array_column($plan, 'amount')) - (float) $invoice['invoice_balance'];

            foreach (self::allocate($plan, $paid) as $index => $row) {
                if ($row['open'] <= 0) {
                    continue;
                }

                $out[] = array_replace($invoice, [
                    'invoice_date_due'  => $row['date'],
                    'invoice_balance'   => $row['open'],
                    'days_overdue'      => (int) (new \DateTimeImmutable($row['date']))->diff(new \DateTimeImmutable($today))->format('%r%a'),
                    'installment'       => $index + 1,
                    'installment_count' => count($plan),
                ]);
            }
        }

        usort($out, static fn(array $a, array $b): int => [substr((string) $a['invoice_date_due'], 0, 10), (int) $a['invoice_id']]
            <=> [substr((string) $b['invoice_date_due'], 0, 10), (int) $b['invoice_id']]);

        return $out;
    }

    /**
     * Aggiunge allo scadenziario per fasce le rate scadute: ognuna entra nella
     * fascia del proprio ritardo, non in quella della prima.
     *
     * @param list<array<string, mixed>> $report righe per cliente con range_1..5 e total_balance
     * @param list<array<string, mixed>> $rows   rate aperte, nella forma di expand()
     *
     * @return list<array<string, mixed>> ordinate per nome del cliente
     */
    public static function addToAging(array $report, array $rows): array
    {
        $byClient = array_column($report, null, 'client_id');

        foreach ($rows as $row) {
            $days = (int) $row['days_overdue'];

            if ($days <= 0) {
                continue;
            }

            $id = (int) $row['client_id'];
            $byClient[$id] ??= [
                'client_id'          => $id,
                'client_name'        => $row['client_name'] ?? '',
                'client_surname'     => $row['client_surname'] ?? '',
                'client_namesurname' => trim(($row['client_name'] ?? '') . ' ' . ($row['client_surname'] ?? '')),
                'total_balance'      => 0,
            ];

            $range = 'range_' . ($days <= 30 ? 1 : ($days <= 60 ? 2 : ($days <= 90 ? 3 : ($days <= 120 ? 4 : 5))));

            $byClient[$id][$range]        = (float) ($byClient[$id][$range] ?? 0) + (float) $row['invoice_balance'];
            $byClient[$id]['total_balance'] = (float) $byClient[$id]['total_balance'] + (float) $row['invoice_balance'];
        }

        foreach ($byClient as &$client) {
            $client += ['range_1' => null, 'range_2' => null, 'range_3' => null, 'range_4' => null, 'range_5' => null];
        }
        unset($client);

        usort($byClient, static fn(array $a, array $b): int => strcasecmp((string) $a['client_namesurname'], (string) $b['client_namesurname']));

        return $byClient;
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
