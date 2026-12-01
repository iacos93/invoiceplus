<?php

namespace App\Services;

/**
 * Imposta di bollo sulle fatture elettroniche: quanto è dovuto per trimestre
 * e entro quando.
 *
 * Puro, senza database: riceve le fatture con le loro righe e applica la
 * stessa regola con cui FatturaPaXmlService decide se scrivere DatiBollo,
 * così il riepilogo non può raccontare un bollo diverso da quello trasmesso.
 * Resta un riepilogo gestionale: fa fede il conteggio che l'Agenzia delle
 * Entrate pubblica in «Fatture e Corrispettivi», basato sulle date di
 * consegna allo SdI.
 */
class StampDutyService
{
    /** Soglia degli importi senza IVA oltre la quale il bollo è dovuto. */
    public const THRESHOLD = 77.47;

    public const AMOUNT = 2.0;

    /** Sotto questa somma il versamento può aspettare il trimestre dopo. */
    public const DEFERRAL_LIMIT = 5000.0;

    /** Codici tributo del modello F24, per trimestre. */
    public const TAX_CODES = [1 => '2521', 2 => '2522', 3 => '2523', 4 => '2524'];

    /**
     * Bollo dovuto su una fattura.
     *
     * @param array<string, mixed>       $invoice riga di ip_invoices con invoice_total
     * @param list<array<string, mixed>> $items   righe nella forma di ItemModel::getByInvoice()
     * @param string|null                $zeroRateNatura Natura globale delle righe a 0%
     */
    public static function dueOn(array $invoice, array $items, ?string $zeroRateNatura = null): float
    {
        // La fattura Carta del Docente è fuori campo IVA e nel tracciato non
        // porta bollo. Il flag arriva dal database come booleano.
        if (db_bool($invoice['invoice_carta_docente'] ?? false)) {
            return 0.0;
        }

        $mode = (string) ($invoice['invoice_stamp_mode'] ?? '');

        if ($mode === 'no') {
            return 0.0;
        }

        if ($mode === 'si') {
            return (float) ($invoice['invoice_stamp_amount'] ?? 0) ?: self::AMOUNT;
        }

        $lines = InvoiceMath::linesFromItems($items);

        foreach ($lines as &$line) {
            if ($line['natura'] === null && $line['rate'] == 0) {
                $line['natura'] = $zeroRateNatura;
            }
        }
        unset($line);

        $summary = InvoiceMath::documentSummary(
            $lines,
            (float) ($invoice['invoice_discount_amount'] ?? 0),
            (float) ($invoice['invoice_discount_percent'] ?? 0),
            trim((string) ($invoice['invoice_fund_type'] ?? '')) !== '' ? (float) ($invoice['invoice_fund_rate'] ?? 0) : 0.0
        );

        $exempt = 0.0;

        foreach ($summary['buckets'] as $bucket) {
            if ($bucket['rate'] == 0 || $bucket['natura'] !== null) {
                $exempt += $bucket['taxable'];
            }
        }

        // La nota di credito è negativa nell'app e positiva nel tracciato.
        if (($invoice['creditinvoice_parent_id'] ?? null) && (float) ($invoice['invoice_total'] ?? 0) < 0) {
            $exempt = -$exempt;
        }

        return round($exempt, 2) > self::THRESHOLD ? self::AMOUNT : 0.0;
    }

    /**
     * Scadenza di versamento del trimestre: 31/5, 30/9, 30/11 e ultimo giorno
     * di febbraio. Se cade di sabato o domenica passa al lunedì.
     */
    public static function deadline(int $year, int $quarter): string
    {
        $date = match ($quarter) {
            1       => new \DateTimeImmutable("{$year}-05-31"),
            2       => new \DateTimeImmutable("{$year}-09-30"),
            3       => new \DateTimeImmutable("{$year}-11-30"),
            4       => new \DateTimeImmutable('last day of february ' . ($year + 1)),
            default => throw new \InvalidArgumentException('Trimestre non valido'),
        };

        while ((int) $date->format('N') > 5) {
            $date = $date->modify('+1 day');
        }

        return $date->format('Y-m-d');
    }

    /** Dicitura salvata sulla delega: è ciò che la ricollega al trimestre. */
    public static function periodLabel(int $year, int $quarter): string
    {
        return "Bollo T{$quarter} {$year}";
    }

    /**
     * Prospetto dei quattro trimestri.
     *
     * @param array<int, array{count: int, amount: float}> $quarters
     *
     * @return array<int, array{quarter: int, count: int, amount: float, tax_code: string, deadline: string, period: string, deferrable: bool}>
     */
    public static function schedule(int $year, array $quarters): array
    {
        $out     = [];
        $running = 0.0;

        for ($q = 1; $q <= 4; $q++) {
            $amount   = round((float) ($quarters[$q]['amount'] ?? 0), 2);
            $running += $amount;

            $out[$q] = [
                'quarter'  => $q,
                'count'    => (int) ($quarters[$q]['count'] ?? 0),
                'amount'   => $amount,
                'tax_code' => self::TAX_CODES[$q],
                'deadline' => self::deadline($year, $q),
                'period'   => self::periodLabel($year, $q),
                // Il rinvio vale per il primo trimestre, e per primo e secondo
                // insieme: la somma resta entro il limite.
                'deferrable' => $q <= 2 && $amount > 0 && round($running, 2) <= self::DEFERRAL_LIMIT,
            ];
        }

        return $out;
    }
}
