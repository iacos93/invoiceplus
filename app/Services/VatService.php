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
 * il pro rata e il regime per cassa restano nel registro (VatReport), che gli
 * passa i totali; credito dall'anno prima e acconto di dicembre già versato
 * arrivano come parametri.
 */
class VatService
{
    public const MONTHLY   = 'mensile';
    public const QUARTERLY = 'trimestrale';

    /** Maggiorazione dei contribuenti trimestrali per opzione. */
    public const QUARTERLY_INTEREST = 0.01;

    /** Fino a questa cifra il versamento si somma al periodo successivo. */
    public const MINIMUM_PAYMENT = 100.0;

    /** Metodo storico: quota di quanto dovuto a fine anno precedente. */
    public const ADVANCE_RATE = 0.88;

    /** Sotto questa cifra l'acconto non è dovuto. */
    public const ADVANCE_MINIMUM = 103.29;

    /**
     * Come un'operazione di vendita conta nel pro rata: 'right' se dà diritto
     * a detrazione (imponibile, non imponibile, inversione contabile), 'exempt'
     * se è esente (Natura N4), 'none' se non entra nel calcolo (escluse dalla
     * base imponibile N1, non soggette N2, altre).
     *
     * È la distinzione dell'art. 19-bis, c. 1, DPR 633/1972 (ora nel Testo
     * unico IVA, D.Lgs. 10/2026): rapporto fra le operazioni che danno diritto
     * a detrazione e le stesse più le esenti. Il gestionale non riconosce le
     * esclusioni del comma 2 (cessioni di beni ammortizzabili, passaggi
     * interni, esenti accessorie o estranee all'attività): chi le ha deve
     * correggere la stima.
     */
    public static function proRataBucket(?float $rate, ?string $natura): string
    {
        $natura = strtoupper(trim((string) $natura));

        if ($natura === '') {
            return $rate !== null && $rate > 0 ? 'right' : 'none';
        }

        return match (true) {
            str_starts_with($natura, 'N4') => 'exempt',
            str_starts_with($natura, 'N3'), str_starts_with($natura, 'N6') => 'right',
            default => 'none',
        };
    }

    /**
     * Percentuale di detrazione definitiva, intera. Il testo di legge la
     * arrotonda «all'unità superiore o inferiore a seconda che la parte
     * decimale superi o meno i cinque decimi»: 86,5 resta 86, 86,51 diventa 87.
     * Senza operazioni nell'anno non c'è un valore da stimare (null).
     */
    public static function definitiveProRata(float $withRight, float $exempt): ?int
    {
        $total = $withRight + $exempt;

        if ($total <= 0.0) {
            return null;
        }

        $percent = max(0.0, min(100.0, $withRight / $total * 100));
        $floor   = (int) floor($percent);
        // Tolleranza di 1e-9 per i decimali che il calcolo in virgola mobile
        // sporca (86,5 che esce 86,50000000001): sono ancora «cinque decimi».
        $up = ($percent - $floor) > 0.5 + 1e-9;

        return $floor + ($up ? 1 : 0);
    }

    /**
     * Conguaglio del pro rata: la differenza di imposta detraibile fra la
     * percentuale definitiva e quella provvisoria applicata durante l'anno.
     * Positivo = IVA in più da detrarre, negativo = IVA da restituire.
     */
    public static function proRataAdjustment(float $deductibleAtFull, float $provisional, int $definitive): float
    {
        return round($deductibleAtFull * ($definitive - $provisional) / 100, 2);
    }

    /**
     * Acconto di dicembre suggerito col metodo storico, a partire dall'ultimo
     * periodo dell'anno precedente (il suo debito al lordo dell'acconto).
     *
     * @param array<string, mixed> $lastPeriod ultima riga di settle() dell'anno prima
     */
    public static function suggestedAdvance(array $lastPeriod): float
    {
        $due     = $lastPeriod['debit'] - $lastPeriod['credit'] - $lastPeriod['previous_credit'] + $lastPeriod['previous_debt'];
        $advance = round(max(0.0, $due) * self::ADVANCE_RATE, 2);

        return $advance >= self::ADVANCE_MINIMUM ? $advance : 0.0;
    }

    /** Scadenza dell'acconto: 27 dicembre, o il lunedì dopo. */
    public static function advanceDeadline(int $year): string
    {
        $day = new \DateTimeImmutable("{$year}-12-27");

        while ((int) $day->format('N') > 5) {
            $day = $day->modify('+1 day');
        }

        return $day->format('Y-m-d');
    }

    public static function advanceTaxCode(string $periodicity): string
    {
        return $periodicity === self::QUARTERLY ? '6035' : '6013';
    }

    /**
     * IVA per cassa: l'imposta di ogni documento diventa esigibile (o
     * detraibile) in proporzione agli incassi e ai pagamenti, e comunque dopo
     * un anno per la parte ancora aperta. Le note di credito valgono alla loro
     * data.
     *
     * @param list<array{date: string, total: float, tax: float, payments: list<array{date: string, amount: float}>}> $documents
     *
     * @return list<array{date: string, tax: float}>
     */
    public static function cashEntries(array $documents): array
    {
        $out = [];

        foreach ($documents as $document) {
            $total = (float) $document['total'];
            $tax   = (float) $document['tax'];

            if ($tax == 0.0) {
                continue;
            }

            if ($total <= 0) {
                $out[] = ['date' => $document['date'], 'tax' => round($tax, 2)];

                continue;
            }

            $limit    = (new \DateTimeImmutable($document['date']))->modify('+1 year')->format('Y-m-d');
            $payments = array_filter($document['payments'], static fn(array $p): bool => $p['date'] <= $limit);
            usort($payments, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);

            $paid = 0.0;
            $done = 0.0;

            foreach ($payments as $payment) {
                $paid  = min($total, $paid + (float) $payment['amount']);
                // Si calcola sul cumulato: la somma delle quote torna al centesimo.
                $share = round($tax * $paid / $total - $done, 2);

                if ($share != 0.0) {
                    $out[] = ['date' => $payment['date'], 'tax' => $share];
                    $done  = round($done + $share, 2);
                }
            }

            $rest = round($tax - $done, 2);

            if ($rest != 0.0) {
                $out[] = ['date' => $limit, 'tax' => $rest];
            }
        }

        return $out;
    }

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
     * Regime IVA di una fattura: «split» (scissione dei pagamenti), «differita»
     * (esigibilità all'incasso) o «ordinaria».
     *
     * Un'unica definizione, perché la liquidazione, che toglie lo split dal
     * debito, e la card della Bacheca, che lo mostra a parte, non possono
     * classificare in due modi. Conta la scelta sulla singola fattura
     * (esigibilità «S») oltre allo split impostato sul cliente o al cliente PA.
     */
    public static function regime(string $exigibility, string $clientSplit, string $clientType): string
    {
        if ($exigibility === 'S' || $clientSplit === 'yes'
            || (($clientSplit === '' || $clientSplit === 'auto') && $clientType === 'pa')) {
            return 'split';
        }

        return $exigibility === 'D' ? 'differita' : 'ordinaria';
    }

    /**
     * @param array<int, array{debit?: float, credit?: float}> $totals per numero di periodo
     * @param float $openingCredit credito IVA portato dall'anno precedente
     * @param float $advance       acconto di dicembre, scalato dall'ultimo periodo
     *
     * @return list<array<string, mixed>>
     */
    public static function settle(int $year, string $periodicity, array $totals, float $openingCredit = 0.0, float $advance = 0.0): array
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
            // L'acconto già versato si scala dal periodo che chiude l'anno.
            $paidAdvance    = $period['to'] === "{$year}-12-31" ? round(max(0.0, $advance), 2) : 0.0;
            $net            = round($debit - $credit - $previousCredit + $previousDebt - $paidAdvance, 2);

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
                'advance'         => $paidAdvance,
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

    /**
     * Componenti del saldo IVA dell'anno, a partire dai periodi di settle().
     *
     * Le righe della card della Bacheca devono sommare al saldo: il saldo è
     * ciò che si versa meno il credito che resta a dicembre, e comprende il
     * credito portato dall'anno prima, l'acconto versato e gli interessi
     * trimestrali, che la sola differenza fra IVA a debito e detraibile non
     * spiega. «net» è la somma delle componenti restituite qui, così card e
     * liquidazione non possono raccontare due saldi diversi.
     *
     * @param list<array<string, mixed>> $periods righe di settle()
     *
     * @return array{opening: float, advance: float, interest: float, debit: float, credit: float, payable: float, credit_end: float, net: float}
     */
    public static function position(array $periods): array
    {
        $debit = $credit = $payable = $interest = $advance = 0.0;

        foreach ($periods as $row) {
            $debit    += (float) ($row['debit'] ?? 0);
            $credit   += (float) ($row['credit'] ?? 0);
            $payable  += (float) ($row['payable'] ?? 0);
            $interest += (float) ($row['interest'] ?? 0);
            $advance  += (float) ($row['advance'] ?? 0);
        }

        $first     = $periods === [] ? null : $periods[array_key_first($periods)];
        $last      = $periods === [] ? null : $periods[array_key_last($periods)];
        $opening   = round($first === null ? 0.0 : (float) ($first['previous_credit'] ?? 0), 2);
        $creditEnd = round($last === null ? 0.0 : (float) ($last['credit_carried'] ?? 0), 2);

        return [
            'opening'    => $opening,
            'advance'    => round($advance, 2),
            'interest'   => round($interest, 2),
            'debit'      => round($debit, 2),
            'credit'     => round($credit, 2),
            'payable'    => round($payable, 2),
            'credit_end' => $creditEnd,
            'net'        => round($debit - $credit - $opening + $interest - $advance, 2),
        ];
    }
}
