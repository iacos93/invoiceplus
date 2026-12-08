<?php

namespace App\Libraries;

/**
 * Rendicontazione movimenti CBI ("RH"), il file a record fissi che il remote
 * banking delle banche italiane produce ogni giorno.
 *
 * Ogni riga è un record di 120 caratteri, riconosciuto dal codice nelle
 * colonne 2-3:
 *   RH  testa del flusso
 *   61  saldo iniziale         (ignorato: serve alla quadratura, non qui)
 *   62  movimento              data valuta, data contabile, segno, importo,
 *                              causale ABI, inizio della descrizione
 *   63  informazioni aggiuntive del movimento che precede: è qui che stanno
 *                              ordinante e causale del bonifico, quindi il
 *                              numero di fattura
 *   64  saldo finale, 65 liquidità, EF coda   (ignorati)
 *
 * Posizioni del record 62 (da 1): 14-19 data valuta GGMMAA, 20-25 data
 * contabile GGMMAA, 26 segno C/D, 27-41 importo, 42-43 causale ABI,
 * 87-120 descrizione. L'importo si trova in due forme nei file reali, con la
 * virgola ("000000001234,56") o in centesimi senza separatore: si accettano
 * entrambe invece di sceglierne una e sbagliare di cento volte l'altra.
 *
 * @phpstan-type Movement array{date: string, amount: float, description: string}
 */
final class CbiStatementParser
{
    /** Il file è CBI se una delle prime righe è una testa RH o un record 61/62. */
    public static function looks(string $raw): bool
    {
        foreach (array_slice(preg_split('/\r\n|\r|\n/', $raw) ?: [], 0, 3) as $line) {
            if (preg_match('/^ ?(RH|61|62)/', $line) === 1 && strlen(rtrim($line)) >= 40) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{date: string, amount: float, description: string}>
     */
    public function parse(string $raw): array
    {
        // I file CBI arrivano in ISO-8859-1 più spesso che in UTF-8: una
        // lettera accentata della causale renderebbe invalido il testo salvato
        // e PostgreSQL rifiuterebbe l'intero import.
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        }

        $movements = [];
        $current   = null;

        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            // Il primo carattere è un filler vuoto; alcuni programmi lo tolgono
            // all'esportazione. Lo si rimette, così le posizioni restano quelle
            // del tracciato.
            if ($line !== '' && $line[0] !== ' ') {
                $line = ' ' . $line;
            }

            $type = substr($line, 1, 2);

            if ($type === '62') {
                if ($current !== null) {
                    $movements[] = $this->finish($current);
                }
                $current = $this->movement($line);
            } elseif ($type === '63' && $current !== null) {
                $current['extra'][] = $this->extraText($line);
            } elseif ($current !== null && in_array($type, ['64', '65', 'EF', 'RH', '61'], true)) {
                $movements[] = $this->finish($current);
                $current     = null;
            }
        }

        if ($current !== null) {
            $movements[] = $this->finish($current);
        }

        return array_values(array_filter($movements, static fn ($m) => $m['date'] !== '' && $m['amount'] != 0.0));
    }

    /**
     * @return array{date: string, amount: float, description: string, extra: list<string>}
     */
    private function movement(string $line): array
    {
        $line   = str_pad($line, 120);
        $date   = self::parseDate(substr($line, 19, 6)) ?: self::parseDate(substr($line, 13, 6));
        $amount = self::parseAmount(substr($line, 26, 15));

        return [
            'date'        => $date,
            'amount'      => strtoupper(substr($line, 25, 1)) === 'D' ? -$amount : $amount,
            'description' => trim(substr($line, 86, 34)),
            'extra'       => [],
        ];
    }

    /**
     * Il testo del 63 parte dalla colonna 14. Le banche che usano la forma
     * strutturata lo aprono con un'etichetta di tre caratteri (YYY, YY2,
     * ZZ1...) che non dice niente a chi legge la causale.
     */
    private function extraText(string $line): string
    {
        $text = rtrim(substr($line, 13));

        return trim((string) preg_replace('/^(YY[Y0-9]|ZZ[0-9]|ID[0-9])\s*/', '', $text));
    }

    /**
     * @param array{date: string, amount: float, description: string, extra: list<string>} $movement
     * @return array{date: string, amount: float, description: string}
     */
    private function finish(array $movement): array
    {
        $parts = array_filter(array_merge([$movement['description']], $movement['extra']), static fn ($p) => $p !== '');

        return [
            'date'        => $movement['date'],
            'amount'      => round($movement['amount'], 2),
            'description' => trim((string) preg_replace('/\s+/', ' ', implode(' ', $parts))),
        ];
    }

    /** GGMMAA → AAAA-MM-GG, stringa vuota se non è una data vera. */
    private static function parseDate(string $value): string
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{2})$/', $value, $m) !== 1) {
            return '';
        }

        $year = 2000 + (int) $m[3];

        return checkdate((int) $m[2], (int) $m[1], $year)
            ? sprintf('%04d-%02d-%02d', $year, (int) $m[2], (int) $m[1])
            : '';
    }

    private static function parseAmount(string $value): float
    {
        $value = trim($value);

        if (str_contains($value, ',')) {
            return (float) str_replace(['.', ','], ['', '.'], $value);
        }

        return ctype_digit($value) ? ((int) $value) / 100 : 0.0;
    }
}
