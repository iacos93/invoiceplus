<?php

namespace App\Validation;

/**
 * Regole di validazione dei dati fiscali/bancari.
 *
 * Stanno in un ruleset invece che dentro il singolo model perche' lo stesso
 * dato compare in piu' anagrafiche: l'IBAN e' sul conto di saldo (creditore)
 * e sul cliente (debitore RiBa/SDD).
 */
class FiscalRules
{
    /**
     * IBAN formalmente valido secondo lo standard ISO 13616: lunghezza per
     * paese e resto 1 nella divisione per 97.
     *
     * Vale la pena controllarlo qui perche' l'IBAN salvato finisce cosi'
     * com'e' nel nodo <IBAN> della fattura elettronica: una cifra sbagliata
     * non si vede leggendo, e torna indietro come scarto dello SdI giorni
     * dopo l'invio, quando la fattura e' gia' stata numerata.
     *
     * Il valore vuoto passa: la presenza la decide 'required'/'permit_empty'.
     */
    public function valid_iban(?string $str, ?string &$error = null): bool
    {
        $iban = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $str));

        if ($iban === '') {
            return true;
        }

        if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
            $error = 'L\'IBAN non ha un formato valido (due lettere del paese, due cifre di controllo, poi il numero di conto).';

            return false;
        }

        // Lunghezze ufficiali dei paesi piu' frequenti in fattura. Gli altri
        // passano con il solo controllo del resto: meglio accettare un IBAN
        // estero raro che rifiutarne uno corretto.
        $lengths = ['IT' => 27, 'SM' => 27, 'DE' => 22, 'FR' => 27, 'ES' => 24, 'CH' => 21, 'AT' => 20, 'NL' => 18, 'BE' => 16, 'GB' => 22];
        $country = substr($iban, 0, 2);

        if (isset($lengths[$country]) && strlen($iban) !== $lengths[$country]) {
            $error = 'Un IBAN ' . $country . ' e\' di ' . $lengths[$country] . ' caratteri, questo ne ha ' . strlen($iban) . '.';

            return false;
        }

        // Mod-97: si sposta in coda il prefisso paese+controllo e si sostituisce
        // ogni lettera con il suo numero (A=10 … Z=35); il resto deve fare 1.
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);
        $numeric    = '';

        foreach (str_split($rearranged) as $char) {
            $numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;

        // bcmod non e' garantito: il resto si calcola a blocchi sul numero,
        // che per un IBAN arriva a una quarantina di cifre.
        foreach (str_split($numeric, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        if ($remainder !== 1) {
            $error = 'L\'IBAN non supera il controllo di validita\': ricontrolla le cifre.';

            return false;
        }

        return true;
    }

    /**
     * Partita IVA formalmente valida.
     *
     * Stessa ragione dell'IBAN: il numero salvato qui finisce nel nodo
     * <IdFiscaleIVA> di ogni fattura elettronica, e una cifra storta non si
     * vede leggendo — torna indietro come scarto dello SdI quando il
     * documento è già numerato. Il prefisso paese («IT») è ammesso, perché
     * molti lo scrivono e finirebbe comunque nel file.
     *
     * Le partite IVA estere passano con il solo controllo dei caratteri: il
     * numero lo assegna il paese di origine e le tavole dei suoi controlli
     * non le abbiamo. Meglio accettare un numero estero non verificato che
     * rifiutarne uno corretto.
     *
     * Il valore vuoto passa: la presenza la decide 'required'/'permit_empty'.
     */
    public function valid_vat_id(?string $str, ?string &$error = null): bool
    {
        $vat = $this->cleanFiscalCode($str);

        if ($vat === '') {
            return true;
        }

        if (str_starts_with($vat, 'IT') && preg_match('/^IT\d{11}$/', $vat)) {
            $vat = substr($vat, 2);
        }

        if (!ctype_digit($vat)) {
            if (!preg_match('/^[A-Z0-9]{5,28}$/', $vat)) {
                $error = 'La partita IVA può avere solo lettere e cifre (per un\'azienda estera, il numero del suo paese).';

                return false;
            }

            return true;
        }

        if (strlen($vat) !== 11) {
            $error = 'La partita IVA italiana è di 11 cifre, questa ne ha ' . strlen($vat) . '.';

            return false;
        }

        if (!$this->italianVatCheckDigit($vat)) {
            $error = 'La partita IVA non supera il controllo di validità: ricontrolla le cifre.';

            return false;
        }

        return true;
    }

    /**
     * Codice fiscale formalmente valido: 16 caratteri per le persone fisiche
     * (con la lettera di controllo), 11 cifre per società ed enti — dove
     * coincide con la partita IVA, controllo compreso.
     *
     * Il valore vuoto passa: la presenza la decide 'permit_empty'.
     */
    public function valid_tax_code(?string $str, ?string &$error = null): bool
    {
        $code = $this->cleanFiscalCode($str);

        if ($code === '') {
            return true;
        }

        if (str_starts_with($code, 'IT') && preg_match('/^IT\d{11}$/', $code)) {
            $code = substr($code, 2);
        }

        // Società, enti e ditte individuali iscritte al registro imprese: il
        // codice fiscale è la partita IVA, quindi si controlla allo stesso modo.
        if (ctype_digit($code)) {
            return $this->valid_vat_id($code, $error);
        }

        // Sei lettere, due cifre (o lettere di omocodia), una lettera, due
        // cifre, una lettera, tre cifre, la lettera di controllo.
        if (!preg_match('/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/', $code)) {
            $error = 'Il codice fiscale è di 16 caratteri: sei lettere, il giorno e il mese in cifre, la lettera del comune, altre cifre e la lettera di controllo.';

            return false;
        }

        if (!$this->taxCodeCheckDigit($code)) {
            $error = 'Il codice fiscale non supera il controllo di validità: ricontrolla i caratteri.';

            return false;
        }

        return true;
    }

    /**
     * Codice destinatario dello SdI: sei o sette caratteri alfanumerici.
     *
     * Sono due, non uno: i privati hanno il codice a sette caratteri, le
     * pubbliche amministrazioni il codice univoco ufficio a sei, e lo schema
     * della fattura li ammette entrambi ([A-Z0-9]{6,7} in
     * FatturaPA_1.2.3.xsd, CodiceDestinatarioType). Con la sola max_length
     * passava «UF5C7», che il SdI rifiuta; sul canale PEC il campo resta
     * vuoto e non c'è niente da controllare.
     *
     * Il valore vuoto passa: la presenza la decide 'permit_empty'.
     */
    public function valid_sdi_code(?string $str, ?string &$error = null): bool
    {
        $code = strtoupper(trim((string) $str));

        if ($code === '') {
            return true;
        }

        if (!preg_match('/^[A-Z0-9]{6,7}$/', $code)) {
            $error = 'Il codice destinatario è di sei o sette caratteri alfanumerici: sei per il codice univoco ufficio delle pubbliche amministrazioni, sette per gli altri.';

            return false;
        }

        return true;
    }

    /**
     * Codice SIA dei flussi RiBa: cinque caratteri alfanumerici, lettera O
     * esclusa.
     *
     * Lo standard CBI esclude la O per non confonderla con lo zero, e questo
     * codice finisce nel record di testa della distinta (posizioni 4-8), nel
     * record 14 di ogni effetto e nel record di coda: un carattere fuori posto
     * fa scartare l'intera distinta, non la singola ricevuta, e lo si scopre
     * giorni dopo aver caricato il file. Con la sola regola alpha_numeric
     * passava anche "5O3T8"; con un simbolo, "5$3T8", la pulizia del POST lo
     * riduceva a quattro caratteri senza dire niente.
     *
     * Il valore vuoto passa: la presenza la decide 'permit_empty'.
     */
    public function valid_sia_code(?string $str, ?string &$error = null): bool
    {
        $sia = strtoupper(trim((string) $str));

        if ($sia === '') {
            return true;
        }

        if (!preg_match('/^[A-NP-Z0-9]{5}$/', $sia)) {
            $error = 'Il codice SIA è di cinque caratteri alfanumerici, senza la lettera O.';

            return false;
        }

        return true;
    }

    /**
     * Codice fiscale o partita IVA senza spazi, punti e trattini, in maiuscolo.
     *
     * Arrivano così quando si incolla da una visura o dal registro imprese:
     * rifiutarli costringerebbe a ripulirli a mano proprio nel momento in cui
     * si copiano.
     */
    private function cleanFiscalCode(?string $str): string
    {
        return strtoupper((string) preg_replace('/[\s.\-\/]/', '', (string) $str));
    }

    /**
     * Cifra di controllo della partita IVA italiana.
     *
     * Si sommano le cifre in posizione dispari, si raddoppiano quelle in
     * posizione pari (togliendo 9 se il doppio supera 9) e si aggiunge la
     * cifra di controllo: il totale è divisibile per dieci.
     */
    private function italianVatCheckDigit(string $vat): bool
    {
        $sum = 0;

        for ($i = 0; $i < 10; $i++) {
            $digit = (int) $vat[$i];

            if (($i + 1) % 2 === 0) {
                $digit *= 2;

                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
        }

        $sum += (int) $vat[10];

        return $sum % 10 === 0;
    }

    /**
     * Lettera di controllo del codice fiscale.
     *
     * Le quindici posizioni si sommano con due tavole diverse (dispari e
     * pari); il resto della divisione per 26 è la posizione della lettera,
     * dove A vale 0. Le stesse lettere in omocodia al posto delle cifre
     * valgono il loro numero come nelle posizioni pari.
     */
    private function taxCodeCheckDigit(string $code): bool
    {
        $sum = 0;

        for ($i = 0; $i < 15; $i++) {
            $char = $code[$i];

            if (($i + 1) % 2 === 0) {
                $sum += ctype_digit($char) ? (int) $char : ord($char) - 65;

                continue;
            }

            $sum += self::ODD_POSITION[$char] ?? 0;
        }

        return chr(65 + ($sum % 26)) === $code[15];
    }

    // Tavola delle posizioni dispari del codice fiscale (1ª, 3ª, … 15ª):
    // lettere e cifre non valgono il loro numero, ma quello della tavola.
    private const ODD_POSITION = [
        '0' => 1, '1' => 0, '2' => 5, '3' => 7, '4' => 9,
        '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21,
        'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9,
        'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19, 'J' => 21,
        'K' => 2, 'L' => 4, 'M' => 18, 'N' => 20, 'O' => 11,
        'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12, 'T' => 14,
        'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23,
    ];

    /**
     * Un importo che, tolti i separatori del sistema, è davvero un numero.
     *
     * standardize_amount() cambia solo punti e virgole: "abc" resta "abc" e
     * arrivava così alla colonna numerica, dove PostgreSQL risponde con
     * un'eccezione e la pagina con un errore 500. Il controllo vale sia per il
     * testo come scritto nel form sia per quello già normalizzato.
     *
     * Il valore vuoto passa: la presenza la decide 'required'/'permit_empty'.
     *
     * @param mixed $str
     */
    public function valid_amount($str, ?string &$error = null): bool
    {
        if ($str === null || (is_string($str) && trim($str) === '')) {
            return true;
        }

        if (is_scalar($str) && is_numeric(standardize_amount(trim((string) $str)))) {
            return true;
        }

        $error = 'L\'importo non è un numero: usa solo cifre e il separatore decimale (per esempio 1250,50).';

        return false;
    }
}
