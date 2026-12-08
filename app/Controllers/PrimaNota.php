<?php

namespace App\Controllers;

use App\Libraries\CsvWriter;
use App\Models\BankAccountModel;
use App\Services\PrimaNota as Ledger;

/**
 * Prima nota: per un conto e un periodo, incassi e spese in ordine di data
 * con il saldo progressivo, ed esportazione CSV per il commercialista.
 *
 * Non ha tabelle sue: legge quello che fa già il saldo dei conti
 * (BankAccountModel::ledgerEntries()), così le due pagine non possono dare
 * cifre diverse. Il calcolo sta in App\Services\PrimaNota.
 */
class PrimaNota extends BaseController
{
    protected $helpers = ['date', 'setting'];

    private const GROUP = 'ip_prima_nota';

    public function index()
    {
        $model    = new BankAccountModel();
        $accounts = $model->getAllOrdered();
        $account  = $this->chosenAccount($accounts);
        [$from, $to] = $this->period();

        $ledger = null;
        $rows   = [];
        $pager  = null;

        if ($account !== null) {
            $ledger = $this->ledger($model, $account, $from, $to);

            // Il saldo progressivo va calcolato su tutto il periodo prima di
            // tagliare la pagina: si pagina il risultato, non la query.
            $perPage = list_per_page();
            $page    = list_page(self::GROUP);
            $pager   = service('pager');
            $pager->store(self::GROUP, $page, $perPage, count($ledger['rows']));
            $rows = array_slice($ledger['rows'], ($page - 1) * $perPage, $perPage);
        }

        return view('prima_nota/index', [
            'accounts' => $accounts,
            'account'  => $account,
            'from'     => $from,
            'to'       => $to,
            'ledger'   => $ledger,
            'rows'     => $rows,
            'pager'    => $pager,
            'group'    => self::GROUP,
        ]);
    }

    public function export()
    {
        $model   = new BankAccountModel();
        $account = $this->chosenAccount($model->getAllOrdered());

        if ($account === null) {
            return redirect()->to(site_url('prima_nota'))
                             ->with('alert_error', trans('prima_nota_no_account', '', 'Scegli un conto per esportare la prima nota.'));
        }

        [$from, $to] = $this->period();
        $ledger = $this->ledger($model, $account, $from, $to);
        $csv    = CsvWriter::toString(
            ['Data', 'Descrizione', 'Entrate', 'Uscite', 'Saldo'],
            Ledger::csvRows($ledger)
        );

        $name = preg_replace('/[^A-Za-z0-9]+/', '-', (string) $account['bank_account_name']) ?: 'conto';
        $filename = 'prima-nota_' . trim($name, '-') . '_' . ($from ?? 'inizio') . '_' . ($to ?? 'oggi') . '.csv';

        return $this->response
            ->setContentType('text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($csv);
    }

    /**
     * @param array<string, mixed> $account
     *
     * @return array{opening: float, rows: list<array{date: string, amount: float, description: string, kind: string, url: ?string, balance: float}>, in: float, out: float, closing: float, before_opening: int}
     */
    private function ledger(BankAccountModel $model, array $account, ?string $from, ?string $to): array
    {
        return Ledger::build(
            (float) ($account['bank_account_opening_balance'] ?? 0),
            $account['bank_account_opening_date'] ?? null,
            $model->ledgerEntries((int) $account['bank_account_id']),
            $from,
            $to
        );
    }

    /**
     * Il conto arriva dall'URL ma vale solo se è dell'azienda attiva: tra i
     * conti già letti con il perimetro, non con una find() libera. Senza
     * scelta, il predefinito; senza predefinito, il primo.
     *
     * @param list<array<string, mixed>> $accounts
     *
     * @return array<string, mixed>|null
     */
    private function chosenAccount(array $accounts): ?array
    {
        $id = (int) $this->request->getGet('account');

        foreach ($accounts as $account) {
            if ($id > 0 && (int) $account['bank_account_id'] === $id) {
                return $account;
            }
        }
        foreach ($accounts as $account) {
            if (db_bool($account['bank_account_is_default'] ?? false)) {
                return $account;
            }
        }

        return $accounts[0] ?? null;
    }

    /**
     * Periodo dai campi Dal/Al; vuoti, l'anno selezionato in alto (con
     * «Tutti» nessun limite). Date non valide valgono come vuote.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function period(): array
    {
        $valid = static function ($value): ?string {
            $value = trim((string) $value);
            $date  = \DateTime::createFromFormat('!Y-m-d', $value);

            return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
        };

        $from = $valid($this->request->getGet('from'));
        $to   = $valid($this->request->getGet('to'));

        if ($from === null && $to === null && ($year = selected_year()) > 0) {
            return [$year . '-01-01', $year . '-12-31'];
        }
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
