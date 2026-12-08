<?php

namespace App\Services;

use App\Libraries\FatturaXml;
use App\Libraries\PurchaseInvoiceImporter;
use App\Libraries\SalesInvoiceImporter;
use App\Libraries\Sdi\SdiPayloadGuard;

/**
 * Importazione con un clic di un intero archivio di fatture elettroniche:
 * l'esportazione di Fatture in Cloud, il pacchetto del cassetto fiscale o un
 * qualunque ZIP con XML emessi e ricevuti mescolati.
 *
 * Chi arriva da un altro gestionale ha in mano un solo file, con dentro
 * cartelle per tipo e mese, PDF, fogli di calcolo e qualche busta .p7m.
 * Chiedergli di separare a mano le fatture emesse dalle ricevute e di
 * caricarle in due pagine diverse voleva dire, in pratica, perderne una
 * parte. Qui ogni documento va da solo all'importer giusto: si guarda chi è
 * il cedente, non il nome della cartella, perché i nomi cambiano da un
 * programma all'altro mentre il tracciato no.
 *
 * I limiti di FatturaXml::extract() (50 voci, 50 MB) restano quelli dei
 * pacchetti che arrivano dallo SdI, dove chi invia non è l'utente. Un
 * archivio caricato da chi gestisce l'azienda contiene centinaia di PDF che
 * non vengono mai decompressi: qui si contano e si pesano solo le voci che
 * possono essere fatture.
 */
final class InvoiceArchiveImporter
{
    /** Voci dell'indice dello ZIP, PDF compresi: un anno di Fatture in Cloud ne ha qualche centinaio. */
    public const MAX_ENTRIES = 10000;

    /** Somma dei soli XML e .p7m decompressi. */
    public const MAX_XML_TOTAL_BYTES = 300 * 1024 * 1024;

    /** Oltre questo rapporto una voce è una bomba di compressione, non una fattura. */
    private const MAX_RATIO = 100;

    private FatturaXml $reader;

    private SalesInvoiceImporter $sales;

    private PurchaseInvoiceImporter $purchases;

    public function __construct(?SalesInvoiceImporter $sales = null, ?PurchaseInvoiceImporter $purchases = null)
    {
        $this->reader    = new FatturaXml();
        $this->sales     = $sales ?? new SalesInvoiceImporter();
        $this->purchases = $purchases ?? new PurchaseInvoiceImporter();
    }

    /**
     * @return array{sales: array{imported: int, skipped: int, created: int}, purchases: array{imported: int, skipped: int, created: int}, not_sent: list<string>, ignored: int, failed: list<string>, rejected: list<string>, warnings: list<string>}
     */
    public function importFromPath(string $path, string $originalName): array
    {
        $result = [
            'sales'     => ['imported' => 0, 'skipped' => 0, 'created' => 0],
            'purchases' => ['imported' => 0, 'skipped' => 0, 'created' => 0],
            'not_sent'  => [],
            'ignored'   => 0,
            'failed'    => [],
            'rejected'  => [],
            'warnings'  => [],
        ];

        $handle = @fopen($path, 'rb');
        $head   = $handle !== false ? (string) fread($handle, 4) : '';

        if ($handle !== false) {
            fclose($handle);
        }

        if ($head === "PK\x03\x04") {
            $this->importZip($path, $originalName, $result);
        } else {
            $this->importFile($path, $originalName, $result);
        }

        return $result;
    }

    /**
     * Voce che può contenere una fattura. Fatture in Cloud tronca i nomi
     * lunghi e scrive anche ".xm.p7m": conta l'ultima estensione.
     */
    public static function isInvoiceEntry(string $name): bool
    {
        $base = basename($name);

        return !str_starts_with($base, '.')
            && !str_starts_with($name, '__MACOSX/')
            && preg_match('/\.(xml|p7m)$/i', $base) === 1;
    }

    /**
     * Fattura che il gestionale di provenienza non ha mai trasmesso
     * ("fatture elettroniche non inviate" in Fatture in Cloud, bozze con
     * numeri provvisori comprese). Importarla la registrerebbe come già
     * consegnata allo SdI e bloccata, e nessuno la manderebbe più.
     */
    public static function isNotSent(string $name): bool
    {
        return preg_match('#(^|/)[^/]*non[ _-]+inviat[ae][^/]*/#i', $name) === 1;
    }

    /** @param array<string, mixed> $result */
    private function importZip(string $path, string $originalName, array &$result): void
    {
        $zip = new \ZipArchive();

        if ($zip->open($path) !== true) {
            $result['failed'][] = $originalName . ': archivio ZIP non leggibile';

            return;
        }

        if ($zip->numFiles > self::MAX_ENTRIES) {
            $result['failed'][] = $originalName . ': l\'archivio contiene ' . $zip->numFiles
                . ' file, oltre il limite di ' . self::MAX_ENTRIES;
            $zip->close();

            return;
        }

        $total = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name  = (string) $zip->getNameIndex($i);
            $entry = (array) $zip->statIndex($i);

            if (str_ends_with($name, '/')) {
                continue;
            }

            if (!self::isInvoiceEntry($name)) {
                $result['ignored']++;

                continue;
            }

            if (self::isNotSent($name)) {
                $result['not_sent'][] = basename($name);

                continue;
            }

            $problem = $this->entryProblem($entry, $total);

            if ($problem !== null) {
                $result['failed'][] = basename($name) . ': ' . $problem;

                continue;
            }

            $total += (int) ($entry['size'] ?? 0);
            $this->importEntry((string) $zip->getFromIndex($i), $name, $result);
        }

        $zip->close();
    }

    /** @param array<string, mixed> $entry */
    private function entryProblem(array $entry, int $total): ?string
    {
        $size       = (int) ($entry['size'] ?? 0);
        $compressed = max(1, (int) ($entry['comp_size'] ?? 0));

        if (($problem = SdiPayloadGuard::xmlProblem($size)) !== null) {
            return $problem;
        }

        if ($size > 1024 * 1024 && $size / $compressed > self::MAX_RATIO) {
            return 'rapporto di compressione anomalo, voce ignorata';
        }

        if ($total + $size > self::MAX_XML_TOTAL_BYTES) {
            return 'superato il limite complessivo di ' . (self::MAX_XML_TOTAL_BYTES >> 20) . ' MB di XML nell\'archivio';
        }

        return null;
    }

    /**
     * Gli importer lavorano su un percorso (estrazione, .p7m e lotti sono
     * loro): la voce passa da un file temporaneo, cancellato subito dopo.
     *
     * @param array<string, mixed> $result
     */
    private function importEntry(string $content, string $name, array &$result): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ipa');

        if ($tmp === false || file_put_contents($tmp, $content) === false) {
            $result['failed'][] = basename($name) . ': impossibile leggere la voce dall\'archivio';

            return;
        }

        try {
            $this->importFile($tmp, basename($name), $result);
        } finally {
            @unlink($tmp);
        }
    }

    /** @param array<string, mixed> $result */
    private function importFile(string $path, string $name, array &$result): void
    {
        if ($this->isIssuedByActiveCompany($path, $name)) {
            $outcome = $this->sales->importFromPath($path, $name);
            $bucket  = 'sales';
            $created = $outcome['created_clients'];
        } else {
            $outcome = $this->purchases->importFromPath($path, $name);
            $bucket  = 'purchases';
            $created = $outcome['created_suppliers'];
        }

        $result[$bucket]['imported'] += $outcome['imported'];
        $result[$bucket]['skipped']  += $outcome['skipped'];
        $result[$bucket]['created']  += $created;

        foreach (['failed', 'rejected', 'warnings'] as $key) {
            array_push($result[$key], ...$outcome[$key]);
        }
    }

    /**
     * Il cedente è l'azienda attiva? Il primo documento basta: in un file
     * lotto testata e cedente sono comuni a tutti i body. Un file che non si
     * legge va all'import delle spese, che ne dice il motivo come sempre.
     */
    private function isIssuedByActiveCompany(string $path, string $name): bool
    {
        $documents = $this->reader->extract($path, $name);
        $parsed    = $documents !== [] ? $this->reader->parse($documents[0]['xml']) : null;

        if ($parsed === null) {
            return false;
        }

        $company = function_exists('active_company') ? active_company() : [];
        $own     = array_filter([
            PurchaseInvoiceImporter::normalizeId((string) ($company['company_vat_id'] ?? '')),
            PurchaseInvoiceImporter::normalizeId((string) ($company['company_tax_code'] ?? '')),
        ]);
        $supplier = array_filter([
            PurchaseInvoiceImporter::normalizeId((string) $parsed['supplier_vat']),
            PurchaseInvoiceImporter::normalizeId((string) $parsed['supplier_tax_code']),
        ]);

        return $own !== [] && array_intersect($supplier, $own) !== [];
    }

    /**
     * Messaggi per i toast: esito, problemi, avvisi (null se non ce ne sono).
     *
     * @param array<string, mixed> $result
     *
     * @return array{success: string, problems: ?string, warnings: ?string}
     */
    public static function messages(array $result): array
    {
        $part = static function (array $counts, string $what, string $who): string {
            $text = $counts['imported'] . ' ' . $what;
            $text .= $counts['skipped'] ? ' (' . $counts['skipped'] . ' già presenti)' : '';

            return $text . ($counts['created'] ? ', ' . $counts['created'] . ' nuovi ' . $who : '');
        };

        $success = 'Importate ' . $part($result['sales'], 'fatture emesse', 'clienti')
            . ' e ' . $part($result['purchases'], 'fatture ricevute', 'fornitori');

        $list = static fn (array $items): string => implode('; ', array_slice($items, 0, 5)) . (count($items) > 5 ? '; …' : '');

        $problems = [];
        foreach (['rejected' => 'rifiutati', 'failed' => 'non leggibili'] as $key => $label) {
            if ($result[$key]) {
                $problems[] = count($result[$key]) . ' ' . $label . ': ' . $list($result[$key]);
            }
        }

        $warnings = $result['warnings'] ? ['da controllare: ' . $list($result['warnings'])] : [];

        if ($result['not_sent']) {
            $warnings[] = count($result['not_sent']) . ' fatture mai trasmesse allo SdI dal gestionale di provenienza non sono state importate:'
                . ' vanno emesse da Invoice+';
        }

        return [
            'success'  => $success . '.',
            'problems' => $problems ? implode('. ', $problems) : null,
            'warnings' => $warnings ? implode('. ', $warnings) : null,
        ];
    }
}
