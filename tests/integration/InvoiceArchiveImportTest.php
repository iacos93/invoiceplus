<?php

use App\Libraries\FatturaXmlStore;
use App\Libraries\Sdi\SdiPayloadGuard;
use App\Models\SettingModel;
use App\Services\InvoiceArchiveImporter;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Un archivio con la stessa struttura dell'esportazione di Fatture in Cloud
 * (cartelle per tipo e mese, PDF, fogli di calcolo, uno ZIP di allegati, le
 * fatture "non inviate"), ma con dati inventati: entra con un solo
 * caricamento, emesse fra le fatture e ricevute fra le spese, e ricaricarlo
 * non crea doppioni.
 *
 * Prima l'archivio non passava affatto: centinaia di voci contro le 50
 * ammesse per un pacchetto SdI, e due pagine diverse per emesse e ricevute.
 *
 * @internal
 */
final class InvoiceArchiveImportTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';

    private const AZIENDA = '01234567897';

    private const FORNITORE = '09876543217';

    private ?BaseConnection $testDb = null;

    private ?int $azienda = null;

    private string $zip = '';

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var array<string, int> */
    private array $ultimi = [];

    /** @var list<array<string, mixed>> */
    private array $serie = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config                    = config('Database');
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

        foreach ([
            'ip_invoices' => 'invoice_id', 'ip_clients' => 'client_id', 'ip_expenses' => 'expense_id',
            'ip_suppliers' => 'supplier_id', 'ip_tax_rates' => 'tax_rate_id',
        ] as $tabella => $chiave) {
            $this->ultimi[$tabella] = (int) ($this->testDb->query("SELECT MAX({$chiave}) AS m FROM {$tabella}")->getRow()->m ?? 0);
        }

        $this->serie = $this->testDb->query('SELECT invoice_group_id, invoice_group_next_id FROM ip_invoice_groups')->getResultArray();

        // Un'azienda nuova con la partita IVA fittizia del cedente: i
        // documenti del test non toccano quelli dell'azienda 1.
        $riga = (array) $this->testDb->table('ip_companies')->where('company_id', 1)->get()->getRowArray();
        unset($riga['company_id']);
        $this->testDb->table('ip_companies')->insert(['company_vat_id' => self::AZIENDA, 'company_tax_code' => self::AZIENDA] + $riga);
        $this->azienda = (int) $this->testDb->insertID();

        $_SESSION = [
            'user_id'           => (int) ($this->testDb->query('SELECT MIN(user_id) AS m FROM ip_users')->getRow()->m ?? 1),
            'user_type'         => 1,
            'active_company_id' => $this->azienda,
        ];
    }

    protected function tearDown(): void
    {
        if ($this->zip !== '') {
            @unlink($this->zip);
        }

        if ($this->testDb !== null) {
            $this->pulisci();
            $this->restoreConnections();
        }

        parent::tearDown();
    }

    public function testArchivioDiFattureInCloudEntraConUnClicESenzaDoppioni(): void
    {
        $path = $this->archivio();

        $primo = (new InvoiceArchiveImporter())->importFromPath($path, 'Fatture in Cloud.zip');

        $this->assertSame([], $primo['failed'], implode("\n", $primo['failed']));
        $this->assertSame([], $primo['rejected'], implode("\n", $primo['rejected']));
        $this->assertSame(['imported' => 2, 'skipped' => 0, 'created' => 1], $primo['sales'], 'Fattura e nota di credito emesse');
        $this->assertSame(['imported' => 2, 'skipped' => 0, 'created' => 2], $primo['purchases'], 'Acquisto e autofattura TD17');
        $this->assertSame(['IT01234567897_9.xml'], $primo['not_sent'], 'La fattura mai trasmessa resta fuori');
        $this->assertGreaterThan(SdiPayloadGuard::MAX_ZIP_ENTRIES, $primo['ignored'], 'PDF e fogli di calcolo non sono errori');

        $fatture = $this->testDb->table('ip_invoices')->where('company_id', $this->azienda)->orderBy('invoice_number')->get()->getResultArray();
        $this->assertSame(['TD01', 'TD04'], array_column($fatture, 'invoice_doc_type'));

        $spese = $this->testDb->table('ip_expenses')->where('company_id', $this->azienda)->countAllResults();
        $this->assertSame(2, $spese);

        $secondo = (new InvoiceArchiveImporter())->importFromPath($path, 'Fatture in Cloud.zip');

        $this->assertSame(['imported' => 0, 'skipped' => 2, 'created' => 0], $secondo['sales']);
        $this->assertSame(['imported' => 0, 'skipped' => 2, 'created' => 0], $secondo['purchases']);
        $this->assertSame([], array_merge($secondo['failed'], $secondo['rejected']));
        $this->assertSame(2, $this->testDb->table('ip_expenses')->where('company_id', $this->azienda)->countAllResults());
    }

    private function archivio(): string
    {
        $base = 'Fatture in Cloud/';
        $voci = [
            $base . 'fatture elettroniche inviate/04_aprile/Principale/IT01234567897_0001a.xml'
                => $this->fattura(self::AZIENDA, 'Cedente Prova Srl', '05556667771', 'Cliente Prova Srl', 'TD01', '1', '2026-04-10'),
            $base . 'note di credito elettroniche inviate/04_aprile/IT01234567897_0002b.xml'
                => $this->fattura(self::AZIENDA, 'Cedente Prova Srl', '05556667771', 'Cliente Prova Srl', 'TD04', '1', '2026-04-20'),
            $base . 'fatture elettroniche non inviate/12_dicembre/IT01234567897_9.xml'
                => $this->fattura(self::AZIENDA, 'Cedente Prova Srl', '05556667771', 'Cliente Prova Srl', 'TD01', '9/temp', '2026-12-31'),
            $base . 'acquisti elettronici/03_marzo/2026-03-10_TD01_A-1_Fornit.xml'
                => $this->fattura(self::FORNITORE, 'Fornitore Prova Spa', self::AZIENDA, 'Cedente Prova Srl', 'TD01', 'A-1', '2026-03-10'),
            $base . 'autofatture elettroniche inviate/03_marzo/IT01234567897_0003c.xml'
                => $this->fattura('DE123456789', 'Lieferant Test GmbH', self::AZIENDA, 'Cedente Prova Srl', 'TD17', '1/AUT', '2026-03-28', 'DE'),
            $base . 'lista clienti.xlsx'                                       => 'PK finto foglio',
            $base . 'preventivi/04_aprile/Principale/allegati/Allegati.zip' => 'PK finto allegato',
        ];

        // Più voci di quante ne ammetta un pacchetto dello SdI: è la
        // situazione normale di un'esportazione con i PDF dentro.
        for ($i = 1; $i <= SdiPayloadGuard::MAX_ZIP_ENTRIES + 10; $i++) {
            $voci[$base . 'fatture/04_aprile/Principale/Fattura_' . $i . '.pdf'] = '%PDF-1.4 finto';
        }

        $this->zip = tempnam(sys_get_temp_dir(), 'fic') . '.zip';
        $zip       = new ZipArchive();
        $zip->open($this->zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($voci as $nome => $contenuto) {
            $zip->addFromString($nome, $contenuto);
        }

        $zip->close();

        return $this->zip;
    }

    private function fattura(string $cedente, string $nomeCedente, string $cliente, string $nomeCliente, string $tipo, string $numero, string $data, string $paese = 'IT'): string
    {
        $parte = static fn (string $piva, string $nome, string $nazione): string => '<DatiAnagrafici><IdFiscaleIVA><IdPaese>' . $nazione
            . '</IdPaese><IdCodice>' . $piva . '</IdCodice></IdFiscaleIVA><Anagrafica><Denominazione>' . $nome
            . '</Denominazione></Anagrafica></DatiAnagrafici><Sede><Indirizzo>Via Prova 1</Indirizzo><CAP>00100</CAP>'
            . '<Comune>Roma</Comune><Nazione>' . $nazione . '</Nazione></Sede>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<p:FatturaElettronica versione="FPR12" xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2">'
            . '<FatturaElettronicaHeader><CedentePrestatore>' . $parte($cedente, $nomeCedente, $paese) . '</CedentePrestatore>'
            . '<CessionarioCommittente>' . $parte($cliente, $nomeCliente, 'IT') . '</CessionarioCommittente></FatturaElettronicaHeader>'
            . '<FatturaElettronicaBody><DatiGenerali><DatiGeneraliDocumento><TipoDocumento>' . $tipo . '</TipoDocumento>'
            . '<Divisa>EUR</Divisa><Data>' . $data . '</Data><Numero>' . $numero . '</Numero>'
            . '<ImportoTotaleDocumento>122.00</ImportoTotaleDocumento></DatiGeneraliDocumento></DatiGenerali>'
            . '<DatiBeniServizi><DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>Servizio di prova</Descrizione>'
            . '<Quantita>1.00</Quantita><PrezzoUnitario>100.00</PrezzoUnitario><PrezzoTotale>100.00</PrezzoTotale>'
            . '<AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee><DatiRiepilogo><AliquotaIVA>22.00</AliquotaIVA>'
            . '<ImponibileImporto>100.00</ImponibileImporto><Imposta>22.00</Imposta></DatiRiepilogo></DatiBeniServizi>'
            . '</FatturaElettronicaBody></p:FatturaElettronica>';
    }

    private function pulisci(): void
    {
        $db     = $this->testDb;
        $ultimo = $this->ultimi['ip_invoices'];

        foreach (['items', 'amounts', 'tax_rates', 'custom'] as $figlia) {
            $db->table("ip_invoice_{$figlia}")->where('invoice_id >', $ultimo)->delete();
        }

        $db->table('ip_sdi_transmissions')->where('invoice_id >', $ultimo)->delete();
        $db->table('ip_invoices')->where('invoice_id >', $ultimo)->delete();

        $spese = array_column($db->table('ip_expenses')->select('expense_id')->where('expense_id >', $this->ultimi['ip_expenses'])->get()->getResultArray(), 'expense_id');
        foreach ($spese as $id) {
            @unlink((new FatturaXmlStore())->pathFor((int) $id));
        }

        $db->table('ip_expense_payments')->where('expense_id >', $this->ultimi['ip_expenses'])->delete();
        // L'autofattura collegata all'acquisto TD17 importato: senza, la riga
        // resterebbe orfana a puntare a spese cancellate.
        $db->table('ip_self_invoices')->where('expense_id >', $this->ultimi['ip_expenses'])->delete();
        $db->table('ip_expenses')->where('expense_id >', $this->ultimi['ip_expenses'])->delete();
        $db->table('ip_suppliers')->where('supplier_id >', $this->ultimi['ip_suppliers'])->delete();
        $db->table('ip_user_clients')->where('client_id >', $this->ultimi['ip_clients'])->delete();
        $db->table('ip_clients')->where('client_id >', $this->ultimi['ip_clients'])->delete();
        $db->table('ip_tax_rates')->where('tax_rate_id >', $this->ultimi['ip_tax_rates'])->delete();

        if ($this->azienda !== null) {
            $db->table('ip_companies')->where('company_id', $this->azienda)->delete();
        }

        foreach ($this->serie as $serie) {
            $db->table('ip_invoice_groups')->where('invoice_group_id', $serie['invoice_group_id'])
                ->update(['invoice_group_next_id' => $serie['invoice_group_next_id']]);
        }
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

