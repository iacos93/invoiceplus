<?php

namespace App\Libraries;

/**
 * Su quali righe di una lista agisce un'azione di gruppo.
 *
 * La selezione vive nel browser: il modulo porta gli id delle caselle
 * spuntate, cioè della pagina mostrata. Con «tutte» il server rilegge gli id
 * con la query della lista e ha bisogno dei suoi filtri, che arrivano dal
 * modulo. La lettura di quei filtri sta qui, una volta sola, con le stesse
 * regole della pagina: due validazioni diverse vorrebbero dire due elenchi
 * diversi fra quello che si vede e quello che si modifica.
 */
final class ListScope
{
    /** Solo le righe spuntate nella pagina mostrata. */
    public const PAGINA = 'page';

    /** Tutte le righe che i filtri lasciano vedere. */
    public const TUTTE = 'all';

    /**
     * Lo scope chiesto dal modulo; qualunque altro valore vale «pagina», così
     * un campo alterato non fa agire su mezzo archivio.
     *
     * @param array<string, mixed> $input
     */
    public static function da(array $input): string
    {
        return ($input['scope'] ?? null) === self::TUTTE ? self::TUTTE : self::PAGINA;
    }

    /**
     * L'anno chiesto; 0 significa «tutti gli anni», come nei link della lista.
     * Assente o vuoto vuol dire il contesto della topbar.
     *
     * @param array<string, mixed> $input
     */
    public static function anno(array $input, int $predefinito = 0): int
    {
        $anno = $input['year'] ?? null;

        if ($anno === null || $anno === '' || ! is_scalar($anno)) {
            return $predefinito;
        }

        return (int) $anno;
    }

    /**
     * I mesi chiesti, con le stesse forme che accettano i link della barra
     * periodo: month[]=1&month[]=2 (selezione multipla), il vecchio month=3, e
     * l'intervallo "3-5" scritto a mano in un indirizzo condiviso.
     *
     * @param array<string, mixed> $input
     *
     * @return list<int>
     */
    public static function mesi(array $input): array
    {
        $raw = $input['month'] ?? null;

        if ($raw === null || $raw === '') {
            return [];
        }

        $values = is_array($raw) ? $raw : preg_split('/[,\s]+/', (string) $raw);

        if ($values === false) {
            return [];
        }

        $months = [];

        foreach ($values as $value) {
            if (preg_match('/^\s*(\d{1,2})\s*-\s*(\d{1,2})\s*$/', (string) $value, $range) === 1) {
                $from = max(1, min(12, (int) $range[1]));
                $to   = max(1, min(12, (int) $range[2]));

                for ($m = min($from, $to); $m <= max($from, $to); $m++) {
                    $months[$m] = $m;
                }

                continue;
            }

            $m = (int) $value;

            if ($m >= 1 && $m <= 12) {
                $months[$m] = $m;
            }
        }

        ksort($months);

        return array_values($months);
    }

    /**
     * Un valore fra quelli ammessi; qualunque altro torna al predefinito, come
     * fa la lista con un parametro storpiato.
     *
     * @param array<string, mixed> $input
     * @param list<string>         $ammessi
     */
    public static function scelta(array $input, string $chiave, array $ammessi, string $predefinito = ''): string
    {
        $valore = $input[$chiave] ?? null;

        return is_scalar($valore) && in_array((string) $valore, $ammessi, true)
            ? (string) $valore
            : $predefinito;
    }

    /**
     * Il taglio di un menu di filtro che sceglie un record (famiglia, unità,
     * imposta): un id positivo, oppure 'none' per le righe senza quel
     * riferimento, che in un catalogo importato sono una parte vera del
     * catalogo. Qualunque altra cosa vale «nessun filtro»: il valore arriva
     * dall'indirizzo e un link storpiato non deve svuotare la lista.
     */
    public static function idScelto(mixed $valore): string
    {
        $valore = is_int($valore) ? (string) $valore : (is_string($valore) ? trim($valore) : '');

        if ($valore === 'none') {
            return 'none';
        }

        return ctype_digit($valore) && (int) $valore > 0 ? $valore : '';
    }
}
