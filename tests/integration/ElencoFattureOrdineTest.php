<?php

use App\Models\InvoiceModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * L'elenco delle fatture si ordina per anno e poi per numero, non per data.
 *
 * Con l'ordine per data le fatture importate da Fatture in Cloud (molte con
 * la stessa data) comparivano in un ordine che l'utente non riconosce. Il
 * numero è testo: 9 deve venire prima di 10, come lo mostrano i documenti.
 *
 * Il test crea le sue fatture in un anno che la copia non ha (2031) e le
 * cancella alla fine, così non dipende dai dati presenti. Se la copia del
 * database non c'è, il test si salta.
 *
 * @internal
 */
final class ElencoFattureOrdineTest extends CIUnitTestCase
{
    private const DB_COPY = 'invoiceplane_posttest';
    private const ANNO    = 2031;

    /** @var array<string, mixed> */
    private array $originalTests = [];

    /** @var list<int> */
    private array $creati = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('Database');

        $this->originalTests       = $config->tests;
        $config->tests             = $config->default;
        $config->tests['database'] = getenv('IP_PDF_TEST_DB') ?: self::DB_COPY;

        $this->resetConnections();

        try {
            \Config\Database::connect()->query('SELECT 1 FROM ip_invoices LIMIT 1');
        } catch (\Throwable $e) {
            $this->restoreConnections();

            $this->markTestSkipped('Copia del database non disponibile');
        }

        $_SESSION['active_company_id'] = 1;
    }

    protected function tearDown(): void
    {
        if ($this->creati !== []) {
            db_connect()->table('ip_invoices')->whereIn('invoice_id', $this->creati)->delete();
        }

        $this->restoreConnections();

        parent::tearDown();
    }

    public function testNumeriNumericiSiOrdinanoComeNumeriNonComeTesto(): void
    {
        // Stessa data per tutte: l'ordine per data non deciderebbe nulla.
        $this->creaFattura('2', '2031-03-01');
        $this->creaFattura('10', '2031-03-01');
        $this->creaFattura('9', '2031-03-01');

        $numeri = $this->numeriDelloAnno();

        $this->assertSame(['10', '9', '2'], $numeri);
    }

    public function testAnniPiuRecentiPrimaPoiNumeroDecrescente(): void
    {
        // Il 100 del 2031 è più vecchio per data del 2 del 2031, ma nello
        // stesso anno vince il numero; l'anno più recente sta in cima.
        $this->creaFattura('100', '2031-01-05');
        $this->creaFattura('2', '2031-12-20');
        $this->creaFattura('7', '2031-06-10');

        $this->assertSame(['100', '7', '2'], $this->numeriDelloAnno());
    }

    public function testUnaColonnaSceltaOrdinaNelVersoRichiesto(): void
    {
        $this->creaFattura('2', '2031-01-10');
        $this->creaFattura('10', '2031-03-01');
        $this->creaFattura('9', '2031-02-20');

        // Per data crescente: la più vecchia è la n. 2, poi la 9, poi la 10.
        $this->assertSame(['2', '9', '10'], $this->numeriOrdinati('date', 'asc'));
        // Per numero crescente: 2, 9, 10 (non 10, 2, 9 come da testo).
        $this->assertSame(['2', '9', '10'], $this->numeriOrdinati('number', 'asc'));
        $this->assertSame(['10', '9', '2'], $this->numeriOrdinati('number', 'desc'));
    }

    public function testUnaColonnaNonAmmessaTornaAlDefault(): void
    {
        $this->creaFattura('2', '2031-01-10');
        $this->creaFattura('10', '2031-03-01');
        $this->creaFattura('9', '2031-02-20');

        // Il verso chiesto vale anche sul default: con 'desc' è l'ordine di sempre.
        $this->assertSame(['10', '9', '2'], $this->numeriOrdinati('colonna_inesistente', 'desc'));
    }

    public function testLeNoteDiCreditoStannoDopoLeFattureDellAnno(): void
    {
        // «NC1» confrontato come testo verrebbe prima di ogni numero in
        // decrescente: le note di credito vanno in coda, in ogni verso.
        $this->creaFattura('NC1', '2031-05-01', 'TD04');
        $this->creaFattura('2', '2031-01-10');
        $this->creaFattura('10', '2031-03-01');

        $this->assertSame(['10', '2', 'NC1'], $this->numeriOrdinati('number', 'desc'));
        $this->assertSame(['2', '10', 'NC1'], $this->numeriOrdinati('number', 'asc'));
    }

    /** @return list<string> */
    private function numeriOrdinati(string $sort, string $dir): array
    {
        $righe = (new InvoiceModel())->getAllWithStatus('all', self::ANNO, 0, '', 0, 1, '', $sort, $dir);

        return array_values(array_map(
            static fn (array $r): string => (string) $r['invoice_number'],
            array_filter($righe, static fn (array $r): bool => str_starts_with((string) $r['invoice_date_created'], (string) self::ANNO))
        ));
    }

    /** @return list<string> */
    private function numeriDelloAnno(): array
    {
        $righe = (new InvoiceModel())->getAllWithStatus('all', self::ANNO);

        return array_values(array_map(
            static fn (array $r): string => (string) $r['invoice_number'],
            array_filter($righe, static fn (array $r): bool => str_starts_with((string) $r['invoice_date_created'], (string) self::ANNO))
        ));
    }

    private function creaFattura(string $numero, string $data, ?string $tipo = null): void
    {
        $db = db_connect();

        $db->table('ip_invoices')->insert([
            'user_id'              => $this->minimo($db, 'ip_users', 'user_id'),
            'company_id'           => 1,
            'client_id'            => $this->minimo($db, 'ip_clients', 'client_id'),
            'invoice_group_id'     => $this->minimo($db, 'ip_invoice_groups', 'invoice_group_id'),
            'invoice_number'       => $numero,
            'invoice_date_created' => $data,
            'invoice_status_id'    => 2,
            'invoice_doc_type'     => $tipo,
        ]);

        $this->creati[] = (int) $db->insertID();
    }

    private function minimo($db, string $tabella, string $colonna): int
    {
        return (int) $db->query("SELECT MIN($colonna) AS id FROM $tabella")->getRow()->id;
    }

    private function resetConnections(): void
    {
        $ref = new ReflectionClass(\CodeIgniter\Database\Config::class);

        // Chiuse prima di dimenticarle, come negli altri test di integrazione:
        // su MariaDB le connessioni rimaste aperte esaurirebbero max_connections.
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
