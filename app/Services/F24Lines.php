<?php

namespace App\Services;

/**
 * Righe dei tributi di una delega F24, come arrivano dal modulo.
 *
 * Pura: niente database né sessione, così le regole si provano senza HTTP.
 * Il modulo manda quattro colonne parallele (codice, anno, debito, credito);
 * qui diventano righe, le righe interamente vuote si scartano (sono quelle
 * aggiunte e non compilate) e le altre si controllano una per una.
 */
final class F24Lines
{
    /** Credito IVA annuale: in colonna «a credito» è il credito compensato in F24. */
    public const VAT_ANNUAL_CREDIT = '6099';

    /** Le sezioni del dettaglio tributi, nell'ordine in cui il modulo le mostra. */
    public const SECTIONS = ['ERARIO', 'INPS', 'INAIL', 'REGIONI', 'IMU', 'ALTRI'];

    /**
     * @param array<string, mixed>              $post  il POST del modulo
     * @param callable(string): (float|string) $money converte un importo scritto all'italiana
     *
     * @return array{lines: list<array{f24_line_code: string, f24_line_year: ?int, f24_line_debit: float, f24_line_credit: float, f24_line_section: string, f24_line_details: ?string, f24_line_order: int}>, errors: list<string>}
     */
    public static function fromPost(array $post, callable $money): array
    {
        $codes    = array_values((array) ($post['line_code'] ?? []));
        $years    = array_values((array) ($post['line_year'] ?? []));
        $debits   = array_values((array) ($post['line_debit'] ?? []));
        $credits  = array_values((array) ($post['line_credit'] ?? []));
        $sections = array_values((array) ($post['line_section'] ?? []));
        $details  = array_values((array) ($post['line_details'] ?? []));

        $lines  = [];
        $errors = [];

        foreach ($codes as $i => $code) {
            $code   = strtoupper(trim((string) $code));
            $year   = trim((string) ($years[$i] ?? ''));
            $debit  = trim((string) ($debits[$i] ?? ''));
            $credit = trim((string) ($credits[$i] ?? ''));

            if ($code === '' && $year === '' && $debit === '' && $credit === '') {
                continue;
            }

            // La sezione viaggia nascosta in ogni riga, col valore del blocco
            // in cui sta: un valore fuori elenco ricade sull'Erario, che è il
            // blocco delle righe scritte senza scegliere tipologia.
            $section = strtoupper(trim((string) ($sections[$i] ?? '')));

            if (!in_array($section, self::SECTIONS, true)) {
                $section = 'ERARIO';
            }

            // Gli estremi identificativi viaggiano nascosti come la sezione
            // (nel modulo si leggono, non si digitano): si tengono così come
            // il documento li ha dati, nel limite della colonna.
            $estremi = trim((string) ($details[$i] ?? ''));

            $n = count($lines) + count($errors) + 1;
            $line = self::line($n, $code, $year, $debit, $credit, $section, $estremi === '' ? null : mb_substr($estremi, 0, 60), $money);

            if (is_string($line)) {
                $errors[] = $line;
            } else {
                $lines[] = $line + ['f24_line_order' => count($lines) + 1];
            }
        }

        // Il saldo finale di una delega non è mai negativo: si compensa fino
        // al debito, il credito che avanza resta per un'altra delega.
        if ($errors === [] && self::cents($lines, 'f24_line_credit') > self::cents($lines, 'f24_line_debit')) {
            $errors[] = 'I crediti compensati superano i debiti: il saldo di una delega non può essere negativo.';
        }

        return ['lines' => $lines, 'errors' => $errors];
    }

    /**
     * Una riga controllata, o il motivo per cui non va.
     *
     * Il codice è quello del modello: quattro caratteri per l'Erario, le
     * causali INPS e regionali sono più corte o con lettere, quindi si
     * accettano da 2 a 6 caratteri alfanumerici, più l'eventuale suffisso
     * dopo «|» delle causali INAIL («902026|P» nella quietanza). Una riga
     * senza importi non dice niente e si rifiuta invece di salvarla a zero.
     *
     * @param callable(string): (float|string) $money
     *
     * @return array{f24_line_code: string, f24_line_year: ?int, f24_line_debit: float, f24_line_credit: float, f24_line_section: string, f24_line_details: ?string}|string
     */
    private static function line(int $n, string $code, string $year, string $debit, string $credit, string $section, ?string $details, callable $money): array|string
    {
        if (!preg_match('/^[A-Z0-9]{2,6}(?:\|[A-Z0-9]{1,3})?$/', $code)) {
            return sprintf('Riga %d: il codice tributo deve avere da 2 a 6 lettere o cifre, più l\'eventuale suffisso dopo «|».', $n);
        }

        if ($year !== '' && !preg_match('/^(19|20)\d{2}$/', $year)) {
            return sprintf('Riga %d: l\'anno di riferimento deve essere di quattro cifre.', $n);
        }

        $d = $debit === '' ? 0.0 : $money($debit);
        $c = $credit === '' ? 0.0 : $money($credit);

        if (!is_numeric($d) || !is_numeric($c) || (float) $d < 0 || (float) $c < 0) {
            return sprintf('Riga %d: gli importi devono essere numeri non negativi.', $n);
        }

        if ((float) $d == 0.0 && (float) $c == 0.0) {
            return sprintf('Riga %d: manca l\'importo a debito o a credito.', $n);
        }

        return [
            'f24_line_code'    => $code,
            'f24_line_year'    => $year === '' ? null : (int) $year,
            'f24_line_debit'   => round((float) $d, 2),
            'f24_line_credit'  => round((float) $c, 2),
            'f24_line_section' => $section,
            'f24_line_details' => $details,
        ];
    }

    /**
     * Saldo della delega: debiti meno crediti compensati, cioè l'importo che
     * si paga (f24_amount). fromPost() rifiuta già un saldo negativo; lo zero
     * è una delega interamente compensata, che si presenta comunque.
     *
     * @param list<array{f24_line_debit: float|string, f24_line_credit: float|string}> $lines
     */
    public static function balance(array $lines): float
    {
        return max(0, self::cents($lines, 'f24_line_debit') - self::cents($lines, 'f24_line_credit')) / 100;
    }

    /**
     * Somma in centesimi di una colonna: i float sommati riga per riga
     * lasciano resti come 0,30000000000000004.
     *
     * @param list<array<string, mixed>> $lines
     */
    private static function cents(array $lines, string $column): int
    {
        $sum = 0;

        foreach ($lines as $line) {
            $sum += (int) round((float) ($line[$column] ?? 0) * 100);
        }

        return $sum;
    }
}
