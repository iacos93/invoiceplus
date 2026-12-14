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
     * @param 'in'|'out'|null                                                   $kind
     *        filtra le righe mostrate senza toccare i totali né il saldo
     *        progressivo: guardare solo le entrate non cambia il saldo del conto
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
    public static function build(float $opening, ?string $openingDate, array $entries, ?string $from = null, ?string $to = null, ?string $kind = null): array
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

            if (($kind === 'in' && $amount < 0) || ($kind === 'out' && $amount >= 0)) {
                continue;
            }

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
     * Più conti insieme, o uno solo con l'elenco degli altri a corredo. Ogni
     * conto tiene la propria data di apertura: i movimenti precedenti sono già
     * nel suo saldo iniziale e non vanno contati due volte. Nella vista
     * «Tutti i conti» le righe di tutti confluiscono in un unico saldo
     * progressivo, mentre il riepilogo dei conti resta disponibile in entrambi
     * i modi per passare da uno all'altro senza ripetere il periodo.
     *
     * @param list<array{id: int, name: string, opening: float, opening_date: ?string}>                    $accounts
     * @param list<array{date: string, amount: float, description: string, kind: string, account_id: int}> $entries
     *
     * @return array{opening: float, rows: list<array<string, mixed>>, in: float, out: float, closing: float, before_opening: int, accounts: list<array{id: int, name: string, balance: float, count: int}>}
     */
    public static function buildAll(
        array $accounts,
        array $entries,
        ?string $from = null,
        ?string $to = null,
        ?string $kind = null,
        ?int $onlyAccount = null
    ): array {
        // Le righe si filtrano per segno solo alla fine. «Tutti i conti»
        // ricostruisce il saldo progressivo sommando le righe in ordine di
        // data: filtrarle prima voleva dire un saldo fatto delle sole entrate
        // (o delle sole uscite), e un saldo finale diverso dalla somma dei
        // conti. Il filtro sceglie le righe da guardare, non i movimenti.
        [$ledgers, $sidebar] = self::ledgersByAccount($accounts, $entries, $from, $to, null);

        foreach ($sidebar as $i => $item) {
            $sidebar[$i]['count'] = count(self::ofKind($ledgers[$item['id']]['rows'], $kind));
        }

        $ledger = $onlyAccount !== null && isset($ledgers[$onlyAccount])
            ? self::forAccount($ledgers[$onlyAccount], $onlyAccount, $accounts, $sidebar)
            : self::merge($ledgers, $accounts, $sidebar);

        $ledger['rows'] = self::ofKind($ledger['rows'], $kind);

        return $ledger;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param 'in'|'out'|null            $kind
     *
     * @return list<array<string, mixed>>
     */
    private static function ofKind(array $rows, ?string $kind): array
    {
        if ($kind === null) {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => $kind === 'in' ? $row['amount'] >= 0 : $row['amount'] < 0
        ));
    }

    /**
     * @param list<array{id: int, name: string, opening: float, opening_date: ?string}> $accounts
     * @param list<array<string, mixed>>                                               $entries
     *
     * @return array{0: array<int, array<string, mixed>>, 1: list<array{id: int, name: string, balance: float, count: int}>}
     */
    private static function ledgersByAccount(array $accounts, array $entries, ?string $from, ?string $to, ?string $kind): array
    {
        $byAccount = [];
        $ledgers   = [];
        $sidebar   = [];

        foreach ($accounts as $account) {
            $id             = (int) $account['id'];
            $byAccount[$id] = [];
        }
        foreach ($entries as $entry) {
            $id = (int) ($entry['account_id'] ?? 0);

            if (isset($byAccount[$id])) {
                $byAccount[$id][] = $entry;
            }
        }

        foreach ($accounts as $account) {
            $id           = (int) $account['id'];
            $ledgers[$id] = self::build(
                (float) $account['opening'],
                $account['opening_date'] ?? null,
                $byAccount[$id],
                $from,
                $to,
                $kind
            );
            $sidebar[] = [
                'id'      => $id,
                'name'    => (string) $account['name'],
                'balance' => $ledgers[$id]['closing'],
                'count'   => count($ledgers[$id]['rows']),
            ];
        }

        return [$ledgers, $sidebar];
    }

    /**
     * @param array<string, mixed>                                                     $ledger
     * @param list<array{id: int, name: string, opening: float, opening_date: ?string}> $accounts
     * @param list<array{id: int, name: string, balance: float, count: int}>            $sidebar
     *
     * @return array<string, mixed>
     */
    private static function forAccount(array $ledger, int $id, array $accounts, array $sidebar): array
    {
        $name = '';

        foreach ($accounts as $account) {
            if ((int) $account['id'] === $id) {
                $name = (string) $account['name'];
                break;
            }
        }

        foreach ($ledger['rows'] as $i => $row) {
            $ledger['rows'][$i]['account_id']   = $id;
            $ledger['rows'][$i]['account_name'] = $name;
        }

        return $ledger + ['accounts' => $sidebar];
    }

    /**
     * @param array<int, array<string, mixed>>                                          $ledgers
     * @param list<array{id: int, name: string, opening: float, opening_date: ?string}> $accounts
     * @param list<array{id: int, name: string, balance: float, count: int}>            $sidebar
     *
     * @return array<string, mixed>
     */
    private static function merge(array $ledgers, array $accounts, array $sidebar): array
    {
        $names = [];

        foreach ($accounts as $account) {
            $names[(int) $account['id']] = (string) $account['name'];
        }

        $rows    = [];
        $opening = 0.0;
        $in      = 0.0;
        $out     = 0.0;
        $before  = 0;

        foreach ($ledgers as $id => $ledger) {
            $opening += $ledger['opening'];
            $in      += $ledger['in'];
            $out     += $ledger['out'];
            $before  += $ledger['before_opening'];

            foreach ($ledger['rows'] as $row) {
                $row['account_id']   = $id;
                $row['account_name'] = $names[$id] ?? '';
                $rows[]              = $row;
            }
        }

        // A parità di data contano il segno (entrate prima) e il conto: il
        // saldo progressivo non deve cambiare tra due visite della lista.
        usort($rows, static function (array $a, array $b): int {
            return [$a['date'], $a['amount'] < 0 ? 1 : 0, $a['account_id']]
                <=> [$b['date'], $b['amount'] < 0 ? 1 : 0, $b['account_id']];
        });

        $balance = $opening;

        foreach ($rows as $i => $row) {
            $balance             = round($balance + $row['amount'], 2);
            $rows[$i]['balance'] = $balance;
        }

        return [
            'opening'        => round($opening, 2),
            'rows'           => $rows,
            'in'             => round($in, 2),
            'out'            => round($out, 2),
            'closing'        => round($balance, 2),
            'before_opening' => $before,
            'accounts'       => $sidebar,
        ];
    }

    /** @return list<string> */
    public static function csvHeader(bool $withAccount = false): array
    {
        return $withAccount
            ? ['Conto', 'Data', 'Descrizione', 'Entrate', 'Uscite', 'Saldo']
            : ['Data', 'Descrizione', 'Entrate', 'Uscite', 'Saldo'];
    }

    /**
     * Righe per il commercialista, da passare a CsvWriter::toString(): le
     * cifre restano numeri con la virgola decimale, come nelle altre
     * esportazioni, e le entrate e le uscite stanno in due colonne.
     *
     * @param array{opening: float, rows: list<array<string, mixed>>, closing: float} $ledger
     *
     * @return list<list<string>>
     */
    public static function csvRows(array $ledger, bool $withAccount = false): array
    {
        $num  = static fn (float $v): string => number_format($v, 2, ',', '');
        $rows = [$withAccount
            ? ['', '', 'Saldo iniziale', '', '', $num($ledger['opening'])]
            : ['', 'Saldo iniziale', '', '', $num($ledger['opening'])]];

        foreach ($ledger['rows'] as $row) {
            $cells = [
                $row['date'],
                $row['description'],
                $row['amount'] >= 0 ? $num($row['amount']) : '',
                $row['amount'] < 0 ? $num(-$row['amount']) : '',
                $num($row['balance']),
            ];

            if ($withAccount) {
                array_unshift($cells, (string) ($row['account_name'] ?? ''));
            }

            $rows[] = $cells;
        }

        $rows[] = $withAccount
            ? ['', '', 'Saldo finale', '', '', $num($ledger['closing'])]
            : ['', 'Saldo finale', '', '', $num($ledger['closing'])];

        return $rows;
    }

    private static function day(?string $date): ?string
    {
        $date = $date === null ? '' : substr(trim($date), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null;
    }
}
