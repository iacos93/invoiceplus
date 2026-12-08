<?php

namespace App\Libraries;

/**
 * Le righe del primo foglio di un file .xlsx, come testo.
 *
 * Serve agli estratti conto delle banche che esportano solo in Excel (Intesa
 * Sanpaolo, fra le altre): chiedere di riaprire il file e salvarlo in CSV a
 * ogni import è il passaggio che fa rinunciare. Un .xlsx è uno zip di XML,
 * e per leggere valori e testi di un foglio bastano ZipArchive e SimpleXML:
 * niente libreria in più per un caso così stretto.
 *
 * Limiti voluti: solo il primo foglio, nessuna formula (si legge il valore
 * salvato), le date restano il numero seriale di Excel e le converte chi
 * sa quale colonna è una data. Le parti dello zip oltre MAX_PART_BYTES non
 * si leggono: un file che si espande a centinaia di MB non è un estratto.
 */
final class XlsxReader
{
    private const MAX_PART_BYTES = 30 * 1024 * 1024;

    /** Il contenuto ha la firma di uno zip? */
    public static function looks(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 4);
        fclose($handle);

        return $head === "PK\x03\x04";
    }

    /**
     * @return list<list<string>> righe con le colonne nella loro posizione,
     *                            vuote dove la cella manca
     */
    public function rows(string $path): array
    {
        $zip = new \ZipArchive();

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return [];
        }

        try {
            $sheet = $this->part($zip, $this->firstSheetPath($zip));

            if ($sheet === null) {
                return [];
            }

            return $this->sheetRows($sheet, $this->sharedStrings($zip));
        } finally {
            $zip->close();
        }
    }

    /**
     * Percorso del primo foglio secondo il workbook: non sempre è
     * sheet1.xml, l'ordine delle schede e i nomi dei file sono indipendenti.
     */
    private function firstSheetPath(\ZipArchive $zip): string
    {
        $workbook = $this->part($zip, 'xl/workbook.xml');
        $rels     = $this->part($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbook === null || $rels === null) {
            return 'xl/worksheets/sheet1.xml';
        }

        $relNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $first = $workbook->sheets->sheet[0] ?? null;
        $id    = $first !== null ? (string) $first->attributes($relNs)['id'] : '';

        foreach ($rels->Relationship as $rel) {
            if ((string) $rel['Id'] === $id) {
                $target = ltrim((string) $rel['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** @return list<string> */
    private function sharedStrings(\ZipArchive $zip): array
    {
        $xml = $this->part($zip, 'xl/sharedStrings.xml');

        if ($xml === null) {
            return [];
        }

        $strings = [];

        foreach ($xml->si as $item) {
            $strings[] = self::nodeText($item);
        }

        return $strings;
    }

    /**
     * @param list<string> $shared
     * @return list<list<string>>
     */
    private function sheetRows(\SimpleXMLElement $sheet, array $shared): array
    {
        $rows = [];

        foreach ($sheet->sheetData->row ?? [] as $row) {
            $cells = [];

            foreach ($row->c as $cell) {
                $index = self::columnIndex((string) $cell['r']) ?? count($cells);
                $type  = (string) $cell['t'];
                $value = match ($type) {
                    's'         => $shared[(int) $cell->v] ?? '',
                    'inlineStr' => self::nodeText($cell->is),
                    default     => (string) $cell->v,
                };

                $cells[$index] = trim($value);
            }

            if ($cells === []) {
                $rows[] = [];
                continue;
            }

            $dense = array_fill(0, max(array_keys($cells)) + 1, '');
            $rows[] = array_replace($dense, $cells);
        }

        return $rows;
    }

    /** "C28" → 2. */
    private static function columnIndex(string $ref): ?int
    {
        if (preg_match('/^([A-Z]+)\d*$/', strtoupper($ref), $m) !== 1) {
            return null;
        }

        $index = 0;

        foreach (str_split($m[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /** Testo di una stringa condivisa o in linea, anche spezzata in più "run" formattati. */
    private static function nodeText(?\SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }

        $text = '';

        foreach ($node->xpath('.//*[local-name()="t"]') ?: [] as $piece) {
            $text .= (string) $piece;
        }

        return $text;
    }

    private function part(\ZipArchive $zip, string $name): ?\SimpleXMLElement
    {
        $stat = $zip->statName($name);

        if ($stat === false || $stat['size'] > self::MAX_PART_BYTES) {
            return null;
        }

        $xml = $zip->getFromName($name);

        if ($xml === false) {
            return null;
        }

        // LIBXML_NONET come per gli altri XML esterni: il parser non fa
        // richieste di rete.
        $parsed = @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);

        return $parsed === false ? null : $parsed;
    }
}
