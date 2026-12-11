<?php

namespace App\Services;

/**
 * Prepara i documenti proposti dalla finestra «Scegli documento» della
 * riconciliazione. In ordine di numero le fatture già chiuse finivano in cima
 * e quella da abbinare in fondo: qui si aggiunge quello che serve per
 * scegliere (data, importo uguale, saldato, già abbinato) e si mette davanti
 * il documento più probabile.
 */
class DocumentPicker
{
    /**
     * @param list<array<string, mixed>> $items  documenti già filtrati per azienda
     * @param float|null                 $amount importo del movimento, in positivo
     * @return list<array<string, mixed>>
     */
    public function prepare(array $items, ?float $amount, bool $outflow): array
    {
        $dates = ['invoice' => [], 'expense' => []];
        $linked = ['invoice' => [], 'expense' => []];

        foreach (['invoice' => ['ip_invoices', 'invoice_id', 'invoice_date_created'], 'expense' => ['ip_expenses', 'expense_id', 'expense_date']] as $type => [$table, $key, $column]) {
            $ids = array_column(array_filter($items, static fn (array $i): bool => $i['type'] === $type), 'id');

            if ($ids === []) {
                continue;
            }

            $db = db_connect();

            foreach ($db->table($table)->select($key . ', ' . $column)->whereIn($key, $ids)->get()->getResultArray() as $row) {
                $dates[$type][(int) $row[$key]] = substr((string) $row[$column], 0, 10);
            }

            $sums = $db->table('ip_bank_transaction_links')->select('document_id')->selectSum('link_amount', 'covered')
                ->where('link_type', $type)->whereIn('document_id', $ids)->groupBy('document_id')->get()->getResultArray();

            foreach ($sums as $row) {
                $linked[$type][(int) $row['document_id']] = (float) $row['covered'];
            }
        }

        foreach ($items as &$item) {
            $total = abs((float) $item['amount']);
            $open  = abs((float) $item['open']);

            $item['date']        = $dates[$item['type']][$item['id']] ?? '';
            $item['date_label']  = $item['date'] === '' ? '' : date_from_mysql($item['date'], true);
            $item['same_amount'] = $amount !== null && (abs($total - $amount) <= 0.02 || ($open > 0.004 && abs($open - $amount) <= 0.02));
            $item['settled']     = $open <= 0.004;
            // Stesso criterio di ReconciliationService: un documento saldato e
            // già coperto da un altro movimento non si può collegare di nuovo.
            $item['linked']      = $item['settled'] && $total > 0.004
                && abs($linked[$item['type']][$item['id']] ?? 0.0) + 0.004 >= $total;
        }
        unset($item);

        return self::sort($items, $outflow);
    }

    /**
     * Prima quello che si può scegliere, poi ciò che corrisponde alla ricerca,
     * l'importo uguale, i documenti ancora aperti, il verso del movimento
     * (un'uscita paga di solito una spesa) e infine i più recenti.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public static function sort(array $items, bool $outflow): array
    {
        $side = $outflow ? 'expense' : 'invoice';
        $key  = static fn (array $i): array => [
            (int) $i['linked'],
            (int) ($i['reason'] !== 'testo'),
            (int) ! $i['same_amount'],
            (int) $i['settled'],
            (int) ($i['type'] !== $side),
        ];

        usort($items, static fn (array $a, array $b): int => ($key($a) <=> $key($b)) ?: strcmp((string) $b['date'], (string) $a['date']));

        return $items;
    }
}
