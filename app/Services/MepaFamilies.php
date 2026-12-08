<?php

namespace App\Services;

use Config\MepaCategories;

/**
 * Decide quali famiglie prodotti creare dalle categorie MePA spuntate.
 *
 * Pura, senza database: il controller passa i nomi già presenti. Si accettano
 * solo voci del catalogo, così un POST manomesso non semina nomi arbitrari, e
 * il confronto con le famiglie esistenti ignora maiuscole e spazi perché una
 * famiglia scritta a mano come «cancelleria» è già la stessa voce.
 */
class MepaFamilies
{
    /**
     * @param list<string>                     $selected nomi spuntati
     * @param list<string>                     $existing nomi delle famiglie presenti
     * @param array<string, list<string>>|null $catalog  per i test; di norma il catalogo MePA
     *
     * @return array{create: list<string>, existing: list<string>, unknown: list<string>}
     */
    public static function plan(array $selected, array $existing, ?array $catalog = null): array
    {
        $catalog ??= MepaCategories::BANDI;

        $known = [];
        foreach ($catalog as $voci) {
            foreach ($voci as $voce) {
                $known[self::key($voce)] = $voce;
            }
        }

        $taken = [];
        foreach ($existing as $nome) {
            $taken[self::key($nome)] = true;
        }

        $out = ['create' => [], 'existing' => [], 'unknown' => []];
        foreach ($selected as $nome) {
            $k = self::key((string) $nome);
            if (! isset($known[$k])) {
                $out['unknown'][] = (string) $nome;
            } elseif (isset($taken[$k])) {
                $out['existing'][] = $known[$k];
            } else {
                $out['create'][] = $known[$k];
                $taken[$k]       = true;
            }
        }

        return $out;
    }

    private static function key(string $nome): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $nome)));
    }
}
