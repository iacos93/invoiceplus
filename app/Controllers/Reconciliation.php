<?php

namespace App\Controllers;

use App\Libraries\BankReconciler;
use App\Libraries\StatementImporter;
use App\Libraries\UploadGuard;
use App\Models\BankAccountModel;
use App\Models\BankRuleModel;
use App\Models\BankTransactionLinkModel;
use App\Models\BankTransactionModel;
use App\Models\ExpenseModel;
use App\Models\InvoiceModel;
use App\Services\ReconciliationService;

/**
 * Reconciliation controller — movimenti bancari e loro abbinamento.
 *
 * I movimenti entrano solo dall'import dell'estratto conto (CSV, CAMT.053 o
 * CBI), che funziona con qualunque banca senza accordi. Le colonne sync_* di
 * ip_bank_accounts preparano un collegamento PSD2 che non è stato realizzato:
 * finché non c'è, la pagina non deve farlo intendere.
 *
 * L'abbinamento propone e decide da solo soltanto quando i segnali forti
 * concordano senza alternative (BankReconciler::autoTargetsFor()), segnando
 * il movimento come automatico: assegnare un incasso alla fattura sbagliata
 * la fa risultare pagata quando non lo è, ed è un errore che si scopre tardi.
 * Le scritture stanno in ReconciliationService.
 */
class Reconciliation extends BaseController
{
    protected BankTransactionModel $transactionModel;

    public function __construct()
    {
        $this->transactionModel = new BankTransactionModel();
    }

    public function index()
    {
        $request = service('request');

        $state = BankTransactionModel::stateFromQuery($request->getGet('state'));
        $year  = selected_year();

        $summary     = $this->transactionModel->getSummary($state, $year);
        $transactions = $this->transactionModel->getAll(
            $state, $year, list_per_page(), list_page('ip_bank_transactions'));
        $reconciler = new BankReconciler();

        // I candidati si calcolano solo per i movimenti da abbinare: su quelli
        // già chiusi sarebbe lavoro sprecato.
        foreach ($transactions as &$transaction) {
            $transaction['candidates'] = !db_bool($transaction['is_reconciled'])
                ? $reconciler->candidatesFor($transaction)
                : [];

            // Valore del campo target: "tipo:id", oppure gli obiettivi di una
            // combinazione separati da virgola.
            foreach ($transaction['candidates'] as &$candidate) {
                $candidate['target'] = $candidate['type'] === 'multi'
                    ? implode(',', $candidate['targets'])
                    : $candidate['type'] . ':' . $candidate['id'];
            }
            unset($candidate);

            // Senza candidati, un incasso che cita una fattura anteriore
            // all'archivio non è un abbinamento mancato: la fattura sta nel
            // gestionale precedente, e la riga lo dice (vedi la vista).
            $transaction['prior_invoice_date'] = $transaction['candidates'] === [] && !db_bool($transaction['is_reconciled'])
                ? $reconciler->priorInvoiceDate($transaction)
                : null;
        }
        unset($transaction);

        return view('reconciliation/index', [
            'transactions' => $transactions,
            'summary'      => $summary,
            'pager'        => $this->transactionModel->pager,
            'links'        => (new BankTransactionLinkModel())->mapForTransactions(
                array_map('intval', array_column($transactions, 'transaction_id'))),
            'rules'        => (new BankRuleModel())->getAllOrdered(),
            'categories'   => (new \App\Models\ExpenseCategoryModel())->getAllOrdered(),
            'state'        => $state,
            'accounts'     => (new BankAccountModel())->getAllOrdered(),
        ]);
    }

    /* -------------------------------------------------- scelta manuale */

    /**
     * Documenti esistenti da abbinare a mano: la riga del movimento propone
     * solo i candidati del punteggio, ma una causale può citare un documento
     * che il punteggio non riconosce (numeri brevi, ragioni sociali diverse).
     * Ricerca di sola lettura, sempre nell'azienda attiva.
     */
    public function documents()
    {
        $request   = service('request');
        $q         = trim((string) $request->getGet('q'));
        $rawAmount = trim((string) $request->getGet('amount'));
        $amount    = $rawAmount !== '' && is_numeric($rawAmount) ? abs((float) $rawAmount) : null;

        if (mb_strlen($q) < 2 && $amount === null) {
            return $this->response->setJSON([]);
        }

        $type     = (string) $request->getGet('type');
        $outflow  = $request->getGet('direction') === 'out';
        $perTesto = [];
        $perImporto = [];
        $visti    = [];

        $add = static function (array &$text, array &$value, array &$seen, array $entry): void {
            $key = $entry['type'] . ':' . $entry['id'];

            if (isset($seen[$key])) {
                return;
            }

            $seen[$key] = true;

            if ($entry['reason'] === 'testo') {
                $text[] = $entry;
            } else {
                $value[] = $entry;
            }
        };

        $amountRange = static function (float $amount, int $sign): array {
            $first = ($amount - 0.02) * $sign;
            $last  = ($amount + 0.02) * $sign;

            return [
                number_format(min($first, $last), 2, '.', ''),
                number_format(max($first, $last), 2, '.', ''),
            ];
        };

        if ($type !== 'expense') {
            $invoiceSign = $outflow ? -1 : 1;
            $query = (new InvoiceModel())
                ->select('ip_invoices.invoice_id, ip_invoices.invoice_number, ip_clients.client_name, ip_invoice_amounts.invoice_total, ip_invoice_amounts.invoice_balance')
                ->join('ip_clients', 'ip_clients.client_id = ip_invoices.client_id', 'left')
                ->join('ip_invoice_amounts', 'ip_invoice_amounts.invoice_id = ip_invoices.invoice_id', 'left')
                ->where('ip_invoices.invoice_status_id <>', 1)
                ->where('ip_invoice_amounts.invoice_total ' . ($invoiceSign > 0 ? '>' : '<'), 0)
                ->scopeToCompany();

            if (mb_strlen($q) >= 2 || $amount !== null) {
                $query->groupStart();

                if (mb_strlen($q) >= 2) {
                    $query->like('ip_invoices.invoice_number', $q)
                        ->orLike('ip_clients.client_name', $q);
                }

                if ($amount !== null) {
                    [$lo, $hi] = $amountRange($amount, $invoiceSign);
                    if (mb_strlen($q) >= 2) {
                        $query->orGroupStart();
                    }
                    $query->where('ip_invoice_amounts.invoice_total BETWEEN ' . $lo . ' AND ' . $hi, null, false)
                        ->orWhere('ip_invoice_amounts.invoice_balance BETWEEN ' . $lo . ' AND ' . $hi, null, false);
                    if (mb_strlen($q) >= 2) {
                        $query->groupEnd();
                    }
                }

                $query->groupEnd();
            }

            foreach ($query->orderBy('ip_invoices.invoice_id', 'DESC')->limit(100)->findAll() as $invoice) {
                $total   = (float) ($invoice['invoice_total'] ?? 0);
                $open    = (float) ($invoice['invoice_balance'] ?? 0);
                $byText  = mb_strlen($q) >= 2 && (stripos((string) $invoice['invoice_number'], $q) !== false
                    || stripos((string) ($invoice['client_name'] ?? ''), $q) !== false);
                $byValue = $amount !== null && (abs(abs($total) - $amount) <= 0.02 || abs(abs($open) - $amount) <= 0.02);

                if (!$byText && !$byValue) {
                    continue;
                }

                $add($perTesto, $perImporto, $visti, [
                    'type'   => 'invoice',
                    'id'     => (int) $invoice['invoice_id'],
                    'label'  => trim('Fattura ' . ($invoice['invoice_number'] ?: '#' . $invoice['invoice_id'])
                        . ($invoice['client_name'] ? ' · ' . $invoice['client_name'] : '')),
                    'amount' => $total,
                    'open'   => $open,
                    'reason' => $byText ? 'testo' : 'importo',
                ]);
            }
        }

        if ($type !== 'invoice') {
            $expenseSign = $outflow ? 1 : -1;
            $query = (new ExpenseModel())
                ->where('expense_total ' . ($expenseSign > 0 ? '>' : '<'), 0)
                ->scopeToCompany();

            if (mb_strlen($q) >= 2 || $amount !== null) {
                $query->groupStart();

                if (mb_strlen($q) >= 2) {
                    $query->like('expense_number', $q)->orLike('supplier_name', $q);
                }

                if ($amount !== null) {
                    [$lo, $hi] = $amountRange($amount, $expenseSign);
                    if (mb_strlen($q) >= 2) {
                        $query->orGroupStart();
                    }
                    $query->where('expense_total BETWEEN ' . $lo . ' AND ' . $hi, null, false)
                        ->orWhere('(expense_total - expense_paid) BETWEEN ' . $lo . ' AND ' . $hi, null, false);
                    if (mb_strlen($q) >= 2) {
                        $query->groupEnd();
                    }
                }

                $query->groupEnd();
            }

            foreach ($query->orderBy('expense_id', 'DESC')->limit(100)->findAll() as $expense) {
                $total   = (float) ($expense['expense_total'] ?? 0);
                $open    = round($total - (float) $expense['expense_paid'], 2);
                $byText  = mb_strlen($q) >= 2 && (stripos((string) $expense['expense_number'], $q) !== false
                    || stripos((string) ($expense['supplier_name'] ?? ''), $q) !== false);
                $byValue = $amount !== null && (abs(abs($total) - $amount) <= 0.02 || abs(abs($open) - $amount) <= 0.02);

                if (!$byText && !$byValue) {
                    continue;
                }

                $add($perTesto, $perImporto, $visti, [
                    'type'   => 'expense',
                    'id'     => (int) $expense['expense_id'],
                    'label'  => trim('Spesa ' . ($expense['expense_number'] ?: '#' . $expense['expense_id'])
                        . ($expense['supplier_name'] ? ' · ' . $expense['supplier_name'] : '')),
                    'amount' => $total,
                    'open'   => $open,
                    'reason' => $byText ? 'testo' : 'importo',
                ]);
            }
        }

        $trovati = (new \App\Services\DocumentPicker())
            ->prepare(array_merge($perTesto, $perImporto), $amount, $outflow);

        return $this->response->setJSON(array_slice($trovati, 0, 24));
    }

    /* ------------------------------------------------------ import file */

    public function import()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $file      = $request->getFile('statement');
        $accountId = (int) $request->getPost('bank_account_id') ?: null;

        if (!$file || !$file->isValid()) {
            session()->setFlashdata('alert_error', 'Nessun file valido selezionato.');

            return redirect()->to('/reconciliation');
        }

        // Il tipo si sceglie dall'estensione, ma il MIME si legge dal
        // contenuto. Il file viene letto per intero subito dopo, quindi va
        // fermato prima.
        $extension = strtolower(pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        $kind      = $extension === 'xml' ? UploadGuard::KIND_XML : UploadGuard::KIND_STATEMENT;
        $reason    = UploadGuard::checkUploadedFile($file, $kind);

        if ($reason !== null) {
            session()->setFlashdata('alert_error', 'Estratto conto non valido: ' . $reason);

            return redirect()->to('/reconciliation');
        }

        $movements = (new StatementImporter())->parse($file->getTempName(), $file->getClientName());

        if (!$movements) {
            session()->setFlashdata('alert_error',
                'Nessun movimento riconosciuto. Sono supportati CSV ed Excel (.xlsx) con intestazione (Data, Descrizione, Importo oppure Entrate/Uscite), CAMT.053 e la rendicontazione CBI (RH).');

            return redirect()->to('/reconciliation');
        }

        $result = (new ReconciliationService())->import($movements, $accountId, (bool) $request->getPost('auto_match'));

        if ($result === null) {
            session()->setFlashdata('alert_error', $this->saveFailedMessage());

            return redirect()->to('/reconciliation');
        }

        session()->setFlashdata($result['auto_failed'] || $result['lookalikes'] !== [] ? 'alert_warning' : ($result['imported'] ? 'alert_success' : 'alert_info'),
            self::importMessage($result));

        return redirect()->to('/reconciliation');
    }

    /**
     * Quello che l'import ha fatto, compreso quello che non è riuscito: un
     * abbinamento automatico fallito lascia il movimento da abbinare e va
     * detto, non taciuto dietro un messaggio verde.
     *
     * @param array{imported: int, skipped: int, classified: int, auto: int, auto_failed: int, lookalikes: list<array{date: string, amount: float, description: string, existing: string}>} $result
     */
    private static function importMessage(array $result): string
    {
        $message = $result['imported'] === 1 ? '1 movimento importato' : $result['imported'] . ' movimenti importati';

        if ($result['skipped']) {
            $message .= ', ' . $result['skipped'] . ' già presenti (saltati)';
        }
        if ($result['auto']) {
            $message .= ', ' . $result['auto'] . ' abbinati in automatico (da controllare fra gli abbinati)';
        }
        if ($result['classified']) {
            $message .= ', ' . $result['classified'] . ' classificati dalle regole';
        }
        if ($result['auto_failed']) {
            $message .= '. ' . $result['auto_failed'] . ' abbinamenti automatici non riusciti: quei movimenti restano da abbinare';
        }
        if ($result['lookalikes'] !== []) {
            $message .= '. ' . self::lookalikesMessage($result['lookalikes']);
        }

        return $message . '.';
    }

    /**
     * I doppioni saltati, uno per uno (i primi tre): «non importati» senza
     * dire quali lascerebbe il dubbio di aver perso un movimento vero.
     *
     * @param list<array{date: string, amount: float, description: string, existing: string}> $lookalikes
     */
    private static function lookalikesMessage(array $lookalikes): string
    {
        $count   = count($lookalikes);
        $details = array_map(
            static fn (array $l): string => date_from_mysql($l['date']) . ' ' . format_currency($l['amount'])
                . ' «' . mb_strimwidth($l['description'], 0, 50, '…') . '», già presente come «'
                . mb_strimwidth($l['existing'], 0, 50, '…') . '»',
            array_slice($lookalikes, 0, 3)
        );

        return ($count === 1 ? '1 movimento non importato perché già presente' : $count . ' movimenti non importati perché già presenti')
            . ' con un\'altra causale (stesso conto, giorno e importo): '
            . implode('; ', $details)
            . ($count > 3 ? ' e altri ' . ($count - 3) : '');
    }

    /* -------------------------------------------------------- abbinamento */

    public function match()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // ip_bank_transactions ha company_id, quindi il findScoped() generico
        // di IpBaseModel basta: il movimento da abbinare arriva dal POST.
        $transaction = $this->transactionModel->findScoped((int) $request->getPost('transaction_id'));

        if (!$transaction) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // "tipo:id", oppure più obiettivi separati da virgola per un bonifico
        // che salda più documenti: un solo campo invece di coppie che
        // potrebbero discordare.
        $targets = array_values(array_filter(array_map('trim', explode(',', (string) $request->getPost('target')))));
        $error   = $targets === []
            ? 'Documento da abbinare non valido.'
            : (new ReconciliationService())->attach($transaction, $targets);

        session()->setFlashdata($error === null ? 'alert_success' : 'alert_error',
            $error ?? (count($targets) > 1 ? 'Movimento abbinato a ' . count($targets) . ' documenti.' : 'Movimento abbinato correttamente.'));

        return redirect()->to('/reconciliation');
    }

    public function unmatch(int $transactionId)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Con l'id nell'URL serve il perimetro: senza si slegava il movimento
        // già riconciliato di un'altra azienda.
        $transaction = $this->transactionModel->findScoped($transactionId);
        if (!$transaction) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $result = (new ReconciliationService())->detach($transaction);

        if (!$result['ok']) {
            session()->setFlashdata('alert_error', 'Annullamento non riuscito: nessuna modifica è stata salvata. Riprova.');
        } elseif ($result['missing']) {
            session()->setFlashdata('alert_warning',
                'Abbinamento annullato, ma ' . $result['missing'] . ' pagamenti collegati non sono stati ritrovati: se ne era stato registrato uno a mano, resta sul documento.');
        } else {
            session()->setFlashdata('alert_info', $result['reverted']
                ? 'Abbinamento annullato e registrazioni collegate rimosse.'
                : 'Classificazione annullata: il movimento torna da abbinare.');
        }

        return redirect()->to('/reconciliation');
    }

    /**
     * Toglie dalla lista movimenti ancora da abbinare: uno solo (riga) o tutti
     * quelli aperti, per ripartire da un nuovo import. Gli abbinati restano:
     * prima si annulla l'abbinamento, che rimuove anche le registrazioni.
     */
    public function deleteTransactions()
    {
        $request = service('request');
        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $all = (string) $request->getPost('all') === '1';
        $ids = $all ? null : array_map('intval', (array) $request->getPost('transaction_ids'));

        $deleted = $this->transactionModel->deleteOpen($ids, $all ? selected_year() : 0);
        $asked   = $all ? null : count(array_filter($ids));

        if ($deleted === 0) {
            session()->setFlashdata('alert_warning', 'Nessun movimento eliminato: si possono eliminare solo i movimenti da abbinare.');
        } elseif ($asked !== null && $deleted < $asked) {
            session()->setFlashdata('alert_warning', sprintf('Eliminati %d movimenti su %d: gli altri sono già abbinati, annulla prima l\'abbinamento.', $deleted, $asked));
        } else {
            session()->setFlashdata('alert_success', $deleted === 1 ? 'Movimento eliminato.' : sprintf('Eliminati %d movimenti.', $deleted));
        }

        return redirect()->to('/reconciliation');
    }

    /* ------------------------------------------------ movimenti senza documento */

    /**
     * Chiude un movimento che non è un documento (commissione, F24,
     * stipendio) con un'etichetta; se richiesto crea anche la regola, che si
     * applica subito agli altri movimenti aperti e ai prossimi import.
     */
    public function classify()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $transaction = $this->transactionModel->findScoped((int) $request->getPost('transaction_id'));

        if (!$transaction) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $label   = trim((string) $request->getPost('label'));
        $pattern = trim((string) $request->getPost('rule_pattern'));
        $service = new ReconciliationService();

        if (!$service->classify($transaction, $label)) {
            session()->setFlashdata('alert_error', 'Movimento non classificato: indica un\'etichetta, su un movimento ancora da abbinare.');

            return redirect()->to('/reconciliation');
        }

        if ($pattern === '') {
            session()->setFlashdata('alert_success', 'Movimento classificato come «' . $label . '».');

            return redirect()->to('/reconciliation');
        }

        $direction = (float) $transaction['transaction_amount'] >= 0 ? 'in' : 'out';

        return $this->storeRule($pattern, $direction, $label, 'Movimento classificato come «' . $label . '»');
    }

    /** Registra un'uscita senza documento come spesa pagata (vedi ReconciliationService::recordExpense()). */
    public function expense()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $transaction = $this->transactionModel->findScoped((int) $request->getPost('transaction_id'));

        if (!$transaction) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $categoryId = (int) $request->getPost('expense_category_id');

        // La categoria arriva dal form: si accetta solo una dell'azienda attiva.
        if ($categoryId > 0 && !(new \App\Models\ExpenseCategoryModel())->findScoped($categoryId)) {
            $categoryId = 0;
        }

        $error = (new ReconciliationService())->recordExpense(
            $transaction,
            (string) $request->getPost('supplier_name'),
            $categoryId ?: null
        );

        session()->setFlashdata(
            $error === null ? 'alert_success' : 'alert_error',
            $error === null ? 'Spesa registrata e collegata al movimento.' : 'Spesa non registrata: ' . $error
        );

        return redirect()->to('/reconciliation');
    }

    public function saveRule()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $categoryId = (int) $request->getPost('expense_category_id');

        // Solo una categoria dell'azienda attiva.
        if ($categoryId > 0 && !(new \App\Models\ExpenseCategoryModel())->findScoped($categoryId)) {
            $categoryId = 0;
        }

        return $this->storeRule(
            trim((string) $request->getPost('rule_pattern')),
            (string) $request->getPost('rule_direction'),
            trim((string) $request->getPost('rule_label')),
            'Regola salvata',
            (bool) $request->getPost('rule_creates_expense'),
            $categoryId ?: null
        );
    }

    private function storeRule(string $pattern, string $direction, string $label, string $done, bool $createsExpense = false, ?int $categoryId = null)
    {
        $model = new BankRuleModel();

        if (!$model->saveRecord(null, [
            'rule_pattern'         => mb_substr($pattern, 0, 150),
            'rule_direction'       => $direction,
            'rule_label'           => mb_substr($label, 0, 100),
            'rule_creates_expense' => $createsExpense,
            'expense_category_id'  => $createsExpense ? $categoryId : null,
        ])) {
            session()->setFlashdata('alert_error', $done . ', ma la regola non è stata salvata: ' . $model->saveErrorSummary());

            return redirect()->to('/reconciliation');
        }

        $applied = (new ReconciliationService())->applyRules();

        session()->setFlashdata('alert_success', $done . '. Regola creata'
            . ($applied ? ' e applicata ad altri ' . $applied . ' movimenti aperti.' : '.'));

        return redirect()->to('/reconciliation');
    }

    protected function bankRuleModel(): BankRuleModel
    {
        return new BankRuleModel();
    }

    /**
     * Elimina la regola. I movimenti già classificati restano come sono:
     * togliere una regola non deve riaprire mesi di riconciliazione.
     */
    public function deleteRule(int $ruleId)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $model = $this->bankRuleModel();

        if (!$model->findScoped($ruleId)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if (!$model->delete($ruleId)) {
            session()->setFlashdata('alert_error', 'Regola non eliminata: nessuna modifica è stata salvata. Riprova.');

            return redirect()->to('/reconciliation');
        }

        session()->setFlashdata('alert_success', 'Regola eliminata. I movimenti già classificati restano come sono.');

        return redirect()->to('/reconciliation');
    }
}
