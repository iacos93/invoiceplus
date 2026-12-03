<?php

namespace App\Services;

use App\Libraries\VatReport;
use App\Models\F24LineModel;

/**
 * Controllo del credito IVA annuale (codice 6099) mentre si compila una
 * delega: quanto credito resta, quanto ne hanno già preso le altre deleghe e
 * quanto ne sta prendendo questa.
 *
 * L'anno guardato è quello della scadenza della delega, e il credito è quello
 * dell'anno prima: una delega del 2026 compensa il credito con cui il 2025
 * chiude. È la stessa corrispondenza che usa VatReport per togliere il 6099
 * dal credito riportato, quindi i due numeri non possono dire cose diverse.
 *
 * La cifra disponibile viene da VatReport (credito di fine anno meno la parte
 * usata fuori dalla liquidazione) oppure dalla cifra scritta a mano in
 * Liquidazione IVA. Con una cifra scritta a mano si confronta solo
 * l'aggiunta di questa delega: chi l'ha scritta ha già tolto quello che
 * intendeva compensare altrove, e sottrarlo di nuovo darebbe un avviso su un
 * conto già fatto.
 *
 * Non blocca il salvataggio: un 6099 che supera il credito è un errore da
 * vedere, non una delega da impedire — può essere un credito arrivato da una
 * dichiarazione non ancora registrata nell'app.
 */
final class F24VatCredit
{
    /**
     * @param array<int, array<string, mixed>> $lines righe della delega come si stanno per salvare
     *
     * @return array{year: int, credit_year: int, available: float, other: float, here: float, over: float, manual: bool}
     */
    public static function forDelega(?int $f24Id, string $dueDate, array $lines): array
    {
        $year       = self::year($dueDate);
        $creditYear = $year - 1;

        $key    = static fn (string $name): string => $name . '_c' . (int) active_company_id();
        $stored = get_setting($key('vat_credit_' . $year), null);
        $manual = $stored !== null && trim((string) $stored) !== '';
        $used   = max(0.0, (float) get_setting($key('vat_credit_used_' . $year), 0));

        $available = $manual
            ? max(0.0, (float) $stored)
            : max(0.0, round((new VatReport())->carriedCredit($creditYear) - $used, 2));

        // La delega in modifica è già dentro questo totale: senza l'esclusione
        // il suo 6099 verrebbe contato due volte, una come «altrove» e una
        // come riga di questa delega.
        $other = (new F24LineModel())->vatCreditCompensated($creditYear, $year, $f24Id);
        $here  = self::here($lines, $creditYear);

        $over = $manual ? $here - $available : $here + $other - $available;

        return [
            'year'        => $year,
            'credit_year' => $creditYear,
            'available'   => round($available, 2),
            'other'       => $other,
            'here'        => $here,
            'over'        => round(max(0.0, $over), 2),
            'manual'      => $manual,
        ];
    }

    /**
     * Credito 6099 che questa delega porta, limitato all'anno del credito:
     * è la stessa quota che VatReport toglie dal riporto, così il confronto
     * con «altrove» misura la stessa cosa.
     *
     * @param array<int, array<string, mixed>> $lines
     */
    private static function here(array $lines, int $creditYear): float
    {
        $sum = 0.0;

        foreach ($lines as $line) {
            $code = strtoupper(trim((string) ($line['f24_line_code'] ?? '')));

            if ($code !== F24Lines::VAT_ANNUAL_CREDIT || (int) ($line['f24_line_year'] ?? 0) !== $creditYear) {
                continue;
            }

            $sum += self::amount($line['f24_line_credit'] ?? '');
        }

        return round($sum, 2);
    }

    /**
     * Le righe arrivano in due formati: dal database col punto decimale, dal
     * POST all'italiana («1.234,56»). La virgola dice quale dei due si sta
     * leggendo, e standardize_amount() da sola sbaglierebbe il primo caso
     * (tratterebbe il punto come separatore delle migliaia).
     */
    private static function amount(mixed $value): float
    {
        $value = trim((string) $value);

        if ($value === '') {
            return 0.0;
        }

        return (float) (str_contains($value, ',') ? standardize_amount($value) : $value);
    }

    /**
     * L'anno della scadenza, che dà l'anno del credito. Senza una data valida
     * si usa l'anno corrente, che è quello che il modulo propone come
     * scadenza a una delega nuova.
     */
    private static function year(string $dueDate): int
    {
        if (preg_match('/^(\d{4})-\d{2}-\d{2}$/', $dueDate, $m) === 1) {
            return (int) $m[1];
        }

        return (int) date('Y');
    }
}
