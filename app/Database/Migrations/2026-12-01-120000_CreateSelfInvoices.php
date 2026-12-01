<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Autofatture e integrazioni (TD16–TD19) sugli acquisti in inversione
 * contabile. Hanno una numerazione propria e i dati copiati dentro: il
 * documento trasmesso non deve cambiare se si corregge l'anagrafica.
 */
class CreateSelfInvoices extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('ip_self_invoices')) {
            return;
        }

        $text = static fn(int $length, bool $null = true): array => ['type' => 'VARCHAR', 'constraint' => $length, 'null' => $null];
        $money = ['type' => 'DECIMAL', 'constraint' => '20,2', 'null' => false, 'default' => 0];

        $this->forge->addField([
            'self_invoice_id'  => ['type' => 'INT', 'auto_increment' => true],
            'company_id'       => ['type' => 'INT', 'null' => false],
            'expense_id'       => ['type' => 'INT', 'null' => false],
            'doc_type'         => $text(4, false),
            'sequence_year'    => ['type' => 'INT', 'null' => false],
            'sequence_number'  => ['type' => 'INT', 'null' => false],
            'doc_date'         => ['type' => 'DATE', 'null' => false],
            'original_number'  => $text(20, false),
            'original_date'    => ['type' => 'DATE', 'null' => false],
            'supplier_name'    => $text(80, false),
            'supplier_vat'     => $text(30),
            'supplier_country' => $text(2, false),
            'supplier_address' => $text(60, false),
            'supplier_zip'     => $text(10),
            'supplier_city'    => $text(60, false),
            'supplier_state'   => $text(2),
            'description'      => $text(1000, false),
            'taxable'          => $money,
            'tax_rate'         => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 22],
            'tax'              => $money,
            'natura'           => $text(4),
            'sent_date'        => ['type' => 'DATE', 'null' => true],
        ]);
        $this->forge->addKey('self_invoice_id', true);
        $this->forge->addUniqueKey(['company_id', 'sequence_year', 'sequence_number'], 'uk_self_invoices_number');
        $this->forge->addUniqueKey('expense_id', 'uk_self_invoices_expense');
        $this->forge->createTable('ip_self_invoices');
    }

    public function down()
    {
        $this->forge->dropTable('ip_self_invoices', true);
    }
}
