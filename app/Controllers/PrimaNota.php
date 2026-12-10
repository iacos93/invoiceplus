<?php

namespace App\Controllers;

use App\Libraries\CsvWriter;
use App\Models\BankAccountModel;
use App\Services\PrimaNota as Ledger;

/**
 * Prima nota: per un conto o per tutti, in un periodo, incassi e spese in
 * ordine di data con il saldo progressivo, ed esportazione CSV per il
 * commercialista.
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
        $kind = $this->movementKind();

        $ledger = $this->ledger($model, $accounts, $account, $from, $to, $kind);

        // Il saldo progressivo va calcolato su tutto il periodo prima di
        // tagliare la pagina: si pagina il risultato, non la query.
        $perPage = list_per_page();
        $page    = list_page(self::GROUP);
        $pager   = service('pager');
        $pager->store(self::GROUP, $page, $perPage, count($ledger['rows']));
        $rows = array_slice($ledger['rows'], ($page - 1) * $perPage, $perPage);

        return view('prima_nota/index', [
            'accounts' => $accounts,
            'account'  => $account,
            'from'     => $from,
            'to'       => $to,
            'kind'     => $kind,
            'ledger'   => $ledger,
            'rows'     => $rows,
            'pager'    => $pager,
            'group'    => self::GROUP,
        ]);
    }

    public function export()
    {
        $model    = new BankAccountModel();
        $accounts = $model->getAllOrdered();
        $account  = $this->chosenAccount($accounts);

        if ($accounts === []) {
            return redirect()->to(site_url('prima_nota'))
                             ->with('alert_error', trans('prima_nota_no_account', '', 'Per esportare la prima nota serve almeno un conto.'));
        }

        [$from, $to] = $this->period();
        $ledger = $this->ledger($model, $accounts, $account, $from, $to, $this->movementKind());
        $csv    = CsvWriter::toString(
            Ledger::csvHeader($account === null),
            Ledger::csvRows($ledger, $account === null)
        );

        $name = $account === null
            ? 'tutti-conti'
            : (preg_replace('/[^A-Za-z0-9]+/', '-', (string) $account['bank_account_name']) ?: 'conto');
        $filename = 'prima-nota_' . trim($name, '-') . '_' . ($from ?? 'inizio') . '_' . ($to ?? 'oggi') . '.csv';

        return $this->response
            ->setContentType('text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($csv);
    }

    /**
     * Una sola lettura delle righe serve sia al conto scelto sia alla vista
     * «Tutti i conti»: il servizio le divide per conto e ricostruisce i saldi.
     *
     * @param list<array<string, mixed>> $accounts
     * @param array<string, mixed>|null  $account
     *
     * @return array<string, mixed>
     */
    private function ledger(BankAccountModel $model, array $accounts, ?array $account, ?string $from, ?string $to, ?string $kind): array
    {
        $catalogo = array_map(static fn (array $a): array => [
            'id'           => (int) $a['bank_account_id'],
            'name'         => (string) $a['bank_account_name'],
            'opening'      => (float) ($a['bank_account_opening_balance'] ?? 0),
            'opening_date' => $a['bank_account_opening_date'] ?? null,
        ], $accounts);

        return Ledger::buildAll(
            $catalogo,
            $model->ledgerEntries(),
            $from,
            $to,
            $kind,
            $account === null ? null : (int) $account['bank_account_id']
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
        $raw = trim((string) $this->request->getGet('account'));

        // «Tutti i conti» è una scelta esplicita: senza parametro resta il
        // predefinito di sempre, così i collegamenti vecchi non cambiano vista.
        if ($raw !== '') {
            if ($raw === 'all' || (int) $raw === 0) {
                return null;
            }

            foreach ($accounts as $account) {
                if ((int) $account['bank_account_id'] === (int) $raw) {
                    return $account;
                }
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

    /** Il filtro «Tutto / Entrate / Uscite»: un valore non noto vale tutto. */
    private function movementKind(): ?string
    {
        $kind = strtolower(trim((string) $this->request->getGet('movement')));

        return in_array($kind, ['in', 'out'], true) ? $kind : null;
    }
}
