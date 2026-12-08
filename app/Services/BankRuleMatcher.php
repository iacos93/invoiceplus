<?php

namespace App\Services;

/**
 * Quale regola classifica un movimento.
 *
 * Il testo della regola va trovato nella causale per parole intere e in
 * qualunque ordine di maiuscole: "COMM" non deve classificare come
 * commissione un bonifico di "COMMERCIALE ROSSI". Più parole devono comparire
 * tutte, di seguito. A parità vince la regola più lunga, cioè la più
 * specifica ("F24 INPS" prima di "F24"), poi la più vecchia.
 *
 * Pura: niente database, le regole arrivano dal chiamante.
 */
final class BankRuleMatcher
{
    /**
     * @param list<array<string, mixed>> $rules
     * @param array<string, mixed>       $transaction
     * @return array<string, mixed>|null
     */
    public static function match(array $rules, array $transaction): ?array
    {
        $amount = (float) ($transaction['transaction_amount'] ?? 0);
        $text   = ' ' . self::normalize((string) ($transaction['transaction_description'] ?? '')) . ' ';
        $found  = null;

        foreach ($rules as $rule) {
            $direction = (string) ($rule['rule_direction'] ?? 'any');

            if (($direction === 'in' && $amount < 0) || ($direction === 'out' && $amount >= 0)) {
                continue;
            }

            $pattern = self::normalize((string) ($rule['rule_pattern'] ?? ''));

            if ($pattern === '' || ! str_contains($text, ' ' . $pattern . ' ')) {
                continue;
            }

            if ($found === null || mb_strlen($pattern) > mb_strlen(self::normalize((string) $found['rule_pattern']))) {
                $found = $rule;
            }
        }

        return $found;
    }

    /** Maiuscole, solo lettere e cifre separate da uno spazio. */
    public static function normalize(string $value): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtoupper($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', $words);
    }
}
