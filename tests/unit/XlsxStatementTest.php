<?php

use App\Libraries\StatementImporter;
use App\Libraries\UploadGuard;
use App\Libraries\XlsxReader;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Estratto conto esportato in Excel, con la forma che usano le banche: righe
 * decorative in testa (intestatario, saldi, filtri), intestazione a metà
 * foglio, date come numero seriale, righe di saldo senza data, una seconda
 * descrizione "estesa" e, in fondo, la sezione delle operazioni non ancora
 * contabilizzate con un'altra intestazione. Il file si costruisce qui, con
 * dati fittizi.
 *
 * @internal
 */
final class XlsxStatementTest extends CIUnitTestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    /**
     * @param list<list<string|float|null>> $rows stringhe → stringhe condivise, numeri → valori
     */
    private function xlsx(array $rows, string $sheetFile = 'sheet7.xml'): string
    {
        $path          = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->files[] = $path;
        $shared        = [];
        $sheetRows     = '';

        foreach ($rows as $r => $row) {
            $cells = '';

            foreach ($row as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $ref = chr(65 + $c) . ($r + 1);

                if (is_string($value)) {
                    $shared[] = $value;
                    $cells   .= '<c r="' . $ref . '" t="s"><v>' . (count($shared) - 1) . '</v></c>';
                } else {
                    $cells .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
                }
            }

            $sheetRows .= '<row r="' . ($r + 1) . '">' . $cells . '</row>';
        }

        $ns  = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook ' . $ns
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Lista Movimenti" sheetId="1" r:id="rId3"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId3" Type="worksheet" Target="worksheets/' . $sheetFile . '"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst ' . $ns . '>'
            . implode('', array_map(static fn ($s) => '<si><t>' . htmlspecialchars($s) . '</t></si>', $shared)) . '</sst>');
        $zip->addFromString('xl/worksheets/' . $sheetFile, '<worksheet ' . $ns . '><sheetData>' . $sheetRows . '</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    /** 46356 = 30/11/2026 nel calendario di Excel; .1666 sono le 4 del mattino. */
    private function estratto(): string
    {
        return $this->xlsx([
            [null, null, 'Intestatario conto:', 'AZIENDA ESEMPIO SRL'],
            [null, null, 'Saldo contabile iniziale al:', '08.11.2026', 1000.0],
            [],
            ['Data contabile', 'Data valuta', 'Descrizione', 'Accrediti', 'Addebiti', 'Descrizione estesa'],
            ['', '', 'Saldo contabile iniziale in Euro', '', 1000.0],
            [46356.1666666667, 46356.1666666667, 'BONIFICO A VOSTRO FAVORE', 122.0, null, 'SALDO FATTURA N. 44 CLIENTE ESEMPIO'],
            [46357.1666666667, 46356.1666666667, 'CANONE MENSILE', null, -6.0, 'CANONE MENSILE MESE DI NOVEMBRE'],
            ['', '', 'Saldo contabile finale in Euro', '', 1116.0],
            [],
            [null, null, null, 'Operazioni non contabilizzate'],
            [null, 'Data', 'Descrizione', 'Accrediti', 'Addebiti', 'Descrizione estesa'],
            [null, '01.12.2026', 'IN LAVORAZIONE', null, -50.0, ''],
        ]);
    }

    public function testEstrattoExcelConRigheDecorativeEDescrizioneEstesa(): void
    {
        $this->assertSame([
            ['date' => '2026-11-30', 'amount' => 122.0, 'description' => 'BONIFICO A VOSTRO FAVORE — SALDO FATTURA N. 44 CLIENTE ESEMPIO'],
            ['date' => '2026-12-01', 'amount' => -6.0, 'description' => 'CANONE MENSILE — CANONE MENSILE MESE DI NOVEMBRE'],
        ], (new StatementImporter())->parse($this->estratto(), 'movimenti.xlsx'),
            'Saldi e operazioni non contabilizzate restano fuori: le seconde non sono ancora movimenti');
    }

    public function testLeggeIlFoglioIndicatoDalWorkbookConLeColonneAlPostoGiusto(): void
    {
        $rows = (new XlsxReader())->rows($this->xlsx([[null, null, 'C1'], ['A2']], 'foglio_qualsiasi.xml'));

        $this->assertSame([['', '', 'C1'], ['A2']], $rows);
    }

    public function testUnFileCheNonEUnFoglioNonDaRighe(): void
    {
        $path          = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->files[] = $path;
        $zip           = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('documento.txt', 'non un foglio');
        $zip->close();

        $this->assertSame([], (new XlsxReader())->rows($path));
        $this->assertSame([], (new StatementImporter())->parse($path, 'x.xlsx'));
    }

    /* ------------------------------------------------- tipi di file ammessi */

    public function testGliEstrattiAccettanoExcelECbi(): void
    {
        $this->assertNull(UploadGuard::check(UploadGuard::KIND_STATEMENT, $this->estratto(), 'movimenti.xlsx'));

        $cbi           = tempnam(sys_get_temp_dir(), 'cbi');
        $this->files[] = $cbi;
        file_put_contents($cbi, str_pad(' RH0123401234010126', 120) . "\n");

        $this->assertNull(UploadGuard::check(UploadGuard::KIND_STATEMENT, $cbi, 'rendicontazione.cbi'));
        $this->assertNull(UploadGuard::check(UploadGuard::KIND_STATEMENT, $cbi, 'rendicontazione.dat'));
    }

    public function testUnTestoRinominatoXlsxVieneRifiutato(): void
    {
        $finto         = tempnam(sys_get_temp_dir(), 'txt');
        $this->files[] = $finto;
        file_put_contents($finto, "Data;Importo\n01/01/2026;5\n");

        $this->assertNotNull(UploadGuard::check(UploadGuard::KIND_STATEMENT, $finto, 'movimenti.xlsx'));
    }

    public function testGliImportContattiRestanoSoloCsvETxt(): void
    {
        $this->assertNotNull(UploadGuard::check(UploadGuard::KIND_CSV, $this->estratto(), 'clienti.xlsx'));
    }
}
