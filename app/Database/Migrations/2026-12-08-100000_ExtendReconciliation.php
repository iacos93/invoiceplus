<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Riconciliazione: un movimento su più documenti, movimenti senza documento,
 * abbinamento automatico.
 *
 *   - ip_bank_transaction_links  cosa ha fatto ogni abbinamento: documento,
 *                                importo registrato e, per le fatture, il
 *                                pagamento creato. Prima un movimento poteva
 *                                puntare a un solo documento (invoice_id o
 *                                expense_id) e l'annullamento doveva
 *                                ritrovare il pagamento per data, importo e
 *                                nota: con più fatture per bonifico quella
 *                                ricerca non regge più.
 *   - ip_bank_rules              regole per i movimenti che non sono documenti
 *                                (commissioni, F24, stipendi): una parola
 *                                della causale e un verso danno un'etichetta.
 *   - ip_bank_transactions       etichetta e regola applicata, e il segno
 *                                dell'abbinamento automatico, che va mostrato:
 *                                chi controlla deve sapere cosa non ha
 *                                confermato lui.
 *
 * invoice_id ed expense_id restano: indicano il primo documento, e chi li
 * legge (saldo dei conti, report) continua a funzionare. Gli abbinamenti già
 * fatti diventano collegamenti senza pagamento noto, e il loro annullamento
 * ripiega sulla ricerca di prima.
 */
class ExtendReconciliation extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ip_bank_transaction_links')) {
            $this->forge->addField([
                'link_id'        => ['type' => 'INT', 'auto_increment' => true],
                'transaction_id' => ['type' => 'INT', 'null' => false],
                // 'invoice' o 'expense'.
                'link_type'      => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
                'document_id'    => ['type' => 'INT', 'null' => false],
                // Importo registrato sul documento, nel verso del documento.
                'link_amount'    => ['type' => 'DECIMAL', 'constraint' => '20,2', 'null' => false, 'default' => 0],
                'payment_id'     => ['type' => 'INT', 'null' => true],
            ]);
            $this->forge->addKey('link_id', true);
            $this->forge->addKey('transaction_id', false, false, 'ip_bank_transaction_links_idx_transaction');
            $this->forge->createTable('ip_bank_transaction_links');

            $this->backfillLinks();
        }

        if (! $this->db->tableExists('ip_bank_rules')) {
            $this->forge->addField([
                'rule_id'        => ['type' => 'INT', 'auto_increment' => true],
                'company_id'     => ['type' => 'INT', 'null' => true],
                'rule_pattern'   => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
                // 'in', 'out' o 'any'.
                'rule_direction' => ['type' => 'VARCHAR', 'constraint' => 3, 'null' => false, 'default' => 'any'],
                'rule_label'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            ]);
            $this->forge->addKey('rule_id', true);
            $this->forge->addKey('company_id', false, false, 'ip_bank_rules_idx_company');
            $this->forge->createTable('ip_bank_rules');
        }

        if ($this->db->tableExists('ip_bank_transactions')) {
            $columns = [
                'transaction_label' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'rule_id'           => ['type' => 'INT', 'null' => true],
                'is_auto_matched'   => ['type' => 'BOOLEAN', 'null' => false, 'default' => false],
            ];

            foreach ($columns as $name => $definition) {
                if (! $this->db->fieldExists($name, 'ip_bank_transactions')) {
                    $this->forge->addColumn('ip_bank_transactions', [$name => $definition]);
                }
            }
        }
    }

    /**
     * Gli abbinamenti esistenti diventano collegamenti con l'importo intero
     * del movimento, com'erano registrati. payment_id resta vuoto: il
     * pagamento non era stato annotato, e indovinarlo qui rischierebbe di
     * legare un incasso inserito a mano.
     */
    private function backfillLinks(): void
    {
        if (! $this->db->tableExists('ip_bank_transactions')) {
            return;
        }

        $rows = $this->db->table('ip_bank_transactions')
            ->select('transaction_id, transaction_amount, invoice_id, expense_id')
            ->groupStart()
                ->where('invoice_id IS NOT NULL', null, false)
                ->orWhere('expense_id IS NOT NULL', null, false)
            ->groupEnd()
            ->get()->getResultArray();

        foreach ($rows as $row) {
            $type = ! empty($row['invoice_id']) ? 'invoice' : 'expense';

            $this->db->table('ip_bank_transaction_links')->insert([
                'transaction_id' => (int) $row['transaction_id'],
                'link_type'      => $type,
                'document_id'    => (int) ($type === 'invoice' ? $row['invoice_id'] : $row['expense_id']),
                'link_amount'    => abs((float) $row['transaction_amount']),
                'payment_id'     => null,
            ]);
        }
    }

    public function down()
    {
        foreach (['transaction_label', 'rule_id', 'is_auto_matched'] as $name) {
            if ($this->db->tableExists('ip_bank_transactions') && $this->db->fieldExists($name, 'ip_bank_transactions')) {
                $this->forge->dropColumn('ip_bank_transactions', $name);
            }
        }

        $this->forge->dropTable('ip_bank_rules', true);
        $this->forge->dropTable('ip_bank_transaction_links', true);
    }
}
