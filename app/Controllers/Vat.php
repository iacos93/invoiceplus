<?php

namespace App\Controllers;

use App\Libraries\CsvWriter;
use App\Libraries\VatReport;
use App\Models\F24Model;
use App\Models\SettingModel;
use App\Services\LipeXmlService;
use App\Services\VatService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Registri IVA e liquidazione periodica dell'azienda attiva.
 */
class Vat extends BaseController
{
    public function index()
    {
        $year   = $this->year();
        $report = new VatReport();

        // Le stesse impostazioni che legge la card IVA della Bacheca.
        $settings    = $report->yearSettings($year);
        $periodicity = $settings['periodicity'];
        $opening     = $settings['opening'];
        $proRata     = $settings['pro_rata'];
        $advance     = $settings['advance'];
        $cash        = $settings['cash'];
        $periods     = $report->settlement($year, $periodicity, $opening, $advance, $proRata, $cash);

        // Acconto suggerito dall'anno precedente, con i parametri di quell'anno.
        $suggested = $report->suggestedAdvance($year);

        // IVA in scissione dei pagamenti: la versa l'ente, quindi non è debito
        // del venditore e la liquidazione non la conta. Si mostra sotto la
        // tabella, con la stessa classificazione della card IVA in Bacheca.
        $split = $report->splitVat($report->sales($year . '-01-01', $year . '-12-31'));
        $f24     = array_column(
            (new F24Model())->scopeToCompany()->whereIn('f24_period', array_merge(array_column($periods, 'label'), ['Acconto IVA ' . $year]))->findAll(),
            null,
            'f24_period'
        );

        return view('vat/index', [
            'f24'         => $f24,
            'pro_rata'    => $proRata,
            'pro_rata_estimate' => $report->proRataEstimate($year, $proRata, $cash),
            'advance'     => $advance,
            'suggested'   => $suggested,
            'cash'        => $cash,
            'declarant'   => (string) get_setting($this->key('vat_declarant'), ''),
            'role'        => (int) get_setting($this->key('vat_declarant_role'), 1),
            'year'        => $year,
            'periodicity' => $periodicity,
            'opening'     => $opening,
            'opening_auto' => $settings['opening_auto'],
            'carried_credit' => $settings['carried'],
            'credit_used' => $settings['credit_used'],
            'credit_used_f24' => $settings['credit_used_f24'],
            'periods'     => $periods,
            'vat_split'   => $split,
            'forfettario' => (active_company()['company_form'] ?? '') === 'forfettario',
        ]);
    }

    /**
     * XML della comunicazione delle liquidazioni (LIPE) di un trimestre, con
     * gli stessi parametri della pagina.
     */
    public function lipe(int $quarter)
    {
        $company = active_company() ?: [];

        if ($quarter < 1 || $quarter > 4 || ($company['company_form'] ?? '') === 'forfettario') {
            throw PageNotFoundException::forPageNotFound();
        }

        $year   = $this->year();
        $report = new VatReport();

        // Le stesse impostazioni della pagina: un'unica lettura, così LIPE e
        // liquidazione non possono partire da parametri diversi.
        $settings    = $report->yearSettings($year);
        $periodicity = $settings['periodicity'];
        $periods     = $report->settlement(
            $year,
            $periodicity,
            $settings['opening'],
            $settings['advance'],
            $settings['pro_rata'],
            $settings['cash']
        );
        $taxable = [];

        foreach (VatService::periods($year, $periodicity) as $period) {
            // Le autofatture non sono operazioni attive: il loro imponibile
            // sta già fra gli acquisti.
            $sales = array_filter($report->sales($period['from'], $period['to']), static fn(array $row): bool => empty($row['self']));

            $taxable[$period['index']] = [
                'active'  => round(array_sum(array_column($sales, 'taxable')), 2),
                'passive' => round(array_sum(array_column($report->purchases($period['from'], $period['to']), 'taxable')), 2),
            ];
        }

        $vatId  = self::code((string) ($company['company_vat_id'] ?? ''));
        $header = [
            'tax_code'  => self::code((string) ($company['company_tax_code'] ?? '')) ?: $vatId,
            'vat_id'    => $vatId,
            'year'      => $year,
            'declarant' => (string) get_setting($this->key('vat_declarant'), ''),
            'role'      => (string) get_setting($this->key('vat_declarant_role'), '1'),
        ];

        $back = redirect()->to('/vat?year=' . $year);

        // Una società ha un codice fiscale numerico e vuole chi la rappresenta.
        if (ctype_digit($header['tax_code']) && $header['declarant'] === '') {
            session()->setFlashdata('alert_error', trans('lipe_needs_declarant', '', 'Per una società indica il codice fiscale del dichiarante nelle impostazioni IVA.'));

            return $back;
        }

        $service = new LipeXmlService();
        $xml     = $service->build($header, $quarter, LipeXmlService::modules($periods, $taxable, $quarter, $periodicity));
        $errors  = $service->validate($xml);

        if ($errors !== []) {
            session()->setFlashdata('alert_error', trans('lipe_invalid', '', 'Il file non supera lo schema ufficiale: controlla partita IVA e codici fiscali.') . ' ' . implode(' ', array_slice($errors, 0, 2)));

            return $back;
        }

        return $this->response
            ->setContentType('application/xml; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . LipeXmlService::filename($header['tax_code'], $year, $quarter) . '"')
            ->setBody($xml);
    }

    /** Partita IVA o codice fiscale senza prefisso del paese né spazi. */
    private static function code(string $value): string
    {
        $value = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '');

        return preg_match('/^IT(\d{11})$/', $value, $match) ? $match[1] : $value;
    }

    /** Salva periodicità e credito iniziale: sono dell'azienda e dell'anno. */
    public function save()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $year   = $this->year((int) $request->getPost('year'));
        // Vuoto vuol dire «riporta da solo il credito di fine anno precedente»
        // (VatReport::yearSettings): si salva vuoto, non zero, perché uno zero
        // scritto è una scelta (credito rimborsato o già compensato).
        $credit = trim((string) $request->getPost('opening_credit'));
        $credit = $credit === '' ? '' : max(0.0, (float) standardize_amount($credit));

        $settings = new SettingModel();
        $settings->setSetting(
            $this->key('vat_periodicity'),
            $request->getPost('periodicity') === VatService::QUARTERLY ? VatService::QUARTERLY : VatService::MONTHLY
        );
        $settings->setSetting($this->key('vat_credit_' . $year), $credit);

        $used = trim((string) $request->getPost('credit_used'));
        $settings->setSetting($this->key('vat_credit_used_' . $year), $used === '' ? 0 : max(0.0, (float) standardize_amount($used)));

        $advance = trim((string) $request->getPost('advance'));
        $settings->setSetting($this->key('vat_advance_' . $year), $advance === '' ? 0 : max(0.0, (float) standardize_amount($advance)));

        $proRata = trim((string) $request->getPost('pro_rata'));
        $proRata = $proRata === '' ? 100.0 : (float) str_replace(',', '.', $proRata);
        $settings->setSetting($this->key('vat_prorata_' . $year), min(100.0, max(0.0, $proRata)));

        $settings->setSetting($this->key('vat_cash'), $request->getPost('cash') ? 1 : 0);
        $settings->setSetting($this->key('vat_declarant'), self::code((string) $request->getPost('declarant')));
        $role = (int) $request->getPost('declarant_role');
        $settings->setSetting($this->key('vat_declarant_role'), $role >= 1 && $role <= 15 && $role !== 10 ? $role : 1);

        session()->setFlashdata('alert_success', trans('vat_settings_saved', '', 'Impostazioni IVA salvate'));

        return redirect()->to('/vat?year=' . $year);
    }

    /** Registro di un periodo: vendite o acquisti, a video o in CSV. */
    public function register(string $side)
    {
        if (!in_array($side, ['sales', 'purchases'], true)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $year        = $this->year();
        $periodicity = $this->periodicity();
        $periods     = VatService::periods($year, $periodicity);
        $index       = (int) service('request')->getGet('period');
        $period      = $periods[$index - 1] ?? null;
        $from        = $period['from'] ?? $year . '-01-01';
        $to          = $period['to'] ?? $year . '-12-31';
        $report      = new VatReport();
        $rows        = $side === 'sales' ? $report->sales($from, $to) : $report->purchases($from, $to);

        if (service('request')->getGet('format') === 'csv') {
            return $this->csv($side, $rows, $from, $to);
        }

        return view('vat/register', [
            'side'        => $side,
            'year'        => $year,
            'periodicity' => $periodicity,
            'periods'     => $periods,
            'index'       => $period ? $index : 0,
            'rows'        => $rows,
        ]);
    }

    private function csv(string $side, array $rows, string $from, string $to)
    {
        $headers = [
            trans('date', '', 'Data'), trans('number', '', 'Numero'),
            $side === 'sales' ? trans('client', '', 'Cliente') : trans('supplier', '', 'Fornitore'),
            trans('vat_id', '', 'Partita IVA'),
        ];
        $headers = array_merge($headers, $side === 'sales'
            ? [trans('vat_rate', '', 'Aliquota'), trans('vat_nature', '', 'Natura'), trans('taxable', '', 'Imponibile'), trans('vat', '', 'IVA'), trans('vat_regime', '', 'Esigibilità')]
            : [trans('taxable', '', 'Imponibile'), trans('vat', '', 'IVA'), trans('vat_percent_deductible', '', '% detraibile'), trans('vat_deductible', '', 'IVA detraibile')]);

        $money = static fn(float $value): string => number_format($value, 2, ',', '');
        $lines = [];

        foreach ($rows as $row) {
            $head    = [date_from_mysql($row['date']), $row['number'], $row['party'], $row['vat_id']];
            $lines[] = array_merge($head, $side === 'sales'
                ? [$row['rate'] === null ? '' : $money($row['rate']), (string) $row['natura'], $money($row['taxable']), $money($row['tax']), $row['regime']]
                : [$money($row['taxable']), $money($row['tax']), $money($row['percent']), $money($row['deductible'])]);
        }

        $name = ($side === 'sales' ? 'registro_vendite' : 'registro_acquisti') . "_{$from}_{$to}.csv";

        return $this->response
            ->setContentType('text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody(CsvWriter::toString($headers, $lines));
    }

    private function year(int $requested = 0): int
    {
        $requested = $requested ?: (int) service('request')->getGet('year');

        return $requested >= 2000 && $requested <= 2100 ? $requested : (selected_year() ?: (int) date('Y'));
    }

    private function periodicity(): string
    {
        return get_setting($this->key('vat_periodicity'), '') === VatService::QUARTERLY
            ? VatService::QUARTERLY
            : VatService::MONTHLY;
    }

    /** Chiave di impostazione propria dell'azienda attiva. */
    private function key(string $name): string
    {
        return $name . '_c' . (int) active_company_id();
    }
}
