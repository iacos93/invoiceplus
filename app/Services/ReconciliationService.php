<?php

namespace App\Services;

use App\Libraries\BankReconciler;
use App\Models\BankAccountModel;
use App\Models\BankRuleModel;
use App\Models\BankTransactionLinkModel;
use App\Models\BankTransactionModel;
use App\Models\ExpenseModel;
use App\Models\ExpensePaymentModel;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;

/**
 * Le scritture della riconciliazione: importare i movimenti, abbinarli a uno
 * o più documenti, classificarli con le regole, annullare.
 *
 * Ogni operazione su un movimento è atomica: il pagamento sulla fattura, il
 * pagato della spesa, i collegamenti e lo stato del movimento vanno insieme o
 * non vanno affatto. Una fattura "incassata" da un movimento rimasto aperto
 * (o il contrario) è l'errore che la riconciliazione deve impedire, non
 * produrre.
 */
final class ReconciliationService
{
    private BankTransactionModel $transactions;

    private BankTransactionLinkModel $links;

    public function __construct()
    {
        $this->transactions = new BankTransactionModel();
        $this->links        = new BankTransactionLinkModel();
    }

    /* ------------------------------------------------------------ import */

    /**
     * Salva i movimenti nuovi, applica le regole e, se richiesto, abbina in
     * automatico quelli certi (BankReconciler::autoTargetsFor()).
     *
     * L'inserimento è tutto o niente; ogni abbinamento automatico è invece una
     * transazione a sé: se uno fallisce il movimento resta da abbinare e lo si
     * conta, senza perdere l'import.
     *
     * Un movimento con conto, giorno e importo di uno già presente ma con
     * un'altra causale non si importa e si elenca nel risultato: è lo stesso
     * movimento scritto da un altro formato d'estratto (lo stesso mese
     * scaricato due volte, dalla banca e dall'app), che l'impronta non
     * riconosce perché la causale ne fa parte: le uscite finivano contate
     * due volte nel saldo.
     * Ogni movimento già presente assorbe un solo arrivo: due bonifici uguali
     * nello stesso giorno si importano entrambi, se ne esisteva uno solo.
     *
     * @param list<array{date: string, amount: float, description: string}> $movements
     * @return array{imported: int, skipped: int, classified: int, auto: int, auto_failed: int, lookalikes: list<array{date: string, amount: float, description: string, existing: string}>}|null null se l'inserimento è fallito
     */
    public function import(array $movements, ?int $accountId, bool $autoMatch): ?array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'classified' => 0, 'auto' => 0, 'auto_failed' => 0, 'lookalikes' => []];
        $newIds = [];
        // Per giorno e importo, quanti movimenti già presenti sono stati
        // riconosciuti da questo import (per impronta o come doppioni).
        $used = [];

        $companyAccounts = array_map(
            static fn (array $a): int => (int) $a['bank_account_id'],
            (new BankAccountModel())->getAllOrdered()
        );

        $saved = $this->atomically(function () use ($movements, $accountId, $companyAccounts, &$result, &$newIds, &$used): bool {
            // Prima i movimenti che l'impronta riconosce, poi gli altri: un
            // movimento nuovo che nel file viene prima di quello già presente
            // con lo stesso importo non deve prenderne il posto come doppione.
            $fresh = [];

            foreach ($movements as $movement) {
                if ($this->knownByHash($movement, $accountId, $companyAccounts)) {
                    $key        = self::dayAmountKey($movement);
                    $used[$key] = ($used[$key] ?? 0) + 1;
                    $result['skipped']++;
                } else {
                    $fresh[] = $movement;
                }
            }

            foreach ($fresh as $movement) {
                $lookalike = $this->lookalikeOf($movement, $accountId, $companyAccounts, $newIds, $used);

                if ($lookalike !== null) {
                    $result['lookalikes'][] = $lookalike;
                    continue;
                }

                $id = $this->transactions->insert([
                    'bank_account_id'         => $accountId,
                    'transaction_date'        => $movement['date'],
                    'transaction_amount'      => $movement['amount'],
                    'transaction_description' => $movement['description'],
                    'transaction_hash'        => $this->transactions->hashFor(
                        $movement['date'], $movement['amount'], $movement['description'], $accountId),
                    'is_reconciled'           => false,
                    'is_auto_matched'         => false,
                    // insert() non passa da saveRecord(), che assegnerebbe
                    // l'azienda: senza, il movimento comparirebbe in tutte.
                    'company_id'              => active_company_id(),
                ], true);

                if (! $id) {
                    return false;
                }

                $newIds[] = (int) $id;
                $result['imported']++;
            }

            return true;
        });

        if (! $saved) {
            return null;
        }

        $result['classified'] = $this->applyRules($newIds);

        if ($autoMatch) {
            [$result['auto'], $result['auto_failed']] = $this->autoMatch($newIds);
        }

        return $result;
    }

    /**
     * Lo stesso movimento già importato: stessa impronta, oppure lo stesso
     * importato prima senza conto (BankTransactionModel::claimExisting()).
     * Estratti conto che si sovrappongono nel periodo sono la norma: senza
     * questo ogni reimport duplicherebbe i movimenti.
     *
     * @param array{date: string, amount: float, description: string} $movement
     * @param list<int>                                                 $companyAccounts
     */
    private function knownByHash(array $movement, ?int $accountId, array $companyAccounts): bool
    {
        $hash = $this->transactions->hashFor($movement['date'], $movement['amount'], $movement['description'], $accountId);

        return $this->transactions->existsByHash($hash)
            || $this->transactions->claimExisting(
                $movement['date'], $movement['amount'], $movement['description'], $accountId, $hash, $companyAccounts);
    }

    /**
     * Il movimento già presente con conto, giorno e importo uguali e un'altra
     * causale, se ce n'è uno non ancora riconosciuto da questo import; null
     * se il movimento è nuovo.
     *
     * @param array{date: string, amount: float, description: string} $movement
     * @param list<int>                                                 $companyAccounts
     * @param list<int>                                                 $newIds
     * @param array<string, int>                                        $used giorno e importo => movimenti già presenti riconosciuti
     *
     * @return array{date: string, amount: float, description: string, existing: string}|null
     */
    private function lookalikeOf(array $movement, ?int $accountId, array $companyAccounts, array $newIds, array &$used): ?array
    {
        $key      = self::dayAmountKey($movement);
        $seen     = $used[$key] ?? 0;
        $existing = $this->transactions->sameDayAmount(
            $movement['date'], (float) $movement['amount'], $accountId, $companyAccounts, $newIds);

        if (count($existing) <= $seen) {
            return null;
        }

        $used[$key] = $seen + 1;

        return [
            'date'        => $movement['date'],
            'amount'      => (float) $movement['amount'],
            'description' => (string) $movement['description'],
            'existing'    => $existing[$seen],
        ];
    }

    /** @param array{date: string, amount: float, description: string} $movement */
    private static function dayAmountKey(array $movement): string
    {
        return $movement['date'] . '|' . number_format((float) $movement['amount'], 2, '.', '');
    }

    /**
     * @param list<int> $ids movimenti appena importati
     * @return array{0: int, 1: int} abbinati, falliti
     */
    private function autoMatch(array $ids): array
    {
        $reconciler = new BankReconciler();
        $done       = 0;
        $failed     = 0;

        foreach ($ids as $id) {
            $transaction = $this->transactions->findScoped($id);

            if (! $transaction || db_bool($transaction['is_reconciled'])) {
                continue;
            }

            $targets = $reconciler->autoTargetsFor($transaction);

            if ($targets === null) {
                continue;
            }

            if ($this->attach($transaction, $targets, true) === null) {
                $done++;
                // Residui e pagato sono cambiati: il movimento successivo deve
                // vedere i documenti aggiornati, non quelli letti all'inizio.
                $reconciler = new BankReconciler();
            } else {
                $failed++;
            }
        }

        return [$done, $failed];
    }

    /* -------------------------------------------------------- abbinamento */

    /**
     * Il verso della registrazione dipende dal tipo di documento: un'entrata
     * paga una fattura o rimborsa una nota di credito di spesa; un'uscita paga
     * una spesa o rimborsa una nota di credito emessa.
     */
    public static function directionCompatible(float $transactionAmount, string $type, float $documentTotal): bool
    {
        if (! in_array($type, ['invoice', 'expense'], true)
            || abs($transactionAmount) <= 0.004
            || abs($documentTotal) <= 0.004) {
            return false;
        }

        $transactionSign = $transactionAmount < 0 ? -1 : 1;
        $documentSign    = $documentTotal < 0 ? -1 : 1;
        $expectedSign    = $type === 'invoice' ? $transactionSign : -$transactionSign;

        return $documentSign === $expectedSign;
    }

    /**
     * Abbina un movimento a uno o più documenti ("invoice:12", "expense:7").
     *
     * Con un solo documento l'intero importo va su quello, come sempre. Con
     * più documenti l'importo si ripartisce nell'ordine dato sui residui
     * (allocate()), e l'ultimo riceve quello che avanza.
     *
     * @param list<string> $targets
     * @return string|null il motivo del rifiuto, null se abbinato
     */
    public function attach(array $transaction, array $targets, bool $auto = false): ?string
    {
        if (db_bool($transaction['is_reconciled'])) {
            return 'Movimento già abbinato: annulla l\'abbinamento prima di collegarlo a un altro documento.';
        }

        $documents = $this->resolve($targets);

        if ($documents === null) {
            return 'Documento da abbinare non trovato in questa azienda: abbinamento non eseguito.';
        }

        foreach ($documents as $document) {
            if ($document['type'] === 'invoice' && (int) $document['row']['invoice_status_id'] === 1) {
                return 'Una fattura in bozza non può essere abbinata: emettila prima e riprova.';
            }

            $total = (float) ($document['row'][$document['type'] === 'invoice' ? 'invoice_total' : 'expense_total'] ?? 0);
            if (! self::directionCompatible((float) $transaction['transaction_amount'], $document['type'], $total)) {
                return 'Il verso del movimento non è compatibile con il documento scelto: controlla entrate, uscite e note di credito.';
            }
        }

        // Un documento già saldato (fattura importata come pagata, spesa
        // chiusa) si collega senza registrare un secondo pagamento: il
        // movimento è la prova di un incasso che il documento già riporta.
        $settled = array_map(static fn (array $d): bool => $d['open'] <= 0.004, $documents);
        $open    = [];
        foreach ($documents as $i => $document) {
            if (! $settled[$i]) {
                $open[$i] = $document['open'];
            }
        }

        // I documenti già saldati citati in causale portano il loro importo:
        // «80 e 81» per 366 € copre 122 € (già registrati) più 244 € da
        // registrare. Senza questo conto tutta la cifra andrebbe sull'unico
        // residuo aperto, sovrappagandolo.
        $totaleSaldati = 0.0;

        foreach ($documents as $i => $document) {
            if (!$settled[$i]) {
                continue;
            }

            if ($this->alreadyCovered($document)) {
                return 'Il documento è già collegato a un altro movimento per l\'intero importo: un secondo addebito (doppio addebito, storno) va classificato con un\'etichetta, non collegato, oppure annulla prima l\'altro abbinamento.';
            }

            $totaleSaldati += $this->documentTotal($document);
        }

        $amount = abs((float) $transaction['transaction_amount']);

        if ($totaleSaldati > $amount + 0.02) {
            return 'I documenti già saldati citati nella causale superano l\'importo del movimento: controlla i riferimenti prima di abbinare.';
        }

        $daRipartire = round(max(0.0, $amount - $totaleSaldati), 2);
        $residui     = round(array_sum($open), 2);

        // Oltre il residuo il denaro non ha dove andare: su una fattura
        // diventava un incasso superiore al dovuto (il form dei pagamenti lo
        // rifiuta, qui passava perché PaymentModel::saveRecord() non
        // valida), su una spesa l'eccedenza spariva in silenzio e il
        // movimento risultava abbinato per intero. Meglio fermarsi e dirlo.
        if ($daRipartire > $residui + 0.02) {
            return self::excessMessage($amount, $daRipartire - $residui, $residui + $totaleSaldati);
        }

        $shares      = array_fill(0, count($documents), 0.0);

        foreach (self::allocate($daRipartire, array_values($open)) as $n => $share) {
            $shares[array_keys($open)[$n]] = $share;
        }

        $ok = $this->atomically(function () use ($transaction, $documents, $shares, $settled, $amount, $auto): bool {
            foreach ($documents as $i => $document) {
                if ($settled[$i]) {
                    // Con un solo documento il collegamento porta l'importo
                    // intero; con più documenti porta la parte già saldata di
                    // questo documento, e la ripartizione resta agli aperti.
                    $linkAmount = count($documents) === 1
                        ? $amount
                        : $this->documentTotal($document);

                    if (! $this->linkSettled($transaction, $document, $linkAmount)) {
                        return false;
                    }

                    continue;
                }

                if ($shares[$i] <= 0) {
                    continue;
                }

                $saved = $document['type'] === 'invoice'
                    ? $this->payInvoice($transaction, $document['row'], $shares[$i])
                    : $this->payExpense($transaction, $document['row'], $shares[$i]);

                if (! $saved) {
                    return false;
                }
            }

            $first = $documents[0];

            return $this->transactions->update((int) $transaction['transaction_id'], [
                'invoice_id'        => $first['type'] === 'invoice' ? $first['id'] : null,
                'expense_id'        => $first['type'] === 'expense' ? $first['id'] : null,
                'transaction_label' => null,
                'rule_id'           => null,
                'is_reconciled'     => true,
                'is_auto_matched'   => $auto,
            ]);
        });

        return $ok ? null : 'Abbinamento non riuscito: nessuna modifica è stata salvata. Riprova.';
    }

    /**
     * Collegamento di un movimento a un documento già saldato, senza
     * pagamento. Il segno è quello del documento, come per un incasso.
     *
     * @param array{type: string, id: int, row: array<string, mixed>, open: float} $document
     */
    private function linkSettled(array $transaction, array $document, float $amount): bool
    {
        $total     = (float) ($document['type'] === 'invoice' ? $document['row']['invoice_total'] : $document['row']['expense_total']);
        $signed    = round($amount * InvoiceMath::documentSign($total), 2);
        [$paymentId, $accountSet] = $this->giveSettledAccount($transaction, $document, $signed);

        return (bool) $this->links->insert([
            'transaction_id'   => (int) $transaction['transaction_id'],
            'link_type'        => $document['type'],
            'document_id'      => $document['id'],
            'link_amount'      => $signed,
            'payment_id'       => $paymentId,
            'link_settled'     => 1,
            'link_account_set' => $accountSet ? 1 : 0,
        ]);
    }

    /**
     * Il movimento collegato a un documento saldato non conta più da solo in
     * Prima nota: conta il pagamento del documento. Se quel pagamento non ha
     * un conto non conterebbe nessuno dei due, quindi gli si dà quello del
     * movimento. Per una fattura solo se c'è un unico incasso senza conto con
     * lo stesso importo (altrimenti non si sa quale sia); un conto già scelto
     * non si cambia.
     *
     * @return array{0: int|null, 1: bool} pagamento toccato, conto assegnato
     */
    private function giveSettledAccount(array $transaction, array $document, float $signed): array
    {
        $accountId = (int) ($transaction['bank_account_id'] ?? 0);

        if ($accountId <= 0) {
            return [null, false];
        }

        if ($document['type'] === 'expense') {
            if ((int) ($document['row']['bank_account_id'] ?? 0) > 0) {
                return [null, false];
            }

            return [null, (bool) db_connect()->table('ip_expenses')
                ->where('expense_id', $document['id'])->update(['bank_account_id' => $accountId])];
        }

        $match = array_values(array_filter(
            db_connect()->table('ip_payments')->select('payment_id, payment_amount')
                ->where('invoice_id', $document['id'])
                ->groupStart()->where('bank_account_id', null)->orWhere('bank_account_id', 0)->groupEnd()
                ->get()->getResultArray(),
            static fn (array $p): bool => abs((float) $p['payment_amount'] - $signed) < 0.005
        ));

        if (count($match) !== 1) {
            return [null, false];
        }

        $paymentId = (int) $match[0]['payment_id'];
        db_connect()->table('ip_payments')->where('payment_id', $paymentId)->update(['bank_account_id' => $accountId]);

        return [$paymentId, true];
    }

    /**
     * Un documento saldato già collegato a movimenti per tutto il suo totale:
     * un altro movimento collegato lì sparirebbe dalla Prima nota senza che
     * nulla lo rappresenti (è successo con un ordine addebitato tre volte).
     */
    private function alreadyCovered(array $document): bool
    {
        $total   = $this->documentTotal($document);
        $covered = (float) (db_connect()->table('ip_bank_transaction_links')
            ->selectSum('link_amount', 'covered')
            ->where('link_type', $document['type'])->where('document_id', $document['id'])
            ->get()->getRowArray()['covered'] ?? 0);

        return abs($total) > 0.004 && abs($covered) + 0.004 >= abs($total);
    }

    /**
     * Ripartizione di un importo sui residui, nell'ordine: ognuno riceve al
     * massimo il proprio residuo, l'ultimo tutto quello che resta (anche
     * oltre, come accade con un solo documento). Un residuo già a zero non
     * riceve niente finché c'è un documento dopo di lui.
     *
     * @param list<float> $opens
     * @return list<float>
     */
    public static function allocate(float $amount, array $opens): array
    {
        $shares    = [];
        $remaining = round($amount, 2);
        $last      = count($opens) - 1;

        foreach ($opens as $i => $open) {
            $share     = $i === $last ? $remaining : min(max(round((float) $open, 2), 0.0), $remaining);
            $shares[]  = round($share, 2);
            $remaining = round($remaining - $share, 2);
        }

        return $shares;
    }

    /**
     * Quanto un documento saldato ha incassato o pagato davvero: è quello
     * che il movimento collegato rappresenta. Il totale non basta: una
     * fattura in split payment saldata ha incassato l'imponibile, e
     * confrontando il totale il bonifico della PA risultava «inferiore ai
     * documenti già saldati» e non si collegava. Il totale resta il ripiego
     * per un documento chiuso senza pagato registrato.
     *
     * @param array{type: string, row: array<string, mixed>, open: float} $document
     */
    private function documentTotal(array $document): float
    {
        $prefix = $document['type'] === 'invoice' ? 'invoice' : 'expense';
        $paid   = abs((float) ($document['row'][$prefix . '_paid'] ?? 0));

        return $paid > 0.004 ? $paid : abs((float) ($document['row'][$prefix . '_total'] ?? 0));
    }

    /**
     * Il rifiuto di un abbinamento che supera quanto resta da saldare, con
     * le cifre per capire che cosa manca: di solito un altro documento pagato
     * con lo stesso bonifico.
     */
    private static function excessMessage(float $amount, float $excess, float $capacity): string
    {
        return sprintf(
            'Il movimento (%s) supera di %s quanto resta da saldare sui documenti scelti (%s): abbinato così, il documento risulterebbe pagato più del dovuto. Scegli anche gli altri documenti saldati da questo movimento, oppure classificalo.',
            format_currency($amount),
            format_currency(round($excess, 2)),
            format_currency(round($capacity, 2))
        );
    }

    /**
     * Documenti nel perimetro dell'azienda, con il residuo nel verso del
     * documento portato in positivo. Null se anche uno solo manca: un
     * abbinamento a metà non si fa.
     *
     * @param list<string> $targets
     * @return list<array{type: string, id: int, row: array<string, mixed>, open: float}>|null
     */
    private function resolve(array $targets): ?array
    {
        $documents = [];
        $seen      = [];

        foreach ($targets as $target) {
            [$type, $id] = array_pad(explode(':', $target, 2), 2, '');
            $id          = (int) $id;

            if ($id <= 0 || isset($seen[$type . $id])) {
                return null;
            }
            $seen[$type . $id] = true;

            if ($type === 'invoice') {
                $row = (new InvoiceModel())->getByIdScoped($id);
                $open = $row ? abs((float) ($row['invoice_balance'] ?? 0)) : 0.0;
            } elseif ($type === 'expense') {
                $row = (new ExpenseModel())->findScoped($id);
                $open = $row ? abs((float) $row['expense_total'] - (float) $row['expense_paid']) : 0.0;
            } else {
                return null;
            }

            if (! $row) {
                return null;
            }

            $documents[] = ['type' => $type, 'id' => $id, 'row' => (array) $row, 'open' => $open];
        }

        return $documents === [] ? null : $documents;
    }

    /**
     * Incasso: un pagamento sulla fattura, così saldo e report restano quelli
     * di sempre. saveRecord() e non insert(), perché è lì che si ricalcolano
     * gli importi della fattura.
     */
    private function payInvoice(array $transaction, array $invoice, float $share): bool
    {
        // Col segno del documento: una nota di credito si salda con un
        // pagamento negativo, come fa il form pagamenti.
        $amount    = round($share * InvoiceMath::documentSign((float) $invoice['invoice_total']), 2);
        $paymentId = (int) (new PaymentModel())->saveRecord(null, [
            'invoice_id'        => (int) $invoice['invoice_id'],
            'payment_date'      => $transaction['transaction_date'],
            'payment_amount'    => $amount,
            'payment_note'      => 'Riconciliazione bancaria: ' . mb_substr((string) $transaction['transaction_description'], 0, 180),
            'payment_method_id' => (int) ($invoice['payment_method'] ?? 0),
            // Il conto è quello del movimento: senza, l'incasso non entrava in
            // nessun saldo né in Prima nota, e il movimento (già «abbinato»)
            // nemmeno, quindi spariva da entrambi.
            'bank_account_id'   => (int) ($transaction['bank_account_id'] ?? 0) > 0 ? (int) $transaction['bank_account_id'] : null,
        ]);

        if ($paymentId <= 0) {
            return false;
        }

        return (bool) $this->links->insert([
            'transaction_id' => (int) $transaction['transaction_id'],
            'link_type'      => 'invoice',
            'document_id'    => (int) $invoice['invoice_id'],
            'link_amount'    => $amount,
            'payment_id'     => $paymentId,
        ]);
    }

    /**
     * Pagamento di una spesa: il pagato si muove verso il totale senza
     * superarlo. Il collegamento registra lo spostamento effettivo, così
     * l'annullamento toglie esattamente quello.
     */
    private function payExpense(array $transaction, array $expense, float $share): bool
    {
        $model = new ExpenseModel();
        $total = (float) $expense['expense_total'];
        $sign  = InvoiceMath::documentSign($total);
        $paid  = (float) $expense['expense_paid'];
        $new   = $paid + $share * $sign;
        $new   = $sign < 0 ? max($new, $total) : min($new, $total);

        // Il pagamento porta la data del movimento, non quella dell'abbinamento.
        $model->paymentDate = substr((string) $transaction['transaction_date'], 0, 10);

        $changes = ['expense_paid' => $new];

        // Stesso motivo degli incassi: una spesa senza conto non compare in
        // Prima nota. Un conto già scelto sulla spesa non si tocca.
        if ((int) ($expense['bank_account_id'] ?? 0) <= 0 && (int) ($transaction['bank_account_id'] ?? 0) > 0) {
            $changes['bank_account_id'] = (int) $transaction['bank_account_id'];
        }

        if (! $model->update((int) $expense['expense_id'], $changes)) {
            return false;
        }

        return (bool) $this->links->insert([
            'transaction_id' => (int) $transaction['transaction_id'],
            'link_type'      => 'expense',
            'document_id'    => (int) $expense['expense_id'],
            'link_amount'    => round($new - $paid, 2),
            'payment_id'     => null,
        ]);
    }

    /* ------------------------------------------------ spesa da movimento */

    /** Origine delle spese nate da un movimento: detach() le riconosce e le elimina. */
    public const EXPENSE_SOURCE = 'banca';

    /**
     * Registra come spesa un'uscita senza documento (carta, pedaggio,
     * farmacia): la spesa nasce già pagata alla data del movimento e sul suo
     * conto, così entra nel saldo del conto e nei costi dell'anno, e il
     * movimento si chiude collegato a lei.
     *
     * Importo lordo e IVA a zero: dallo scontrino della carta l'IVA non si
     * ricava, e una detrazione inventata è peggio di nessuna. Chi ha la
     * fattura la registra dalla scheda spesa, oppure importa l'XML e abbina
     * quello.
     *
     * $ruleId: la regola che l'ha registrata da sola (applyRules()); il
     * movimento risulta allora abbinato in automatico.
     *
     * @return string|null il motivo, oppure null se registrata
     */
    public function recordExpense(array $transaction, string $supplier, ?int $categoryId = null, ?int $ruleId = null): ?string
    {
        $amount   = round((float) $transaction['transaction_amount'], 2);
        $supplier = mb_substr(trim($supplier), 0, 150);

        if (db_bool($transaction['is_reconciled'])) {
            return 'Il movimento è già abbinato.';
        }

        if ($amount >= 0) {
            return 'Solo un\'uscita può diventare una spesa.';
        }

        if ($supplier === '') {
            return 'Indica il fornitore o la descrizione della spesa.';
        }

        $total = number_format(abs($amount), 2, '.', '');
        $date  = substr((string) $transaction['transaction_date'], 0, 10);
        $error = null;

        // Il fornitore si cerca per nome, senza crearlo: la causale bancaria
        // non basta per un'anagrafica. Se c'è, la spesa gli si collega e,
        // senza categoria scelta, prende la sua (SupplierExpenseCategory).
        $known      = (new \App\Models\SupplierModel())->findExisting(null, $supplier);
        $supplierId = $known === null ? null : (int) $known['supplier_id'];
        $category   = (new SupplierExpenseCategory())->resolve($categoryId, $supplierId);

        $ok = $this->atomically(function () use ($transaction, $supplier, $supplierId, $category, $ruleId, $total, $date, &$error): bool {
            $expenses = new ExpenseModel();
            $expenses->paymentDate = $date;

            $id = $expenses->saveRecord(null, [
                'expense_date'        => $date,
                'supplier_name'       => $supplier,
                'supplier_id'         => $supplierId,
                'expense_category_id' => $category['id'],
                'expense_category_auto' => $category['auto'],
                'expense_amount'      => $total,
                'expense_tax'         => '0.00',
                'expense_total'       => $total,
                'expense_paid'        => $total,
                'expense_note'        => mb_substr('Movimento bancario: ' . (string) $transaction['transaction_description'], 0, 500),
                'bank_account_id'     => $transaction['bank_account_id'] ?? null,
                'expense_source'      => self::EXPENSE_SOURCE,
                'expense_source_ref'  => (string) $transaction['transaction_id'],
            ]);

            if ($id <= 0) {
                $error = $expenses->saveErrorSummary();

                return false;
            }

            return $this->links->insert([
                'transaction_id' => (int) $transaction['transaction_id'],
                'link_type'      => 'expense',
                'document_id'    => $id,
                'link_amount'    => $total,
                'payment_id'     => null,
            ]) && $this->transactions->update((int) $transaction['transaction_id'], [
                'expense_id'      => $id,
                'invoice_id'      => null,
                'rule_id'         => $ruleId,
                'is_reconciled'   => true,
                'is_auto_matched' => $ruleId !== null,
            ]);
        });

        return $ok ? null : ($error ?? 'La spesa non è stata registrata.');
    }

    /* ------------------------------------------------------- annullamento */

    /**
     * Disfa quello che l'abbinamento (o la classificazione) aveva fatto.
     *
     * @return array{ok: bool, reverted: int, missing: int} reverted: registrazioni tolte;
     *         missing: abbinamenti precedenti all'introduzione dei collegamenti
     *         il cui pagamento non si è ritrovato
     */
    public function detach(array $transaction): array
    {
        $reverted = 0;
        $missing  = 0;

        $ok = $this->atomically(function () use ($transaction, &$reverted, &$missing): bool {
            foreach ($this->links->forTransaction((int) $transaction['transaction_id']) as $link) {
                // Collegato a un documento già saldato: nessun pagamento da
                // togliere, basta cancellare il collegamento (qui sotto).
                if ((int) ($link['link_settled'] ?? 0) === 1) {
                    // Il conto messo dall'abbinamento si toglie: altrimenti il
                    // pagamento e il movimento tornato da abbinare si sommerebbero.
                    if ((int) ($link['link_account_set'] ?? 0) === 1) {
                        $link['link_type'] === 'invoice'
                            ? db_connect()->table('ip_payments')->where('payment_id', (int) $link['payment_id'])->update(['bank_account_id' => null])
                            : db_connect()->table('ip_expenses')->where('expense_id', (int) $link['document_id'])->update(['bank_account_id' => null]);
                    }

                    continue;
                }

                $done = $link['link_type'] === 'invoice'
                    ? $this->unpayInvoice($transaction, $link)
                    : $this->unpayExpense($link);

                $done ? $reverted++ : $missing++;
            }

            $this->links->where('transaction_id', (int) $transaction['transaction_id'])->delete();

            return $this->transactions->update((int) $transaction['transaction_id'], [
                'invoice_id'        => null,
                'expense_id'        => null,
                'transaction_label' => null,
                'rule_id'           => null,
                'is_reconciled'     => false,
                'is_auto_matched'   => false,
            ]);
        });

        return ['ok' => $ok, 'reverted' => $ok ? $reverted : 0, 'missing' => $ok ? $missing : 0];
    }

    /**
     * Il pagamento annotato nel collegamento, oppure, per gli abbinamenti
     * fatti prima che si annotasse, quello che porta fattura, data, importo e
     * la nota automatica: un incasso inserito a mano non ha quella nota e non
     * viene mai toccato. delete() ricalcola il saldo della fattura.
     */
    private function unpayInvoice(array $transaction, array $link): bool
    {
        $payments = new PaymentModel();

        if (! empty($link['payment_id'])) {
            $payment = $payments->where('invoice_id', (int) $link['document_id'])
                ->find((int) $link['payment_id']);
        } else {
            $payment = null;
            $amount  = abs((float) $link['link_amount']);

            foreach ($payments
                ->where('invoice_id', (int) $link['document_id'])
                ->where('payment_date', $transaction['transaction_date'])
                ->like('payment_note', 'Riconciliazione bancaria:', 'after')
                ->orderBy('payment_id', 'DESC')
                ->findAll() as $candidate) {
                if (abs(abs((float) $candidate['payment_amount']) - $amount) < 0.005) {
                    $payment = $candidate;
                    break;
                }
            }
        }

        if (! $payment) {
            return false;
        }

        return (bool) $payments->delete((int) $payment['payment_id']);
    }

    /** Il pagato torna indietro di quanto l'abbinamento lo aveva spostato, mai oltre lo zero. */
    private function unpayExpense(array $link): bool
    {
        $model   = new ExpenseModel();
        $expense = $model->findScoped((int) $link['document_id']);

        if (! $expense) {
            return false;
        }

        // Spesa nata da questo movimento: senza il movimento non esiste, e
        // lasciarla con il pagato a zero sarebbe un costo inventato.
        if (($expense['expense_source'] ?? '') === self::EXPENSE_SOURCE
            && (string) ($expense['expense_source_ref'] ?? '') === (string) $link['transaction_id']) {
            (new ExpensePaymentModel())->where('expense_id', (int) $expense['expense_id'])->delete();

            return (bool) $model->delete((int) $expense['expense_id']);
        }

        $sign = InvoiceMath::documentSign((float) $expense['expense_total']);
        $paid = (float) $expense['expense_paid'] - (float) $link['link_amount'];

        $model->update((int) $expense['expense_id'], [
            'expense_paid' => $sign < 0 ? min($paid, 0) : max($paid, 0),
        ]);

        if (function_exists('invalidate_finance_cache')) {
            invalidate_finance_cache();
        }

        return true;
    }

    /* ------------------------------------------------------------ regole */

    /**
     * Chiude un movimento che non è un documento, con un'etichetta.
     */
    public function classify(array $transaction, string $label, ?int $ruleId = null): bool
    {
        $label = trim($label);

        if ($label === '' || db_bool($transaction['is_reconciled'])) {
            return false;
        }

        return $this->transactions->update((int) $transaction['transaction_id'], [
            'transaction_label' => mb_substr($label, 0, 100),
            'rule_id'           => $ruleId,
            'invoice_id'        => null,
            'expense_id'        => null,
            'is_reconciled'     => true,
            'is_auto_matched'   => $ruleId !== null,
        ]);
    }

    /**
     * Applica le regole dell'azienda ai movimenti aperti: quelli indicati,
     * oppure tutti (dopo che si è creata una regola).
     *
     * Un movimento che ha un documento candidato citato in causale non si
     * classifica: "BONIFICO FATT 447 COMMISSIONI INCLUSE" è un incasso, non
     * una commissione.
     *
     * @param list<int>|null $ids
     * @return int movimenti classificati
     */
    public function applyRules(?array $ids = null): int
    {
        $rules = (new BankRuleModel())->getAllOrdered();

        if ($rules === [] || $ids === []) {
            return 0;
        }

        $query = $this->transactions->scopeToCompany()->where('is_reconciled', false);

        if ($ids !== null) {
            $query->whereIn('transaction_id', $ids);
        }

        $reconciler = new BankReconciler();
        $count      = 0;

        foreach ($query->findAll() as $transaction) {
            $rule = BankRuleMatcher::match($rules, $transaction);

            if ($rule === null) {
                continue;
            }

            $mentioned = array_filter($reconciler->candidatesFor($transaction), static fn ($c) => $c['mentioned']);

            if ($mentioned !== []) {
                continue;
            }

            // Regola «registra come spesa»: solo sulle uscite. Un'entrata che
            // la parola intercetta (un rimborso dello stesso esercente) resta
            // da guardare a mano, non diventa una spesa negativa.
            if (db_bool($rule['rule_creates_expense'] ?? false)) {
                if ((float) $transaction['transaction_amount'] < 0
                    && $this->recordExpense($transaction, (string) $rule['rule_label'],
                        ! empty($rule['expense_category_id']) ? (int) $rule['expense_category_id'] : null,
                        (int) $rule['rule_id']) === null) {
                    $count++;
                }

                continue;
            }

            if ($this->classify($transaction, (string) $rule['rule_label'], (int) $rule['rule_id'])) {
                $count++;
            }
        }

        return $count;
    }

    /* -------------------------------------------------------- transazioni */

    /**
     * Esegue $write in una transazione: commit solo se torna true e nessuna
     * query è stata rifiutata, rollback su false, su eccezione e su
     * transStatus() falso (una query respinta dentro una transazione non
     * lancia).
     */
    private function atomically(callable $write): bool
    {
        $db    = db_connect();
        $depth = $db->transDepth;

        try {
            if (! $db->transBegin()) {
                return false;
            }

            if ($write() !== true || $db->transStatus() === false) {
                throw new \RuntimeException('Scrittura di riconciliazione rifiutata');
            }

            return $db->transCommit();
        } catch (\Throwable $e) {
            while ($db->transDepth > $depth && $db->transRollback()) {
            }

            if ($depth === 0) {
                $db->resetTransStatus();
            }

            log_message('error', 'Riconciliazione annullata: ' . $e->getMessage());

            return false;
        }
    }
}
