<?php

namespace App\Libraries;

use App\Models\F24LineModel;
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
     * Registro delle vendite già letto, per intervallo: liquidazione, posizione
     * e stima del pro rata leggono lo stesso anno nella stessa richiesta.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    private array $salesCache = [];

    /**
     * Credito di fine anno già calcolato, per anno: il riporto di un anno
     * chiede quello dell'anno prima, e la pagina lo legge più volte.
     *
     * @var array<int, float>
     */
    private array $carriedCache = [];

    /** Primo anno con documenti dell'azienda attiva (null = non ancora letto). */
    private ?int $firstYear = null;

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
        $key = $from . '|' . $to;

        if (isset($this->salesCache[$key])) {
            return $this->salesCache[$key];
        }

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

        return $this->salesCache[$key] = $rows;
    }

    /**
     * Impostazioni IVA di un anno per l'azienda attiva: periodicità, credito
     * dall'anno prima, acconto di dicembre, pro rata provvisorio e IVA per
     * cassa. Le leggono la pagina Liquidazione IVA e la card della Bacheca,
     * così non possono interpretarle in due modi.
     *
     * Il credito dall'anno prima, se non è stato scritto per quell'anno, è il
     * credito con cui l'app chiude l'anno precedente ('opening_auto' true).
     * Andava ricopiato a mano ogni gennaio, e chi lavora in split payment ha un
     * credito che cresce di anno in anno: dimenticarlo falsava tutta la
     * liquidazione dell'anno dopo. Una cifra scritta, zero compreso, vince
     * sempre: serve quando il credito è stato rimborsato o compensato in F24,
     * cose che l'app non registra.
     *
     * 'credit_used' è la parte di quel credito usata fuori dalla liquidazione
     * nell'anno e scritta a mano (un rimborso, o una delega registrata senza
     * righe); 'credit_used_f24' è quella che le deleghe con le righe dei
     * tributi dicono da sole (codice 6099 a credito, anno del credito). Il
     * riporto automatico le toglie entrambe restando automatico. Su una cifra
     * scritta a mano non agiscono: chi la scrive ha già fatto il conto.
     *
     * @return array{periodicity: string, opening: float, opening_auto: bool, carried: float, credit_used: float, credit_used_f24: float, advance: float, pro_rata: float, cash: bool}
     */
    public function yearSettings(int $year): array
    {
        $key     = static fn (string $name): string => $name . '_c' . (int) active_company_id();
        $stored  = get_setting($key('vat_credit_' . $year), null);
        $auto    = $stored === null || trim((string) $stored) === '';
        $used    = max(0.0, (float) get_setting($key('vat_credit_used_' . $year), 0));
        $carried = $auto ? $this->carriedCredit($year - 1) : 0.0;
        $f24     = (new F24LineModel())->vatCreditCompensated($year - 1, $year);

        return [
            'periodicity' => get_setting($key('vat_periodicity'), '') === VatService::QUARTERLY
                ? VatService::QUARTERLY
                : VatService::MONTHLY,
            'opening'      => $auto ? max(0.0, round($carried - $used - $f24, 2)) : (float) $stored,
            'opening_auto' => $auto,
            'carried'      => $carried,
            'credit_used'  => $used,
            'credit_used_f24' => $f24,
            'advance'  => (float) get_setting($key('vat_advance_' . $year), 0),
            'pro_rata' => (float) get_setting($key('vat_prorata_' . $year), 100),
            'cash'     => (int) get_setting($key('vat_cash'), 0) === 1,
        ];
    }

    /**
     * Credito IVA con cui la liquidazione dell'anno chiude a dicembre, con le
     * impostazioni di quell'anno (quindi anche col suo riporto, che risale
     * anno per anno). Prima del primo anno con documenti vale zero: la catena
     * si ferma lì invece di risalire all'infinito.
     */
    public function carriedCredit(int $year): float
    {
        if (isset($this->carriedCache[$year])) {
            return $this->carriedCache[$year];
        }

        if ($year < $this->firstYear()) {
            return $this->carriedCache[$year] = 0.0;
        }

        $s       = $this->yearSettings($year);
        $periods = $this->settlement($year, $s['periodicity'], $s['opening'], $s['advance'], $s['pro_rata'], $s['cash']);
        $last    = $periods === [] ? [] : $periods[array_key_last($periods)];

        return $this->carriedCache[$year] = round((float) ($last['credit_carried'] ?? 0), 2);
    }

    /**
     * Primo anno con una fattura emessa o una spesa dell'azienda attiva. Senza
     * documenti è l'anno prossimo, così ogni riporto vale zero.
     */
    private function firstYear(): int
    {
        if ($this->firstYear !== null) {
            return $this->firstYear;
        }

        $db    = db_connect();
        $dates = [];

        $invoices = scope_builder_to_company(
            $db->table('ip_invoices')->selectMin('invoice_date_created', 'first')->where('invoice_status_id !=', 1),
            'ip_invoices'
        )->get()->getRowArray();
        $dates[] = $invoices['first'] ?? null;

        $expenses = scope_builder_to_company(
            $db->table('ip_expenses')->selectMin('expense_date', 'first'),
            'ip_expenses'
        )->get()->getRowArray();
        $dates[] = $expenses['first'] ?? null;

        $years = array_map(
            static fn ($d): int => (int) substr((string) $d, 0, 4),
            array_filter($dates, static fn ($d): bool => !empty($d))
        );

        return $this->firstYear = $years === [] ? (int) date('Y') + 1 : min($years);
    }

    /**
     * La posizione IVA dell'anno, quella della liquidazione: IVA a debito,
     * IVA detraibile (dopo quota di categoria e pro rata), quanto si versa
     * nell'anno e il credito che resta a dicembre. La Bacheca la mostra
     * invece di una differenza fra IVA delle vendite e IVA lorda delle spese,
     * che ignorava quota detraibile, pro rata, cassa, credito dall'anno prima
     * e acconto.
     *
     * Le componenti arrivano dai periodi di settle() (VatService::position):
     * credito dall'anno prima, acconto di dicembre e interessi trimestrali
     * compresi, così le righe della card tornano sempre col saldo.
     *
     * 'split' è l'IVA delle fatture in scissione dei pagamenti, fuori dal
     * debito perché la versa l'ente: si conta con la stessa regola di
     * regime(), non con una query a parte.
     *
     * 'net' è positivo se c'è da versare, negativo se resta un credito.
     *
     * @return array{year: int, opening: float, advance: float, interest: float, debit: float, credit: float, payable: float, credit_end: float, net: float, split: float, series: list<float>}
     */
    public function position(int $year): array
    {
        $s       = $this->yearSettings($year);
        $periods = $this->settlement($year, $s['periodicity'], $s['opening'], $s['advance'], $s['pro_rata'], $s['cash']);

        $series = [];

        foreach ($periods as $row) {
            $series[] = round((float) $row['debit'] - (float) $row['credit'], 2);
        }

        return ['year' => $year] + VatService::position($periods) + [
            'split'  => $this->splitVat($this->sales($year . '-01-01', $year . '-12-31')),
            'series' => $series,
        ];
    }

    /**
     * Acconto di dicembre suggerito per l'anno: l'88% del saldo di dicembre
     * dell'anno prima.
     *
     * La liquidazione dell'anno prima si calcola con le impostazioni di
     * quell'anno — periodicità e IVA per cassa comprese — non con quelle scelte
     * per l'anno in corso: l'acconto riguarda l'anno scorso e cambiare
     * periodicità a gennaio non deve riscriverlo.
     */
    public function suggestedAdvance(int $year): float
    {
        $s       = $this->yearSettings($year - 1);
        $periods = $this->settlement($year - 1, $s['periodicity'], $s['opening'], $s['advance'], $s['pro_rata'], $s['cash']);

        return VatService::suggestedAdvance($periods[array_key_last($periods)]);
    }

    /**
     * IVA delle vendite in scissione dei pagamenti.
     *
     * È la stessa classificazione di regime(), quindi è esattamente ciò che
     * settlement() lascia fuori dal debito. Prima la card la contava con una
     * query che conosceva solo i clienti PA o lo split sul cliente, non
     * l'esigibilità «S» della singola fattura: la riga «versata da enti»
     * poteva non corrispondere a ciò che la liquidazione aveva escluso.
     *
     * @param list<array<string, mixed>> $sales righe di sales()
     */
    public function splitVat(array $sales): float
    {
        $split = 0.0;

        foreach ($sales as $row) {
            if (($row['regime'] ?? '') === 'split') {
                $split += (float) ($row['tax'] ?? 0);
            }
        }

        return round($split, 2);
    }

    /**
     * Stima del pro rata definitivo dell'anno e del conguaglio rispetto alla
     * percentuale provvisoria. Non entra nella liquidazione: è un'informazione
     * per decidere cosa dichiarare. Le vendite arrivano dal registro; l'IVA
     * detraibile degli acquisti è quella al 100%, da cui il conguaglio.
     *
     * @return array{with_right: float, exempt: float, percent: ?int, provisional: float, deductible: float, adjustment: ?float}
     */
    public function proRataEstimate(int $year, float $provisional, bool $cash = false): array
    {
        $from = $year . '-01-01';
        $to   = $year . '-12-31';

        $withRight = 0.0;
        $exempt    = 0.0;

        foreach ($this->sales($from, $to) as $row) {
            // Le autofatture non sono operazioni attive dell'azienda.
            if (! empty($row['self'])) {
                continue;
            }

            $bucket = VatService::proRataBucket($row['rate'] ?? null, $row['natura'] ?? null);

            if ($bucket === 'right') {
                $withRight += (float) $row['taxable'];
            } elseif ($bucket === 'exempt') {
                $exempt += (float) $row['taxable'];
            }
        }

        $deductible = 0.0;
        $purchases  = $cash ? $this->cashPurchases($from, $to) : $this->purchases($from, $to);

        foreach ($purchases as $row) {
            $deductible += $cash ? (float) $row['tax'] : (float) $row['deductible'];
        }

        $percent = VatService::definitiveProRata($withRight, $exempt);

        return [
            'with_right'  => round($withRight, 2),
            'exempt'      => round($exempt, 2),
            'percent'     => $percent,
            'provisional' => $provisional,
            'deductible'  => round($deductible, 2),
            'adjustment'  => $percent === null ? null : VatService::proRataAdjustment($deductible, $provisional, $percent),
        ];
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

    /**
     * IVA a debito per cassa nel periodo. Le fatture in scissione dei
     * pagamenti restano fuori, le autofatture seguono la loro data.
     *
     * @return list<array{date: string, tax: float}>
     */
    private function cashSales(string $from, string $to): array
    {
        // Un incasso o la scadenza dell'anno possono riguardare fatture fino a
        // un anno più vecchie dell'inizio del periodo.
        $invoices = array_values(array_filter(
            $this->invoices()
                ->where('ip_invoices.invoice_date_created >=', date('Y-m-d', strtotime($from . ' -1 year')))
                ->where('ip_invoices.invoice_date_created <=', $to)
                ->get()->getResultArray(),
            fn(array $invoice): bool => $this->regime($invoice) !== 'split'
        ));

        $payments = [];
        $ids      = array_column($invoices, 'invoice_id');

        if ($ids !== []) {
            foreach (db_connect()->table('ip_payments')->whereIn('invoice_id', $ids)->get()->getResultArray() as $row) {
                $payments[(int) $row['invoice_id']][] = [
                    'date'   => substr((string) $row['payment_date'], 0, 10),
                    'amount' => (float) $row['payment_amount'],
                ];
            }
        }

        $entries = VatService::cashEntries(array_map(static fn(array $invoice): array => [
            'date'     => substr((string) $invoice['invoice_date_created'], 0, 10),
            'total'    => (float) $invoice['invoice_total'],
            'tax'      => (float) $invoice['invoice_item_tax_total'] + (float) $invoice['invoice_tax_total'],
            'payments' => $payments[(int) $invoice['invoice_id']] ?? [],
        ], $invoices));

        foreach ($this->selfInvoices($from, $to) as $doc) {
            $entries[] = ['date' => substr((string) $doc['doc_date'], 0, 10), 'tax' => (float) $doc['tax']];
        }

        return array_values(array_filter($entries, static fn(array $e): bool => $e['date'] >= $from && $e['date'] <= $to));
    }

    /** @return list<array{date: string, tax: float}> IVA detraibile per cassa */
    private function cashPurchases(string $from, string $to): array
    {
        $builder = db_connect()->table('ip_expenses')
            ->select('ip_expenses.*, ip_expense_categories.expense_category_vat_percent')
            ->join('ip_expense_categories', 'ip_expense_categories.expense_category_id = ip_expenses.expense_category_id', 'left')
            ->where('ip_expenses.expense_date >=', date('Y-m-d', strtotime($from . ' -1 year')))
            ->where('ip_expenses.expense_date <=', $to)
            ->where('NOT EXISTS (SELECT 1 FROM ip_self_invoices s WHERE s.expense_id = ip_expenses.expense_id)', null, false);

        $expenses = scope_builder_to_company($builder, 'ip_expenses')->get()->getResultArray();
        $payments = [];
        $ids      = array_column($expenses, 'expense_id');

        if ($ids !== []) {
            foreach (db_connect()->table('ip_expense_payments')->whereIn('expense_id', $ids)->get()->getResultArray() as $row) {
                $payments[(int) $row['expense_id']][] = [
                    'date'   => substr((string) $row['payment_date'], 0, 10),
                    'amount' => (float) $row['payment_amount'],
                ];
            }
        }

        $entries = VatService::cashEntries(array_map(static function (array $expense) use ($payments): array {
            $date    = substr((string) $expense['expense_date'], 0, 10);
            $percent = $expense['expense_category_vat_percent'] === null ? 100.0 : (float) $expense['expense_category_vat_percent'];
            $dated   = $payments[(int) $expense['expense_id']] ?? [];

            // Pagata prima che si registrassero le date: vale il documento.
            if ($dated === [] && (float) $expense['expense_paid'] != 0.0) {
                $dated = [['date' => $date, 'amount' => (float) $expense['expense_paid']]];
            }

            return [
                'date'     => $date,
                'total'    => (float) $expense['expense_total'],
                'tax'      => round((float) $expense['expense_tax'] * $percent / 100, 2),
                'payments' => $dated,
            ];
        }, $expenses));

        foreach ($this->selfInvoices($from, $to) as $doc) {
            $percent   = $doc['expense_category_vat_percent'] === null ? 100.0 : (float) $doc['expense_category_vat_percent'];
            $entries[] = ['date' => substr((string) $doc['doc_date'], 0, 10), 'tax' => round((float) $doc['tax'] * $percent / 100, 2)];
        }

        return array_values(array_filter($entries, static fn(array $e): bool => $e['date'] >= $from && $e['date'] <= $to));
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
    public function settlement(int $year, string $periodicity, float $openingCredit, float $advance = 0.0, float $proRata = 100.0, bool $cash = false): array
    {
        $from   = $year . '-01-01';
        $to     = $year . '-12-31';
        $totals = [];
        $add    = static function (string $date, string $side, float $amount) use (&$totals, $periodicity): void {
            $index = VatService::periodOf($date, $periodicity);

            $totals[$index][$side] = ($totals[$index][$side] ?? 0.0) + $amount;
        };

        if ($cash) {
            foreach ($this->cashSales($from, $to) as $row) {
                $add($row['date'], 'debit', $row['tax']);
            }

            foreach ($this->cashPurchases($from, $to) as $row) {
                $add($row['date'], 'credit', $row['tax'] * $proRata / 100);
            }

            return VatService::settle($year, $periodicity, $totals, $openingCredit, $advance);
        }

        foreach ($this->sales($from, $to) as $row) {
            if ($row['regime'] === 'ordinaria') {
                $add($row['date'], 'debit', $row['tax']);
            }
        }

        foreach ($this->deferredCollected($from, $to) as $row) {
            $add($row['date'], 'debit', $row['tax']);
        }

        foreach ($this->purchases($from, $to) as $row) {
            // Pro rata: la parte detraibile si riduce della percentuale
            // dell'anno (provvisoria, il conguaglio resta al commercialista).
            $add($row['date'], 'credit', $row['deductible'] * $proRata / 100);
        }

        return VatService::settle($year, $periodicity, $totals, $openingCredit, $advance);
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

    /**
     * Regime IVA della fattura. La regola sta in VatService::regime(), perché è
     * la stessa che classifica lo split nella card della Bacheca.
     */
    private function regime(array $invoice): string
    {
        return VatService::regime(
            (string) ($invoice['invoice_vat_exigibility'] ?? ''),
            (string) ($invoice['client_split_payment'] ?? ''),
            (string) ($invoice['client_type'] ?? '')
        );
    }
}
