<?php

namespace Tests\Unit;

use App\Services\CompanyDeletion;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Eliminazione di un'azienda: le serie create insieme a lei non la bloccano.
 *
 * Prima di questo servizio le quattro serie di Companies::seedCompany()
 * contavano come "righe collegate", e nessuna azienda si poteva eliminare,
 * nemmeno appena creata. Il test costruisce lo schema minimo in SQLite in
 * memoria; non copre PostgreSQL né il controller.
 *
 * @internal
 */
final class CompanyDeletionTest extends CIUnitTestCase
{
    private BaseConnection $conn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->conn = \Config\Database::connect([
            'DBDriver'    => 'SQLite3',
            'database'    => ':memory:',
            'DBPrefix'    => '',
            'DBDebug'     => true,
            'foreignKeys' => false,
        ], false);

        $this->conn->initialize();

        $this->conn->query('CREATE TABLE ip_companies (
            company_id INTEGER PRIMARY KEY AUTOINCREMENT, company_name TEXT,
            default_invoice_group INTEGER, draft_invoice_group INTEGER,
            default_quote_group INTEGER, draft_quote_group INTEGER)');
        $this->conn->query('CREATE TABLE ip_invoice_groups (
            invoice_group_id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_group_name TEXT, company_id INTEGER)');
        $this->conn->query('CREATE TABLE ip_invoices (invoice_id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_group_id INTEGER, company_id INTEGER)');
        $this->conn->query('CREATE TABLE ip_clients (client_id INTEGER PRIMARY KEY AUTOINCREMENT, client_name TEXT, company_id INTEGER)');

        $this->conn->table('ip_companies')->insert(['company_name' => 'Azienda Uno Srl']);
        $this->conn->table('ip_companies')->insert(['company_name' => 'Azienda Doppione Srl']);

        // Le quattro serie che seedCompany() crea con ogni nuova azienda.
        foreach (['Fatture', 'Bozze fatture', 'Preventivi', 'Bozze preventivi'] as $nome) {
            $this->conn->table('ip_invoice_groups')->insert(['invoice_group_name' => $nome, 'company_id' => 2]);
        }

        $this->conn->table('ip_companies')->where('company_id', 2)->update([
            'default_invoice_group' => 1, 'draft_invoice_group' => 2, 'default_quote_group' => 3, 'draft_quote_group' => 4,
        ]);
    }

    protected function tearDown(): void
    {
        $this->conn->close();

        parent::tearDown();
    }

    public function testLeSerieCreateConLAziendaNonBloccanoLEliminazione(): void
    {
        $deletion = new CompanyDeletion($this->conn);

        $this->assertSame(0, $deletion->blockers(2)['total']);
        $this->assertTrue($deletion->delete(2));
        $this->assertSame(0, $this->conn->table('ip_companies')->where('company_id', 2)->countAllResults());
        $this->assertSame(0, $this->conn->table('ip_invoice_groups')->countAllResults(), 'Le serie se ne vanno con l\'azienda.');
    }

    public function testUnaSerieUsataDaUnaFatturaBloccaEResta(): void
    {
        $this->conn->table('ip_invoices')->insert(['invoice_group_id' => 1, 'company_id' => 1]);

        $deletion = new CompanyDeletion($this->conn);
        $linked   = $deletion->blockers(2);

        $this->assertSame(['ip_invoice_groups' => 4], $linked['tables']);
        $this->assertSame('serie di numerazione usate: 4', $deletion->describe($linked['tables']));
        $this->assertFalse($deletion->delete(2));
        $this->assertSame(4, $this->conn->table('ip_invoice_groups')->countAllResults());
        $this->assertSame(1, $this->conn->table('ip_companies')->where('company_id', 2)->countAllResults());
    }

    public function testUnaSeriePredefinitaDiUnAltraAziendaBlocca(): void
    {
        $this->conn->table('ip_companies')->where('company_id', 1)->update(['default_invoice_group' => 3]);

        $this->assertSame(4, (new CompanyDeletion($this->conn))->blockers(2)['total']);
    }

    public function testIClientiBloccanoEVengonoNominati(): void
    {
        $this->conn->table('ip_clients')->insert(['client_name' => 'Mario Rossi', 'company_id' => 2]);

        $deletion = new CompanyDeletion($this->conn);
        $linked   = $deletion->blockers(2);

        $this->assertSame(1, $linked['total']);
        $this->assertSame('clienti: 1', $deletion->describe($linked['tables']));
    }
}
