<?php

use App\Libraries\BankReconciler;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Abbinamento senza conferma e bonifici su più fatture.
 *
 * L'abbinamento automatico registra un incasso che nessuno ha guardato: deve
 * scattare solo quando numero in causale e importo dicono la stessa cosa e
 * nessun altro documento li contende. Ogni test qui sotto che si aspetta null
 * è un caso in cui un abbinamento sbagliato sarebbe stato possibile.
 *
 * @internal
 */
final class BankReconcilerAutoMatchTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        helper('ip_helpers');
    }

    private function fattura(int $id, string $numero, float $totale, float $saldo, string $data = '2026-03-01'): array
    {
        return [
            'invoice_id'           => $id,
            'invoice_number'       => $numero,
            'invoice_total'        => $totale,
            'invoice_balance'      => $saldo,
            'invoice_date_created' => $data,
            'invoice_status_id'    => 2,
            'client_name'          => 'Cliente' . $id,
            'client_surname'       => '',
        ];
    }

    private function spesa(int $id, string $numero, float $totale, float $pagato, string $fornitore): array
    {
        return [
            'expense_id'     => $id,
            'expense_number' => $numero,
            'expense_total'  => $totale,
            'expense_paid'   => $pagato,
            'expense_date'   => '2026-11-30',
            'supplier_name'  => $fornitore,
        ];
    }

    private function riconciliatore(array $fatture, array $spese = []): BankReconciler
    {
        $r = new BankReconciler();

        foreach (['invoicesCache' => $fatture, 'expensesCache' => $spese, 'linkedCache' => []] as $proprieta => $valore) {
            (new ReflectionProperty(BankReconciler::class, $proprieta))->setValue($r, $valore);
        }

        return $r;
    }

    private function movimento(float $importo, string $causale, string $data = '2026-03-20'): array
    {
        return [
            'transaction_amount'      => $importo,
            'transaction_date'        => $data,
            'transaction_description' => $causale,
        ];
    }

    public function testNumeroEImportoCoincidonoSenzaAlternative(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(1, '2026/A/447', 122.0, 122.0),
            $this->fattura(2, '2026/A/448', 122.0, 122.0),
        ]);

        $this->assertSame(['invoice:1'], $r->autoTargetsFor($this->movimento(122.0, 'BONIFICO SALDO FATT 2026/A/447')));
    }

    /**
     * Due documenti con lo stesso numero in anni diversi: la data citata in
     * causale dice quale dei due è, e l'omonimo smette di bloccare
     * l'abbinamento automatico del documento giusto.
     */
    public function testNumeroConDataEscludeLomonimoDiUnAltroAnno(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(1, '109', 400.00, 400.00, '2025-12-11'),
            $this->fattura(2, '109', 400.00, 400.00, '2026-02-11'),
        ]);

        $this->assertSame(
            ['invoice:1'],
            $r->autoTargetsFor($this->movimento(400.00, 'PAGAMENTO FATT. N. 109 DEL 11-12-2025', '2026-02-25'))
        );
    }

    public function testSoloImportoNonBasta(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/A/447', 122.0, 122.0)]);

        $this->assertNull($r->autoTargetsFor($this->movimento(122.0, 'BONIFICO ROSSI')));
    }

    public function testSoloNumeroNonBasta(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/A/447', 122.0, 122.0)]);

        $this->assertNull($r->autoTargetsFor($this->movimento(100.0, 'ACCONTO FATT 447')), 'Un acconto va confermato a mano');
    }

    /** Il totale coincide ma il residuo no (c'era già un acconto): non è certo. */
    public function testDeveChiudereIlResiduoNonIlTotale(): void
    {
        $r = $this->riconciliatore([$this->fattura(1, '2026/A/447', 122.0, 22.0)]);

        $this->assertNull($r->autoTargetsFor($this->movimento(122.0, 'FATT 447')));
    }

    /** Due documenti citati, la somma non torna con nessuno dei due da solo esatto: resta all'utente. */
    public function testDueDocumentiCitatiEUnoSoloEsattoNonDecide(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(1, '2026/A/447', 122.0, 122.0),
            $this->fattura(2, '2026/A/448', 50.0, 50.0),
        ]);

        $this->assertNull($r->autoTargetsFor($this->movimento(122.0, 'FATT 447 E 448')));
    }

    public function testBonificoCheSaldaDueFatture(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(2, '2026/A/448', 244.0, 244.0, '2026-03-05'),
            $this->fattura(1, '2026/A/447', 122.0, 122.0, '2026-03-01'),
            $this->fattura(3, '2026/A/449', 366.0, 366.0),
        ]);

        $movimento = $this->movimento(366.0, 'SALDO FATTURE 447 E 448');
        $primo     = $r->candidatesFor($movimento)[0];

        $this->assertSame('multi', $primo['type'], 'La combinazione esatta passa davanti');
        $this->assertSame(['invoice:1', 'invoice:2'], $primo['targets'], 'In ordine di data, la più vecchia per prima');
        $this->assertSame(366.0, $primo['amount']);
        $this->assertSame(['invoice:1', 'invoice:2'], $r->autoTargetsFor($movimento));
    }

    public function testNomeEImportoEsattoSenzaNumeroSiAbbinano(): void
    {
        $r = $this->riconciliatore([], [$this->spesa(1, '123/2026', 29.99, 0.0, 'Mario Rossi')]);

        $this->assertSame(
            ['expense:1'],
            $r->autoTargetsFor($this->movimento(-29.99, 'Mario Rossi — Ordine 12345 del 30 Novembre 2026', '2026-11-30'))
        );
    }

    public function testFatturaConNomeEImportoEsattoSiAbbina(): void
    {
        $fattura = $this->fattura(1, '2026/A/447', 122.0, 122.0);
        $fattura['client_name'] = 'Istituto Rossi';

        $r = $this->riconciliatore([$fattura]);

        $this->assertSame(
            ['invoice:1'],
            $r->autoTargetsFor($this->movimento(122.0, 'ISTITUTO ROSSI — PAGAMENTO', '2026-03-20'))
        );
    }

    public function testSoloImportoConNomeDiversoRestaManuale(): void
    {
        $r = $this->riconciliatore([], [$this->spesa(1, '123/2026', 29.99, 0.0, 'Altro Fornitore')]);

        $this->assertNull($r->autoTargetsFor(
            $this->movimento(-29.99, 'Mario Rossi — Ordine 12345', '2026-11-30')
        ));
    }

    public function testNomeConResiduoNonEsattoRestaManuale(): void
    {
        $r = $this->riconciliatore([], [$this->spesa(1, '123/2026', 109.0, 10.0, 'Mario Rossi')]);

        $this->assertNull($r->autoTargetsFor(
            $this->movimento(-50.0, 'Mario Rossi — Ordine 12345', '2026-11-30')
        ));
    }

    public function testDueSpeseStessoFornitoreSoloUnaEsattaSiAbbinano(): void
    {
        $r = $this->riconciliatore([], [
            $this->spesa(1, '123/2026', 29.99, 0.0, 'Mario Rossi'),
            $this->spesa(2, '124/2026', 50.0, 0.0, 'Mario Rossi'),
        ]);

        $this->assertSame(
            ['expense:1'],
            $r->autoTargetsFor($this->movimento(-29.99, 'Mario Rossi — Ordine 12345', '2026-11-30'))
        );
    }

    public function testDueSpeseStessoFornitoreStessoImportoRestanoManuali(): void
    {
        $r = $this->riconciliatore([], [
            $this->spesa(1, '123/2026', 29.99, 0.0, 'Mario Rossi'),
            $this->spesa(2, '124/2026', 29.99, 0.0, 'Mario Rossi'),
        ]);

        $this->assertNull($r->autoTargetsFor(
            $this->movimento(-29.99, 'Mario Rossi — Ordine 12345', '2026-11-30')
        ));
    }

    public function testFatture80E81ConUnaGiaSaldataChiudonoEsatte(): void
    {
        $saldata = $this->fattura(1, '80', 122.0, 0.0, '2026-08-24');
        $saldata['invoice_status_id'] = 4;
        $aperta = $this->fattura(2, '81', 244.0, 244.0, '2026-08-24');

        $r = $this->riconciliatore([$saldata, $aperta]);
        $movimento = $this->movimento(366.0, 'SALDO Vs. FATTURE nrr. 80 e 81 anno 2026', '2026-09-01');

        $candidati = $r->candidatesFor($movimento);

        $this->assertSame('multi', $candidati[0]['type']);
        $this->assertSame(['invoice:1', 'invoice:2'], $candidati[0]['targets']);
        $this->assertTrue($candidati[0]['exact']);
        $this->assertSame(122.0, $candidati[0]['covered']);
        $this->assertSame(['invoice:1', 'invoice:2'], $r->autoTargetsFor($movimento));
    }

    public function testDueNumeriBreviSenzaParolaFatturaNonBastano(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(1, '80', 122.0, 122.0, '2026-08-24'),
            $this->fattura(2, '81', 244.0, 244.0, '2026-08-24'),
        ]);

        $this->assertNull($r->autoTargetsFor(
            $this->movimento(366.0, 'PAGAMENTO VARIO 80 E 81', '2026-09-01')
        ), 'Senza «fatture» i numeri da due cifre non sono riferimenti');
    }

    public function testCombinazioneCheNonTornaResta(): void
    {
        $r = $this->riconciliatore([
            $this->fattura(1, '2026/A/447', 122.0, 122.0),
            $this->fattura(2, '2026/A/448', 244.0, 244.0),
        ]);

        $candidati = $r->candidatesFor($this->movimento(300.0, 'FATT 447 448'));
        $multi     = array_values(array_filter($candidati, static fn ($c) => $c['type'] === 'multi'));

        $this->assertCount(1, $multi, 'Proposta come alternativa');
        $this->assertFalse($multi[0]['exact']);
        $this->assertNull($r->autoTargetsFor($this->movimento(300.0, 'FATT 447 448')));
    }
}
