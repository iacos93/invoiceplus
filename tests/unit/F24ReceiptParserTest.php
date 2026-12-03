<?php

use App\Libraries\F24ReceiptParser;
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
        $this->assertSame(['f24_line_code' => '1040', 'f24_line_year' => 2025, 'f24_line_debit' => 1250.5, 'f24_line_credit' => 0.0, 'f24_line_order' => 1], $lines[0]);
        // Un solo importo, sotto «a credito»: è il credito compensato.
        $this->assertSame(['f24_line_code' => '6099', 'f24_line_year' => 2024, 'f24_line_debit' => 0.0, 'f24_line_credit' => 250.5, 'f24_line_order' => 2], $lines[1]);
        $this->assertSame('CF', $lines[2]['f24_line_code']);
        $this->assertSame(2025, $lines[2]['f24_line_year']);
    }

    public function testRigheScartateSeIlSaldoNonTorna(): void
    {
        // La riga della sezione Regioni non si legge: il saldo non torna e
        // non si propone un elenco incompleto.
        $text = "ERARIO   1040    2025     1.000,00     0,00\n"
              . "REGIONI  05  3802  0101  2025   200,00   0,00\n";

        $this->assertSame([], (new F24ReceiptParser())->lines($text, 1200.0));
        $this->assertSame([], (new F24ReceiptParser())->lines($text, null));
    }
}
