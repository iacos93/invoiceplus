<?php

namespace App\Services;

/**
 * Prima nota di un conto: i movimenti in ordine di data con il saldo
 * progressivo, per un periodo.
 *
 * Usa lo stesso criterio di BankAccountModel::balances(), così il saldo in
 * fondo alla prima nota senza limiti di periodo è il saldo mostrato in Conti
 * di saldo: saldo iniziale, più gli incassi, meno le spese. I movimenti
 * precedenti alla data di apertura sono già dentro il saldo iniziale e
 * restano fuori; quelli precedenti al periodo scelto si sommano nel saldo
 * d'inizio periodo invece di sparire.
 *
 * Classe pura: riceve le righe già lette, non tocca database né impostazioni.
 */
final class PrimaNota
{
    /**
     * @param list<array{date: string, amount: float, description: string, kind: string, url?: ?string}> $entries
     *        importo con segno: positivo entra, negativo esce
     *
     * @return array{
     *     opening: float,
     *     rows: list<array{date: string, amount: float, description: string, kind: string, url: ?string, balance: float}>,
     *     in: float,
     *     out: float,
     *     closing: float,
     *     before_opening: int
     * }
     */
    public static function build(float $opening, ?string $openingDate, array $entries, ?string $from = null, ?string $to = null): array
    {
        $openingDate = self::day($openingDate);
        $from        = self::day($from);
        $to          = self::day($to);

        // Ordine stabile a parità di data: prima le entrate, poi le uscite,
        // poi l'ordine di lettura. Il saldo progressivo non deve cambiare tra
        // una visita e l'altra solo perché il database restituisce le righe
        // della stessa giornata in un altro ordine.
        $indexed = [];
        foreach ($entries as $i => $entry) {
            $indexed[] = [$entry, $i];
        }
        usort($indexed, static function (array $a, array $b): int {
            return [$a[0]['date'], $a[0]['amount'] < 0 ? 1 : 0, $a[1]]
                <=> [$b[0]['date'], $b[0]['amount'] < 0 ? 1 : 0, $b[1]];
        });

        $balance       = $opening;
        $beforeOpening = 0;
        $rows          = [];
        $in            = 0.0;
        $out           = 0.0;

        foreach ($indexed as [$entry]) {
            $date   = (string) $entry['date'];
            $amount = round((float) $entry['amount'], 2);

            if ($openingDate !== null && $date < $openingDate) {
                $beforeOpening++;

                continue;
            }
            if ($to !== null && $date > $to) {
                continue;
            }
            if ($from !== null && $date < $from) {
                $balance += $amount;

                continue;
            }

            $balance += $amount;
            $amount >= 0 ? $in += $amount : $out -= $amount;

            $rows[] = [
                'date'        => $date,
                'amount'      => $amount,
                'description' => (string) $entry['description'],
                'kind'        => (string) $entry['kind'],
                'url'         => $entry['url'] ?? null,
                'balance'     => round($balance, 2),
            ];
        }

        $periodOpening = round($balance - $in + $out, 2);

        return [
            'opening'        => $periodOpening,
            'rows'           => $rows,
            'in'             => round($in, 2),
            'out'            => round($out, 2),
            'closing'        => round($balance, 2),
            'before_opening' => $beforeOpening,
        ];
    }

    /**
     * Righe per il commercialista, da passare a CsvWriter::toString(): le
     * cifre restano numeri con la virgola decimale, come nelle altre
     * esportazioni, e le entrate e le uscite stanno in due colonne.
     *
     * @param array{opening: float, rows: list<array{date: string, amount: float, description: string, balance: float}>, closing: float} $ledger
     *
     * @return list<list<string>>
     */
    public static function csvRows(array $ledger): array
    {
        $num  = static fn (float $v): string => number_format($v, 2, ',', '');
        $rows = [['', 'Saldo iniziale', '', '', $num($ledger['opening'])]];

        foreach ($ledger['rows'] as $row) {
            $rows[] = [
                $row['date'],
                $row['description'],
                $row['amount'] >= 0 ? $num($row['amount']) : '',
                $row['amount'] < 0 ? $num(-$row['amount']) : '',
                $num($row['balance']),
            ];
        }

        $rows[] = ['', 'Saldo finale', '', '', $num($ledger['closing'])];

        return $rows;
    }

    private static function day(?string $date): ?string
    {
        $date = $date === null ? '' : substr(trim($date), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null;
    }
}
