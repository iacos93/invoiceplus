<?php

namespace App\Libraries;

use App\Models\ItemModel;
use App\Models\SelfInvoiceModel;
use App\Services\InvoiceMath;
use App\Services\VatService;

/**
 * Registri IVA di vendite e acquisti dell'azienda attiva e totali per periodo.
 *
 * Le vendite si leggono per data di emissione, gli acquisti per data del
 * documento (l'app non registra la data di ricezione).
 */
class VatReport
{
    /**
     * Registro delle vendite: una riga per fattura e per aliquota/Natura.
     *
     * 'regime' vale 'ordinaria', 'split' (IVA versata dal cliente) oppure
     * 'differita' (esigibile all'incasso).
     *
     * @return list<array<string, mixed>>
     */
    public function sales(string $from, string $to): array
    {
        $invoices = $this->invoices()
            ->where('ip_invoices.invoice_date_created >=', $from)
            ->where('ip_invoices.invoice_date_created <=', $to)
            ->orderBy('ip_invoices.invoice_date_created', 'ASC')
            ->orderBy('ip_invoices.invoice_id', 'ASC')
            ->get()->getResultArray();

        $items = (new ItemModel())->getByInvoices(array_column($invoices, 'invoice_id'));
        $rows  = [];

        foreach ($invoices as $invoice) {
            $summary = InvoiceMath::documentSummary(
                InvoiceMath::linesFromItems($items[(int) $invoice['invoice_id']] ?? []),
                (float) ($invoice['invoice_discount_amount'] ?? 0),
                (float) ($invoice['invoice_discount_percent'] ?? 0),
                trim((string) ($invoice['invoice_fund_type'] ?? '')) !== '' ? (float) ($invoice['invoice_fund_rate'] ?? 0) : 0.0
            );

            $head = [
                'id'     => (int) $invoice['invoice_id'],
                'date'   => substr((string) $invoice['invoice_date_created'], 0, 10),
                'number' => (string) $invoice['invoice_number'],
                'party'  => trim($invoice['client_name'] . ' ' . $invoice['client_surname']),
                'vat_id' => (string) ($invoice['client_vat_id'] ?: $invoice['client_tax_code']),
                'regime' => $this->regime($invoice),
            ];

            foreach ($summary['buckets'] as $bucket) {
                $rows[] = $head + [
                    'rate'    => $bucket['rate'],
                    'natura'  => $bucket['natura'],
                    'taxable' => $bucket['taxable'],
                    'tax'     => $bucket['tax'],
                ];
            }

            // Imposte applicate al documento intero (fatture storiche): non
            // appartengono a un'aliquota di riga ma sono IVA lo stesso.
            if (round((float) $invoice['invoice_tax_total'], 2) != 0.0) {
                $rows[] = $head + ['rate' => null, 'natura' => null, 'taxable' => 0.0, 'tax' => (float) $invoice['invoice_tax_total']];
            }
        }

        // Le autofatture si annotano anche fra le vendite: l'imposta è a
        // debito e rientra fra gli acquisti per la parte detraibile.
        foreach ($this->selfInvoices($from, $to) as $doc) {
            $rows[] = [
                'id'      => (int) $doc['expense_id'],
                'self'    => true,
                'date'    => substr((string) $doc['doc_date'], 0, 10),
                'number'  => SelfInvoiceModel::number($doc),
                'party'   => (string) $doc['supplier_name'],
                'vat_id'  => (string) $doc['supplier_vat'],
                'regime'  => 'ordinaria',
                'rate'    => (float) $doc['tax_rate'],
                'natura'  => $doc['natura'],
                'taxable' => (float) $doc['taxable'],
                'tax'     => (float) $doc['tax'],
            ];
        }

        usort($rows, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);

        return $rows;
    }

    /**
     * Registro degli acquisti: una riga per spesa. La quota detraibile viene
     * dalla categoria (100% se la spesa non ne ha una).
     *
     * @return list<array<string, mixed>>
     */
    public function purchases(string $from, string $to): array
    {
        $builder = db_connect()->table('ip_expenses')
            ->select('ip_expenses.*, ip_expense_categories.expense_category_vat_percent')
            ->join('ip_expense_categories', 'ip_expense_categories.expense_category_id = ip_expenses.expense_category_id', 'left')
            ->where('ip_expenses.expense_date >=', $from)
            ->where('ip_expenses.expense_date <=', $to)
            ->orderBy('ip_expenses.expense_date', 'ASC')
            ->orderBy('ip_expenses.expense_id', 'ASC');

        // Una spesa con autofattura entra con i dati e la data di quella,
        // non con i propri: contarle entrambe raddoppierebbe l'imponibile.
        $builder->where('NOT EXISTS (SELECT 1 FROM ip_self_invoices s WHERE s.expense_id = ip_expenses.expense_id)', null, false);

        $expenses = scope_builder_to_company($builder, 'ip_expenses')->get()->getResultArray();

        foreach ($this->selfInvoices($from, $to) as $doc) {
            $expenses[] = [
                'expense_id'                   => $doc['expense_id'],
                'expense_date'                 => $doc['doc_date'],
                'expense_number'               => SelfInvoiceModel::number($doc),
                'supplier_name'                => $doc['supplier_name'],
                'supplier_vat'                 => $doc['supplier_vat'],
                'supplier_tax_code'            => '',
                'expense_amount'               => $doc['taxable'],
                'expense_tax'                  => $doc['tax'],
                'expense_category_vat_percent' => $doc['expense_category_vat_percent'],
            ];
        }

        usort($expenses, static fn(array $a, array $b): int => $a['expense_date'] <=> $b['expense_date']);

        $rows = [];

        foreach ($expenses as $expense) {
            $tax     = (float) $expense['expense_tax'];
            $percent = $expense['expense_category_vat_percent'] === null
                ? 100.0
                : (float) $expense['expense_category_vat_percent'];

            $rows[] = [
                'id'         => (int) $expense['expense_id'],
                'date'       => substr((string) $expense['expense_date'], 0, 10),
                'number'     => (string) $expense['expense_number'],
                'party'      => (string) $expense['supplier_name'],
                'vat_id'     => (string) ($expense['supplier_vat'] ?: $expense['supplier_tax_code']),
                'taxable'    => (float) $expense['expense_amount'],
                'tax'        => $tax,
                'percent'    => $percent,
                'deductible' => round($tax * $percent / 100, 2),
            ];
        }

        return $rows;
    }

    /** Autofatture del periodo, con la quota detraibile della loro spesa. */
    private function selfInvoices(string $from, string $to): array
    {
        $builder = db_connect()->table('ip_self_invoices')
            ->select('ip_self_invoices.*, ip_expense_categories.expense_category_vat_percent')
            ->join('ip_expenses', 'ip_expenses.expense_id = ip_self_invoices.expense_id', 'left')
            ->join('ip_expense_categories', 'ip_expense_categories.expense_category_id = ip_expenses.expense_category_id', 'left')
            ->where('ip_self_invoices.doc_date >=', $from)
            ->where('ip_self_invoices.doc_date <=', $to);

        return scope_builder_to_company($builder, 'ip_self_invoices')->get()->getResultArray();
    }

    /**
     * Liquidazione dell'anno.
     *
     * @return list<array<string, mixed>>
     */
    public function settlement(int $year, string $periodicity, float $openingCredit): array
    {
        $from   = $year . '-01-01';
        $to     = $year . '-12-31';
        $totals = [];
        $add    = static function (string $date, string $side, float $amount) use (&$totals, $periodicity): void {
            $index = VatService::periodOf($date, $periodicity);

            $totals[$index][$side] = ($totals[$index][$side] ?? 0.0) + $amount;
        };

        foreach ($this->sales($from, $to) as $row) {
            if ($row['regime'] === 'ordinaria') {
                $add($row['date'], 'debit', $row['tax']);
            }
        }

        foreach ($this->deferredCollected($from, $to) as $row) {
            $add($row['date'], 'debit', $row['tax']);
        }

        foreach ($this->purchases($from, $to) as $row) {
            $add($row['date'], 'credit', $row['deductible']);
        }

        return VatService::settle($year, $periodicity, $totals, $openingCredit);
    }

    /**
     * IVA a esigibilità differita divenuta esigibile: la quota di imposta di
     * ogni incasso del periodo, anche su fatture di anni precedenti.
     *
     * @return list<array{date: string, tax: float}>
     */
    private function deferredCollected(string $from, string $to): array
    {
        $payments = $this->invoices()
            ->select('ip_payments.payment_date, ip_payments.payment_amount')
            ->join('ip_payments', 'ip_payments.invoice_id = ip_invoices.invoice_id')
            ->where('ip_invoices.invoice_vat_exigibility', 'D')
            ->where('ip_payments.payment_date >=', $from)
            ->where('ip_payments.payment_date <=', $to)
            ->get()->getResultArray();

        $rows = [];

        foreach ($payments as $payment) {
            $total = (float) $payment['invoice_total'];

            if ($total == 0.0) {
                continue;
            }

            $tax = (float) $payment['invoice_item_tax_total'] + (float) $payment['invoice_tax_total'];

            $rows[] = [
                'date' => substr((string) $payment['payment_date'], 0, 10),
                'tax'  => round($tax * (float) $payment['payment_amount'] / $total, 2),
            ];
        }

        return $rows;
    }

    /** Fatture non in bozza dell'azienda attiva, con cliente e totali. */
    private function invoices()
    {
        $builder = db_connect()->table('ip_invoices')
            ->select('ip_invoices.*, ip_invoice_amounts.invoice_total, ip_invoice_amounts.invoice_tax_total,
                ip_invoice_amounts.invoice_item_tax_total, ip_clients.client_name, ip_clients.client_surname,
                ip_clients.client_vat_id, ip_clients.client_tax_code, ip_clients.client_type, ip_clients.client_split_payment')
            ->join('ip_invoice_amounts', 'ip_invoice_amounts.invoice_id = ip_invoices.invoice_id', 'left')
            ->join('ip_clients', 'ip_clients.client_id = ip_invoices.client_id', 'left')
            ->where('ip_invoices.invoice_status_id !=', 1);

        return scope_builder_to_company($builder, 'ip_invoices');
    }

    /** Stessa regola dello split payment usata in Bacheca, più l'esigibilità in fattura. */
    private function regime(array $invoice): string
    {
        $exigibility = (string) ($invoice['invoice_vat_exigibility'] ?? '');
        $client      = (string) ($invoice['client_split_payment'] ?? '');

        if ($exigibility === 'S' || $client === 'yes'
            || (($client === '' || $client === 'auto') && ($invoice['client_type'] ?? '') === 'pa')) {
            return 'split';
        }

        return $exigibility === 'D' ? 'differita' : 'ordinaria';
    }
}
