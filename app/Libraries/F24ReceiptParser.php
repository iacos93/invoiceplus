<?php

namespace App\Libraries;

use App\Services\F24Lines;

/**
 * Lettura delle quietanze F24.
 *
 * Le quietanze arrivano da fonti diverse (Entratel/Fisconline, home banking,
 * intermediari) e nessuna ha un tracciato fisso: l'unico punto in comune è
 * il testo, con poche etichette ricorrenti. Il parser è puro — riceve testo e
 * restituisce dati — così si può collaudare senza PDF né database; l'estrazione
 * del testo dal PDF sta in textFromPdf(), separata e opzionale.
 *
 * Volutamente prudente: l'importo si prende solo accanto a un'etichetta
 * riconosciuta, mai "il numero più grande della pagina". Una quietanza
 * abbinata all'F24 sbagliato segna pagato un debito che non lo è, ed è un
 * errore che non si vede; meglio lasciarla da abbinare a mano.
 */
class F24ReceiptParser
{
    private const AMOUNT_LABELS = [
        'saldo\s+finale',
        'saldo\s+delega',
        'importo\s+addebitato',
        'totale\s+addebitato',
        'importo\s+versato',
        'totale\s+versato',
        'importo\s+pagato',
        'importo\s+delega',
        'importo\s+totale',
        'totale\s+delega',
    ];

    /**
     * Distanza massima fra scadenza della delega e data del versamento perché
     * l'abbinamento valga. Un anno basta a coprire i ravvedimenti; oltre, una
     * delega vecchia rimasta aperta per dimenticanza si prenderebbe il
     * versamento di quella dell'anno, di pari importo.
     */
    private const MAX_DAYS_FROM_DUE = 366;

    /** Valori di `missing` in read(): pdftotext assente, o PDF senza testo. */
    public const MISSING_TOOL = 'tool';
    public const MISSING_TEXT = 'text';

    private const DATE_LABELS = [
        'data\s+(?:del\s+)?versamento',
        'data\s+(?:di\s+|del\s+)?pagamento',
        'data\s+(?:di\s+|dell\')?addebito',
        'data\s+(?:dell\')?operazione',
        'data\s+esecuzione',
        'pagato\s+il',
        'addebitat[oa]\s+il',
    ];

    /**
     * @return array{amount: ?float, date: ?string, protocol: ?string, abi: ?string, cab: ?string}
     *               date in formato Y-m-d
     */
    public function parse(string $text): array
    {
        // pdftotext spezza le etichette su più spazi e righe: si normalizza
        // tutto a spazi singoli prima di cercare.
        $flat = preg_replace('/\s+/u', ' ', $text) ?? '';

        [$abi, $cab] = self::findAbiCab($flat);

        return [
            'amount'   => $this->findAmount($flat),
            'date'     => $this->findDate($flat),
            'protocol' => $this->findProtocol($flat),
            'abi'      => $abi,
            'cab'      => $cab,
        ];
    }

    /**
     * ABI e CAB della banca del versamento, quando la quietanza li stampa
     * come coppia («ABI 03268 CAB 22300» nella ricevuta dell'Agenzia, a
     * fianco della data). Sono le coordinate della filiale: nell'IBAN dei
     * conti sta la stessa coppia, e da lì si risale al conto di addebito.
     * Solo insieme e solo a cinque cifre: un ABI da solo non basta a
     * scegliere un conto.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function findAbiCab(string $text): array
    {
        if (preg_match('/\bABI\b\\s*(\\d{5})\\s+CAB\\s*(\\d{5})\\b/iu', $text, $m)
            || preg_match('/\bABI\\s*\\/\\s*CAB\\b\\s*[:\\-]?\\s*(\\d{5})\\s*\\/\\s*(\\d{5})\\b/iu', $text, $m)) {
            return [$m[1], $m[2]];
        }

        return [null, null];
    }

    private function findAmount(string $text): ?float
    {
        // Quietanza dell'Agenzia (anche quella scaricata da Fatture in
        // Cloud): il saldo sta in caselle e pdftotext lo restituisce come
        // "2.099 ,,2 4" -- virgola raddoppiata, decimali spaziati. Va letto
        // prima delle etichette generiche, che lì troverebbero la prima riga
        // dei tributi invece del saldo.
        if (preg_match('/saldo\s+delega\s+(\d{1,3}(?:\.\d{3})*|\d+)\s*,+\s*(\d)\s*(\d)/iu', $text, $m)) {
            return self::toFloat($m[1] . ',' . $m[2] . $m[3]);
        }

        // Le etichette sono in ordine di specificità: "importo" da solo è
        // l'ultima spiaggia perché compare anche sulle righe dei tributi.
        $number = '[^0-9]{0,40}?(\d{1,3}(?:[.\s]\d{3})*,\d{2}|\d+,\d{2}|\d+\.\d{2}(?!\d))';

        foreach (self::AMOUNT_LABELS as $label) {
            if (preg_match('/\b' . $label . $number . '/iu', $text, $m)) {
                return self::toFloat($m[1]);
            }
        }

        // «Importo» da solo compare anche sulle righe dei singoli tributi: lo
        // si prende solo se nella pagina ce n'è uno, perché allora non può
        // che essere il totale. Con più occorrenze la prima era la prima riga
        // dei tributi, e la quietanza finiva sulla delega di quell'importo.
        if (preg_match_all('/\bimporto\b' . $number . '/iu', $text, $all) === 1) {
            return self::toFloat($all[1][0]);
        }

        return null;
    }

    private function findDate(string $text): ?string
    {
        // Formato a caselle dell'Agenzia: "DATA DEL VERSAMENTO 1 7 0 2 2 0 2 5"
        // (giorno, mese, anno una cifra per casella).
        if (preg_match('/data\s+del\s+versamento\s+(\d)\s*(\d)\s+(\d)\s*(\d)\s+(\d)\s*(\d)\s*(\d)\s*(\d)/iu', $text, $m)) {
            $date = self::toDate($m[1] . $m[2], $m[3] . $m[4], $m[5] . $m[6] . $m[7] . $m[8]);
            if ($date) {
                return $date;
            }
        }

        foreach (self::DATE_LABELS as $label) {
            if (preg_match('/' . $label . '[^0-9]{0,20}(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})/iu', $text, $m)) {
                $date = self::toDate($m[1], $m[2], $m[3]);
                if ($date) {
                    return $date;
                }
            }
        }

        return null;
    }

    private function findProtocol(string $text): ?string
    {
        // Protocollo dell'Agenzia stampato in due caselle (17 cifre +
        // progressivo di 6): si ricompone nella forma canonica col trattino,
        // altrimenti il controllo dei doppioni vedrebbe solo metà codice.
        if (preg_match('/protocollo\s+telematico\s+(\d{17})\s*-?\s*(\d{6})/iu', $text, $m)) {
            return $m[1] . '-' . $m[2];
        }

        // Il protocollo telematico dell'Agenzia è numerico con trattini
        // (es. 24051612345678901-000001); le banche usano codici alfanumerici
        // (CRO/TRN). Si accetta entrambi purché lunghi abbastanza da non
        // scambiare per protocollo un numero di pagina. Le etichette vanno
        // cercate come parole intere: senza \b «Microsoftware» dava il
        // protocollo SOFTWARE, uguale per ogni quietanza di quella banca, e
        // dalla seconda in poi l'importazione le scartava come già importate.
        if (preg_match('/\b(?:protocollo(?:\s+telematico)?|n\.?\s*protocollo|cro|trn|riferimento\s+operazione)\b[\s:n°.]*([A-Z0-9][A-Z0-9\-\/]{7,58})/iu', $text, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }

    /** Un importo com'è nelle righe: «1.250,50», o a caselle «1.250 ,,5 0». */
    private const LINE_AMOUNT = '(\d{1,3}(?:\.\d{3})+|\d+)\s*,+\s*(\d)\s*(\d)(?![\d,])';

    /**
     * Righe dei tributi della quietanza, solo se la loro somma torna.
     *
     * Si leggono le righe delle sezioni Erario (codice, rateazione facoltativa,
     * anno), INPS (sede, causale, matricola, periodo: l'anno è quello di fine
     * periodo), INAIL (sede, causale, matricola, periodo facoltativo: l'anno
     * è quello di fine periodo, o l'abbreviato nel suffisso della matricola
     * quando il periodo è vuoto nella stampa),
     * Regioni (codice regione, codice tributo, rateazione
     * facoltativa, anno) e IMU (codice ente/comune, caselle e numero immobili
     * facoltativi, codice tributo, rateazione solo se presente, anno), con
     * l'importo a debito e quello a credito. La sezione Altri enti non si
     * legge: non ha l'anno di riferimento e la sua causale starebbe a ridosso
     * degli importi, dove non la si distingue con la stessa certezza.
     *
     * La garanzia è il saldo: debiti meno crediti delle righe lette devono
     * dare al centesimo il saldo della quietanza. Se una sezione manca, se
     * una riga è stata letta male o se due colonne si sono scambiate il conto
     * non torna, e si torna un elenco vuoto: righe incomplete farebbero
     * sembrare compensato un credito che non lo è, o viceversa. Meglio
     * lasciarle da scrivere a mano.
     *
     * @param string $text testo di pdftotext -layout, con le righe a capo
     *
     * @return list<array{f24_line_code: string, f24_line_year: ?int, f24_line_debit: float, f24_line_credit: float, f24_line_section: string, f24_line_details: ?string, f24_line_order: int}>
     */
    public function lines(string $text, ?float $saldo): array
    {
        if ($saldo === null) {
            return [];
        }

        $columns = self::amountColumns($text);
        $lines   = [];
        $section = null;

        foreach (preg_split('/\R/u', $text) ?: [] as $raw) {
            // L'intestazione «SEZIONE …» e il prefisso della prima riga valgono
            // anche per le righe successive senza prefisso: è così che le
            // quietanze dell'Agenzia stampano le sezioni, come il modello.
            $section = self::sectionOf($raw) ?? $section;
            $line    = self::taxLine($raw, $columns, $section);

            if ($line !== null) {
                $lines[] = $line + ['f24_line_order' => count($lines) + 1];
            }
        }

        return $lines !== [] && abs(F24Lines::balance($lines) - $saldo) < 0.005
            && self::creditsWithinDebits($lines)
            ? $lines
            : [];
    }

    /**
     * La sezione di una riga: intestazione «SEZIONE …» o prefisso di riga.
     * «altri» è una sezione vera e propria, non un'assenza: senza, le sue
     * righe senza prefisso finirebbero lette con il tracciato della sezione
     * precedente.
     */
    private static function sectionOf(string $raw): ?string
    {
        foreach (['erario' => 'ERARIO', 'inps' => 'INPS', 'inail' => 'INAIL', 'regioni' => 'REGIONI', 'imu' => 'IMU'] as $section => $label) {
            if (preg_match('/\bSEZIONE\s+' . $label . '\b/iu', $raw)) {
                return $section;
            }
        }

        if (preg_match('/\bSEZIONE\s+ALTRI\s+ENTI\b/iu', $raw) || preg_match('/^\s*ALTRI\s+ENTI\b/iu', $raw)) {
            return 'altri';
        }

        foreach (['erario' => 'ERARIO', 'inps' => 'INPS', 'inail' => 'INAIL', 'regioni' => 'REGIONI', 'imu' => 'IMU'] as $section => $label) {
            if (preg_match('/^\s*' . $label . '\b/iu', $raw)) {
                return $section;
            }
        }

        return null;
    }

    /**
     * Una riga dei tributi, o null se la riga non lo è.
     *
     * @param array{debit: ?int, credit: ?int} $columns
     *
     * @return array{f24_line_code: string, f24_line_year: ?int, f24_line_debit: float, f24_line_credit: float, f24_line_section: string, f24_line_details: ?string}|null
     */
    private static function taxLine(string $raw, array $columns, ?string $section): ?array
    {
        $riga = self::lineCodeYear($raw, $section);

        if ($riga === null) {
            return null;
        }

        [$code, $year, $details] = $riga;

        // Gli importi si rileggono dal fondo della riga: il ramo che ha
        // riconosciuto codice e anno ha già garantito che ci sono, ma qui
        // servono gli spostamenti per decidere debito e credito.
        if (!preg_match('/((?:\s+' . self::LINE_AMOUNT . '){1,2})\s*$/u', $raw, $am, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        preg_match_all('/' . self::LINE_AMOUNT . '/u', $am[1][0], $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $values = [];
        foreach ($found as $f) {
            $values[] = [
                'value' => self::toFloat($f[1][0] . ',' . $f[2][0] . $f[3][0]),
                'end'   => $am[1][1] + $f[0][1] + strlen($f[0][0]),
            ];
        }

        [$debit, $credit] = self::splitColumns($values, $columns);

        if ($debit == 0.0 && $credit == 0.0) {
            return null;
        }

        // La sezione è quella dello stato corrente: intestazione o prefisso
        // della riga, e fuori da entrambi vale l'Erario come le righe senza
        // prefisso. Serve a chi mostra le righe raggruppate per tipologia,
        // come nel dettaglio della quietanza: senza, «CF» non dice INPS.
        return [
            'f24_line_code'    => $code,
            'f24_line_year'    => $year,
            'f24_line_debit'   => $debit,
            'f24_line_credit'  => $credit,
            'f24_line_section' => strtoupper($section ?? 'erario'),
            // Gli estremi identificativi della riga (la matricola INPS o
            // INAIL, com'è nella colonna del dettaglio): si tengono per
            // mostrarli accanto al codice, perché la causale da sola non
            // dice su quale posizione si è pagato.
            'f24_line_details' => $details !== null && $details !== '' ? mb_substr($details, 0, 60) : null,
        ];
    }

    /**
     * Codice tributo (o causale INPS/INAIL) e anno di una riga, secondo la
     * sezione in cui si trova. L'ordine dei controlli non è arbitrario: una
     * riga senza prefisso sotto l'intestazione Regioni, IMU o INAIL si legge
     * con il loro tracciato, anche quando i numeri la farebbero sembrare una
     * riga dell'Erario; fuori da quelle intestazioni, le righe senza
     * prefisso sono dell'Erario. L'anno può mancare: solo la sezione INAIL
     * lo lascia davvero vuoto nella stampa dell'Agenzia. Gli estremi
     * identificativi (terzo elemento) ci sono solo dove la stampa li mette:
     * INPS e INAIL, le altre sezioni lasciano la colonna vuota.
     *
     * @return array{0: string, 1: ?int, 2: ?string}|null
     */
    private static function lineCodeYear(string $raw, ?string $section): ?array
    {
        if ($section === 'regioni' && ($riga = self::regioniLine($raw, $section)) !== null) {
            return $riga;
        }

        if ($section === 'imu' && ($riga = self::imuLine($raw, $section)) !== null) {
            return $riga;
        }

        if ($section === 'inail' && ($riga = self::inailLine($raw, $section)) !== null) {
            return $riga;
        }

        $amounts = '((?:\s+' . self::LINE_AMOUNT . '){1,2})\s*$';

        // Le intestazioni si cercano senza caso: le quietanze dell'Agenzia le
        // stampano maiuscole, quelle delle banche spesso in titolo.
        if (preg_match('/^\s*(?:ERARIO\s+)?(\d{4})\s+(?:\d{4}\s+)?((?:19|20)\d{2})' . $amounts . '/iu', $raw, $m)) {
            return [$m[1], (int) $m[2], null];
        }

        if (preg_match('/^\s*INPS\s+\d{4}\s+([A-Z][A-Z0-9]{1,5})\s+(\S+)\s+\d{1,2}\s+(?:19|20)\d{2}\s+\d{1,2}\s+((?:19|20)\d{2})' . $amounts . '/iu', $raw, $m)) {
            return [strtoupper($m[1]), (int) $m[3], $m[2]];
        }

        return self::regioniLine($raw, $section) ?? self::imuLine($raw, $section);
    }

    /**
     * Codice tributo e anno di una riga della sezione Regioni, o null.
     *
     * La riga ha un prefisso («REGIONI …») oppure sta sotto la sua
     * intestazione: senza prefisso né intestazione, due cifre, quattro cifre
     * e un anno in fondo a una riga qualsiasi non basterebbero a dire che è
     * questa sezione. La rateazione è facoltativa perché il modello la
     * lascia vuota per i tributi pagati senza rateazione esplicita.
     *
     * @return array{0: string, 1: int, 2: ?string}|null
     */
    private static function regioniLine(string $raw, ?string $section): ?array
    {
        if ($section !== 'regioni' || ($tokens = self::lineTokens($raw)) === null) {
            return null;
        }

        $tokens = self::withoutSectionWords($tokens, ['REGIONI', 'REGIONE']);

        // Regione (2 cifre), tributo (4), rateazione facoltativa (4), anno.
        if ((count($tokens) !== 3 && count($tokens) !== 4)
            || !preg_match('/^\d{2}$/', $tokens[0])
            || !preg_match('/^\d{4}$/', $tokens[1])
            || (count($tokens) === 4 && !preg_match('/^\d{4}$/', $tokens[2]))
            || !preg_match('/^(?:19|20)\d{2}$/', $tokens[count($tokens) - 1])) {
            return null;
        }

        return [$tokens[1], (int) $tokens[count($tokens) - 1], null];
    }

    /**
     * Codice tributo e anno di una riga della sezione IMU, o null.
     *
     * Fra codice ente/comune e codice tributo il modello ha le caselle
     * «Ravv.», «Immob. variati», «Acc.» e «Saldo» e il numero degli immobili:
     * nella quietanza compaiono solo se barrate o compilate, come X e un
     * numero di al massimo tre cifre. Per questo il tributo si prende dal
     * fondo: è il token di quattro cifre prima dell'anno, o quello che
     * precede la rateazione quando c'è — per l'IMU la rateazione va indicata
     * solo se il comune la prescrive, per la TARES sempre. Nessun campo prima
     * del tributo può avere quattro cifre, quindi i due casi non si confondono.
     *
     * @return array{0: string, 1: int, 2: ?string}|null
     */
    private static function imuLine(string $raw, ?string $section): ?array
    {
        if ($section !== 'imu' || ($tokens = self::lineTokens($raw)) === null) {
            return null;
        }

        $tokens = self::withoutSectionWords($tokens, ['IMU', 'E', 'ED', 'ALTRI', 'TRIBUTI', 'LOCALI']);

        if (count($tokens) < 3
            || !preg_match('/^(?:[A-Z][A-Z0-9]{3}|\d{4})$/iu', $tokens[0])
            || !preg_match('/^(?:19|20)\d{2}$/', $tokens[count($tokens) - 1])) {
            return null;
        }

        $middle = array_slice($tokens, 1, -1);
        $last   = $middle[count($middle) - 1];

        if (!preg_match('/^\d{4}$/', $last)) {
            return null;
        }

        // Quattro cifre prima dell'ultima non possono essere una casella né il
        // numero degli immobili (tre cifre al massimo): sono il tributo, e
        // l'ultima è la rateazione.
        $indice = count($middle) >= 2 && preg_match('/^\d{4}$/', $middle[count($middle) - 2])
            ? count($middle) - 2
            : count($middle) - 1;

        foreach (array_slice($middle, 0, $indice) as $prima) {
            if (!preg_match('/^(?:X|\*|•|-|\d{1,3}|\p{L}{1,10}\.?)$/iu', $prima)) {
                return null;
            }
        }

        return [$middle[$indice], (int) $tokens[count($tokens) - 1], null];
    }

    /**
     * Codice tributo e anno di una riga della sezione INAIL, o null.
     *
     * La riga ha un prefisso («INAIL …») oppure sta sotto la sua intestazione:
     * sede (quattro o cinque cifre), causale, matricola o codice ditta e
     * periodo di riferimento facoltativo — nella quietanza dell'Agenzia quel
     * periodo è spesso vuoto. La causale si tiene completa del suffisso dopo
     * «|» («902026|P»): è com'è nella stampa, e il modulo accetta il suffisso
     * per queste causali. Quando il periodo manca, l'anno è quello abbreviato
     * nel suffisso dell'estremità identificativa («19259222|26» → 2026):
     * senza, la riga resterebbe con l'anno vuoto pur dicendolo il documento.
     * Se mancano entrambi, l'anno è null come lo accetta il modulo.
     * L'estremità stessa («19259222|26») è l'estremità identificativa della
     * riga e torna per intero, suffisso compreso.
     *
     * @return array{0: string, 1: ?int, 2: ?string}|null
     */
    private static function inailLine(string $raw, ?string $section): ?array
    {
        if ($section !== 'inail' || ($tokens = self::lineTokens($raw)) === null) {
            return null;
        }

        $tokens = self::withoutSectionWords($tokens, ['INAIL']);

        if (count($tokens) < 3 || !preg_match('/^\d{4,5}$/', $tokens[0])) {
            return null;
        }

        $causale = strtoupper($tokens[1]);

        if (!preg_match('/^[A-Z0-9]{2,6}(?:\|[A-Z0-9]{1,3})?$/', $causale)) {
            return null;
        }

        // Periodo: vuoto, un anno, o «mese anno mese anno» come l'INPS (vale
        // l'anno di fine periodo). Altre forme non si indovinano: riga via,
        // e il saldo che non torna scarta comunque tutto l'elenco.
        $periodo = array_slice($tokens, 3);
        $year    = null;

        if (count($periodo) === 1 && preg_match('/^(?:19|20)\d{2}$/', $periodo[0])) {
            $year = (int) $periodo[0];
        } elseif (count($periodo) === 4
            && preg_match('/^\d{1,2}$/', $periodo[0]) && preg_match('/^(?:19|20)\d{2}$/', $periodo[1])
            && preg_match('/^\d{1,2}$/', $periodo[2]) && preg_match('/^(?:19|20)\d{2}$/', $periodo[3])) {
            $year = (int) $periodo[3];
        } elseif ($periodo !== []) {
            return null;
        }

        if ($year === null && preg_match('/\|(\d{2})$/', $tokens[2], $suffisso)) {
            $year = 2000 + (int) $suffisso[1];
        }

        return [$causale, $year, $tokens[2]];
    }

    /**
     * I token di una riga prima degli importi finali, o null se la riga non
     * finisce con uno o due importi: è il fondo comune delle sezioni che si
     * leggono a token (Regioni, IMU), dove i campi intermedi variano.
     *
     * @return list<string>|null
     */
    private static function lineTokens(string $raw): ?array
    {
        if (!preg_match('/((?:\s+' . self::LINE_AMOUNT . '){1,2})\s*$/u', $raw, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $head = trim(substr($raw, 0, $m[0][1]));

        return $head === '' ? null : (preg_split('/\s+/u', $head) ?: null);
    }

    /**
     * Togli i token di intestazione/prefisso di sezione in testa alla riga:
     * «SEZIONE» da sola, oppure le parole della sezione («REGIONI», «IMU E
     * ALTRI TRIBUTI LOCALI») quando la banca le mette in colonna su ogni riga.
     *
     * @param list<string> $tokens
     * @param list<string> $words  parole della sezione, in maiuscolo
     *
     * @return list<string>
     */
    private static function withoutSectionWords(array $tokens, array $words): array
    {
        if (($tokens[0] ?? '') !== '' && strcasecmp($tokens[0], 'SEZIONE') === 0) {
            array_shift($tokens);
        }

        while (($tokens[0] ?? '') !== '' && in_array(strtoupper($tokens[0]), $words, true)) {
            array_shift($tokens);
        }

        return $tokens;
    }

    /**
     * Debito e credito di una riga. Con due importi l'ordine è quello del
     * modello (debito, poi credito). Con uno solo decide la colonna: quella
     * della cui intestazione la fine dell'importo è più vicina; senza
     * intestazioni è un debito, e se non lo era il saldo non tornerà.
     *
     * @param list<array{value: float, end: int}> $values
     * @param array{debit: ?int, credit: ?int}    $columns
     *
     * @return array{0: float, 1: float}
     */
    private static function splitColumns(array $values, array $columns): array
    {
        if (count($values) === 2) {
            return [$values[0]['value'], $values[1]['value']];
        }

        $v = $values[0];

        if ($columns['debit'] !== null && $columns['credit'] !== null
            && abs($v['end'] - $columns['credit']) < abs($v['end'] - $columns['debit'])) {
            return [0.0, $v['value']];
        }

        return [$v['value'], 0.0];
    }

    /**
     * Dove finiscono le intestazioni «a debito» e «a credito», se ci sono:
     * pdftotext -layout tiene le colonne allineate.
     *
     * @return array{debit: ?int, credit: ?int}
     */
    private static function amountColumns(string $text): array
    {
        foreach (preg_split('/\R/u', $text) ?: [] as $raw) {
            if (preg_match('/\bdebito\b/iu', $raw, $d, PREG_OFFSET_CAPTURE) && preg_match('/\bcredito\b/iu', $raw, $c, PREG_OFFSET_CAPTURE)
                && $d[0][1] < $c[0][1]) {
                return ['debit' => $d[0][1] + 6, 'credit' => $c[0][1] + 7];
            }
        }

        return ['debit' => null, 'credit' => null];
    }

    /** @param list<array{f24_line_debit: float, f24_line_credit: float}> $lines */
    private static function creditsWithinDebits(array $lines): bool
    {
        $debit = $credit = 0;
        foreach ($lines as $l) {
            $debit  += (int) round($l['f24_line_debit'] * 100);
            $credit += (int) round($l['f24_line_credit'] * 100);
        }

        return $credit <= $debit;
    }

    /**
     * Sceglie l'F24 aperto a cui appartiene la quietanza, o dice perché non
     * si può.
     *
     * L'importo deve coincidere al centesimo: è l'unico dato che la quietanza
     * e la delega hanno sicuramente in comune. Se più deleghe hanno lo stesso
     * importo (capita con gli acconti a rate uguali) decide la scadenza più
     * vicina alla data di versamento.
     *
     * Tre esiti e non uno: «nessuna delega» e «più deleghe possibili» sono
     * situazioni diverse per chi importa. Con il solo null il chiamante creava
     * l'F24 mancante in entrambi i casi, e con le rate equidistanti ne nasceva
     * uno pagato in più mentre le due deleghe vere restavano aperte. Quando
     * non si può scegliere lo dice, e le candidate tornano al chiamante.
     *
     * @param array{amount: ?float, date: ?string} $receipt
     * @param array<int, array<string, mixed>>     $open
     *
     * @return array{status: 'matched'|'none'|'ambiguous', id: ?int, candidates: array<int, array<string, mixed>>}
     */
    public static function resolve(array $receipt, array $open): array
    {
        if ($receipt['amount'] === null) {
            return self::noCandidate();
        }

        $paidAt = !empty($receipt['date']) ? strtotime($receipt['date']) : false;

        $candidates = array_values(array_filter(
            $open,
            static fn ($f) => abs((float) $f['f24_amount'] - $receipt['amount']) < 0.005
                && ($paidAt === false
                    || abs(strtotime((string) $f['f24_due_date']) - $paidAt) <= self::MAX_DAYS_FROM_DUE * 86400)
        ));

        if ($candidates === []) {
            return self::noCandidate();
        }

        if (count($candidates) === 1) {
            return ['status' => 'matched', 'id' => (int) $candidates[0]['f24_id'], 'candidates' => $candidates];
        }

        // Senza data di versamento non c'è un criterio per scegliere fra le
        // rate: si restituiscono tutte, non la prima dell'elenco.
        if (empty($receipt['date'])) {
            return ['status' => 'ambiguous', 'id' => null, 'candidates' => $candidates];
        }

        $paid = strtotime($receipt['date']);
        usort($candidates, static fn ($a, $b) => abs(strtotime((string) $a['f24_due_date']) - $paid)
            <=> abs(strtotime((string) $b['f24_due_date']) - $paid));

        $first  = abs(strtotime((string) $candidates[0]['f24_due_date']) - $paid);
        $second = abs(strtotime((string) $candidates[1]['f24_due_date']) - $paid);

        return $first < $second
            ? ['status' => 'matched', 'id' => (int) $candidates[0]['f24_id'], 'candidates' => $candidates]
            : ['status' => 'ambiguous', 'id' => null, 'candidates' => $candidates];
    }

    /**
     * Le deleghe aperte con lo stesso importo della quietanza, dalla più
     * vicina alla data del versamento.
     *
     * Non è l'abbinamento: quello lo fa resolve(), che oltre l'anno rinuncia.
     * Qui si suggerisce, e la conferma resta il clic di chi importa: per
     * questo restano anche le deleghe lontane, che altrimenti sparirebbero
     * dal select proprio quando servono a capire che il PDF è di un altro
     * anno. A parità di distanza decide la scadenza più antica, così
     * l'ordine è lo stesso a ogni apertura della pagina.
     *
     * @param array{amount: ?float, date: ?string} $receipt
     * @param array<int, array<string, mixed>>     $open
     *
     * @return list<array<string, mixed>>
     */
    public static function sameAmount(array $receipt, array $open): array
    {
        if ($receipt['amount'] === null) {
            return [];
        }

        $candidates = array_values(array_filter(
            $open,
            static fn ($f) => abs((float) $f['f24_amount'] - (float) $receipt['amount']) < 0.005
        ));

        $paid = !empty($receipt['date']) ? strtotime($receipt['date']) : false;

        usort($candidates, static function (array $a, array $b) use ($paid): int {
            $dueA = (string) $a['f24_due_date'];
            $dueB = (string) $b['f24_due_date'];

            if ($paid !== false) {
                $distanza = abs(strtotime($dueA) - $paid) <=> abs(strtotime($dueB) - $paid);

                if ($distanza !== 0) {
                    return $distanza;
                }
            }

            return strcmp($dueA, $dueB);
        });

        return $candidates;
    }

    /**
     * Nessuna delega con quell'importo: la quietanza può diventare un F24.
     *
     * @return array{status: 'none', id: null, candidates: array<int, array<string, mixed>>}
     */
    private static function noCandidate(): array
    {
        return ['status' => 'none', 'id' => null, 'candidates' => []];
    }

    public static function toFloat(string $raw): float
    {
        $raw = str_replace(' ', '', $raw);

        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        }

        return round((float) $raw, 2);
    }

    private static function toDate(string $d, string $m, string $y): ?string
    {
        return checkdate((int) $m, (int) $d, (int) $y)
            ? sprintf('%04d-%02d-%02d', (int) $y, (int) $m, (int) $d)
            : null;
    }

    /** Dove si trova pdftotext quando non è nel PATH del processo PHP. */
    private const PDFTOTEXT_PATHS = ['/opt/homebrew/bin/pdftotext', '/usr/local/bin/pdftotext', '/usr/bin/pdftotext'];

    /**
     * Percorso di pdftotext (poppler), o null se sul server non c'è.
     *
     * Sta a parte dall'estrazione perché lo chiede anche «Stato del sistema»,
     * per dirlo prima dell'importazione: senza il binario ogni quietanza
     * arriva in elenco senza importo, e il motivo non è nel PDF.
     */
    public static function pdftotextBinary(): ?string
    {
        if (!function_exists('exec')) {
            return null;
        }

        $bin = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));

        if ($bin !== '') {
            return $bin;
        }

        foreach (self::PDFTOTEXT_PATHS as $candidate) {
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Il testo del PDF e, se manca, il perché: `missing` distingue pdftotext
     * assente da un PDF che non contiene testo (scansione, immagine). Sono
     * due problemi diversi — il primo si risolve installando poppler, il
     * secondo leggendo il file a mano — e chi importa deve sapere quale ha.
     *
     * @param string|null $binary percorso già risolto; null per cercarlo ora
     *
     * @return array{text: string, missing: ?string}
     */
    public static function read(string $path, ?string $binary = null): array
    {
        $bin = $binary ?? self::pdftotextBinary();

        if ($bin === null || $bin === '') {
            return ['text' => '', 'missing' => self::MISSING_TOOL];
        }

        $text = self::textFromPdf($path, $bin);

        return ['text' => $text, 'missing' => trim($text) === '' ? self::MISSING_TEXT : null];
    }

    /**
     * Testo di un PDF tramite pdftotext (poppler). Se il binario o exec()
     * mancano restituisce stringa vuota: l'import non si blocca, la
     * quietanza resta semplicemente da abbinare a mano.
     *
     * @param string|null $binary percorso già risolto; null per cercarlo ora
     */
    public static function textFromPdf(string $path, ?string $binary = null): string
    {
        if (!function_exists('exec') || !is_file($path)) {
            return '';
        }

        $bin = $binary ?? self::pdftotextBinary();

        if ($bin === null || $bin === '') {
            return '';
        }

        $out = [];
        exec(escapeshellarg($bin) . ' -layout -enc UTF-8 ' . escapeshellarg($path) . ' - 2>/dev/null', $out, $code);

        return $code === 0 ? implode("\n", $out) : '';
    }
}
