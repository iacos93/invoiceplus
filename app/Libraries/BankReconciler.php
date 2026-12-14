<?php

namespace App\Libraries;

use App\Models\ExpenseModel;
use App\Models\InvoiceModel;
use App\Services\InvoiceMath;

/**
 * Abbinamento fra movimenti bancari e documenti.
 *
 * Un movimento in entrata si cerca fra le fatture emesse, uno in uscita fra le
 * spese. Non si abbina mai in automatico senza conferma: un movimento assegnato
 * al documento sbagliato produce una fattura "incassata" che non lo è, e
 * l'errore si scopre mesi dopo in fase di riconciliazione contabile. Qui si
 * propongono candidati con un punteggio, la scelta resta all'utente.
 *
 * Il punteggio combina quattro segnali, dal più al meno affidabile:
 *   - numero del documento citato nella causale  → quasi certezza
 *   - nome del cliente/fornitore nella causale   → quasi certezza
 *   - importo coincidente                        → forte
 *   - vicinanza fra le date                      → debole, serve a ordinare
 *
 * Il nome conta quanto il numero solo quando l'importo chiude esattamente il
 * residuo: da solo, o con un importo diverso, resta un candidato da confermare.
 */
class BankReconciler
{
    /**
     * Oltre questa distanza in giorni il documento non è più un candidato.
     *
     * Un anno, non pochi mesi: fra termini a 60/90 giorni, solleciti e ritardi,
     * una fattura di marzo saldata ad agosto è normale. A filtrare ci pensano i
     * segnali forti (numero in causale, importo), mentre la data serve solo a
     * ordinare i pari merito; una finestra stretta nascondeva in silenzio
     * abbinamenti legittimi.
     */
    private const MAX_DAYS = 365;

    /** Tolleranza sull'importo: arrotondamenti e commissioni di pochi centesimi. */
    private const AMOUNT_TOLERANCE = 0.02;

    /** Il nome del documento pesa meno del numero, ma più della sola data. */
    private const NAME_SCORE = 50;

    /** Particelle e forme giuridiche che non distinguono un nominativo. */
    private const NAME_STOPWORDS = [
        'SRL', 'SRLS', 'SPA', 'SNC', 'SAS', 'SAA', 'LTD', 'INC', 'GMBH', 'SARL',
        'ET', 'CIE', 'S', 'A', 'R', 'L', 'DI', 'DEL', 'DELLA', 'DELLO', 'DEI', 'DEGLI', 'DELLE',
        'IL', 'LO', 'LA', 'I', 'GLI', 'LE', 'UNIPERSONALE', 'SEDE', 'SECONDARIA',
        'SOCIETA', 'RESPONSABILITA', 'LIMITATA',
    ];

    /**
     * Cache per-istanza di fatture e spese aperte. Reconciliation::index()
     * crea un solo BankReconciler e chiama candidatesFor() una volta per
     * ogni movimento da abbinare: senza questa cache, ogni chiamata
     * rileggeva l'intera tabella fatture o spese con i relativi join --
     * con 200 movimenti e 5.000 fatture erano 200 query pesanti e circa un
     * milione di confronti PHP ad ogni caricamento della pagina.
     */
    private ?array $invoicesCache = null;

    private ?array $expensesCache = null;

    /** @var array<string, true>|null documenti già collegati a un movimento («tipo:id») */
    private ?array $linkedCache = null;

    /**
     * Documenti già collegati a un movimento. Un documento saldato si propone
     * una volta sola: senza questo filtro lo stesso incasso importato due
     * volte, o due bonifici dello stesso importo, si collegherebbero entrambi.
     *
     * @return array<string, true>
     */
    private function linked(): array
    {
        if ($this->linkedCache !== null) {
            return $this->linkedCache;
        }

        $db   = db_connect();
        $keys = [];

        foreach ($db->table('ip_bank_transaction_links')->select('link_type, document_id')->get()->getResultArray() as $row) {
            $keys[$row['link_type'] . ':' . $row['document_id']] = true;
        }

        foreach ($db->table('ip_bank_transactions')->select('invoice_id, expense_id')->groupStart()
            ->where('invoice_id >', 0)->orWhere('expense_id >', 0)->groupEnd()->get()->getResultArray() as $row) {
            if ((int) $row['invoice_id'] > 0) {
                $keys['invoice:' . $row['invoice_id']] = true;
            }
            if ((int) $row['expense_id'] > 0) {
                $keys['expense:' . $row['expense_id']] = true;
            }
        }

        return $this->linkedCache = $keys;
    }

    private function invoices(): array
    {
        return $this->invoicesCache ??= (new InvoiceModel())->getAllWithStatus('all', 0, 0);
    }

    private function expenses(): array
    {
        return $this->expensesCache ??= (new ExpenseModel())->getAll(0, 0, '');
    }

    /**
     * Candidati per un movimento, dal più probabile.
     *
     * Il verso del movimento dice in quale insieme cercare, e le note di
     * credito stanno dalla parte opposta del loro documento: un'uscita può
     * essere il pagamento di una spesa ma anche il rimborso di una nota di
     * credito emessa a un cliente; un'entrata può essere l'incasso di una
     * fattura ma anche il rimborso di una nota di credito ricevuta da un
     * fornitore. Prima le note di credito, negative, non trovavano mai
     * l'importo (il confronto era solo su importi positivi) e una nota emessa
     * citata in causale veniva proposta per un incasso.
     *
     * @return list<array{type: string, id: int, label: string, date: string, amount: float, score: int, reasons: list<string>, open: float, covered: float, mentioned: bool, named: bool, settled: bool, exact: bool, targets?: list<string>}>
     */
    public function candidatesFor(array $transaction): array
    {
        $amount = (float) $transaction['transaction_amount'];

        $candidates = $amount >= 0
            ? array_merge($this->matchInvoices($transaction, $amount, 1), $this->matchExpenses($transaction, $amount, -1))
            : array_merge($this->matchExpenses($transaction, abs($amount), 1), $this->matchInvoices($transaction, abs($amount), -1));

        return $this->best(array_merge($candidates, $this->combinations($candidates, abs($amount))));
    }

    /**
     * La data della fattura citata in causale, quando precede l'archivio.
     *
     * Le fatture di prima dell'adozione stanno nel gestionale precedente:
     * l'incasso di febbraio di una fattura di dicembre non trova niente, e la
     * riga diceva solo «Nessun documento corrispondente», come se mancasse
     * un documento da cercare. Se la causale cita una fattura con la sua data
     * («Fatt. n. 109 del 11-12-2025») e quella data è anteriore alla prima
     * fattura emessa in archivio, il documento non c'è per costruzione: lo si
     * dice, e il movimento si classifica invece di abbinarlo.
     *
     * Solo per gli incassi, e solo con una data attaccata al numero dopo la
     * parola fattura: una data qualunque nella causale è spesso quella del
     * mandato o della valuta. Con l'archivio vuoto non si dice niente.
     *
     * @return string|null data citata «AAAA-MM-GG»
     */
    public function priorInvoiceDate(array $transaction): ?string
    {
        if ((float) $transaction['transaction_amount'] <= 0) {
            return null;
        }

        $first = $this->firstInvoiceDate();
        $cited = self::citedInvoiceDate((string) ($transaction['transaction_description'] ?? ''));

        return $first !== null && $cited !== null && $cited < $first ? $cited : null;
    }

    /** Data della prima fattura emessa (non bozza) dell'azienda attiva. */
    private function firstInvoiceDate(): ?string
    {
        $first = null;

        foreach ($this->invoices() as $invoice) {
            if ((int) $invoice['invoice_status_id'] === 1 || (float) ($invoice['invoice_total'] ?? 0) <= 0) {
                continue;
            }

            $date = substr((string) $invoice['invoice_date_created'], 0, 10);

            if ($date !== '' && ($first === null || $date < $first)) {
                $first = $date;
            }
        }

        return $first;
    }

    /**
     * «FATT N 109 DEL 11 12 2025»: dopo la parola fattura, entro poche parole,
     * un numero seguito dalla sua data. Si prova la data dopo ogni parte
     * numerica, così vale anche per «Fattura 2025/109 del …».
     */
    private static function citedInvoiceDate(string $description): ?string
    {
        $words = self::words($description);

        foreach ($words as $i => $word) {
            if (! in_array($word, self::INVOICE_WORDS, true)) {
                continue;
            }

            // Dopo il primo numero la data si cerca dopo ogni parte del
            // numero citato, cifre o suffisso breve («109/PA del …»); una
            // parola lunga senza cifre chiude la ricerca: quel che segue non
            // è più il numero della fattura.
            $number = false;

            for ($j = $i + 1; $j <= $i + 4 && isset($words[$j]); $j++) {
                $word = $words[$j];

                if (! $number && in_array($word, self::NUMBER_WORDS, true)) {
                    continue;
                }

                if (ctype_digit($word)) {
                    $number = true;
                } elseif (! preg_match('/\d/', $word) && strlen($word) > 3) {
                    break;
                }

                if ($number && ($date = self::dateAfterNumber($words, $j + 1)) !== null) {
                    return $date;
                }
            }
        }

        return null;
    }

    /**
     * Dati che servono a valle oltre al punteggio: il residuo nel verso del
     * movimento (per ripartire un bonifico su più documenti), se il numero è
     * citato e se il movimento chiude esattamente il residuo.
     *
     * @param list<string> $reasons
     * @return array{open: float, covered: float, mentioned: bool, named: bool, settled: bool, exact: bool}
     */
    private static function signals(array $reasons, float $open, float $amount): array
    {
        return [
            'open'      => round($open, 2),
            'covered'   => 0.0,
            'mentioned' => in_array('numero documento nella causale', $reasons, true),
            'named'     => in_array('nome corrispondente nella causale', $reasons, true),
            'settled'   => abs($open) <= 0.004,
            'exact'     => abs($open - $amount) <= self::AMOUNT_TOLERANCE,
        ];
    }

    /**
     * Un bonifico che salda più documenti: la causale ne cita due o più dello
     * stesso tipo ("saldo fatt. 447 e 448"). Si propongono insieme, con i
     * residui ripartiti nell'ordine; se la somma dei residui è l'importo del
     * movimento la proposta passa davanti a quelle singole, altrimenti resta
     * un'alternativa da valutare.
     *
     * Solo i documenti citati: combinare documenti per sola somma di importi
     * troverebbe coincidenze fra fatture di clienti diversi.
     *
     * @param list<array<string, mixed>> $candidates
     * @return list<array<string, mixed>>
     */
    private function combinations(array $candidates, float $amount): array
    {
        $combined = [];

        foreach (['invoice', 'expense'] as $type) {
            $mentioned = array_values(array_filter($candidates,
                static fn ($c) => $c['type'] === $type && $c['mentioned'] && $c['open'] >= -0.004));

            if (count($mentioned) < 2) {
                continue;
            }

            usort($mentioned, static fn ($a, $b) => strcmp((string) $a['date'], (string) $b['date']));

            $open    = array_sum(array_column($mentioned, 'open'));
            $covered = 0.0;

            // Un documento già saldato citato in causale non ha residuo, ma il
            // suo importo fa parte del pagamento: «80 e 81» da 122 + 244 = 366
            // deve riconoscersi come saldo esatto anche se la 81 è l'unica
            // ancora aperta.
            foreach ($mentioned as $candidate) {
                if ($candidate['settled']) {
                    $covered += abs((float) $candidate['amount']);
                }
            }

            $totale = $open + $covered;
            $exact  = abs($totale - $amount) <= self::AMOUNT_TOLERANCE;

            $combined[] = [
                'type'      => 'multi',
                'id'        => 0,
                'targets'   => array_map(static fn ($c) => $c['type'] . ':' . $c['id'], $mentioned),
                'label'     => ($type === 'invoice' ? 'Fatture ' : 'Spese ')
                    . implode(' + ', array_map(static fn ($c) => strtok((string) $c['label'], ' '), $mentioned)),
                'date'      => (string) $mentioned[0]['date'],
                'amount'    => round($totale, 2),
                // Sopra a ogni candidato singolo (al massimo 60+30+10) quando
                // la somma torna, sotto quando non torna.
                'score'     => $exact ? 110 : 65,
                'reasons'   => $exact
                    ? ['numeri dei documenti nella causale', 'somma dei residui e dei documenti già saldati corrispondente']
                    : ['numeri dei documenti nella causale'],
                'open'      => round($open, 2),
                'covered'   => round($covered, 2),
                'mentioned' => true,
                'named'     => false,
                'settled'   => false,
                'exact'     => $exact,
            ];
        }

        return $combined;
    }

    /**
     * I documenti da abbinare senza chiedere, oppure null.
     *
     * Solo quando un segnale forte dice la stessa cosa e nessun altro documento
     * lo contende: il numero o il nominativo è citato in causale e il movimento
     * chiude esattamente il residuo (di un documento o della combinazione
     * citata). Un altro documento citato per numero blocca comunque, anche con
     * importo diverso; uno con lo stesso nome blocca solo se chiude a sua volta
     * lo stesso importo, così due spese dello stesso fornitore restano
     * distinte dalla cifra. Un dubbio qualsiasi lascia il movimento all'utente,
     * perché un incasso sulla fattura sbagliata si scopre solo in quadratura.
     *
     * @return list<string>|null obiettivi "tipo:id"
     */
    public function autoTargetsFor(array $transaction): ?array
    {
        $candidates = $this->candidatesFor($transaction);
        $best       = $candidates[0] ?? null;

        if ($best === null || ! ($best['mentioned'] || $best['named']) || ! $best['exact']) {
            return null;
        }

        $targets = $best['type'] === 'multi' ? $best['targets'] : [$best['type'] . ':' . $best['id']];

        foreach (array_slice($candidates, 1) as $other) {
            $otherTargets = $other['type'] === 'multi' ? $other['targets'] : [$other['type'] . ':' . $other['id']];

            if (array_diff($otherTargets, $targets) === []) {
                continue;
            }

            if ($other['mentioned'] || ($other['named'] && $other['exact'])) {
                return null;
            }
        }

        return $targets;
    }

    /**
     * Il documento va nel verso cercato? $sign = 1 per i documenti ordinari,
     * -1 per le note di credito (totale negativo). Un documento a zero non è
     * candidato a nessun movimento.
     */
    private static function hasSign(float $total, int $sign): bool
    {
        return $total * $sign > 0;
    }

    /**
     * Gli importi con cui un movimento «corrisponde» a un documento.
     *
     * Su un documento ancora aperto solo il residuo: un incasso pari al
     * totale di una fattura già pagata in parte, o di una in split payment (la
     * PA versa l'imponibile, il residuo), la pagherebbe più del dovuto — il
     * form dei pagamenti lo rifiuta, e la proposta non deve suggerirlo. Su un
     * documento saldato il residuo è zero e il movimento è la prova di un
     * incasso già registrato: lì valgono il totale e il dovuto.
     *
     * @param list<float> $settledAmounts
     * @return list<float>
     */
    private static function comparableAmounts(bool $settled, float $open, array $settledAmounts): array
    {
        return $settled ? $settledAmounts : [$open];
    }

    private function matchInvoices(array $transaction, float $amount, int $sign = 1): array
    {
        $candidates = [];

        foreach ($this->invoices() as $invoice) {
            // Le bozze non sono ancora crediti: un incasso non può riferirsi a
            // un documento mai emesso.
            if ((int) $invoice['invoice_status_id'] === 1) {
                continue;
            }

            $balance = (float) ($invoice['invoice_balance'] ?? 0);
            $total   = (float) ($invoice['invoice_total'] ?? 0);
            $number  = (string) ($invoice['invoice_number'] ?? '');

            if (!self::hasSign($total, $sign)) {
                continue;
            }

            // Già saldata e già collegata a un altro movimento: non si propone
            // di nuovo.
            $settled = abs($balance) <= 0.004;
            if ($settled && isset($this->linked()['invoice:' . $invoice['invoice_id']])) {
                continue;
            }

            // Quanto il cliente versa davvero: con lo split payment la PA
            // paga l'imponibile, non il totale (un bonifico da 3.600 per una
            // fattura da 4.392).
            $due = InvoiceMath::amountDue(
                $total,
                (float) ($invoice['invoice_item_tax_total'] ?? 0) + (float) ($invoice['invoice_tax_total'] ?? 0),
                $invoice['invoice_vat_exigibility'] ?? null,
                (float) ($invoice['invoice_withholding_amount'] ?? 0)
            );

            // Importi portati nel verso del movimento: il residuo di una nota
            // di credito (-1.049) è un rimborso di 1.049. Il totale e il
            // dovuto contano solo per una fattura già saldata, a cui il
            // movimento si collega come prova; su una aperta può arrivare al
            // massimo il residuo (vedi self::comparableAmounts()).
            $score = $this->score(
                $transaction,
                $amount,
                self::comparableAmounts($settled, $balance * $sign, [$total * $sign, $due * $sign]),
                $number,
                format_client($invoice),
                (string) $invoice['invoice_date_created'],
                $reasons
            );

            if ($score <= 0) {
                continue;
            }

            $candidates[] = [
                'type'    => 'invoice',
                'id'      => (int) $invoice['invoice_id'],
                'label'   => ($sign < 0 ? 'Nota di credito ' : '')
                    . trim(($number ?: '#' . $invoice['invoice_id']) . ' — ' . format_client($invoice))
                    . ($settled ? ' (già saldata)' : ''),
                'date'    => (string) $invoice['invoice_date_created'],
                'amount'  => $total,
                'score'   => $score,
                'reasons' => $reasons,
            ] + self::signals($reasons, $balance * $sign, $amount);
        }

        return $candidates;
    }

    private function matchExpenses(array $transaction, float $amount, int $sign = 1): array
    {
        $candidates = [];

        foreach ($this->expenses() as $expense) {
            $open  = (float) $expense['expense_total'] - (float) $expense['expense_paid'];
            $total = (float) $expense['expense_total'];

            if (!self::hasSign($total, $sign)) {
                continue;
            }

            $settled = abs($open) <= 0.004;
            if ($settled && isset($this->linked()['expense:' . $expense['expense_id']])) {
                continue;
            }

            $score = $this->score(
                $transaction,
                $amount,
                self::comparableAmounts($settled, $open * $sign, [$total * $sign]),
                (string) ($expense['expense_number'] ?? ''),
                (string) ($expense['supplier_name'] ?? ''),
                (string) $expense['expense_date'],
                $reasons
            );

            if ($score <= 0) {
                continue;
            }

            $candidates[] = [
                'type'    => 'expense',
                'id'      => (int) $expense['expense_id'],
                'label'   => ($sign < 0 ? 'Nota di credito ' : '')
                    . trim(($expense['expense_number'] ?: '—') . ' — ' . $expense['supplier_name'])
                    . ($settled ? ' (già saldata)' : ''),
                'date'    => (string) $expense['expense_date'],
                'amount'  => $total,
                'score'   => $score,
                'reasons' => $reasons,
            ] + self::signals($reasons, $open * $sign, $amount);
        }

        return $candidates;
    }

    /**
     * Punteggio di un candidato. $amounts contiene gli importi accettabili,
     * scelti da comparableAmounts(): il residuo di un documento aperto (anche
     * dopo un acconto), totale e dovuto di uno già saldato.
     *
     * @param list<float> $amounts
     * @param list<string>|null $reasons popolato con le motivazioni
     */
    private function score(array $transaction, float $amount, array $amounts, string $number, string $name, string $date, ?array &$reasons): int
    {
        $reasons = [];
        $score   = 0;

        $days = $this->daysBetween((string) $transaction['transaction_date'], $date);

        if ($days === null || $days > self::MAX_DAYS) {
            return 0;
        }

        $description = (string) ($transaction['transaction_description'] ?? '');

        $mentioned    = $number !== '' && $this->mentions($description, $number);
        $documentDate = substr($date, 0, 10);
        $citedDate    = $mentioned ? $this->citedDate($description, $number) : null;

        // La causale che cita numero e data («Fatt. n. 109 del 11-12-2025»)
        // identifica un documento preciso: un omonimo di un altro anno non è
        // quel documento, nemmeno se è più vicino al movimento o ha lo stesso
        // importo (i servizi ricorrenti ripetono cifra e cliente ogni anno),
        // perciò non si propone affatto. Chiude invece il segnale del numero
        // anche un documento datato dopo il movimento: quel numero, alla data
        // del pagamento, non esisteva ancora. Restano nome e importo, che
        // possono valere per un acconto ricevuto prima dell'emissione.
        if ($citedDate !== null && $citedDate !== $documentDate) {
            return 0;
        }

        if ($mentioned && $documentDate > substr((string) $transaction['transaction_date'], 0, 10)) {
            $mentioned = false;
        }

        if ($mentioned) {
            $score   += 60;
            $reasons[] = 'numero documento nella causale';

            if ($citedDate !== null) {
                $reasons[] = 'data del documento nella causale';
            }
        }

        if ($name !== '' && self::mentionsName($description, $name)) {
            $score     += self::NAME_SCORE;
            $reasons[] = 'nome corrispondente nella causale';
        }

        foreach ($amounts as $candidateAmount) {
            if ($candidateAmount > 0 && abs($candidateAmount - $amount) <= self::AMOUNT_TOLERANCE) {
                $score   += 30;
                $reasons[] = 'importo corrispondente';
                break;
            }
        }

        // Nessuno dei due segnali forti: non è un candidato, la sola vicinanza
        // di data non significa niente.
        if ($score === 0) {
            return 0;
        }

        // La data avvicina i pari merito senza mai determinare da sola: il
        // bonus si esaurisce nei primi mesi, oltre non distingue più.
        $score += max(0, 10 - (int) floor($days / 30));

        if ($days <= 15) {
            $reasons[] = 'data ravvicinata';
        }

        return $score;
    }

    /**
     * Il numero compare nella causale?
     *
     * Il confronto è per parole, non per sottostringa: tolti i separatori e
     * cercato "447" dentro la causale, lo si trovava anche in un CRO o in un
     * IBAN ("0034471209"), e il documento saliva in cima con 60 punti per
     * una coincidenza di cifre. Le parole sono le sequenze di lettere e
     * cifre, con gli zeri iniziali tolti ai numeri ("000447" vale "447").
     *
     * Il documento è citato quando:
     *   - tutte le parti del numero compaiono di seguito ("2026/A/447",
     *     "2026-A-447", "2026 A 447") o fuse in una parola sola ("2026A447");
     *   - oppure compare da solo il progressivo, cioè l'unica parte numerica
     *     che non è un anno ("FATT 447", "447/2026"): le banche e i clienti
     *     abbreviano così. Deve avere almeno tre cifre, altrimenti "12"
     *     coinciderebbe con un giorno o un mese.
     */
    private function mentions(string $description, string $number): bool
    {
        $words  = self::words($description);
        $parts  = self::words($number);
        $joined = implode('', $parts);

        if ($parts === []) {
            return false;
        }

        // Numeri brevi ("93"): da soli coinciderebbero con giorni, mesi,
        // quantità. Valgono solo subito dopo la parola fattura, con o senza
        // "n."/"nr." in mezzo: "Fattura n.93", "FT.93", "FATT 7".
        if (strlen($joined) < 3) {
            return count($parts) === 1 && ctype_digit($parts[0]) && self::afterInvoiceWord($words, $parts[0]);
        }

        if (in_array($joined, $words, true)) {
            return true;
        }

        $count = count($parts);

        for ($i = 0, $last = count($words) - $count; $i <= $last; $i++) {
            if (array_slice($words, $i, $count) === $parts) {
                return true;
            }
        }

        // Solo il progressivo: ha senso se nel numero ce n'è uno solo.
        $progressives = array_values(array_filter(
            $parts,
            static fn(string $p): bool => ctype_digit($p) && !preg_match('/^(19|20)\d{2}$/', $p)
        ));

        if ($count <= 1 || count($progressives) !== 1 || strlen($progressives[0]) < 3) {
            return false;
        }

        $progressive = $progressives[0];
        $years       = array_values(array_filter(
            $parts,
            static fn(string $p): bool => preg_match('/^(19|20)\d{2}$/', $p) === 1
        ));

        foreach ($words as $i => $word) {
            if ($word !== $progressive) {
                continue;
            }

            // «2025/447» accanto a un documento «2026/447» è la citazione di
            // un omonimo, non un'abbreviazione di questo: l'anno attaccato al
            // progressivo fa parte del numero citato, e se è diverso il
            // documento è un altro. Si guarda l'occasione successiva, perché
            // la stessa causale può citare entrambi («447/2025 e 447/2026»).
            $foreignYear = false;

            foreach ([$i - 1, $i + 1] as $neighbor) {
                if ($years !== []
                    && isset($words[$neighbor])
                    && preg_match('/^(19|20)\d{2}$/', $words[$neighbor]) === 1
                    && ! in_array($words[$neighbor], $years, true)) {
                    $foreignYear = true;
                }
            }

            if (! $foreignYear) {
                return true;
            }
        }

        return false;
    }

    /** Mesi come li scrivono le causali che citano la data per esteso. */
    private const MONTH_WORDS = [
        'GEN' => 1, 'GENNAIO' => 1, 'FEB' => 2, 'FEBBRAIO' => 2,
        'MAR' => 3, 'MARZO' => 3, 'APR' => 4, 'APRILE' => 4,
        'MAG' => 5, 'MAGGIO' => 5, 'GIU' => 6, 'GIUGNO' => 6,
        'LUG' => 7, 'LUGLIO' => 7, 'AGO' => 8, 'AGOSTO' => 8,
        'SET' => 9, 'SETTEMBRE' => 9, 'OTT' => 10, 'OTTOBRE' => 10,
        'NOV' => 11, 'NOVEMBRE' => 11, 'DIC' => 12, 'DICEMBRE' => 12,
    ];

    /**
     * La data con cui la causale identifica il documento, subito dopo il
     * numero citato: «Fatt. n. 109 del 11-12-2025». Vale solo attaccata al
     * numero (con l'eventuale «del» in mezzo): una data altrove nella
     * causale è il mandato o il pagamento, non il documento, e usarla per
     * escludere scarterebbe documenti giusti. Per la stessa ragione non si
     * scorre oltre: se dopo il numero non c'è una data, non ce n'è una citata.
     *
     * @return string|null data «AAAA-MM-GG»
     */
    private function citedDate(string $description, string $number): ?string
    {
        $words = self::words($description);
        $parts = self::words($number);

        if ($words === [] || $parts === []) {
            return null;
        }

        $count        = count($parts);
        $joined       = implode('', $parts);
        $progressives = array_values(array_filter(
            $parts,
            static fn(string $p): bool => ctype_digit($p) && !preg_match('/^(19|20)\d{2}$/', $p)
        ));
        $ends = [];

        foreach ($words as $i => $word) {
            if ($word === $joined) {
                $ends[] = $i + 1;
            }

            if (array_slice($words, $i, $count) === $parts) {
                $ends[] = $i + $count;
            }

            if ($count === 1 && $word === $parts[0]) {
                $ends[] = $i + 1;
            } elseif ($count > 1 && count($progressives) === 1 && $word === $progressives[0]) {
                $ends[] = $i + 1;
            }
        }

        foreach (array_unique($ends) as $end) {
            $date = self::dateAfterNumber($words, $end);

            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    /**
     * La data che segue immediatamente una parola data, nelle forme in cui
     * le causali la scrivono: 11-12-2025, 11/12/2025, 2025-12-11,
     * «11 dicembre 2025». Tra numero e data si saltano solo «del» e la
     * congiunzione con il numero successivo di una serie («80 e 81 del …»:
     * la data segue l'ultimo numero ma identifica entrambi i documenti).
     *
     * @param list<string> $words
     * @return string|null data «AAAA-MM-GG»
     */
    private static function dateAfterNumber(array $words, int $index): ?string
    {
        $skip = ['DEL', 'DELLA', 'DELLO', 'DELL', 'DEI', 'DEGLI', 'DI', 'IN', 'DATA'];

        for ($guard = 0; $guard < 6 && isset($words[$index]); $guard++) {
            if (in_array($words[$index], $skip, true)) {
                $index++;
                continue;
            }

            if (in_array($words[$index], self::CONJUNCTION_WORDS, true)
                && isset($words[$index + 1]) && ctype_digit($words[$index + 1])) {
                $index += 2;
                continue;
            }

            break;
        }

        if (! isset($words[$index + 2])) {
            return null;
        }

        [$a, $b, $c] = [$words[$index], $words[$index + 1], $words[$index + 2]];

        if (ctype_digit($a) && ctype_digit($b) && ctype_digit($c)) {
            if (strlen($a) <= 2 && strlen($b) <= 2 && strlen($c) === 4
                && checkdate((int) $b, (int) $a, (int) $c)) {
                return sprintf('%04d-%02d-%02d', (int) $c, (int) $b, (int) $a);
            }

            if (strlen($a) === 4 && strlen($b) <= 2 && strlen($c) <= 2
                && checkdate((int) $b, (int) $c, (int) $a)) {
                return sprintf('%04d-%02d-%02d', (int) $a, (int) $b, (int) $c);
            }
        }

        $month = self::MONTH_WORDS[$b] ?? null;

        if ($month !== null && ctype_digit($a) && strlen($a) <= 2
            && ctype_digit($c) && strlen($c) === 4
            && checkdate($month, (int) $a, (int) $c)) {
            return sprintf('%04d-%02d-%02d', (int) $c, $month, (int) $a);
        }

        return null;
    }

    /**
     * Il nominativo del documento compare nella causale?
     *
     * Le banche scrivono il nome in modo diverso dall'anagrafica (maiuscole,
     * forma giuridica abbreviata, apostrofi, "Wallet digitale" attaccato): si
     * confrontano le parole significative, in sequenza, dopo aver tolto le
     * particelle e le forme giuridiche che non distinguono nessuno. Non basta
     * una parola corta da sola, altrimenti "La" o "SP" troverebbero qualunque
     * causale.
     */
    private static function mentionsName(string $description, string $name): bool
    {
        $hay    = self::nameWords($description);
        $needle = self::nameWords($name);

        if ($needle === []) {
            return false;
        }

        if (count($needle) === 1 && strlen($needle[0]) < 5) {
            return false;
        }

        for ($i = 0, $last = count($hay) - count($needle); $i <= $last; $i++) {
            if (array_slice($hay, $i, count($needle)) === $needle) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function nameWords(string $value): array
    {
        // TRANSLIT su macOS separa l'accento con un backtick ("Citt`a"): le
        // parole non tornerebbero più uguali a quelle della causale. Si
        // sostituiscono le vocali accentate comuni e poi si butta via il
        // rimanente non-ASCII, senza introdurre caratteri spurii.
        $folded = strtr($value, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
            'À' => 'A', 'Á' => 'A', 'È' => 'E', 'É' => 'E', 'Ì' => 'I',
            'Ò' => 'O', 'Ù' => 'U', 'Ç' => 'C', 'Ñ' => 'N',
        ]);
        $ascii = iconv('UTF-8', 'ASCII//IGNORE', $folded);

        return array_values(array_filter(
            self::words($ascii === false ? $value : $ascii),
            static fn (string $word): bool => !in_array($word, self::NAME_STOPWORDS, true)
        ));
    }

    private const INVOICE_WORDS = ['FATTURA', 'FATTURE', 'FATT', 'FT', 'FAT', 'INVOICE'];

    private const NUMBER_WORDS = ['N', 'NR', 'NRR', 'NUM', 'NUMERO', 'NO'];

    /** Congiunzioni fra più numeri della stessa causale: «fatture 80 e 81». */
    private const CONJUNCTION_WORDS = ['E', 'ED', 'AND'];

    /** @param list<string> $words */
    private static function afterInvoiceWord(array $words, string $number): bool
    {
        $index = array_search($number, $words, true);

        if ($index === false || $index === 0) {
            return false;
        }

        // Si guarda indietro oltre «nrr.» e oltre gli altri numeri della
        // serie: in «FATTURE NRR 80 E 81» anche l'81 è citato, non solo l'80.
        for ($i = $index - 1, $salti = 0; $i >= 0 && $salti < 5; $i--, $salti++) {
            $word = $words[$i];

            // Si saltano solo i numeri della stessa serie: un anno a quattro
            // cifre non può essere il «44» di «FATTURA 2026/44».
            if (in_array($word, self::NUMBER_WORDS, true)
                || in_array($word, self::CONJUNCTION_WORDS, true)
                || (ctype_digit($word) && strlen($word) <= strlen($number))) {
                continue;
            }

            return in_array($word, self::INVOICE_WORDS, true);
        }

        return false;
    }

    /**
     * Parole di una stringa: sequenze di lettere e cifre in maiuscolo, con i
     * numeri senza zeri iniziali.
     *
     * @return list<string>
     */
    private static function words(string $value): array
    {
        preg_match_all('/[A-Z0-9]+/', strtoupper($value), $matches);

        return array_map(
            static fn(string $w): string => ctype_digit($w) ? (ltrim($w, '0') ?: '0') : $w,
            $matches[0]
        );
    }

    private function daysBetween(string $a, string $b): ?int
    {
        $timeA = strtotime(substr($a, 0, 10));
        $timeB = strtotime(substr($b, 0, 10));

        if (!$timeA || !$timeB) {
            return null;
        }

        return (int) floor(abs($timeA - $timeB) / 86400);
    }

    /**
     * I migliori candidati, al massimo cinque: un elenco più lungo non aiuta a
     * decidere, lo rende solo più faticoso.
     */
    private function best(array $candidates): array
    {
        usort($candidates, static fn($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($candidates, 0, 5);
    }
}
