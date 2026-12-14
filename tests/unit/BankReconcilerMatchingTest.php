<?php

use App\Libraries\BankReconciler;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il suggerimento di abbinamento: chi lo legge decide quale fattura segnare
 * come incassata. Un candidato sbagliato in cima, accettato per fretta, produce
 * un incasso su un documento che non lo ha ricevuto, e l'errore salta fuori
 * mesi dopo. Qui si fissano le regole che devono reggere: il verso del
 * movimento, le note di credito, le bozze, la tolleranza, la finestra di date
 * e l'ordine dei pari merito.
 *
 * Le fatture e le spese si iniettano in memoria: la classe le cerca nel
 * database solo la prima volta, e questi test non ne hanno bisogno.
 *
 * @internal
 */
final class BankReconcilerMatchingTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        helper('ip_helpers');
    }

    private function fattura(int $id, string $numero, float $totale, float $saldo, string $data, int $stato = 2): array
    {
        return [
            'invoice_id'           => $id,
            'invoice_number'       => $numero,
            'invoice_total'        => $totale,
            'invoice_balance'      => $saldo,
            'invoice_date_created' => $data,
            'invoice_status_id'    => $stato,
            'client_name'          => 'Cliente' . $id,
            'client_surname'       => '',
        ];
    }

    private function spesa(int $id, string $numero, float $totale, float $pagato, string $data): array
    {
        return [
            'expense_id'     => $id,
            'expense_number' => $numero,
            'expense_total'  => $totale,
            'expense_paid'   => $pagato,
            'expense_date'   => $data,
            'supplier_name'  => 'Fornitore' . $id,
        ];
    }

    private function riconciliatore(array $fatture, array $spese = []): BankReconciler
    {
        $r = new BankReconciler();

        foreach (['invoicesCache' => $fatture, 'expensesCache' => $spese, 'linkedCache' => []] as $proprieta => $valore) {
            $p = new ReflectionProperty(BankReconciler::class, $proprieta);
            $p->setValue($r, $valore);
        }

        return $r;
    }

    private function movimento(float $importo, string $data, string $causale = ''): array
    {
        return [
            'transaction_amount'      => $importo,
            'transaction_date'        => $data,
            'transaction_description' => $causale,
        ];
    }

    public function testUnIncassoCercaFraLeFattureEUnaUscitaFraLeSpese(): void
    {
        $r = $this->riconciliatore(
            [$this->fattura(1, '2026/10', 100.00, 100.00, '2026-03-01')],
            [$this->spesa(7, 'F-9', 100.00, 0.0, '2026-03-01')]
        );

        $entrata = $r->candidatesFor($this->movimento(100.00, '2026-03-05'));
        $uscita  = $r->candidatesFor($this->movimento(-100.00, '2026-03-05'));

        $this->assertSame(['invoice'], array_column($entrata, 'type'));
        $this->assertSame(['expense'], array_column($uscita, 'type'));
    }

    public function testLeBozzeNonSonoMaiCandidate(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 100.00, 100.00, '2026-03-01', 1)]);

        $this->assertSame([], $r->candidatesFor($this->movimento(100.00, '2026-03-05')));
    }

    public function testImportoDiversoOltreLaToleranzaNonEUnSegnale(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 100.00, 100.00, '2026-03-01')]);

        $this->assertCount(1, $r->candidatesFor($this->movimento(100.02, '2026-03-05')), 'Due centesimi di differenza: ancora lo stesso importo');
        $this->assertSame([], $r->candidatesFor($this->movimento(100.03, '2026-03-05')), 'Tre centesimi: non e\' piu\' un candidato');
    }

    public function testUnBonificoPuoSaldareIlResiduoDopoUnAcconto(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 1000.00, 400.00, '2026-03-01')]);

        $perResiduo = $r->candidatesFor($this->movimento(400.00, '2026-03-05'));
        $perTotale  = $r->candidatesFor($this->movimento(1000.00, '2026-03-05'));

        $this->assertCount(1, $perResiduo);
        $this->assertContains('importo corrispondente', $perResiduo[0]['reasons']);
        // Dopo l'acconto il totale non è più un importo che la fattura possa
        // ricevere: abbinarlo la pagherebbe 600 € oltre il dovuto.
        $this->assertSame([], $perTotale);
    }

    public function testInSplitPaymentCorrispondeIlResiduoNonIlTotale(): void
    {
        // Totale 1.220, la PA versa l'imponibile: il residuo è 1.000.
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 1220.00, 1000.00, '2026-03-01')]);

        $this->assertCount(1, $r->candidatesFor($this->movimento(1000.00, '2026-03-05')));
        $this->assertSame([], $r->candidatesFor($this->movimento(1220.00, '2026-03-05')),
            'Un bonifico pari al totale pagherebbe anche l\'IVA che la PA versa all\'Erario');
    }

    public function testUnaFatturaSaldataCorrispondeAncoraPerTotale(): void
    {
        // Saldata a mano prima dell'import: il movimento si collega come prova.
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 1000.00, 0.0, '2026-03-01')]);

        $this->assertCount(1, $r->candidatesFor($this->movimento(1000.00, '2026-03-05')));
    }

    public function testIlNumeroNellaCausalePesaPiuDellImporto(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(1, '2026/100', 250.00, 250.00, '2026-03-01'),
            $this->fattura(2, '2026/101', 999.00, 999.00, '2026-03-01'),
        ]);

        $candidati = $r->candidatesFor($this->movimento(250.00, '2026-03-05', 'BONIFICO SALDO FATT 101'));

        // La 101 e' citata ma ha un altro importo (60 + data); la 100 ha solo
        // l'importo (30 + data). Entrambe proposte, la citata in cima.
        $this->assertSame([2, 1], array_column($candidati, 'id'));
        $this->assertContains('numero documento nella causale', $candidati[0]['reasons']);
    }

    public function testLaSolaVicinanzaDiDataNonBasta(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 100.00, 100.00, '2026-03-05')]);

        $this->assertSame([], $r->candidatesFor($this->movimento(77.77, '2026-03-05', 'nessun riferimento')));
    }

    public function testOltreUnAnnoDiDistanzaIlDocumentoNonEPiuCandidato(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 100.00, 100.00, '2025-03-01')]);

        $this->assertCount(1, $r->candidatesFor($this->movimento(100.00, '2026-02-28')), 'Entro 365 giorni');
        $this->assertSame([], $r->candidatesFor($this->movimento(100.00, '2026-03-05')), 'Oltre 365 giorni');
    }

    public function testAParitaDiSegnaliVinceLaDataPiuVicina(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(1, '2026/10', 100.00, 100.00, '2025-12-01'),
            $this->fattura(2, '2026/11', 100.00, 100.00, '2026-03-01'),
        ]);

        $candidati = $r->candidatesFor($this->movimento(100.00, '2026-03-05'));

        $this->assertSame([2, 1], array_column($candidati, 'id'));
        $this->assertGreaterThan($candidati[1]['score'], $candidati[0]['score']);
    }

    public function testUnaNotaDiCreditoEmessaSiAbbinaAUnaUscita(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, 'NC/5', -300.00, -300.00, '2026-03-01')]);

        $uscita  = $r->candidatesFor($this->movimento(-300.00, '2026-03-05'));
        $entrata = $r->candidatesFor($this->movimento(300.00, '2026-03-05'));

        $this->assertCount(1, $uscita, 'Il rimborso di una nota di credito e\' un\'uscita');
        $this->assertStringStartsWith('Nota di credito', $uscita[0]['label']);
        $this->assertSame([], $entrata, 'Non va proposta per un incasso');
    }

    public function testUnaSpesaGiaPagataPerIntero(): void
    {
        // Residuo zero, ma il totale coincide: e' ancora un candidato (un
        // pagamento registrato prima di importare l'estratto conto).
        $r = $this->riconciliatore([], [$this->spesa(7, 'F-9', 100.00, 100.00, '2026-03-01')]);

        $this->assertCount(1, $r->candidatesFor($this->movimento(-100.00, '2026-03-05')));
    }

    public function testUnDocumentoAZeroNonECandidato(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 0.0, 0.0, '2026-03-01')]);

        $this->assertSame([], $r->candidatesFor($this->movimento(0.0, '2026-03-05', 'FATT 2026/10')));
    }

    public function testNonSiProponganoPiuDiCinqueCandidati(): void
    {
        $fatture = [];
        for ($i = 1; $i <= 8; $i++) {
            $fatture[] = $this->fattura($i, '2026/' . (200 + $i), 100.00, 100.00, '2026-03-0' . min($i, 9));
        }

        $this->assertCount(5, $this->riconciliatore($fatture)->candidatesFor($this->movimento(100.00, '2026-03-05')));
    }

    public function testIlNomeNellaCausaleEUnSegnaleForte(): void
    {
        $fattura = $this->fattura(1, '123/2026', 29.99, 29.99, '2026-11-30');
        $fattura['client_name'] = 'Mario Rossi';

        $r = $this->riconciliatore([$fattura]);
        $c = $r->candidatesFor($this->movimento(29.99, '2026-11-30', 'Mario Rossi — Ordine 12345'));

        $this->assertContains('nome corrispondente nella causale', $c[0]['reasons']);
        $this->assertTrue($c[0]['named']);
    }

    public function testNomeDiversoNonEUnSegnale(): void
    {
        $fattura = $this->fattura(1, '123/2026', 29.99, 29.99, '2026-11-30');
        $fattura['client_name'] = 'Mario Rossi';

        $r = $this->riconciliatore([$fattura]);
        $c = $r->candidatesFor($this->movimento(29.99, '2026-11-30', 'BONIFICO VARIO'));

        $this->assertNotContains('nome corrispondente nella causale', $c[0]['reasons']);
        $this->assertFalse($c[0]['named']);
    }

    public function testFormaGiuridicaEAccentiNonImpedisconoIlNome(): void
    {
        $spesa = $this->spesa(7, 'F-9', 29.99, 0.0, '2026-11-30');
        $spesa['supplier_name'] = "Città di Esempio S.r.l.";

        $r = $this->riconciliatore([], [$spesa]);
        $c = $r->candidatesFor($this->movimento(-29.99, '2026-11-30', 'CITTA DI ESEMPIO SRL — Wallet digitale'));

        $this->assertContains('nome corrispondente nella causale', $c[0]['reasons']);
    }

    public function testIlNomePesaPiuDellaSolaImporto(): void
    {
        $conNome = $this->fattura(1, '2026/10', 50.0, 50.0, '2026-03-01');
        $conNome['client_name'] = 'Mario Rossi';
        $soloImporto = $this->fattura(2, '2026/11', 100.0, 100.0, '2026-03-01');

        $r = $this->riconciliatore([$conNome, $soloImporto]);
        $c = $r->candidatesFor($this->movimento(100.0, '2026-03-05', 'Mario Rossi'));

        $this->assertSame([1, 2], array_column($c, 'id'), 'Il nome vince anche sull’importo esatto');
    }

    /**
     * «Fatt. n. 109 del 11-12-2025»: numero e data identificano un documento
     * preciso. L'omonimo del 2026, anche se più vicino al movimento e quindi
     * con più punti di data, non è quel documento e non deve comparire.
     */
    public function testLaDataNellaCausaleDistingueGliOmonimi(): void
    {
        foreach (['11-12-2025', '11/12/2025', '2025-12-11'] as $data) {
            $r = $this->riconciliatore([
                $this->fattura(1, '109', 1000.00, 1000.00, '2025-12-11'),
                $this->fattura(2, '109', 500.00, 500.00, '2026-02-11'),
            ]);

            $candidati = $r->candidatesFor($this->movimento(300.00, '2026-02-25', 'PAGAMENTO FATT. N. 109 DEL ' . $data . ' SERVIZIO ESEMPIO'));

            $this->assertSame([1], array_column($candidati, 'id'), $data);
            $this->assertContains('data del documento nella causale', $candidati[0]['reasons'], $data);
        }
    }

    /** Stesso controllo dal lato delle spese: la data citata vale per entrambi i lati. */
    public function testLaDataNellaCausaleDistingueAncheLeSpeseOmonime(): void
    {
        $r = $this->riconciliatore([], [
            $this->spesa(7, '88', 200.00, 0.0, '2025-12-11'),
            $this->spesa(8, '88', 200.00, 0.0, '2026-02-11'),
        ]);

        $candidati = $r->candidatesFor($this->movimento(-150.00, '2026-02-25', 'PAGAMENTO FATT. N. 88 DEL 11-12-2025 FORNITURA ESEMPIO'));

        $this->assertSame([7], array_column($candidati, 'id'));
    }

    /**
     * Un pagamento di febbraio non può citare il numero di un documento che
     * sarà emesso a novembre: quel numero allora non esisteva. Resta il
     * segnale di importo, che da solo è debole e tale si presenta.
     */
    public function testIlNumeroDiUnDocumentoFuturoNonValeComeCitazione(): void
    {
        $fatture = [$this->fattura(2, '109', 500.00, 500.00, '2026-11-30')];
        $causale = 'PAGAMENTO FATT. N. 109 SERVIZIO ESEMPIO';

        $this->assertSame([], $this->riconciliatore($fatture)->candidatesFor($this->movimento(300.00, '2026-02-25', $causale)));

        $perImporto = $this->riconciliatore($fatture)->candidatesFor($this->movimento(500.00, '2026-02-25', $causale));

        $this->assertCount(1, $perImporto);
        $this->assertFalse($perImporto[0]['mentioned']);
        $this->assertNotContains('numero documento nella causale', $perImporto[0]['reasons']);
    }

    public function testUnaDataIllegibileEscludeIlCandidato(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/10', 100.00, 100.00, '')]);

        $this->assertSame([], $r->candidatesFor($this->movimento(100.00, '2026-03-05')));
    }

    public function testUnIncassoDiUnaFatturaAnterioreAllArchivioLoDice(): void
    {
        // L'archivio comincia a gennaio 2026: la fattura n. 109 del dicembre
        // 2025 sta nel gestionale precedente. Prima la riga diceva solo
        // «Nessun documento corrispondente».
        $r = $this->riconciliatore([$this->fattura(1, '2026/1', 500.00, 500.00, '2026-01-10')]);
        $causale = 'COMUNE DI ESEMPIO - Pagamento Fatt. n. 109 del 11-12-2025 - Servizio assistenza MANDATO 116- 1-2026';
        $movimento = $this->movimento(3510.00, '2026-02-25', $causale);

        $this->assertSame([], $r->candidatesFor($movimento));
        $this->assertSame('2025-12-11', $r->priorInvoiceDate($movimento));
        $this->assertSame('2025-12-11', $r->priorInvoiceDate($this->movimento(10.0, '2026-02-25', 'BONIFICO FATTURA 2025/109 DEL 11/12/2025')));
        $this->assertSame('2025-12-11', $r->priorInvoiceDate($this->movimento(10.0, '2026-02-25', 'SALDO FT 109/PA DEL 11 DICEMBRE 2025')));
    }

    public function testNonDiceAnterioreQuandoNonLoE(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/1', 500.00, 500.00, '2026-01-10')]);

        // Fattura dentro l'archivio, uscita, data che non è della fattura,
        // nessuna data: in tutti questi casi la riga resta com'era.
        $this->assertNull($r->priorInvoiceDate($this->movimento(10.0, '2026-02-25', 'Fatt. n. 9 del 15-01-2026')));
        $this->assertNull($r->priorInvoiceDate($this->movimento(-10.0, '2026-02-25', 'Fatt. n. 109 del 11-12-2025')));
        $this->assertNull($r->priorInvoiceDate($this->movimento(10.0, '2026-02-25', 'MANDATO 116 DEL 11-12-2025 FATTURA ELETTRONICA')));
        $this->assertNull($r->priorInvoiceDate($this->movimento(10.0, '2026-02-25', 'Pagamento fattura 109')));

        // Archivio vuoto (o solo bozze): non c'è un inizio da cui contare.
        $vuoto = $this->riconciliatore([$this->fattura(1, '2026/1', 500.00, 500.00, '2026-01-10', 1)]);
        $this->assertNull($vuoto->priorInvoiceDate($this->movimento(10.0, '2026-02-25', 'Fatt. n. 109 del 11-12-2025')));
    }
}
