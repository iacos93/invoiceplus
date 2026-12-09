<?php

namespace App\Services;

/**
 * Regole delle tipologie di unità di misura, in forma pura.
 *
 * Il codice di una tipologia è la parte che sbaglia: nasce da un nome scritto
 * a mano, deve stare in 32 caratteri, non può ripetersi e non cambia più
 * quando il nome viene corretto, perché le unità lo citano. Tenuto qui, si
 * prova senza database; il modello legge e scrive soltanto.
 *
 * "Altro" non è una tipologia come le altre: raccoglie le unità senza tipo e
 * quelle rimaste su un codice che non esiste più, quindi chiude sempre i menu
 * e non si elimina.
 */
final class UnitTypeCatalog
{
    /** Il codice delle unità senza tipologia: c'è sempre, anche senza riga. */
    public const ALTRO = 'altro';

    /**
     * Le lettere accentate che un nome italiano può contenere, così il codice
     * non dipende da iconv o da intl (che non sono richiesti per l'installazione).
     */
    private const ACCENTI = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss',
    ];

    /**
     * Etichette dei gruppi, nell'ordine in cui sono salvate: codice => nome.
     * L'ultimo è sempre "Altro", anche quando nessuna riga lo dichiara.
     *
     * @param list<array<string, mixed>> $rows righe di ip_unit_types, già ordinate
     *
     * @return array<string, string>
     */
    public static function labels(array $rows): array
    {
        $labels = [];
        $altro  = 'Altro';

        foreach ($rows as $row) {
            $code = trim((string) ($row['unit_type_code'] ?? ''));
            $name = trim((string) ($row['unit_type_name'] ?? ''));

            if ($code === '') {
                continue;
            }

            if ($code === self::ALTRO) {
                $altro = $name !== '' ? $name : $altro;

                continue;
            }

            $labels[$code] = $name !== '' ? $name : $code;
        }

        $labels[self::ALTRO] = $altro;

        return $labels;
    }

    /**
     * Codice nuovo per un nome: minuscolo, senza accenti, con i gruppi di
     * caratteri non alfanumerici al posto di un trattino. Se è già preso si
     * aggiunge un numero, perché due tipologie non possono avere lo stesso
     * codice: le unità non saprebbero più a quale appartengono.
     *
     * @param list<int|string> $takenCodes codici già presenti in tabella
     */
    public static function codeFromName(string $name, array $takenCodes): string
    {
        $slug = strtr(mb_strtolower(trim($name)), self::ACCENTI);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-');

        // Con il suffisso "-99" il codice deve stare nei 32 caratteri della colonna.
        $slug = trim(substr($slug, 0, 28), '-');

        if ($slug === '') {
            $slug = 'tipo';
        }

        $presi = array_flip(array_map('strval', $takenCodes));

        if (! isset($presi[$slug])) {
            return $slug;
        }

        for ($n = 2; $n <= 99; $n++) {
            if (! isset($presi[$slug . '-' . $n])) {
                return $slug . '-' . $n;
            }
        }

        return $slug . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
    }

    /**
     * Unità raggruppate per tipologia, nell'ordine delle etichette: la forma
     * che i menu dei documenti rendono come <optgroup>. Le unità senza tipo, o
     * con un codice che non c'è più, finiscono in "Altro" invece di sparire.
     *
     * @param list<array<string, mixed>> $units
     * @param array<string, string>      $labels
     *
     * @return array<string, array{label: string, units: array}>
     */
    public static function group(array $units, array $labels): array
    {
        $groups = [];

        foreach ($labels as $code => $label) {
            $groups[$code] = ['label' => $label, 'units' => []];
        }

        if (! isset($groups[self::ALTRO])) {
            $groups[self::ALTRO] = ['label' => 'Altro', 'units' => []];
        }

        foreach ($units as $unit) {
            $code = (string) ($unit['unit_type'] ?? '');

            $groups[isset($groups[$code]) ? $code : self::ALTRO]['units'][] = $unit;
        }

        return $groups;
    }
}
