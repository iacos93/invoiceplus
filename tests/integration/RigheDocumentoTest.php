<?php

use App\Libraries\SalesInvoiceImporter;
use App\Models\InvoiceModel;
use App\Models\QuoteModel;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * Righe di fattura e preventivo: la sola descrizione si salva, e una riga
 * rifiutata annulla tutto il salvataggio invece di sparire in silenzio.
 *
 * Come in SalvataggioAtomicoTest le scritture sono vere (una transazione
 * esterna renderebbe annidata quella del controller) e tearDown() toglie ciò
 * che è nato durante il test.
 *
 * @internal
 */
final class RigheDocumentoTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const DB_COPY = 'invoiceplane_posttest';

    private const PARTITA_IVA = '01234567897';

    private ?int $azienda = null;

    private ?BaseConnection $testDb = null;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var array<string, int> ultimo id presente prima del test, per tabella */
    private array $ultimi = [];

    /** @var list<array<string, mixed>> */
    private array $serie = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');

        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            $this->testDb = \Config\Database::connect();
            $this->testDb->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->testDb = null;
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile: ' . $config->tests['database']);
        }

        (new ReflectionClass(SettingModel::class))->getProperty('settingsCache')->setValue(null, null);

        $_SESSION = $this->sessione();

        foreach ([
            'ip_invoices' => 'invoice_id', 'ip_quotes' => 'quote_id', 'ip_clients' => 'client_id',
            'ip_delivery_notes' => 'delivery_note_id', 'ip_tax_rates' => 'tax_rate_id',
        ] as $tabella => $chiave) {
            $this->ultimi[$tabella] = $this->numero("SELECT MAX({$chiave}) FROM {$tabella}");
        }

        $this->serie = $this->testDb
            ->query('SELECT invoice_group_id, invoice_group_next_id FROM ip_invoice_groups')
            ->getResultArray();
    }

    protected function tearDown(): void
    {
        if ($this->testDb !== null) {
            while ($this->testDb->transDepth > 0) {
                $this->testDb->transRollback();
            }

            $this->testDb->resetTransStatus();
            $this->pulisci();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testLaFatturaSalvaLaRigaDiSolaDescrizione(): void
    {
        $id = $this->creaDocumento('invoice');

        $this->salva('invoice', $id, [$this->riga('Con nome'), $this->riga('', 'Solo descrizione')]);

        $this->assertSame([['Con nome', ''], ['', 'Solo descrizione']], $this->righe('invoice', $id));
        $this->assertEmpty($_SESSION['alert_error'] ?? null);
        $this->assertSame(200, $this->numero('SELECT invoice_total FROM ip_invoice_amounts WHERE invoice_id = ' . $id));
    }

    public function testIlPreventivoSalvaLaRigaDiSolaDescrizione(): void
    {
        $id = $this->creaDocumento('quote');

        $this->salva('quote', $id, [$this->riga('Con nome'), $this->riga('', 'Solo descrizione')]);

        $this->assertSame([['Con nome', ''], ['', 'Solo descrizione']], $this->righe('quote', $id));
        $this->assertEmpty($_SESSION['alert_error'] ?? null);
        $this->assertSame(200, $this->numero('SELECT quote_total FROM ip_quote_amounts WHERE quote_id = ' . $id));
    }

    public function testLaCreazioneSalvaLaRigaDiSolaDescrizione(): void
    {
        foreach (['invoice', 'quote'] as $tipo) {
            $id = $this->creaDocumento($tipo, [$this->riga('', 'Solo descrizione')]);

            $this->assertSame([['', 'Solo descrizione']], $this->righe($tipo, $id), $tipo);
        }
    }

    public function testLaRigaSingolaDiSolaDescrizioneSiSalva(): void
    {
        $id = $this->creaDocumento('invoice');

        $this->invia('/invoices/ajax/save', ['invoice_id' => $id] + $this->riga('', 'Solo descrizione'), '/invoices/view/' . $id);

        $this->assertSame([['', 'Solo descrizione']], $this->righe('invoice', $id));
    }

    public function testLaRigaRifiutataAnnullaIlSalvataggio(): void
    {
        foreach (['invoice', 'quote'] as $tipo) {
            $id = $this->creaDocumento($tipo, [$this->riga('Prima')]);

            $risposta = $this->salva($tipo, $id, [$this->riga('Nuova'), $this->rigaRifiutata()]);

            $this->assertSame([['Prima', '']], $this->righe($tipo, $id), $tipo);
            $this->assertStringContainsString("/{$tipo}s/edit/{$id}", $risposta->response()->getHeaderLine('Location'));
            $this->assertRifiuto(2);
        }
    }

    public function testLaRigaSingolaRifiutataNonSalva(): void
    {
        $id = $this->creaDocumento('invoice');

        $this->invia('/invoices/ajax/save', ['invoice_id' => $id] + $this->rigaRifiutata(), '/invoices/view/' . $id);

        $this->assertSame([], $this->righe('invoice', $id));
        $this->assertRifiuto(1);
    }

    public function testLaCreazioneConUnaRigaRifiutataNonCreaNiente(): void
    {
        foreach (['invoice', 'quote'] as $tipo) {
            $prima = $this->numero("SELECT COUNT(*) FROM ip_{$tipo}s");

            $risposta = $this->invia(
                $this->urlCreazione($tipo, [1]),
                $this->testata($tipo) + ['items' => json_encode([$this->riga('A'), $this->rigaRifiutata()])],
                "/{$tipo}s/form_create"
            );

            $this->assertStringContainsString("/{$tipo}s/form_create", $risposta->response()->getHeaderLine('Location'));
            $this->assertSame($prima, $this->numero("SELECT COUNT(*) FROM ip_{$tipo}s"), $tipo);
            $this->assertRifiuto(2);
        }
    }

    public function testLaFatturaDalDdtTieneLaRigaDiSolaDescrizione(): void
    {
        $this->testDb->table('ip_delivery_notes')->insert([
            'company_id'         => 1,
            'client_id'          => $this->cliente(),
            'delivery_note_date' => date('Y-m-d'),
        ]);
        $ddt = (int) $this->testDb->insertID();

        $this->testDb->table('ip_delivery_note_items')->insert([
            'delivery_note_id' => $ddt,
            'item_name'        => '',
            'item_description' => 'Merce senza nome',
            'item_quantity'    => 1,
            'item_order'       => 1,
        ]);

        $this->invia('/delivery_notes/to_invoice/' . $ddt, [], '/invoices/form_create');

        $fattura = $this->numero('SELECT invoice_id FROM ip_delivery_notes WHERE delivery_note_id = ' . $ddt);

        $this->assertGreaterThan(0, $fattura);
        $this->assertSame([['', 'Merce senza nome']], $this->righe('invoice', $fattura));
    }

    /** Una riga d'archivio fuori dalle regole di oggi non deve sparire dalla copia. */
    public function testLaCopiaRiportaAncheLeRigheDArchivio(): void
    {
        $sorgente    = $this->creaDocumento('invoice');
        $destinatario = $this->creaDocumento('invoice');

        $this->testDb->table('ip_invoice_items')->insert([
            'invoice_id' => $sorgente, 'item_name' => null, 'item_description' => null,
            'item_quantity' => 1, 'item_price' => null, 'item_order' => 1,
        ]);

        (new InvoiceModel())->copyInvoice($sorgente, $destinatario);

        $this->assertCount(1, $this->righe('invoice', $destinatario));

        $preventivo = $this->creaDocumento('quote', [$this->riga('', 'Solo descrizione')]);
        $copia      = (new QuoteModel())->copyQuote($preventivo);

        $this->assertSame([['', 'Solo descrizione']], $this->righe('quote', $copia));
    }

    public function testLImportazioneTieneLaRigaDiSolaDescrizione(): void
    {
        $esito = $this->importa('// Solo dettaglio');

        $this->assertArrayNotHasKey('error', $esito);
        $this->assertSame([['', 'Solo dettaglio']], $this->righe('invoice', $esito['invoice_id']));
    }

    public function testLImportazioneConUnaRigaRifiutataNonImportaNiente(): void
    {
        $prima = $this->numero('SELECT COUNT(*) FROM ip_invoices');
        $esito = $this->importa('//');

        $this->assertStringContainsString('riga 1', $esito['error'] ?? '');
        $this->assertSame($prima, $this->numero('SELECT COUNT(*) FROM ip_invoices'));
    }

    // -----------------------------------------------------------------
    // Aiuti
    // -----------------------------------------------------------------

    /** @return array<string, mixed> */
    private function importa(string $descrizione): array
    {
        // Un'azienda propria, con la partita IVA del cedente: active_company()
        // tiene in memoria quelle già lette, e modificarne una non basterebbe.
        $azienda = (array) $this->testDb->table('ip_companies')->where('company_id', 1)->get()->getRowArray();
        unset($azienda['company_id']);
        $this->testDb->table('ip_companies')->insert(['company_vat_id' => self::PARTITA_IVA] + $azienda);
        $this->azienda                 = (int) $this->testDb->insertID();
        $_SESSION['active_company_id'] = $this->azienda;

        $anagrafica = static fn (string $partita, string $nome): string => '<DatiAnagrafici><IdFiscaleIVA>'
            . '<IdPaese>IT</IdPaese><IdCodice>' . $partita . '</IdCodice></IdFiscaleIVA>'
            . '<Anagrafica><Denominazione>' . $nome . '</Denominazione></Anagrafica></DatiAnagrafici>'
            . '<Sede><Indirizzo>Via Prova 1</Indirizzo><CAP>00100</CAP><Comune>Roma</Comune><Nazione>IT</Nazione></Sede>';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<p:FatturaElettronica versione="FPR12" xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2">'
            . '<FatturaElettronicaHeader>'
            . '<CedentePrestatore>' . $anagrafica(self::PARTITA_IVA, 'Cedente di prova') . '</CedentePrestatore>'
            . '<CessionarioCommittente>' . $anagrafica('09876543217', 'Cliente di prova importazione') . '</CessionarioCommittente>'
            . '</FatturaElettronicaHeader>'
            . '<FatturaElettronicaBody><DatiGenerali><DatiGeneraliDocumento><TipoDocumento>TD01</TipoDocumento>'
            . '<Divisa>EUR</Divisa><Data>2019-01-15</Data><Numero>PROVA-RIGHE</Numero>'
            . '<ImportoTotaleDocumento>122.00</ImportoTotaleDocumento></DatiGeneraliDocumento></DatiGenerali>'
            . '<DatiBeniServizi><DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>' . $descrizione . '</Descrizione>'
            . '<Quantita>1.00</Quantita><PrezzoUnitario>100.00</PrezzoUnitario><PrezzoTotale>100.00</PrezzoTotale>'
            . '<AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee></DatiBeniServizi>'
            . '</FatturaElettronicaBody></p:FatturaElettronica>';

        $esito = (new SalesInvoiceImporter())->importDocument($xml);

        $this->assertNotNull($esito, 'XML di prova non leggibile');
        $this->assertArrayNotHasKey('rejected', $esito, $esito['rejected'] ?? '');

        return $esito;
    }

    private function assertRifiuto(int $riga): void
    {
        $messaggio = (string) ($_SESSION['alert_error'] ?? '');

        $this->assertStringContainsString((string) $riga, $messaggio);
        $this->assertStringContainsString('60 caratteri', $messaggio);
        $this->assertEmpty($_SESSION['alert_success'] ?? null, 'Messaggio di successo su un salvataggio annullato');
        $this->assertSame(0, $this->testDb->transDepth, 'Transazione rimasta aperta');
    }

    /** @return array<string, mixed> */
    private function riga(string $nome, string $descrizione = ''): array
    {
        return [
            'item_name'        => $nome,
            'item_description' => $descrizione,
            'item_quantity'    => '1',
            'item_price'       => '100',
            'item_tax_rate_id' => 0,
        ];
    }

    /** @return array<string, mixed> */
    private function rigaRifiutata(): array
    {
        return $this->riga('Codice troppo lungo') + ['item_code' => str_repeat('x', 61)];
    }

    /** @return list<array{string, string}> */
    private function righe(string $tipo, int $id): array
    {
        $righe = $this->testDb
            ->query("SELECT item_name, item_description FROM ip_{$tipo}_items WHERE {$tipo}_id = {$id} ORDER BY item_order, item_id")
            ->getResultArray();

        return array_map(
            static fn (array $r): array => [(string) $r['item_name'], (string) $r['item_description']],
            $righe
        );
    }

    /** @param list<array<string, mixed>> $righe */
    private function salva(string $tipo, int $id, array $righe): TestResponse
    {
        // Le righe nuove si aggiungono: quelle già salvate non sono nel JSON
        // ma nemmeno fra le eliminate, quindi restano.
        return $this->invia(
            "/{$tipo}s/ajax/save",
            [$tipo . '_id' => $id, 'items' => json_encode($righe)],
            "/{$tipo}s/view/{$id}"
        );
    }

    /** @param list<array<string, mixed>> $righe */
    private function creaDocumento(string $tipo, array $righe = []): int
    {
        $dati      = $this->testata($tipo) + ($righe === [] ? [] : ['items' => json_encode($righe)]);
        $risposta  = $this->invia($this->urlCreazione($tipo, $righe), $dati, "/{$tipo}s/form_create");
        $posizione = $risposta->response()->getHeaderLine('Location');

        $this->assertStringContainsString('/view/', $posizione, 'Creazione del documento non riuscita');

        return (int) basename((string) parse_url($posizione, PHP_URL_PATH));
    }

    /**
     * Le fatture con righe nascono da save(); create() è il modulo rapido,
     * senza righe. I preventivi passano sempre da create().
     *
     * @param list<mixed> $righe
     */
    private function urlCreazione(string $tipo, array $righe): string
    {
        return $tipo === 'invoice' && $righe !== [] ? '/invoices/ajax/save' : "/{$tipo}s/ajax/create";
    }

    /** @return array<string, mixed> */
    private function testata(string $tipo): array
    {
        return [
            'client_id'               => $this->cliente(),
            $tipo . '_date_created'   => date('Y-m-d'),
            'invoice_group_id'        => $this->numero('SELECT MIN(invoice_group_id) FROM ip_invoice_groups WHERE company_id = 1'),
        ];
    }

    /**
     * POST con il token letto da una pagina del documento.
     *
     * @param array<string, mixed> $dati
     */
    private function invia(string $url, array $dati, string $pagina): TestResponse
    {
        $html = (string) $this->withSession($this->sessione())->get($pagina)->response()->getBody();

        $this->assertSame(
            1,
            preg_match('/name="csrf_test_name"[^>]*value="([^"]+)"|value="([^"]+)"[^>]*name="csrf_test_name"/', $html, $trovato),
            "Nessun token CSRF nella pagina {$pagina}"
        );

        unset($_SESSION['alert_success'], $_SESSION['alert_error']);

        return $this->withSession($this->sessione())
            ->post($url, $dati + ['csrf_test_name' => $trovato[1] !== '' ? $trovato[1] : $trovato[2]]);
    }

    private function pulisci(): void
    {
        foreach (['invoice' => 'ip_invoices', 'quote' => 'ip_quotes'] as $tipo => $tabella) {
            $ultimo = $this->ultimi[$tabella];
            $righe  = array_column(
                $this->testDb->table("ip_{$tipo}_items")->select('item_id')->where("{$tipo}_id >", $ultimo)->get()->getResultArray(),
                'item_id'
            );

            if ($righe !== []) {
                $this->testDb->table("ip_{$tipo}_item_amounts")->whereIn('item_id', $righe)->delete();
            }

            if ($tipo === 'invoice') {
                $this->testDb->table('ip_sdi_transmissions')->where('invoice_id >', $ultimo)->delete();
            }

            foreach (['items', 'amounts', 'tax_rates', 'custom'] as $figlia) {
                $this->testDb->table("ip_{$tipo}_{$figlia}")->where("{$tipo}_id >", $ultimo)->delete();
            }
        }

        $ultimoDdt = $this->ultimi['ip_delivery_notes'];
        $this->testDb->table('ip_delivery_note_items')->where('delivery_note_id >', $ultimoDdt)->delete();
        $this->testDb->table('ip_delivery_notes')->where('delivery_note_id >', $ultimoDdt)->delete();
        $this->testDb->table('ip_invoices')->where('invoice_id >', $this->ultimi['ip_invoices'])->delete();
        $this->testDb->table('ip_quotes')->where('quote_id >', $this->ultimi['ip_quotes'])->delete();
        $this->testDb->table('ip_user_clients')->where('client_id >', $this->ultimi['ip_clients'])->delete();
        $this->testDb->table('ip_clients')->where('client_id >', $this->ultimi['ip_clients'])->delete();
        $this->testDb->table('ip_tax_rates')->where('tax_rate_id >', $this->ultimi['ip_tax_rates'])->delete();

        if ($this->azienda !== null) {
            $this->testDb->table('ip_companies')->where('company_id', $this->azienda)->delete();
        }

        foreach ($this->serie as $serie) {
            $this->testDb->table('ip_invoice_groups')
                ->where('invoice_group_id', $serie['invoice_group_id'])
                ->update(['invoice_group_next_id' => $serie['invoice_group_next_id']]);
        }
    }

    private function cliente(): int
    {
        return $this->numero(
            'SELECT MIN(client_id) FROM ip_clients
             WHERE company_id = 1 AND COALESCE(client_default_tax_rate_id, 0) = 0'
        );
    }

    private function numero(string $sql): int
    {
        $row = (array) $this->testDb->query($sql)->getRow();

        return (int) array_values($row)[0];
    }

    /** @return array<string, mixed> */
    private function sessione(): array
    {
        return [
            'user_id'           => $this->testDb === null ? 1 : ($this->numero('SELECT MIN(user_id) FROM ip_users') ?: 1),
            'user_type'         => 1,
            'user_name'         => 'Admin',
            'active_company_id' => 1,
        ];
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        foreach ($ref->getProperty('instances')->getValue() as $connection) {
            $connection->close();
        }

        $ref->getProperty('instances')->setValue(null, []);
        $ref->getProperty('factory')->setValue(null, null);
    }

    private function restoreConnections(): void
    {
        config('Database')->tests = $this->originalTests;

        $this->resetConnections();
    }
}
