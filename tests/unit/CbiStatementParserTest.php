<?php

use App\Libraries\CbiStatementParser;
use App\Libraries\StatementImporter;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La rendicontazione CBI a record fissi: una colonna sbagliata sposta date,
 * segni e importi di tutto il file, e un importo letto in centesimi invece che
 * in euro vale cento volte tanto. Il file è costruito qui, con dati fittizi,
 * sulle posizioni del tracciato.
 *
 * @internal
 */
final class CbiStatementParserTest extends CIUnitTestCase
{
    /** Record 62 su 120 colonne. */
    private static function r62(string $valuta, string $contabile, string $segno, string $importo, string $descrizione): string
    {
        $line = ' 62' . str_pad('1', 7, '0', STR_PAD_LEFT) . '001'
            . $valuta . $contabile . $segno . str_pad($importo, 15, '0', STR_PAD_LEFT)
            . '48' . str_repeat(' ', 43) . str_pad($descrizione, 34);

        return str_pad($line, 120);
    }

    private static function r63(string $testo): string
    {
        return str_pad(' 63' . str_pad('1', 7, '0', STR_PAD_LEFT) . '001' . $testo, 120);
    }

    private static function file(array $righe): string
    {
        return implode("\r\n", array_merge(
            [str_pad(' RH0123401234010126EXAMPLE', 120)],
            [str_pad(' 610000001', 120)],
            $righe,
            [str_pad(' 640000001', 120), str_pad(' EF0123401234', 120)]
        )) . "\r\n";
    }

    public function testLeggeDataSegnoImportoECausaleCompleta(): void
    {
        $raw = self::file([
            self::r62('050126', '040126', 'C', '1220,00', 'BONIFICO A VOSTRO FAVORE'),
            self::r63('YYYORD ROSSI MARIO SRL'),
            self::r63('ZZ1SALDO FATT 2026/A/447'),
            self::r62('060126', '060126', 'D', '35,50', 'COMMISSIONI'),
        ]);

        $movimenti = (new CbiStatementParser())->parse($raw);

        $this->assertSame([
            ['date' => '2026-01-04', 'amount' => 1220.0, 'description' => 'BONIFICO A VOSTRO FAVORE ORD ROSSI MARIO SRL SALDO FATT 2026/A/447'],
            ['date' => '2026-01-06', 'amount' => -35.5, 'description' => 'COMMISSIONI'],
        ], $movimenti);
    }

    /** Senza virgola l'importo è in centesimi: 122000 sono 1.220,00 euro, non 122.000. */
    public function testImportoSenzaVirgolaInCentesimi(): void
    {
        $movimenti = (new CbiStatementParser())->parse(self::file([
            self::r62('050126', '050126', 'C', '122000', 'BONIFICO'),
        ]));

        $this->assertSame(1220.0, $movimenti[0]['amount']);
    }

    public function testFillerInizialeTolto(): void
    {
        $movimenti = (new CbiStatementParser())->parse(ltrim(self::r62('050126', '050126', 'D', '10,00', 'F24')) . "\n");

        $this->assertSame([['date' => '2026-01-05', 'amount' => -10.0, 'description' => 'F24']], $movimenti);
    }

    /** Una causale con lettere accentate in ISO-8859-1 diventa UTF-8 valido. */
    public function testConverteLatin1(): void
    {
        $raw = self::file([self::r62('050126', '050126', 'C', '5,00', mb_convert_encoding('PIÙ', 'ISO-8859-1', 'UTF-8'))]);

        $this->assertSame('PIÙ', (new CbiStatementParser())->parse($raw)[0]['description']);
    }

    public function testDataImpossibileScartata(): void
    {
        $this->assertSame([], (new CbiStatementParser())->parse(self::file([
            self::r62('310226', '310226', 'C', '5,00', 'X'),
        ])));
    }

    /** L'importer riconosce il CBI dal contenuto e non lo legge come CSV. */
    public function testStatementImporterRiconosceIlCbi(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cbi');
        file_put_contents($path, self::file([self::r62('050126', '050126', 'C', '100,00', 'BONIFICO')]));

        try {
            $movimenti = (new StatementImporter())->parse($path, 'rendicontazione.txt');
        } finally {
            unlink($path);
        }

        $this->assertSame([['date' => '2026-01-05', 'amount' => 100.0, 'description' => 'BONIFICO']], $movimenti);
    }

    public function testUnCsvNonSembraCbi(): void
    {
        $this->assertFalse(CbiStatementParser::looks("Data;Descrizione;Importo\n01/01/2026;Bonifico;100,00\n"));
    }
}
