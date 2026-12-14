<?php

namespace App\Controllers;

use App\Models\BankAccountModel;
use App\Libraries\F24ReceiptParser;
use App\Libraries\UploadGuard;
use App\Models\F24LineModel;
use App\Models\F24Model;
use App\Models\F24ReceiptModel;
use App\Services\F24Lines;
use App\Services\F24Overdue;
use App\Services\F24VatCredit;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * F24 controller — deleghe di pagamento delle imposte.
 */
class F24 extends BaseController
{
    protected F24Model $model;

    public function __construct()
    {
        $this->model = new F24Model();
    }

    public function index()
    {
        $request = service('request');
        $state   = (string) ($request->getGet('state') ?? '');
        $state   = in_array($state, ['open', 'paid'], true) ? $state : '';

        $ordine = \App\Libraries\ListSort::leggi(['due', 'period', 'amount', 'paid']);

        $items = \App\Libraries\ListSort::ordinaRighe(
            $this->model->getAll(selected_year(), $state),
            [
                'due'    => ['f24_due_date'],
                'period' => ['f24_period'],
                'amount' => ['f24_amount'],
                'paid'   => ['f24_paid_date'],
            ],
            $ordine['sort'],
            $ordine['dir']
        );

        // Debito e credito di ogni delega dalle sue righe tributi, in una
        // query sola: l'elenco dice quanto si è versato e quanto compensato
        // senza aprire la scheda, e il piè di tabella li totalizza.
        $lineTotals  = (new F24LineModel())->totalsByF24(array_map('intval', array_column($items, 'f24_id')));
        $total       = 0.0;
        $open        = 0.0;
        $debitTotal  = 0.0;
        $creditTotal = 0.0;

        foreach ($items as &$item) {
            $total += (float) $item['f24_amount'];
            if (empty($item['f24_paid_date'])) {
                $open += (float) $item['f24_amount'];
            }

            $righe          = $lineTotals[(int) $item['f24_id']] ?? ['debit' => 0.0, 'credit' => 0.0];
            $item['f24_debit_total']  = $righe['debit'];
            $item['f24_credit_total'] = $righe['credit'];
            $debitTotal  += $righe['debit'];
            $creditTotal += $righe['credit'];
        }
        unset($item);

        // Le scadute si contano sulle righe mostrate, con la stessa data di
        // oggi per badge e riepilogo: altrimenti a cavallo di mezzanotte una
        // riga direbbe «1 giorno di ritardo» e il totale non la conterebbe.
        $today = date('Y-m-d');

        return view('f24/index', [
            'sort' => $ordine['sort'],
            'dir'  => $ordine['dir'],
            'items'         => $items,
            'state'         => $state,
            'today'         => $today,
            'period_totals' => [
                'count'   => count($items),
                'total'   => $total,
                'debit'   => round($debitTotal, 2),
                'credit'  => round($creditTotal, 2),
                'balance' => $open,
                'overdue' => F24Overdue::totals($items, $today),
            ],
        ]);
    }

    public function form(?int $id = null)
    {
        $request = service('request');

        if ($request->getMethod() === 'POST') {
            $post = $request->getPost();

            // Perimetro azienda anche in scrittura: la GET controlla già
            // l'appartenenza, ma il POST con lo stesso id la scavalcherebbe
            // (update() filtra solo per chiave primaria).
            if ($id && !$this->model->findScoped($id)) {
                throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
            }

            // L'importo vuoto resta vuoto, non diventa zero: la regola
            // required del modello lo rifiuta con un avviso sul campo, mentre
            // con lo `?: 0` di prima passava come delega a saldo zero. Lo zero
            // scritto davvero (0,00) è ancora un importo valido.
            $post['f24_amount']    = standardize_amount($post['f24_amount'] ?? '');
            $post['f24_due_date']  = date_to_mysql($post['f24_due_date'] ?? '');
            $post['f24_paid_date'] = !empty($post['f24_paid_date']) ? date_to_mysql($post['f24_paid_date']) : null;

            // Con le righe dei tributi l'importo è il loro saldo, non una
            // cifra scritta a parte che potrebbe non tornare.
            $parsed = F24Lines::fromPost($post, static fn (string $v): string => (string) standardize_amount($v));

            // Quietanza caricata a mano: è la strada per quelle che
            // l'importazione non ha saputo abbinare.
            $receipt = $this->formReceiptFile();

            // La quietanza appena caricata dice lei tributi, importo, data e
            // protocollo: si legge qui, prima della validazione, così il
            // modulo si può salvare partendo dal solo PDF — è il documento,
            // non una trascrizione. La lettura dal vivo mentre si sceglie il
            // file sta in parseReceipt(); questo è il ripiego per chi salva
            // senza averla vista comparire.
            $linesFromReceipt = false;
            $amountBefore     = (string) ($post['f24_amount'] ?? '');
            $post             = $this->fillFromUploadedReceipt($post, $receipt, $parsed, $linesFromReceipt, $amountBefore);

            // Le righe scritte a mano vincono: l'importo è il loro saldo.
            // Le righe lette dalla quietanza hanno già portato il loro saldo
            // (o sono state scartate se l'importo scritto a mano diceva altro).
            if ($parsed['lines'] !== [] && !$linesFromReceipt) {
                $post['f24_amount'] = number_format(F24Lines::balance($parsed['lines']), 2, '.', '');
            }

            if ($parsed['errors'] === [] && $this->model->validate($post)) {
                $dbArray = $this->model->dbArrayFromPost($post);

                if (!$id) {
                    $dbArray['f24_date_created'] = date('Y-m-d H:i:s');
                }

                // Il modello F24 è un documento da conservare: si allega il
                // file ricevuto, non si ridigitano i tributi riga per riga.
                // Il form accetta PDF e scansioni JPG/PNG, quindi il controllo
                // è quello degli allegati; un PDF resta comunque vincolato al
                // MIME application/pdf.
                // «Nessuna riga» può voler dire due cose: non le ho ancora
                // scritte, oppure le ho cancellate di proposito. Nel secondo
                // caso il flag impedisce alla scheda di rileggerle dal PDF
                // della quietanza, rimettendole come se niente fosse.
                $before       = $id ? $this->model->findScoped($id) : null;
                $hadLines     = $id && (new F24LineModel())->forF24($id) !== [];
                $newReceipt   = $receipt instanceof UploadedFile && $receipt->getError() !== UPLOAD_ERR_NO_FILE;
                $keptExisting = $id && !empty($before['f24_receipt_file']) && !$newReceipt;

                if ($parsed['lines'] !== []) {
                    $dbArray['f24_lines_ignored'] = false;
                } elseif ($hadLines || db_bool($before['f24_lines_ignored'] ?? false)) {
                    $dbArray['f24_lines_ignored'] = true;
                } elseif ($keptExisting) {
                    // Con la quietanza già allegata «nessuna riga nel POST»
                    // non vuol dire sempre «tolte di proposito»: se il PDF
                    // non si lascia leggere, nessuna riga è mai comparsa da
                    // togliere, e marcare il flag spegnerebbe per sempre
                    // rilettura e avviso — una correzione del parser non
                    // ritroverebbe più i tributi su questa delega. Il flag
                    // scatta solo se le righe c'erano, lette dal PDF e
                    // mostrate nel modulo, e chi salva le ha tolte.
                    $letta = $this->readStoredReceipt((array) $before);

                    if (($letta['lines'] ?? []) !== []) {
                        $dbArray['f24_lines_ignored'] = true;
                    }
                }

                $file = $request->getFile('f24_file');

                $uploadErrors = [];

                $fileReason = $this->uploadReason($file, UploadGuard::KIND_ATTACHMENT);

                if ($fileReason !== null) {
                    $uploadErrors['f24_file'] = 'Modello non valido: ' . $fileReason;
                }

                $receiptReason = $this->uploadReason($receipt, UploadGuard::KIND_ATTACHMENT);

                if ($receiptReason !== null) {
                    $uploadErrors['f24_receipt_file'] = 'Quietanza non valida: ' . $receiptReason;
                }

                if ($uploadErrors !== []) {
                    // La vista non mostra errori sui campi file: il messaggio
                    // passa dal banner di layout, che è l'unico punto visibile
                    // senza toccare il form.
                    session()->setFlashdata('alert_error', implode(' ', $uploadErrors));

                    return redirect()->to($id ? '/f24/form/' . $id : '/f24/form');
                }

                // I file sostituiti si cancellano solo a salvataggio riuscito:
                // se la scrittura fallisce la riga punta ancora ai vecchi, e i
                // nuovi appena scritti sono quelli da togliere.
                $previous = $id ? $this->model->findScoped($id) : null;
                $replaced = [];
                $written  = [];

                if ($file instanceof UploadedFile && $file->isValid() && !$file->hasMoved()) {
                    $dbArray['f24_file'] = $written[] = $this->storeUpload($file);
                    $replaced[]          = $previous['f24_file'] ?? null;
                }

                if ($receipt instanceof UploadedFile && $receipt->isValid() && !$receipt->hasMoved()) {
                    $dbArray['f24_receipt_file'] = $written[] = $this->storeUpload($receipt);
                    $replaced[]                  = $previous['f24_receipt_file'] ?? null;
                }

                $savedId = $this->saveWithLines($id, $dbArray, $parsed['lines']);

                if ($savedId > 0) {
                    $this->removeStored($replaced);
                    // Il prospetto "Utile e imposte" scala gli F24 pagati: una
                    // delega salvata o modificata lo rende subito vecchio.
                    invalidate_finance_cache((int) substr((string) ($dbArray['f24_due_date'] ?? ''), 0, 4));

                    return redirect()->to('/f24');
                }

                $this->removeStored($written);
            }

            $this->model->formValues = $post;
            $errors = $this->model->errors();

            if ($parsed['errors'] !== []) {
                $errors['f24_lines'] = implode(' ', $parsed['errors']);
            }

            // Le righe lette dalla quietanza si rimostrano tali e quali: il
            // file non torna nel modulo, e ricomparire vuote farebbe
            // ricredere che serva ricaricarlo. Quelle scritte (anche male)
            // restano quelle dell'utente, da correggere.
            return view('f24/form', $this->formData($id, $errors, $linesFromReceipt ? $parsed['lines'] : self::postedLines($post)));
        }

        // findScoped() prima di prepForm(): il record va cercato dentro il
        // perimetro dell'azienda attiva, altrimenti con l'id nell'URL si apre
        // in modifica la scheda di un altro soggetto giuridico -- e il
        // salvataggio successivo la riscrive senza spostarla, quindi la
        // modifica resta invisibile a chi la subisce.
        if ($id && (!$this->model->findScoped($id) || !$this->model->prepForm($id))) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Creazione con importo e periodo già suggeriti: dalla stima imposte
        // di "Utile e imposte" si arriva qui con l'accantonamento dell'anno.
        // Sono solo valori di partenza — restano modificabili e il salvataggio
        // ripassa comunque dalla validazione. L'importo è accettato solo se
        // numerico: standardize_amount() qui interpreterebbe il punto come
        // separatore delle migliaia ("12345.67" diventerebbe 1234567).
        if ($id === null) {
            $amount = (string) ($request->getGet('amount') ?? '');
            $period = trim((string) ($request->getGet('period') ?? ''));

            if ($amount !== '' && is_numeric($amount)) {
                $this->model->formValues['f24_amount'] = (float) $amount;
            }

            if ($period !== '') {
                $this->model->formValues['f24_period'] = mb_substr($period, 0, 20);
            }

            // La scadenza arriva da chi la conosce (il bollo trimestrale):
            // solo nel formato ISO, che il form poi traduce.
            $due = (string) ($request->getGet('due') ?? '');

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
                $this->model->formValues['f24_due_date'] = $due;
            }
        }

        return view('f24/form', $this->formData($id, []));
    }

    /**
     * @param list<array<string, mixed>>|null $lines righe da mostrare; null = quelle salvate della delega, o quelle lette dalla quietanza già allegata se salvate non ce ne sono
     */
    private function formData(?int $id, array $errors, ?array $lines = null): array
    {
        $receiptNote      = null;
        $receiptNoteError = false;

        if ($lines === null) {
            $lines = $id ? (new F24LineModel())->forF24($id) : [];

            if ($id && $lines === [] && !db_bool($this->model->formValue('f24_lines_ignored'))) {
                [$lines, $receiptNote, $receiptNoteError] = $this->linesFromStoredReceipt();
            }
        }

        return [
            'f24_id'             => $id,
            'errors'             => $errors,
            'lines'              => $lines,
            'line_groups'        => self::groupLinesBySection($lines),
            // Tutte le sezioni con il loro nome, per «Aggiungi sezione»: senza,
            // a mano si scriveva solo nell'Erario e un contributo INPS si
            // salvava come tributo erariale.
            'section_labels'     => array_combine(F24Lines::SECTIONS, array_map(self::sectionLabel(...), F24Lines::SECTIONS)),
            'receipt_note'       => $receiptNote,
            'receipt_note_error' => $receiptNoteError,
            'model'              => $this->model,
            'bank_accounts' => (new BankAccountModel())->getAllOrdered(),
            // Credito IVA 6099: disponibile, già compensato in altre deleghe
            // dell'anno e quanto ne porta questa. Si calcola con le righe
            // appena scritte, così un errore di importo o di anno si vede
            // prima di salvare; non blocca il salvataggio.
            'vat_credit'    => F24VatCredit::forDelega($id, (string) $this->model->formValue('f24_due_date'), $lines),
        ];
    }

    /**
     * Le righe raggruppate per sezione, nell'ordine del dettaglio Agenzia:
     * il modulo le mostra in blocchi separati per tipologia, come la
     * quietanza. Una sezione assente o non riconosciuta finisce nel blocco
     * Erario, che è quello di default delle righe scritte a mano. Senza
     * righe resta il blocco Erario vuoto, col suo «Aggiungi tributo».
     *
     * @param list<array<string, mixed>> $lines
     *
     * @return array<string, array{label: string, lines: list<array<string, mixed>>}>
     */
    private static function groupLinesBySection(array $lines): array
    {
        $groups = [];

        foreach ($lines as $line) {
            $section = strtoupper((string) ($line['f24_line_section'] ?? ''));

            if (!in_array($section, F24Lines::SECTIONS, true)) {
                $section = 'ERARIO';
            }

            $groups[$section][] = $line;
        }

        $ordered = [];

        foreach (F24Lines::SECTIONS as $section) {
            if (isset($groups[$section])) {
                $ordered[$section] = ['label' => self::sectionLabel($section), 'lines' => $groups[$section]];
            }
        }

        return $ordered ?: ['ERARIO' => ['label' => self::sectionLabel('ERARIO'), 'lines' => []]];
    }

    /** L'etichetta di una sezione del dettaglio tributi, come la stampa l'Agenzia. */
    private static function sectionLabel(string $section): string
    {
        $fallback = match ($section) {
            'INPS'     => 'INPS',
            'INAIL'    => 'INAIL',
            'REGIONI'  => 'Regioni',
            'IMU'      => 'IMU e altri tributi locali',
            'ALTRI'    => 'Altri enti',
            default    => 'Erario',
        };

        return trans('f24_section_' . strtolower($section), '', $fallback);
    }

    /**
     * Compila il modulo dalla quietanza caricata insieme ad esso, nel ripiego
     * senza lettura dal vivo.
     *
     * Le righe scritte a mano vincono sempre: le righe lette si usano solo se
     * non ce ne sono. L'importo scritto a mano vince a sua volta su quello
     * letto — non lo si sovrascrive, anche se le righe lette hanno un saldo
     * diverso: chi ha scritto la cifra decide. Se le righe vengono dal PDF
     * l'importo è il loro saldo, come per quelle scritte a mano.
     *
     * Una quietanza nuova azzera protocollo e data di pagamento del vecchio
     * documento: altrimenti il nuovo PDF verrebbe salvato con i dati di
     * quello sostituito. Li si riprende solo dal PDF appena caricato.
     *
     * L'importo scritto a mano non si sovrascrive: se l'utente ha messo una
     * cifra e la quietanza ne dice un'altra (o porta righe con un saldo
     * diverso), si lascia la cifra dell'utente e non si adottano le righe,
     * invece di cambiare il totale in silenzio.
     *
     * @param array<string, mixed>                     $post
     * @param array{lines: list<array<string, mixed>>, errors: list<string>} $parsed
     *
     * @return array<string, mixed>
     */
    private function fillFromUploadedReceipt(array $post, mixed $receipt, array &$parsed, bool &$linesFromReceipt, string $amountBefore): array
    {
        if (!$receipt instanceof UploadedFile || $parsed['lines'] !== [] || $parsed['errors'] !== []) {
            return $post;
        }

        $letta = $this->readReceipt($receipt);

        if ($letta === null) {
            return $post;
        }

        $amountTyped = trim($amountBefore) !== '';
        $typedAmount = $amountTyped ? (float) standardize_amount($amountBefore) : null;

        if ($letta['lines'] !== []) {
            $balance = F24Lines::balance($letta['lines']);

            // Righe adottate solo se non c'è un importo scritto a mano, o se
            // coincide col saldo letto: altrimenti l'importo dell'utente
            // vincerebbe sul saldo (o viceversa) e la delega resterebbe
            // incoerente.
            if (!$amountTyped || abs($balance - (float) $typedAmount) < 0.005) {
                $parsed['lines']    = $letta['lines'];
                $linesFromReceipt   = true;
                $post['f24_amount'] = number_format($balance, 2, '.', '');
            }
        } elseif (($post['f24_amount'] ?? '') === '' && $letta['amount'] !== null) {
            $post['f24_amount'] = number_format($letta['amount'], 2, '.', '');
        }

        // Il file caricato è un documento nuovo: i dati del precedente non
        // valgono più, anche se il campo nascosto li portava prepopolati.
        $post['f24_paid_date']        = '';
        $post['f24_receipt_protocol'] = '';

        if ($letta['date'] !== null) {
            $post['f24_paid_date'] = $letta['date'];
        }

        if ($letta['protocol'] !== null) {
            $post['f24_receipt_protocol'] = $letta['protocol'];
        }

        // I dati della delega che il documento sa dire si compilano solo se
        // mancano: scadenza presunta uguale al versamento, periodo il suo
        // mese, conto dalla filiale ABI/CAB. Chi li ha scritti li tiene,
        // anche se il PDF dice altro.
        if (($post['f24_due_date'] ?? '') === '' && $letta['date'] !== null) {
            $post['f24_due_date'] = $letta['date'];
        }

        if (trim((string) ($post['f24_period'] ?? '')) === '' && $letta['date'] !== null) {
            $post['f24_period'] = date('m/Y', strtotime($letta['date']));
        }

        if (empty($post['bank_account_id']) && ($bankId = $this->bankFromReceipt($letta)) !== null) {
            $post['bank_account_id'] = $bankId;
        }

        return $post;
    }

    /**
     * Il conto di addebito che la quietanza dichiara con ABI e CAB, o null
     * se non li stampa o se in azienda non c'è un unico conto con quell'IBAN.
     *
     * @param array<string, mixed> $letta dati con abi/cab (parse() o readReceipt())
     */
    private function bankFromReceipt(array $letta): ?int
    {
        $abi = $letta['abi'] ?? null;
        $cab = $letta['cab'] ?? null;

        return is_string($abi) && is_string($cab)
            ? (new BankAccountModel())->idByAbiCab($abi, $cab)
            : null;
    }

    /**
     * Le righe dei tributi lette dalla quietanza già allegata, per mostrarle
     * compilate nel modulo: una quietanza caricata prima che il modulo la
     * leggesse non deve costringere a ricaricarla o a trascrivere i tributi.
     *
     * Vale solo per la vista: importo, data, protocollo, scadenza, periodo
     * e conto riempiono i campi solo se vuoti (sono i formValues della
     * scheda, non la riga salvata), e le righe si scrivono solo se la delega
     * si salva. Se il PDF non si
     * lascia leggere, il motivo torna come avviso: una sezione Tributi vuota
     * senza spiegazione sembra un riconoscimento mancato. Se l'utente ha
     * salvato a zero righe, il flag f24_lines_ignored dice che le ha tolte
     * di proposito: in quel caso non si rileggono.
     *
     * @return array{0: list<array<string, mixed>>, 1: ?string, 2: bool} righe, avviso per la scheda, se l'avviso è un errore
     */
    private function linesFromStoredReceipt(): array
    {
        $letta = $this->readStoredReceipt($this->model->formValues);

        if ($letta === null) {
            return [[], null, false];
        }

        // I campi che il PDF sa dire si mostrano compilati anche quando le
        // righe non tornano: importo, data e protocollo restano utili.
        if (empty($this->model->formValue('f24_amount')) && $letta['amount'] !== null) {
            $this->model->formValues['f24_amount'] = $letta['amount'];
        }

        if (empty($this->model->formValue('f24_paid_date')) && $letta['date'] !== null) {
            $this->model->formValues['f24_paid_date'] = $letta['date'];
        }

        if (empty($this->model->formValue('f24_receipt_protocol')) && $letta['protocol'] !== null) {
            $this->model->formValues['f24_receipt_protocol'] = $letta['protocol'];
        }

        if (empty($this->model->formValue('f24_due_date')) && $letta['date'] !== null) {
            $this->model->formValues['f24_due_date'] = $letta['date'];
        }

        if (trim((string) $this->model->formValue('f24_period')) === '' && $letta['date'] !== null) {
            $this->model->formValues['f24_period'] = date('m/Y', strtotime($letta['date']));
        }

        if (empty($this->model->formValue('bank_account_id')) && ($bankId = $this->bankFromReceipt($letta)) !== null) {
            $this->model->formValues['bank_account_id'] = $bankId;
        }

        if ($letta['lines'] !== []) {
            return [$letta['lines'], sprintf(trans('f24_receipt_parsed_lines', '', '%d tributi letti dalla quietanza'), count($letta['lines'])), false];
        }

        if ($letta['missing'] !== null) {
            return [[], $this->receiptUnreadableReason($letta['missing']), false];
        }

        if ($letta['amount'] !== null) {
            return [[], trans('f24_receipt_lines_unreadable', '', 'Tributi non riconosciuti nel PDF allegato: le righe lette non tornano con il totale della quietanza, o sono in sezioni che non si leggono (Erario, INPS, INAIL, Regioni e IMU sì; altri enti no). Scrivili a mano.'), false];
        }

        return [[], $this->receiptUnreadableReason(null), false];
    }

    /**
     * I dati letti dalla quietanza conservata di una riga di delega: importo,
     * data, protocollo e righe dei tributi, con il perché il testo può
     * mancare. Null se il riferimento è vuoto o il file non c'è più: sono i
     * due casi in cui la scheda non ha niente da dire sul documento.
     * Condivide la lettura con il salvataggio, che deve sapere se le righe
     * del PDF c'erano davvero prima di segnare che sono state tolte.
     *
     * @param array<string, mixed> $row riga con f24_receipt_file (formValues in vista, riga salvata al salvataggio)
     *
     * @return array{missing: ?string, amount: ?float, date: ?string, protocol: ?string, abi: ?string, cab: ?string, lines: list<array<string, mixed>>}|null
     */
    private function readStoredReceipt(array $row): ?array
    {
        $stored = (string) ($row['f24_receipt_file'] ?? '');

        if ($stored === '') {
            return null;
        }

        $path = WRITEPATH . 'uploads/f24/' . basename($stored);

        if (!is_file($path)) {
            return null;
        }

        $lettura = F24ReceiptParser::read($path);
        $parser  = new F24ReceiptParser();
        $data    = $parser->parse($lettura['text']);

        return [
            'missing'  => $lettura['missing'],
            'amount'   => $data['amount'],
            'date'     => $data['date'],
            'protocol' => $data['protocol'],
            'abi'      => $data['abi'],
            'cab'      => $data['cab'],
            'lines'    => $parser->lines($lettura['text'], $data['amount']),
        ];
    }

    /**
     * Salva delega e righe dei tributi insieme: un totale senza le righe che
     * lo giustificano, o righe agganciate a una delega non scritta, sono
     * entrambi peggio di niente. Torna l'id salvato o 0, con il messaggio già
     * impostato.
     *
     * @param array<string, mixed>       $dbArray
     * @param list<array<string, mixed>> $lines
     */
    private function saveWithLines(?int $id, array $dbArray, array $lines): int
    {
        $savedId  = 0;
        $rejected = null;

        $ok = $this->saveInTransaction(function () use ($id, $dbArray, $lines, &$savedId, &$rejected): void {
            $savedId = (int) $this->model->saveRecord($id, $dbArray);

            // Il motivo del rifiuto del modello va detto com'è: il messaggio
            // generico dell'annullamento non spiegherebbe che cosa correggere.
            if ($savedId === 0) {
                $rejected = 'F24 non salvato: ' . $this->model->saveErrorSummary();

                throw new \RuntimeException($rejected);
            }

            if (!(new F24LineModel())->replaceFor($savedId, $lines)) {
                throw new \RuntimeException('Righe dei tributi non salvate');
            }
        });

        if (!$ok) {
            session()->setFlashdata('alert_error', $rejected ?? $this->saveFailedMessage());

            return 0;
        }

        session()->setFlashdata('alert_success', 'F24 salvato correttamente');

        return $savedId;
    }

    /**
     * Le righe come le ha scritte l'utente, anche quelle sbagliate: al
     * secondo giro del modulo devono ricomparire per essere corrette.
     *
     * @param array<string, mixed> $post
     *
     * @return list<array<string, string>>
     */
    private static function postedLines(array $post): array
    {
        $rows = [];

        foreach (array_values((array) ($post['line_code'] ?? [])) as $i => $code) {
            $rows[] = [
                'f24_line_code'    => (string) $code,
                'f24_line_year'    => (string) (array_values((array) ($post['line_year'] ?? []))[$i] ?? ''),
                'f24_line_debit'   => (string) (array_values((array) ($post['line_debit'] ?? []))[$i] ?? ''),
                'f24_line_credit'  => (string) (array_values((array) ($post['line_credit'] ?? []))[$i] ?? ''),
                'f24_line_section' => (string) (array_values((array) ($post['line_section'] ?? []))[$i] ?? ''),
                'f24_line_details' => (string) (array_values((array) ($post['line_details'] ?? []))[$i] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Scarica il modello allegato. Il file sta in writable/, non servito dal
     * web: passa da qui così resta dietro l'autenticazione.
     */
    public function download(int $id)
    {
        return $this->sendFile($id, 'f24_file');
    }

    /** Il modello allegato aperto nel browser, senza scaricarlo. */
    public function show(int $id)
    {
        return $this->sendFile($id, 'f24_file', true);
    }

    public function receipt(int $id)
    {
        return $this->sendFile($id, 'f24_receipt_file');
    }

    /** La quietanza allegata aperta nel browser, senza scaricarla. */
    public function receiptShow(int $id)
    {
        return $this->sendFile($id, 'f24_receipt_file', true);
    }

    private function sendFile(int $id, string $field, bool $inline = false)
    {
        // findScoped(): il file sta in writable/ ed e' servito da qui proprio
        // per restare dietro l'autenticazione, ma senza perimetro l'id
        // nell'URL scaricava l'F24 di un'altra azienda.
        $item = $this->model->findScoped($id);

        if (!$item || empty($item[$field])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->sendStoredFile((string) $item[$field], $inline);
    }

    /**
     * Il file conservato nella cartella degli F24, come allegato da scaricare
     * o — quando il browser sa mostrarlo — aperto nella sua scheda.
     *
     * L'apertura nel browser è inline solo per PDF e immagini: sono i
     * documenti di una delega, e il visualizzatore li mostra senza eseguire
     * alcuno script. Un testo o un XML caricati per sbaglio restano un
     * download, perché serviti inline con il nostro dominio potrebbero
     * girare come pagina dell'app. Il MIME si legge dal contenuto, non
     * dall'estensione del nome salvato.
     */
    private function sendStoredFile(string $stored, bool $inline)
    {
        $path = WRITEPATH . 'uploads/f24/' . basename($stored);

        if (!is_file($path)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $risposta = $this->response->download($path, null);

        if ($risposta === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $mime = UploadGuard::detectMime($path);

        if ($mime !== '') {
            $risposta->setContentType($mime, '');
        }

        $risposta->setHeader('X-Content-Type-Options', 'nosniff');

        if ($inline && in_array($mime, ['application/pdf', 'image/gif', 'image/jpeg', 'image/png'], true)) {
            $risposta->inline();
        }

        return $risposta;
    }

    /**
     * Lettura dal vivo della quietanza scelta nel modulo della delega:
     * tributi con i loro importi, totale, data di versamento e protocollo,
     * così i campi si compilano prima del salvataggio e si possono correggere.
     *
     * Non scrive niente e non conserva il file: è una POST ausiliaria da un
     * form aperto, come l'anteprima delle email — il token CSRF si verifica
     * ma non ruota (vedi CsrfFilter::senzaRinnovo()), altrimenti il salvataggio
     * subito dopo troverebbe il token del modulo già scaduto.
     */
    public function parseReceipt()
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $file = $this->receiptUpload();

        if (!$file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->receiptJson(['error' => 'Nessuna quietanza da leggere.'], 422);
        }

        $reason = UploadGuard::checkUploadedFile($file, UploadGuard::KIND_PDF);

        if ($reason !== null) {
            return $this->receiptJson(['error' => 'Quietanza non valida: ' . $reason], 422);
        }

        $letta = $this->readReceipt($file);

        if ($letta === null) {
            return $this->receiptJson(['error' => 'Quietanza non valida.'], 422);
        }

        // Gli importi tornano già formattati come li vuole il modulo: le
        // caselle dei tributi sono quelle scritte a mano, con separatori
        // di migliaia e decimali delle impostazioni.
        $money = static fn (float $v): string => $v > 0 ? (string) format_amount($v) : '';

        $nothingRead = $letta['lines'] === []
            && $letta['amount'] === null
            && $letta['date'] === null
            && $letta['protocol'] === null;

        $error   = null;
        $warning = null;

        if ($nothingRead) {
            $error = $this->receiptUnreadableReason($letta['missing']);
        } elseif ($letta['missing'] !== null) {
            $warning = $this->receiptUnreadableReason($letta['missing']);
        } elseif ($letta['lines'] === [] && $letta['amount'] !== null) {
            $warning = trans('f24_receipt_lines_unreadable', '', 'Tributi non riconosciuti nel PDF allegato: le righe lette non tornano con il totale della quietanza, o sono in sezioni che non si leggono (Erario, INPS, INAIL, Regioni e IMU sì; altri enti no). Scrivili a mano.');
        }

        return $this->receiptJson([
            'amount'       => $letta['amount'],
            'date'         => $letta['date'],
            'date_display' => $letta['date'] !== null ? date_from_mysql($letta['date']) : null,
            'protocol'     => $letta['protocol'],
            'lines'        => array_map(static fn (array $l): array => [
                'code'          => $l['f24_line_code'],
                'year'          => $l['f24_line_year'],
                'debit'         => $money((float) $l['f24_line_debit']),
                'credit'        => $money((float) $l['f24_line_credit']),
                'section'       => $l['f24_line_section'],
                'section_label' => self::sectionLabel($l['f24_line_section']),
                'details'       => $l['f24_line_details'],
            ], $letta['lines']),
            'bank_account_id' => $this->bankFromReceipt($letta),
            'error'           => $error,
            'warning'         => $warning,
        ]);
    }

    /**
     * Risposta della lettura della quietanza, con il token CSRF che vale da
     * ora in poi.
     *
     * La POST della lettura rinnova il token (è una POST come le altre), ma il
     * modulo resta aperto con il token vecchio: senza questo il salvataggio
     * subito dopo la lettura veniva respinto, e la pagina diceva «rimasta
     * aperta troppo a lungo o inviata due volte» a chi aveva appena scelto il
     * PDF. Il token nuovo viaggia nel JSON e lo script del modulo lo rimette
     * nel campo nascosto prima del salvataggio; vale anche per le risposte
     * d'errore, perché il rinnovo è già avvenuto.
     *
     * @param array<string, mixed> $data
     */
    private function receiptJson(array $data, int $status = 200)
    {
        return $this->response->setStatusCode($status)
            ->setJSON(['csrf' => csrf_hash()] + $data);
    }

    /**
     * I dati letti da una quietanza PDF: totale, versamento, protocollo e
     * righe dei tributi. Null se il file non è un PDF leggibile come tale —
     * una scansione allegata al modulo resta un documento da leggere a mano,
     * e chi chiama compila da sé.
     *
     * @return array{amount: ?float, date: ?string, protocol: ?string, abi: ?string, cab: ?string, lines: list<array<string, mixed>>, missing: ?string}|null
     */
    private function readReceipt(UploadedFile $file): ?array
    {
        if (UploadGuard::checkUploadedFile($file, UploadGuard::KIND_PDF) !== null) {
            return null;
        }

        $lettura = F24ReceiptParser::read($file->getTempName());
        $parser  = new F24ReceiptParser();
        $data    = $parser->parse($lettura['text']);

        return [
            'amount'   => $data['amount'],
            'date'     => $data['date'],
            'protocol' => $data['protocol'],
            'abi'      => $data['abi'],
            'cab'      => $data['cab'],
            'lines'    => $parser->lines($lettura['text'], $data['amount']),
            'missing'  => $lettura['missing'],
        ];
    }

    /**
     * Perché il testo della quietanza manca, detto come va detto a chi legge:
     * senza pdftotext si installa poppler, con una scansione si legge il file
     * a mano. Sono due cose da fare diverse, e un messaggio solo le confonderebbe.
     */
    private function receiptUnreadableReason(?string $missing): string
    {
        return match ($missing) {
            F24ReceiptParser::MISSING_TOOL => 'Testo non estratto dal PDF: pdftotext (poppler) non è installato sul server',
            F24ReceiptParser::MISSING_TEXT => 'Il PDF non contiene testo (scansione o immagine): importo e data vanno letti dal file',
            default                         => 'Importo o data del versamento non riconosciuti nel testo del PDF',
        };
    }

    /**
     * Importazione quietanze: si caricano uno o più PDF e ciascuno viene
     * letto, abbinato all'F24 aperto con lo stesso importo e registrato come
     * pagamento (data di versamento, protocollo, file allegato).
     *
     * Le quietanze che non si possono abbinare restano in elenco con il loro
     * file, e si abbinano da lì con un clic; quelle che il PDF non lascia
     * leggere si distinguono da quelle con un tracciato non riconosciuto,
     * perché sono due cose da fare diverse (installare poppler, leggere il
     * file a mano).
     */
    public function import()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            return $this->importView(null);
        }

        $parser  = new F24ReceiptParser();
        $results = [];
        $files   = $this->receiptFiles();

        foreach ($files as $file) {
            if (!$file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $row = ['name' => $file->getClientName(), 'status' => 'unmatched', 'f24_id' => null];

            // Una quietanza è un PDF: dimensione e MIME vengono verificati
            // prima di passarne il contenuto al parser.
            $reason = UploadGuard::checkUploadedFile($file, UploadGuard::KIND_PDF);

            if ($reason !== null) {
                $results[] = $row + ['data' => null, 'reason' => $reason];
                continue;
            }

            // Il perché il testo manca cambia cosa deve fare chi importa:
            // senza pdftotext si installa poppler, con una scansione si legge
            // il PDF a mano. Il parser, da solo, restituisce vuoto in entrambi
            // i casi e i due problemi finirebbero con lo stesso messaggio.
            $lettura     = F24ReceiptParser::read($file->getTempName());
            $text        = $lettura['text'];
            $data        = $parser->parse($text);
            $row['data'] = $data;

            if ($data['protocol'] && $this->model->receiptProtocolExists($data['protocol'])) {
                $results[] = $row + ['status' => 'duplicate', 'reason' => 'Quietanza già importata'];
                continue;
            }

            // Illeggibile non vuol dire inutile: il PDF è la quietanza, e si
            // conserva per abbinarla guardandola.
            if ($data['amount'] === null || $data['date'] === null) {
                $motivo = $this->receiptUnreadableReason($lettura['missing']);

                $results[] = $this->keepPending($row, $file, $data, [], $motivo);
                continue;
            }

            if (!$data['protocol'] && $this->model->receiptExistsFor($data['amount'], $data['date'])) {
                $results[] = $row + ['status' => 'duplicate', 'reason' => 'Quietanza già importata: c\'è già un versamento con lo stesso importo e la stessa data'];
                continue;
            }

            // Lo stesso PDF ricaricato mentre è ancora in attesa non è un
            // errore: la riga è già lì, con il suo file.
            if ((new F24ReceiptModel())->pendingExistsFor($data['protocol'], $data['amount'], $data['date'])) {
                $results[] = $row + ['status' => 'duplicate', 'reason' => 'Quietanza già in attesa di abbinamento'];
                continue;
            }

            // Si ricarica l'elenco a ogni file: una quietanza appena
            // abbinata esce dall'insieme, e la successiva di pari importo
            // deve trovare la delega seguente, non la stessa.
            $candidates = $this->model->withoutReceipt();
            $esito      = F24ReceiptParser::resolve($data, $candidates);

            // Più deleghe con lo stesso importo e nessuna più vicina alla data
            // del versamento: non si sceglie a caso e non si crea un F24 — ne
            // resterebbe uno pagato in più, con le deleghe vere ancora aperte.
            // Il file non si scrive nemmeno: la quietanza si allega a mano a
            // quella giusta, scegliendola dall'elenco che si mostra.
            if ($esito['status'] === 'ambiguous') {
                $results[] = array_merge(
                    $this->keepPending(
                        $row,
                        $file,
                        $data,
                        $parser->lines($text, $data['amount']),
                        'Più deleghe con lo stesso importo, nessuna più vicina alla data del versamento'
                    ),
                    ['candidates' => $this->candidateLabels($esito['candidates'])]
                );
                continue;
            }

            $stored = $this->storeUpload($file);

            if ($esito['id'] !== null) {
                $f24Id   = (int) $esito['id'];
                $current = $esito['candidates'][0];
                $righeLette = $parser->lines($text, $data['amount']);

                // Quietanza e tributi insieme: una delega abbinata senza le
                // righe che il PDF sapeva dire resterebbe con importo ma senza
                // dettaglio (e senza il 6099 in liquidazione). Lo stesso vale
                // per il conflitto: l'allegato non deve restare a metà.
                // I dati della delega che mancano si completano dal documento
                // (periodo dal versamento, conto dalla filiale ABI/CAB);
                // quelli già scritti restano, il documento non li riscrive.
                $allegato = [
                    'f24_paid_date'        => $current['f24_paid_date'] ?: $data['date'],
                    'f24_receipt_file'     => $stored,
                    'f24_receipt_protocol' => $data['protocol'],
                ];

                if (trim((string) ($current['f24_period'] ?? '')) === '') {
                    $allegato['f24_period'] = date('m/Y', strtotime($data['date']));
                }

                if (empty($current['bank_account_id']) && ($bankId = $this->bankFromReceipt($data)) !== null) {
                    $allegato['bank_account_id'] = $bankId;
                }

                $scritto  = '';
                $rejected = null;
                $ok       = $this->saveInTransaction(function () use ($f24Id, $allegato, $righeLette, &$scritto, &$rejected): void {
                    $scritto = $this->model->attachReceipt($f24Id, $allegato);

                    if ($scritto !== 'written') {
                        if ($scritto !== 'conflict') {
                            $rejected = 'Abbinamento non registrato: ' . $this->model->saveErrorSummary();
                        }

                        throw new \RuntimeException('Quietanza non abbinata');
                    }

                    if ($righeLette !== [] && (new F24LineModel())->forF24($f24Id) === []
                        && !(new F24LineModel())->replaceFor($f24Id, $righeLette)) {
                        $rejected = 'Tributi letti ma non salvati: ' . (new F24LineModel())->saveErrorSummary();
                        throw new \RuntimeException('Righe dei tributi non salvate');
                    }
                });

                if (!$ok) {
                    $motivo = $scritto === 'conflict'
                        ? 'La delega scelta non è più disponibile: abbinata da un\'altra importazione o eliminata nel frattempo'
                        : ($rejected ?? ('Abbinamento non registrato: ' . $this->model->saveErrorSummary()));

                    $pendente = $this->savePending($row, $stored, $file->getClientName(), $data, $righeLette, $motivo);

                    if ($scritto === 'conflict') {
                        $viva = $this->model->findScoped($f24Id);

                        if ($viva !== null) {
                            $pendente['f24_id'] = $f24Id;
                            $pendente['delega'] = $this->delegaLabel($viva);
                        }
                    }

                    $results[] = $pendente;
                    continue;
                }

                $note = ($righeLette !== [] && (new F24LineModel())->forF24($f24Id) !== [])
                    ? ['lines_note' => sprintf('%d tributi letti dalla quietanza', count($righeLette))]
                    : [];

                $results[] = array_merge($row, ['status' => 'matched', 'f24_id' => $f24Id, 'reason' => null], $note);
                continue;
            }

            // Nessuna delega corrispondente: la quietanza è comunque la prova
            // di un versamento avvenuto, quindi si registra l'F24 a partire
            // da essa invece di scartarla. Succede con gli anni precedenti
            // all'adozione dell'app e con le deleghe a saldo zero
            // (interamente compensate), che in banca non lasciano traccia.
            $nuovo = [
                'f24_period'           => date('m/Y', strtotime($data['date'])),
                'f24_due_date'         => $data['date'],
                'f24_paid_date'        => $data['date'],
                'f24_amount'           => $data['amount'],
                'f24_note'             => 'Registrato da quietanza ' . ($data['protocol'] ?? $file->getClientName()),
                'f24_receipt_file'     => $stored,
                'f24_receipt_protocol' => $data['protocol'],
                'f24_date_created'     => date('Y-m-d H:i:s'),
            ];

            if (($bankId = $this->bankFromReceipt($data)) !== null) {
                $nuovo['bank_account_id'] = $bankId;
            }

            $righeLette = $parser->lines($text, $data['amount']);

            // Delega e tributi si scrivono insieme: un F24 con l'importo senza
            // le righe che lo giustificano resterebbe senza il 6099 nella
            // liquidazione IVA, e nessun messaggio lo direbbe più.
            $created = 0;
            $righeOk = false;
            $ok      = $this->saveInTransaction(function () use ($nuovo, $righeLette, &$created, &$righeOk): void {
                $created = (int) $this->model->saveRecord(null, $nuovo);

                if ($created === 0) {
                    throw new \RuntimeException('F24 non creato dalla quietanza');
                }

                if ($righeLette !== []) {
                    $righeOk = (new F24LineModel())->replaceFor($created, $righeLette);

                    if (!$righeOk) {
                        throw new \RuntimeException('Righe dei tributi non salvate');
                    }
                }
            });

            if (!$ok || $created === 0) {
                $results[] = $this->savePending(
                    $row,
                    $stored,
                    $file->getClientName(),
                    $data,
                    $righeLette,
                    'F24 non creato dalla quietanza: ' . $this->model->saveErrorSummary()
                );
                continue;
            }

            $note = $righeLette === []
                ? []
                : ['lines_note' => $righeOk
                    ? sprintf('%d tributi letti dalla quietanza', count($righeLette))
                    : 'Tributi letti ma non salvati: vanno scritti a mano nella delega'];

            $results[] = array_merge($row, ['status' => 'created', 'f24_id' => $created, 'reason' => null], $note);
        }

        $matched = count(array_filter($results, static fn ($r) => in_array($r['status'], ['matched', 'created'], true)));

        if ($matched > 0) {
            invalidate_finance_cache();
        }

        return $this->importView($results, $matched);
    }

    /**
     * La pagina dell'importazione con quel che serve a entrambi i passaggi:
     * l'esito quando c'è, e sempre l'elenco delle quietanze in attesa con le
     * deleghe a cui si possono abbinare.
     *
     * @param list<array<string, mixed>>|null $results
     *
     * @return string
     */
    private function importView(?array $results, int $matched = 0)
    {
        $pending = (new F24ReceiptModel())->pending();
        $open    = $this->model->withoutReceipt();

        // Le deleghe con lo stesso importo vanno in cima al select e la più
        // vicina al versamento è già scelta: è il caso che l'abbinamento
        // automatico ha lasciato aperto, e cercarla fra tutte le deleghe
        // aperte è il lavoro che questa pagina deve risparmiare. La scelta
        // resta modificabile: il clic su «Abbina» è la conferma.
        foreach ($pending as &$quietanza) {
            $candidati = F24ReceiptParser::sameAmount([
                'amount' => $quietanza['receipt_amount'] !== null ? (float) $quietanza['receipt_amount'] : null,
                'date'   => $quietanza['receipt_date'] !== null ? (string) $quietanza['receipt_date'] : null,
            ], $open);

            $quietanza['f24_candidates'] = array_map(static fn (array $f): int => (int) $f['f24_id'], $candidati);
            $quietanza['f24_suggested']  = $quietanza['f24_candidates'][0] ?? null;
        }
        unset($quietanza);

        return view('f24/import', [
            'results'  => $results,
            'matched'  => $matched,
            'pending'  => $pending,
            'open_f24' => $open,
        ]);
    }

    /**
     * Conserva una quietanza che l'abbinamento automatico non ha saputo
     * sistemare. Il file non viene più cancellato: senza, l'elenco delle
     * quietanze da abbinare conterrebbe solo righe senza documento.
     *
     * @param array<string, mixed>       $row    riga d'esito in costruzione
     * @param list<array<string, mixed>> $lines  tributi letti dal PDF
     *
     * @return array<string, mixed> la riga d'esito, con il segno che è stata conservata
     */
    private function keepPending(array $row, UploadedFile $file, array $data, array $lines, string $reason): array
    {
        return $this->savePending($row, $this->storeUpload($file), $file->getClientName(), $data, $lines, $reason);
    }

    /**
     * Scrive la quietanza in attesa con un file già salvato (o appena salvato
     * da keepPending). Se il database rifiuta la riga il file viene tolto:
     * nessuno lo riferirebbe più.
     *
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $lines
     *
     * @return array<string, mixed>
     */
    private function savePending(array $row, string $stored, ?string $original, array $data, array $lines, string $reason): array
    {
        $model = new F24ReceiptModel();
        $id    = $model->store([
            'receipt_amount'   => $data['amount'],
            'receipt_date'     => $data['date'],
            'receipt_protocol' => $data['protocol'],
            'receipt_file'     => $stored,
            'receipt_original' => $original,
            'receipt_lines'    => $lines === [] ? null : json_encode($lines, JSON_UNESCAPED_UNICODE),
            'receipt_reason'   => mb_substr($reason, 0, 190),
            'receipt_created'  => date('Y-m-d H:i:s'),
        ]);

        if ($id === 0) {
            @unlink(WRITEPATH . 'uploads/f24/' . $stored);

            return $row + ['reason' => $reason . ' — non conservata: ' . $model->saveErrorSummary()];
        }

        return $row + ['pending_id' => $id, 'saved' => true, 'reason' => $reason];
    }

    /**
     * Abbina a mano una quietanza conservata: data di versamento (quella già
     * scritta sulla delega resta), protocollo, file e, se la delega non ha
     * righe, i tributi letti dal PDF. La riga in attesa si cancella solo a
     * scrittura riuscita, e il file passa alla delega senza essere ricopiato.
     */
    public function attachPending(int $id)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $pending = (new F24ReceiptModel())->findScoped($id);

        if (!$pending) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $f24Id  = (int) service('request')->getPost('f24_id');
        $delega = $f24Id > 0 ? $this->model->findScoped($f24Id) : null;

        if (!$delega) {
            session()->setFlashdata('alert_error', 'Scegli la delega a cui abbinare la quietanza.');

            return redirect()->to('/f24/import');
        }

        $lines = $this->pendingLines($pending);
        $esito = '';
        // Se il pagamento era già registrato la sua data resta: la quietanza
        // si allega, non riscrive quando è stato versato.
        $paid  = ($delega['f24_paid_date'] ?? '') ?: ($pending['receipt_date'] ?: date('Y-m-d'));

        // Stesso completamento dell'abbinamento automatico: periodo e conto
        // mancanti si prendono dal documento — ABI/CAB si rileggono dal file
        // conservato, perché la riga in attesa non li ha memorizzati.
        $allegato = [
            'f24_paid_date'        => $paid,
            'f24_receipt_file'     => $pending['receipt_file'],
            'f24_receipt_protocol' => $pending['receipt_protocol'],
        ];

        if (trim((string) ($delega['f24_period'] ?? '')) === '' && !empty($pending['receipt_date'])) {
            $allegato['f24_period'] = date('m/Y', strtotime((string) $pending['receipt_date']));
        }

        if (empty($delega['bank_account_id'])) {
            $percorso = WRITEPATH . 'uploads/f24/' . basename((string) $pending['receipt_file']);

            if (is_file($percorso)) {
                $dati = (new F24ReceiptParser())->parse(F24ReceiptParser::read($percorso)['text']);

                if (($bankId = $this->bankFromReceipt($dati)) !== null) {
                    $allegato['bank_account_id'] = $bankId;
                }
            }
        }

        $ok = $this->saveInTransaction(function () use ($f24Id, $allegato, $pending, $lines, &$esito): void {
            $esito = $this->model->attachReceipt($f24Id, $allegato);

            if ($esito !== 'written') {
                throw new \RuntimeException('Quietanza non abbinata');
            }

            // Stessa regola dell'importazione: una delega che ha già le sue
            // righe le tiene, le ha scritte qualcuno.
            if ($lines !== [] && (new F24LineModel())->forF24($f24Id) === []
                && !(new F24LineModel())->replaceFor($f24Id, $lines)) {
                throw new \RuntimeException('Righe dei tributi non salvate');
            }

            if (!(new F24ReceiptModel())->delete($pending['receipt_id'])) {
                throw new \RuntimeException('Riga della quietanza non eliminata');
            }
        });

        if (!$ok) {
            $errore = $esito === 'conflict'
                ? 'La delega scelta ha già una quietanza: scegline un\'altra.'
                : ($esito === 'rejected' ? 'Quietanza non abbinata: ' . $this->model->saveErrorSummary() : $this->saveFailedMessage());

            session()->setFlashdata('alert_error', $errore);

            return redirect()->to('/f24/import');
        }

        invalidate_finance_cache((int) substr((string) ($delega['f24_due_date'] ?? ''), 0, 4));
        session()->setFlashdata('alert_success', 'Quietanza abbinata alla delega del ' . date_from_mysql((string) $delega['f24_due_date']) . '.');

        return redirect()->to('/f24/import');
    }

    /** Scarta una quietanza in attesa, con il suo file. */
    public function discardPending(int $id)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $pending = (new F24ReceiptModel())->findScoped($id);

        if (!$pending) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if (!(new F24ReceiptModel())->delete($pending['receipt_id'])) {
            session()->setFlashdata('alert_error', $this->saveFailedMessage());

            return redirect()->to('/f24/import');
        }

        $this->removeStored([$pending['receipt_file'] ?? null]);
        session()->setFlashdata('alert_success', 'Quietanza scartata.');

        return redirect()->to('/f24/import');
    }

    /** Il PDF di una quietanza in attesa, dietro l'autenticazione come gli altri. */
    public function pendingFile(int $id)
    {
        return $this->sendPending($id);
    }

    /** La quietanza in attesa aperta nel browser, senza scaricarla. */
    public function pendingShow(int $id)
    {
        return $this->sendPending($id, true);
    }

    private function sendPending(int $id, bool $inline = false)
    {
        $pending = (new F24ReceiptModel())->findScoped($id);

        if (!$pending || empty($pending['receipt_file'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->sendStoredFile((string) $pending['receipt_file'], $inline);
    }

    /**
     * I tributi letti dalla quietanza conservata, pronti per la delega.
     *
     * @param array<string, mixed> $pending
     *
     * @return list<array<string, mixed>>
     */
    private function pendingLines(array $pending): array
    {
        $lines = json_decode((string) ($pending['receipt_lines'] ?? ''), true);

        return is_array($lines) ? array_values($lines) : [];
    }

    /**
     * I file allegati al POST.
     *
     * Estratto perché l'importazione si possa provare con un PDF vero: in CLI
     * is_uploaded_file() risponde sempre no, quindi un upload HTTP non si può
     * simulare. Il test sostituisce solo questa lettura; parser, abbinamento e
     * scrittura restano quelli veri.
     *
     * mixed e non UploadedFile: il controllo instanceof nel chiamante resta,
     * perché è quello che protegge dai dati della richiesta.
     *
     * @return array<int, mixed>
     */
    protected function receiptFiles(): array
    {
        return service('request')->getFileMultiple('receipts') ?? [];
    }

    /**
     * La quietanza allegata al modulo della delega.
     *
     * Stesso motivo di receiptFiles(): in CLI un upload HTTP non si può
     * simulare, e la lettura al salvataggio si prova solo se il file si può
     * sostituire. mixed e non UploadedFile per la stessa ragione: il
     * controllo instanceof nel chiamante resta la protezione vera.
     */
    protected function formReceiptFile(): mixed
    {
        return service('request')->getFile('f24_receipt_file');
    }

    /** La quietanza mandata alla lettura dal vivo (parseReceipt()). */
    protected function receiptUpload(): mixed
    {
        return service('request')->getFile('receipt');
    }

    /**
     * Le deleghe fra cui scegliere, come vanno mostrate sotto la quietanza da
     * abbinare: la scadenza distingue le rate di pari importo, il periodo
     * aiuta quando le scadenze sono vicine.
     *
     * @param array<int, array<string, mixed>> $candidati
     *
     * @return array<int, array{id: int, label: string}>
     */
    private function candidateLabels(array $candidati): array
    {
        return array_map(fn (array $candidato): array => [
            'id'    => (int) $candidato['f24_id'],
            'label' => $this->delegaLabel($candidato),
        ], $candidati);
    }

    /**
     * La delega in una riga: la scadenza, e il periodo quando c'è.
     *
     * La stessa forma sia per le candidate dell'abbinamento ambiguo sia per
     * la delega persa per un conflitto: chi legge l'esito deve poterle
     * riconoscere e aprire con un clic.
     *
     * @param array<string, mixed> $delega
     */
    private function delegaLabel(array $delega): string
    {
        $etichetta = 'scadenza ' . date_from_mysql((string) $delega['f24_due_date']);

        if (!empty($delega['f24_period'])) {
            $etichetta .= ' · ' . $delega['f24_period'];
        }

        return $etichetta;
    }

    /**
     * Motivo per cui un allegato non è accettabile, null se va bene o se il
     * campo è vuoto.
     *
     * getError() === UPLOAD_ERR_NO_FILE distingue "nessun file" da "file
     * rifiutato dal server": solo il secondo va segnalato.
     */
    private function uploadReason(mixed $file, string $kind): ?string
    {
        if (!$file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return UploadGuard::checkUploadedFile($file, $kind);
    }

    private function storeUpload($file): string
    {
        $dir = WRITEPATH . 'uploads/f24';

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $name = $file->getRandomName();
        $file->move($dir, $name);

        return $name;
    }

    /**
     * Cancella dalla cartella degli F24 i file indicati; i vuoti si saltano.
     *
     * @param array<int, mixed> $names
     */
    private function removeStored(array $names): void
    {
        foreach ($names as $name) {
            if (is_string($name) && $name !== '') {
                @unlink(WRITEPATH . 'uploads/f24/' . basename($name));
            }
        }
    }

    /**
     * Rimuove il modello o la quietanza allegati alla delega, senza toccare
     * l'altro documento né i dati della delega. Il file si cancella dal disco
     * solo dopo che la riga ha perso il riferimento, così un aggiornamento
     * rifiutato non lascia la delega puntare a un file che non c'è più.
     */
    public function removeDocument(int $id, string $type)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $field = match ($type) {
            'model'   => 'f24_file',
            'receipt' => 'f24_receipt_file',
            default   => null,
        };

        if ($field === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $item = $this->model->findScoped($id);

        if (!$item) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $name = (string) ($item[$field] ?? '');

        if ($name === '') {
            return redirect()->to('/f24/form/' . $id);
        }

        $saved = $this->saveInTransaction(function () use ($id, $field): void {
            if (!$this->model->saveRecord($id, [$field => null])) {
                throw new \RuntimeException('Documento F24 non rimosso');
            }
        });

        if (!$saved) {
            session()->setFlashdata('alert_error', $this->saveFailedMessage());

            return redirect()->to('/f24/form/' . $id);
        }

        $this->removeStored([$name]);
        session()->setFlashdata('alert_success', trans('f24_document_removed', '', 'Documento rimosso.'));

        return redirect()->to('/f24/form/' . $id);
    }

    public function delete(int $id)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Il perimetro azienda si verifica prima di cancellare: con l'id nel
        // POST si distruggeva il record di un altro soggetto giuridico, e una
        // cancellazione non si annulla.
        $item = $this->model->findScoped($id);

        if (!$item) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Modello e quietanza stanno in writable/ e nessun'altra riga li
        // riferisce: cancellata la delega resterebbero file orfani, e il
        // backup notturno di writable/uploads continuerebbe a portarseli.
        // Le righe dei tributi vanno via con la delega, nella stessa
        // transazione: rimaste sole conterebbero ancora come credito IVA
        // compensato in una liquidazione.
        $deleted = $this->saveInTransaction(function () use ($id): void {
            if (!(new F24LineModel())->deleteFor($id) || !$this->model->delete($id)) {
                throw new \RuntimeException('F24 non eliminato');
            }
        });

        if (!$deleted) {
            session()->setFlashdata('alert_error', $this->saveFailedMessage());

            return redirect()->to('/f24');
        }

        $this->removeStored([$item['f24_file'] ?? null, $item['f24_receipt_file'] ?? null]);
        invalidate_finance_cache((int) substr((string) ($item['f24_due_date'] ?? ''), 0, 4));
        session()->setFlashdata('alert_success', 'F24 eliminato correttamente');

        return redirect()->to('/f24');
    }
}
