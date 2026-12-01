<?php

namespace App\Controllers;

use App\Models\CompanyModel;
use App\Models\ExpenseModel;
use App\Models\SelfInvoiceModel;
use App\Models\SupplierModel;
use App\Services\SelfInvoiceXmlService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Autofattura di una spesa in inversione contabile: si compila, si scarica
 * l'XML, si trasmette allo SdI (portale dell'Agenzia o intermediario) e si
 * segna la data di invio.
 */
class SelfInvoices extends BaseController
{
    private const FIELDS = [
        'doc_type', 'doc_date', 'original_number', 'original_date', 'supplier_name', 'supplier_vat',
        'supplier_country', 'supplier_address', 'supplier_zip', 'supplier_city', 'supplier_state',
        'description', 'taxable', 'tax_rate', 'natura',
    ];

    public function form(int $expenseId)
    {
        $expense = (new ExpenseModel())->findScoped($expenseId);

        if (!$expense) {
            throw PageNotFoundException::forPageNotFound();
        }

        $model    = new SelfInvoiceModel();
        $existing = $model->forExpense($expenseId);
        $request  = service('request');
        $errors   = [];
        $values   = $existing ?? $this->defaults($expense);

        if ($request->getMethod() === 'POST') {
            if ($existing && $existing['sent_date']) {
                session()->setFlashdata('alert_error', trans('self_invoice_sent_locked', '', 'L\'autofattura risulta inviata: non si modifica.'));

                return redirect()->to('/self_invoices/form/' . $expenseId);
            }

            $data = [];

            foreach (self::FIELDS as $field) {
                $data[$field] = trim((string) $request->getPost($field));
            }

            $data['doc_date']         = (string) date_to_mysql($data['doc_date']);
            $data['original_date']    = (string) date_to_mysql($data['original_date']);
            $data['supplier_country'] = strtoupper($data['supplier_country']);
            $data['supplier_state']   = strtoupper($data['supplier_state']);
            $data['taxable']          = (string) standardize_amount($data['taxable']);
            $data['tax_rate']         = str_replace(',', '.', $data['tax_rate']);
            $values                   = $data;

            if ($model->validate($data)) {
                $rate             = (float) $data['tax_rate'];
                $data['tax']      = number_format(round((float) $data['taxable'] * $rate / 100, 2), 2, '.', '');
                // La Natura serve solo quando non c'è imposta.
                $data['natura']   = $rate > 0 ? null : ($data['natura'] ?: null);

                if ($rate == 0 && $data['natura'] === null) {
                    $errors['natura'] = trans('self_invoice_needs_natura', '', 'Con aliquota zero indica la Natura.');
                } else {
                    if ($existing) {
                        $model->update($existing['self_invoice_id'], $data);
                    } else {
                        $companyId = (int) $expense['company_id'];
                        $year      = (int) substr($data['doc_date'], 0, 4);
                        $model->insert($data + [
                            'company_id'      => $companyId,
                            'expense_id'      => $expenseId,
                            'sequence_year'   => $year,
                            'sequence_number' => $model->nextSequence($companyId, $year),
                        ]);
                    }

                    session()->setFlashdata('alert_success', trans('self_invoice_saved', '', 'Autofattura salvata.'));

                    return redirect()->to('/self_invoices/form/' . $expenseId);
                }
            } else {
                $errors = $model->errors();
            }
        }

        return view('self_invoices/form', [
            'expense'  => $expense,
            'existing' => $existing,
            'values'   => $values,
            'errors'   => $errors,
        ]);
    }

    public function xml(int $expenseId)
    {
        $doc     = $this->existing($expenseId);
        $company = (new CompanyModel())->find((int) $doc['company_id']) ?: [];
        $result  = (new SelfInvoiceXmlService())->build($company, $doc);
        $check   = (new \App\Libraries\FatturaXml())->validate($result['xml']);

        // Un file che lo SdI scarterebbe non si consegna: si dice cosa manca.
        if (!$check['valid']) {
            session()->setFlashdata('alert_error', implode(' ', array_slice($check['errors'], 0, 4)));

            return redirect()->to('/self_invoices/form/' . $expenseId);
        }

        return $this->response
            ->setContentType('application/xml; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $result['filename'] . '"')
            ->setBody($result['xml']);
    }

    /** Segna (o toglie) la data di trasmissione, fatta fuori dall'app. */
    public function sent(int $expenseId)
    {
        $this->requirePost();
        $doc = $this->existing($expenseId);

        (new SelfInvoiceModel())->update($doc['self_invoice_id'], [
            'sent_date' => $doc['sent_date'] ? null : date('Y-m-d'),
        ]);

        return redirect()->to('/self_invoices/form/' . $expenseId);
    }

    public function delete(int $expenseId)
    {
        $this->requirePost();
        $doc = $this->existing($expenseId);

        if ($doc['sent_date']) {
            session()->setFlashdata('alert_error', trans('self_invoice_sent_locked', '', 'L\'autofattura risulta inviata: non si modifica.'));

            return redirect()->to('/self_invoices/form/' . $expenseId);
        }

        (new SelfInvoiceModel())->delete($doc['self_invoice_id']);
        session()->setFlashdata('alert_success', trans('self_invoice_deleted', '', 'Autofattura eliminata.'));

        return redirect()->to('/expenses/form/' . $expenseId);
    }

    private function requirePost(): void
    {
        if (service('request')->getMethod() !== 'POST') {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    private function existing(int $expenseId): array
    {
        $doc = (new SelfInvoiceModel())->forExpense($expenseId);

        if (!$doc) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $doc;
    }

    /** Valori di partenza ricavati dalla spesa e dall'anagrafica fornitore. */
    private function defaults(array $expense): array
    {
        $supplier = !empty($expense['supplier_id'])
            ? ((new SupplierModel())->findScoped((int) $expense['supplier_id']) ?: [])
            : [];

        $vat     = (string) ($supplier['supplier_vat_id'] ?? $expense['supplier_vat'] ?? '');
        $country = strtoupper(trim((string) ($supplier['supplier_country'] ?? '')));

        // Senza paese in anagrafica lo suggerisce il prefisso della partita IVA.
        if (strlen($country) !== 2) {
            $country = preg_match('/^([A-Za-z]{2})/', $vat, $m) ? strtoupper($m[1]) : '';
        }

        $date = substr((string) $expense['expense_date'], 0, 10);

        return [
            'doc_type'         => $country === 'IT' ? 'TD16' : 'TD17',
            'doc_date'         => $date,
            'original_number'  => mb_substr((string) $expense['expense_number'], 0, 20),
            'original_date'    => $date,
            'supplier_name'    => mb_substr((string) $expense['supplier_name'], 0, 80),
            'supplier_vat'     => $vat,
            'supplier_country' => $country,
            'supplier_address' => (string) ($supplier['supplier_address_1'] ?? ''),
            'supplier_zip'     => (string) ($supplier['supplier_zip'] ?? ''),
            'supplier_city'    => (string) ($supplier['supplier_city'] ?? ''),
            'supplier_state'   => $country === 'IT' ? (string) ($supplier['supplier_state'] ?? '') : '',
            'description'      => (string) ($expense['expense_note'] ?? ''),
            'taxable'          => (string) $expense['expense_amount'],
            'tax_rate'         => '22',
            'natura'           => '',
        ];
    }
}
