<?php

namespace App\Controllers;

use App\Libraries\SepaCreditTransfer;
use App\Models\BankAccountModel;
use App\Models\CompanyModel;
use App\Models\ExpenseModel;

/**
 * Bonifici ai fornitori: si scelgono le spese da pagare e si scarica la
 * distinta da caricare nell'home banking.
 */
class Sepa extends BaseController
{
    public function index()
    {
        return view('sepa/index', [
            'expenses' => $this->payable(),
            'accounts' => $this->accounts(),
        ]);
    }

    public function generate()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $fail = static function (string $message) {
            session()->setFlashdata('alert_error', $message);

            return redirect()->to('/sepa');
        };

        $ids     = array_map('intval', (array) $request->getPost('expense_ids'));
        $account = array_column($this->accounts(), null, 'bank_account_id')[(int) $request->getPost('bank_account_id')] ?? null;
        $date    = (string) date_to_mysql((string) $request->getPost('execution_date'));

        if (!$account) {
            return $fail(trans('sepa_bad_account', '', 'Scegli il conto di addebito: serve un IBAN valido.'));
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')) {
            return $fail(trans('sepa_bad_date', '', 'La data di esecuzione non può essere passata.'));
        }

        // Si riparte dall'elenco ammesso, non dagli id ricevuti.
        $selected = array_values(array_filter(
            $this->payable(),
            static fn(array $e): bool => $e['iban_ok'] && in_array((int) $e['expense_id'], $ids, true)
        ));

        if ($selected === []) {
            return $fail(trans('sepa_nothing', '', 'Nessuna spesa selezionata fra quelle pagabili.'));
        }

        $company   = (new CompanyModel())->find(active_company_id()) ?: [];
        $reference = 'SCT' . date('YmdHis') . '-' . active_company_id();

        $xml = (new SepaCreditTransfer())->build(
            [
                'name' => (string) ($account['bank_account_holder'] ?: ($company['company_name'] ?? '')),
                'iban' => BankAccountModel::cleanIban($account['bank_account_iban']),
                'bic'  => $account['bank_account_bic'] ?? null,
            ],
            array_map(static fn(array $e): array => [
                'id'        => (int) $e['expense_id'],
                'name'      => (string) $e['supplier_name'],
                'iban'      => $e['iban'],
                'amount'    => $e['residual'],
                'reference' => trim('Fattura ' . $e['expense_number'] . ' del ' . date_from_mysql(substr((string) $e['expense_date'], 0, 10))),
            ], $selected),
            $date,
            $reference
        );

        $model = new ExpenseModel();

        foreach ($selected as $expense) {
            $model->update((int) $expense['expense_id'], [
                'sepa_flow_ref'  => $reference,
                'sepa_flow_date' => date('Y-m-d'),
            ]);
        }

        return $this->response
            ->setContentType('application/xml; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $reference . '.xml"')
            ->setBody($xml);
    }

    /** Toglie una spesa dalla distinta, se il file non è stato usato. */
    public function release(int $expenseId)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $model = new ExpenseModel();

        if (!$model->findScoped($expenseId)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $model->update($expenseId, ['sepa_flow_ref' => null, 'sepa_flow_date' => null]);

        return redirect()->to('/sepa');
    }

    private function accounts(): array
    {
        return array_values(array_filter(
            (new BankAccountModel())->scopeToCompany()->orderBy('bank_account_name', 'ASC')->findAll(),
            static fn(array $a): bool => SepaCreditTransfer::validIban(BankAccountModel::cleanIban($a['bank_account_iban']))
        ));
    }

    /**
     * Spese con un residuo da pagare, con l'IBAN del fornitore in anagrafica.
     * Le note di credito (residuo negativo) restano fuori.
     */
    private function payable(): array
    {
        $builder = db_connect()->table('ip_expenses')
            ->select('ip_expenses.*, ip_suppliers.supplier_iban')
            ->join('ip_suppliers', 'ip_suppliers.supplier_id = ip_expenses.supplier_id', 'left')
            ->where('ip_expenses.expense_total > ip_expenses.expense_paid', null, false)
            ->orderBy('ip_expenses.expense_date', 'ASC')
            ->orderBy('ip_expenses.expense_id', 'ASC');

        return array_map(static function (array $expense): array {
            $iban = BankAccountModel::cleanIban($expense['supplier_iban'] ?? '');

            return $expense + [
                'iban'     => $iban,
                'iban_ok'  => SepaCreditTransfer::validIban($iban) && empty($expense['sepa_flow_ref']),
                'residual' => round((float) $expense['expense_total'] - (float) $expense['expense_paid'], 2),
            ];
        }, scope_builder_to_company($builder, 'ip_expenses')->get()->getResultArray());
    }
}
