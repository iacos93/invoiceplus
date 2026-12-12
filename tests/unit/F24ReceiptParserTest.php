<?php

use App\Libraries\F24ReceiptParser;
use App\Services\F24Lines;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Lettura e abbinamento delle quietanze F24.
 *
 * L'errore costoso qui è l'abbinamento sbagliato: una delega segnata pagata
 * che non lo è non dà alcun segnale finché non arriva l'avviso bonario.
 * Per questo i casi ambigui devono restituire null, e sono testati.
 *
 * @internal
 */
final class F24ReceiptParserTest extends CIUnitTestCase
{
    public function testQuietanzaAgenziaEntrate(): void
    {
        $text = "RICEVUTA DI PAGAMENTO\nProtocollo telematico  24051612345678901-000001\n"
              . "Data versamento   16/05/2024\nCodice tributo 1040 ... 120,00\n"
              . "SALDO FINALE     EURO     1.234,56\n";

        $r = (new F24ReceiptParser())->parse($text);

        $this->assertSame(1234.56, $r['amount']);
        $this->assertSame('2024-05-16', $r['date']);
        $this->assertSame('24051612345678901-000001', $r['protocol']);
    }

    /**
     * Quietanza di versamento dell'Agenzia così come pdftotext -layout la
     * restituisce (è anche quella scaricata da Fatture in Cloud): caselle
     * spaziate, virgola doppia, protocollo spezzato in due.
     */
    public function testQuietanzaAgenziaACaselle(): void
    {
        $text = "PROTOCOLLO TELEMATICO                     25020834590753143                               000001                Saldo delega\n"
              . "                                                                                                         2.099 ,,2 4\n"
              . "                                          giorno     mese          anno\n"
              . "DATA DEL VERSAMENTO                      1 7 0 2              2 0 2 5                ABI      03268   CAB     22300\n"
              . " INPS                      5200  CF       20697296241104574          1 2024 12 2024     1.155,82      0,00\n";

        $r = (new F24ReceiptParser())->parse($text);

        $this->assertSame(2099.24, $r['amount']);
        $this->assertSame('2025-02-17', $r['date']);
        $this->assertSame('25020834590753143-000001', $r['protocol']);
    }

    public function testQuietanzaBancaConEtichetteSuPiuRighe(): void
    {
        $text = "Pagamento F24\nData\n  addebito: 30.06.2025\nImporto\naddebitato EUR 980,00\nCRO: 0306250ABC12345";

        $r = (new F24ReceiptParser())->parse($text);

        $this->assertSame(980.0, $r['amount']);
        $this->assertSame('2025-06-30', $r['date']);
        $this->assertSame('0306250ABC12345', $r['protocol']);
    }

    /**
     * ABI e CAB si leggono solo come coppia a cinque cifre, com'è nella
     * ricevuta dell'Agenzia a fianco della data del versamento: servono a
     * risalire al conto di addebito dall'IBAN. Senza la coppia, null —
     * un ABI da solo non sceglie un conto.
     */
    public function testAbiECabDellaQuietanza(): void
    {
        $parser = new F24ReceiptParser();

        $r = $parser->parse('DATA DEL VERSAMENTO 1 7 0 2 2 0 2 5 ABI 12345 CAB 67890 Saldo delega 1.000 ,,0 0');
        $this->assertSame('12345', $r['abi']);
        $this->assertSame('67890', $r['cab']);

        $r = $parser->parse('ABI/CAB 12345/67890 IMPORTO VERSATO 250,00');
        $this->assertSame('12345', $r['abi']);
        $this->assertSame('67890', $r['cab']);

        $r = $parser->parse('Pagina 1 di 2 ABI 12345 IMPORTO VERSATO 250,00');
        $this->assertNull($r['abi'], 'Senza CAB non c’è coppia da abbinare a un IBAN');
        $this->assertNull($r['cab']);
    }

    public function testSenzaEtichetteNonIndovina(): void
    {
        $r = (new F24ReceiptParser())->parse('Pagina 1 di 2 — 4.500,00 1.200,00');

        $this->assertNull($r['amount']);
        $this->assertNull($r['date']);
    }

    public function testAbbinamentoUnico(): void
    {
        $open = [
            ['f24_id' => 1, 'f24_amount' => '500.00', 'f24_due_date' => '2025-06-16'],
            ['f24_id' => 2, 'f24_amount' => '980.00', 'f24_due_date' => '2025-06-30'],
        ];

        $esito = F24ReceiptParser::resolve(['amount' => 980.0, 'date' => null], $open);

        $this->assertSame('matched', $esito['status']);
        $this->assertSame(2, $esito['id']);

        $this->assertSame('none', F24ReceiptParser::resolve(['amount' => 981.0, 'date' => null], $open)['status']);
    }

    public function testRateUgualiDecideLaScadenzaPiuVicina(): void
    {
        $open = [
            ['f24_id' => 1, 'f24_amount' => '300.00', 'f24_due_date' => '2025-07-31'],
            ['f24_id' => 2, 'f24_amount' => '300.00', 'f24_due_date' => '2025-08-20'],
        ];

        $esito = F24ReceiptParser::resolve(['amount' => 300.0, 'date' => '2025-08-19'], $open);

        $this->assertSame('matched', $esito['status']);
        $this->assertSame(2, $esito['id']);

        // Senza data non si sceglie a caso: è un'ambiguità, non «nessuna».
        $senzaData = F24ReceiptParser::resolve(['amount' => 300.0, 'date' => null], $open);

        $this->assertSame('ambiguous', $senzaData['status']);
        $this->assertNull($senzaData['id']);
    }

    public function testRateEquidistantiRestanoAmbigue(): void
    {
        $open = [
            ['f24_id' => 1, 'f24_amount' => '300.00', 'f24_due_date' => '2025-08-09'],
            ['f24_id' => 2, 'f24_amount' => '300.00', 'f24_due_date' => '2025-08-29'],
        ];

        $esito = F24ReceiptParser::resolve(['amount' => 300.0, 'date' => '2025-08-19'], $open);

        $this->assertSame('ambiguous', $esito['status'], 'Due scadenze equidistanti sono un\'ambiguità, non l\'assenza di deleghe');
        $this->assertNull($esito['id'], 'Con due candidate equidistanti non si sceglie');

        $ids = array_column($esito['candidates'], 'f24_id');
        sort($ids);

        $this->assertSame([1, 2], $ids, 'L\'esito deve restituire le deleghe fra cui scegliere');
    }

    public function testEtichettaProtocolloSoloComeParolaIntera(): void
    {
        $r = (new F24ReceiptParser())->parse('Banca Microsoftware SPA Importo addebitato 1.234,56 Data addebito 16/06/2026');

        $this->assertNull($r['protocol'], '«cro» dentro una parola non è l\'etichetta CRO');
        $this->assertSame(1234.56, $r['amount']);
    }

    public function testImportoGenericoSoloSeUnico(): void
    {
        $parser = new F24ReceiptParser();

        $this->assertSame(250.0, $parser->parse('F24 Importo 250,00')['amount']);
        $this->assertNull(
            $parser->parse('Codice 1040 importo 120,00 Codice 1001 importo 130,00')['amount'],
            'Con più «importo» il primo è una riga dei tributi, non il totale'
        );
    }

    public function testDelegaTroppoLontanaNonVieneAbbinata(): void
    {
        $open = [
            ['f24_id' => 1, 'f24_amount' => '500.00', 'f24_due_date' => '2023-06-16'],
        ];

        $this->assertSame('none', F24ReceiptParser::resolve(['amount' => 500.0, 'date' => '2026-06-16'], $open)['status']);
        $this->assertSame('matched', F24ReceiptParser::resolve(['amount' => 500.0, 'date' => '2023-12-01'], $open)['status']);
    }

    public function testRigheDeiTributiQuandoIlSaldoTorna(): void
    {
        $text = "SEZIONE ERARIO   codice tributo  rateazione  anno     importi a debito versati   importi a credito compensati\n"
              . "ERARIO           1040                        2025           1.250,50                         0,00\n"
              . "                 6099                        2024                                          250,50\n"
              . " INPS                      5200  CF       01234567890123456          1 2025 12 2025     1.155,82      0,00\n"
              . "Saldo delega   2.155 ,,8 2\n";

        $parser = new F24ReceiptParser();
        $lines  = $parser->lines($text, $parser->parse($text)['amount']);

        $this->assertCount(3, $lines);
        $this->assertSame(['f24_line_code' => '1040', 'f24_line_year' => 2025, 'f24_line_debit' => 1250.5, 'f24_line_credit' => 0.0, 'f24_line_section' => 'ERARIO', 'f24_line_details' => null, 'f24_line_order' => 1], $lines[0]);
        // Un solo importo, sotto «a credito»: è il credito compensato.
        $this->assertSame(['f24_line_code' => '6099', 'f24_line_year' => 2024, 'f24_line_debit' => 0.0, 'f24_line_credit' => 250.5, 'f24_line_section' => 'ERARIO', 'f24_line_details' => null, 'f24_line_order' => 2], $lines[1]);
        $this->assertSame('CF', $lines[2]['f24_line_code']);
        $this->assertSame(2025, $lines[2]['f24_line_year']);
    }

    /**
     * Le righe delle sezioni Regioni e IMU entrano nell'elenco come quelle
     * dell'Erario: senza, una quietanza con IRAP, addizionale regionale o
     * IMU restava senza tributi e andavano trascritti a mano.
     *
     * Regioni: codice regione, codice tributo, rateazione, anno. IMU: codice
     * ente/comune, caselle (X) e numero immobili facoltativi, codice tributo,
     * rateazione solo se presente e anno — per l'IMU le istruzioni la vogliono
     * solo quando l'amministrazione comunale la prescrive, per la TARES va
     * sempre indicata. La seconda riga IMU è senza prefisso: è sotto
     * l'intestazione di sezione, come le righe successive dell'Erario.
     * L'unico importo della seconda riga Regioni sta sotto «a credito».
     */
    public function testRigheRegioniEImuQuandoIlSaldoTorna(): void
    {
        $text = "SEZIONE ERARIO   codice tributo  rateazione  anno     importi a debito versati   importi a credito compensati\n"
              . "ERARIO           1040                        2025           1.000,00                         0,00\n"
              . "REGIONI          05              3802        0101          2025             200,00                         0,00\n"
              . "                 05              3805        0101          2025                                          50,00\n"
              . "SEZIONE IMU E ALTRI TRIBUTI LOCALI\n"
              . "IMU              F205  X  1              3918              2025             300,00                         0,00\n"
              . "IMU              H501  2              3600        0101          2025              40,00                         0,00\n"
              . "                 F205              3918              2024             100,00                         0,00\n"
              . "                 8001              3999              2024              60,00                         0,00\n";

        $lines = (new F24ReceiptParser())->lines($text, 1650.0);

        $this->assertCount(7, $lines);
        $this->assertSame(['f24_line_code' => '3802', 'f24_line_year' => 2025, 'f24_line_debit' => 200.0, 'f24_line_credit' => 0.0, 'f24_line_section' => 'REGIONI', 'f24_line_details' => null, 'f24_line_order' => 2], $lines[1]);
        // Un solo importo, sotto «a credito»: è il credito compensato.
        $this->assertSame(['f24_line_code' => '3805', 'f24_line_year' => 2025, 'f24_line_debit' => 0.0, 'f24_line_credit' => 50.0, 'f24_line_section' => 'REGIONI', 'f24_line_details' => null, 'f24_line_order' => 3], $lines[2]);
        // Casella X e numero immobili prima del tributo non sono il codice:
        // il tributo è l'ultima cifra a quattro prima dell'anno.
        $this->assertSame(['f24_line_code' => '3918', 'f24_line_year' => 2025, 'f24_line_debit' => 300.0, 'f24_line_credit' => 0.0, 'f24_line_section' => 'IMU', 'f24_line_details' => null, 'f24_line_order' => 4], $lines[3]);
        // Con la rateazione presente il tributo è quello che la precede.
        $this->assertSame(['f24_line_code' => '3600', 'f24_line_year' => 2025, 'f24_line_debit' => 40.0, 'f24_line_credit' => 0.0, 'f24_line_section' => 'IMU', 'f24_line_details' => null, 'f24_line_order' => 5], $lines[4]);
        $this->assertSame(['f24_line_code' => '3918', 'f24_line_year' => 2024, 'f24_line_debit' => 100.0, 'f24_line_credit' => 0.0, 'f24_line_section' => 'IMU', 'f24_line_details' => null, 'f24_line_order' => 6], $lines[5]);
        // Codice ente numerico: è l'ente, non il tributo — sotto l'intestazione
        // IMU la riga non va letta con il tracciato dell'Erario.
        $this->assertSame(['f24_line_code' => '3999', 'f24_line_year' => 2024, 'f24_line_debit' => 60.0, 'f24_line_credit' => 0.0, 'f24_line_section' => 'IMU', 'f24_line_details' => null, 'f24_line_order' => 7], $lines[6]);
    }

    /**
     * Quietanza dell'Agenzia con righe INPS e INAIL: protocollo, data e saldo
     * a caselle, dettaglio con prefisso di sezione su ogni riga. L'INAIL ha
     * il periodo di riferimento vuoto: la causale si tiene completa del
     * suffisso «|D» com'è nella stampa, e l'anno si ricava dal suffisso
     * «|25» dell'estremità identificativa. Ogni riga dichiara la sua sezione,
     * per mostrarle raggruppate per tipologia come nel documento. Senza la
     * sezione INAIL la riga mancava, il saldo non tornava e i tributi
     * restavano da scrivere a mano pur essendo nel documento.
     */
    public function testRigheInpsEInailDellaQuietanzaAgenzia(): void
    {
        $text = "PROTOCOLLO TELEMATICO                     25020834590753143                               000001                Saldo delega\n"
              . "                                                                                                         1.000 ,,0 0\n"
              . "DATA DEL VERSAMENTO                      1 7 0 2              2 0 2 5                ABI      03268   CAB     22300\n"
              . "DETTAGLIO DEI TRIBUTI\n"
              . "          sezione           codice        causale                 estremi identificativi          periodo di riferimento        importo a debito             importo a credito\n"
              . " INPS                      5200  CF       01234567890123456          1 2025 12 2025     745,20      0,00\n"
              . " INAIL                     54321 801234|D 0101198001234567|25                                                     254,80      0,00\n";

        $parser = new F24ReceiptParser();
        $lines  = $parser->lines($text, $parser->parse($text)['amount']);

        $this->assertCount(2, $lines);
        $this->assertSame(['f24_line_code' => 'CF', 'f24_line_year' => 2025, 'f24_line_debit' => 745.2, 'f24_line_credit' => 0.0, 'f24_line_section' => 'INPS', 'f24_line_details' => '01234567890123456', 'f24_line_order' => 1], $lines[0]);
        $this->assertSame(['f24_line_code' => '801234|D', 'f24_line_year' => 2025, 'f24_line_debit' => 254.8, 'f24_line_credit' => 0.0, 'f24_line_section' => 'INAIL', 'f24_line_details' => '0101198001234567|25', 'f24_line_order' => 2], $lines[1]);

        // Il giro completo: le righe mostrate nel modulo si risalvano senza
        // errori, come le riscriverebbe chi le corregge a mano.
        $post = [
            'line_section' => array_column($lines, 'f24_line_section'),
            'line_code'    => array_column($lines, 'f24_line_code'),
            'line_year'    => array_map(static fn ($l) => $l['f24_line_year'] === null ? '' : (string) $l['f24_line_year'], $lines),
            'line_debit'   => ['745,20', '254,80'],
            'line_credit'  => ['', ''],
        ];
        $viaModulo = F24Lines::fromPost($post, static fn (string $v): string => str_replace(',', '.', str_replace('.', '', $v)));

        $this->assertSame([], $viaModulo['errors'], 'La riga INAIL letta dal PDF deve superare la validazione del modulo');
        $this->assertCount(2, $viaModulo['lines']);
        $this->assertSame('INAIL', $viaModulo['lines'][1]['f24_line_section']);
    }

    /**
     * Righe INAIL senza prefisso, sotto l'intestazione di sezione: periodo
     * «mese anno mese anno» (vale l'anno di fine periodo, come l'INPS) e
     * anno singolo. Un periodo in altra forma non si indovina: la riga
     * resta fuori e il saldo che non torna scarta tutto l'elenco.
     */
    public function testRigheInailSottoIntestazioneDiSezione(): void
    {
        $text = "SEZIONE INAIL\n"
              . "54321 801234 0101198001234567 3 2024 9 2024 200,00 0,00\n"
              . "54322 801235 0101198001234568 2025 50,00 0,00\n";

        $lines = (new F24ReceiptParser())->lines($text, 250.0);

        $this->assertSame(['801234', '801235'], array_column($lines, 'f24_line_code'));
        $this->assertSame([2024, 2025], array_column($lines, 'f24_line_year'));
        $this->assertSame(['INAIL', 'INAIL'], array_column($lines, 'f24_line_section'));

        $malformata = "SEZIONE INAIL\n"
                    . "54321 801234 0101198001234567 3 2024 9 2024 200,00 0,00\n"
                    . "54322 801235 0101198001234568 gennaio 2025 50,00 0,00\n";

        $this->assertSame([], (new F24ReceiptParser())->lines($malformata, 250.0), 'Un periodo non riconosciuto non deve produrre un elenco parziale');
    }

    /**
     * Le quietanze di banca scrivono le intestazioni di sezione in titolo
     * («Erario», «Imu ed altri tributi locali»): il riconoscimento non deve
     * dipendere dal caso, o quelle righe tornano a non leggersi.
     */
    public function testIntestazioniDiSezioneInTitolo(): void
    {
        $text = "Erario 1040 2025 1.000,00 0,00\n"
              . "Regioni 05 3802 2025 200,00 0,00\n"
              . "Imu ed altri tributi locali F205 001 3918 2025 300,00 0,00\n";

        $lines = (new F24ReceiptParser())->lines($text, 1500.0);

        $this->assertSame(['1040', '3802', '3918'], array_column($lines, 'f24_line_code'));
    }

    public function testRigheScartateSeIlSaldoNonTorna(): void
    {
        // La riga della sezione Altri enti non si legge: il saldo non torna e
        // non si propone un elenco incompleto.
        $text = "ERARIO   1040    2025     1.000,00     0,00\n"
              . "ALTRI ENTI  12345  6789  1  CAUS  200,00  0,00\n";

        $this->assertSame([], (new F24ReceiptParser())->lines($text, 1200.0));
        $this->assertSame([], (new F24ReceiptParser())->lines($text, null));

        // Un codice tributo IMU di tre cifre non è un tributo: con la riga
        // illeggibile il saldo non torna e anche questa va scartata tutta.
        $imuIlleggibile = "ERARIO  1040  2025  1.000,00  0,00\n"
                        . "IMU  F205  391  2025  200,00  0,00\n";

        $this->assertSame([], (new F24ReceiptParser())->lines($imuIlleggibile, 1200.0));
    }

    /**
     * «Nessun testo» ha due cause diverse: pdftotext che non c'è (si installa
     * poppler) e un PDF che testo non ne ha (scansione: si legge a mano).
     * Senza la distinzione le due finivano nello stesso messaggio.
     */
    public function testIlTestoMancanteDiceSeMancaIlBinarioOPortaIlPdf(): void
    {
        $pdf = tempnam(sys_get_temp_dir(), 'quietanza');
        $this->assertNotFalse($pdf);
        file_put_contents($pdf, '%PDF-1.4');

        $senzaTesto = tempnam(sys_get_temp_dir(), 'pdftotext');
        $this->assertNotFalse($senzaTesto);
        file_put_contents($senzaTesto, "#!/bin/sh\nexit 0\n");
        chmod($senzaTesto, 0755);

        try {
            $this->assertSame(
                ['text' => '', 'missing' => F24ReceiptParser::MISSING_TOOL],
                F24ReceiptParser::read($pdf, ''),
                'Senza il binario il motivo deve essere il binario mancante'
            );

            $this->assertSame(
                ['text' => '', 'missing' => F24ReceiptParser::MISSING_TEXT],
                F24ReceiptParser::read($pdf, $senzaTesto),
                'Con il binario ma senza testo il motivo deve essere il PDF'
            );
        } finally {
            @unlink($pdf);
            @unlink($senzaTesto);
        }
    }

    public function testIlTestoEstrattoArrivaAlParser(): void
    {
        $pdf = tempnam(sys_get_temp_dir(), 'quietanza');
        $this->assertNotFalse($pdf);
        file_put_contents($pdf, '%PDF-1.4');

        // Un pdftotext finto: quello vero serve al test d'integrazione, qui
        // conta solo che il testo che esce dal binario arrivi al parser.
        $finto = tempnam(sys_get_temp_dir(), 'pdftotext');
        $this->assertNotFalse($finto);
        file_put_contents($finto, "#!/bin/sh\nprintf 'IMPORTO VERSATO 1.234,56 DATA DEL VERSAMENTO 16/05/2024 PROTOCOLLO TELEMATICO 24051612345678901-000001'\n");
        chmod($finto, 0755);

        try {
            $lettura = F24ReceiptParser::read($pdf, $finto);

            $this->assertNull($lettura['missing'], 'Un PDF con testo non deve risultare illeggibile');

            $r = (new F24ReceiptParser())->parse($lettura['text']);

            $this->assertSame(1234.56, $r['amount']);
            $this->assertSame('2024-05-16', $r['date']);
            $this->assertSame('24051612345678901-000001', $r['protocol']);
        } finally {
            @unlink($pdf);
            @unlink($finto);
        }
    }

    /**
     * Le candidate di una quietanza in attesa: stesso importo, dalla più
     * vicina alla data del versamento. La tolleranza è quella dell'abbinamento
     * automatico, e una delega di importo diverso non entra.
     */
    public function testLeDelegheDiPariImportoVannoDallaPiuVicinaAlVersamento(): void
    {
        $open = [
            ['f24_id' => 1, 'f24_amount' => 500.00, 'f24_due_date' => '2025-06-30'],
            ['f24_id' => 2, 'f24_amount' => 500.00, 'f24_due_date' => '2025-07-31'],
            ['f24_id' => 3, 'f24_amount' => 499.99, 'f24_due_date' => '2025-07-16'],
        ];

        $ordinate = F24ReceiptParser::sameAmount(['amount' => 500.0, 'date' => '2025-07-10'], $open);

        $this->assertSame([1, 2], array_column($ordinate, 'f24_id'), 'La rata più vicina al versamento deve venire per prima');
        $this->assertSame([], F24ReceiptParser::sameAmount(['amount' => null, 'date' => '2025-07-10'], $open));

        // Senza data di versamento resta l'ordine di scadenza: nessun criterio
        // inventato per mettere una rata davanti all'altra.
        $this->assertSame(
            [1, 2],
            array_column(F24ReceiptParser::sameAmount(['amount' => 500.0, 'date' => null], $open), 'f24_id')
        );
    }
}
