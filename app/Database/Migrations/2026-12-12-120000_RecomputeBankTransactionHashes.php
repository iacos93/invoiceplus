<?php

namespace App\Database\Migrations;

use App\Models\BankTransactionModel;
use CodeIgniter\Database\Migration;

/**
 * Riallinea le impronte dei movimenti bancari alla nuova regola: la
 * descrizione conta per le parole che contiene, non per l'ordine.
 *
 * Senza riallineamento un movimento importato prima del cambio avrebbe
 * un'impronta diversa da quella calcolata al reimport, e verrebbe duplicato
 * di nuovo: è esattamente il caso che ha creato le copie dei movimenti
 * importati da due formati dello stesso estratto conto.
 *
 * Le righe che finirebbero sulla stessa impronta di un'altra della stessa
 * azienda restano con quella vecchia: sono doppioni già presenti, e il
 * vincolo (company_id, transaction_hash) non ne ammette due uguali. Non si
 * cancellano qui: la Riconciliazione li mostra e si eliminano da lì. Dopo
 * averli tolti, rifare la migrazione riallinea anche quelle righe.
 */
class RecomputeBankTransactionHashes extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('ip_bank_transactions')) {
            return;
        }

        $rows = $this->db->table('ip_bank_transactions')
            ->select('transaction_id, company_id, bank_account_id, transaction_date, transaction_amount, transaction_description, transaction_hash')
            ->orderBy('transaction_id', 'ASC')
            ->get()->getResultArray();

        $model   = new BankTransactionModel();
        $seen    = [];
        $skipped = [];

        foreach ($rows as $row) {
            $id      = (int) $row['transaction_id'];
            $company = $row['company_id'] === null ? null : (int) $row['company_id'];
            $newHash = $model->hashFor(
                (string) $row['transaction_date'],
                (float) $row['transaction_amount'],
                (string) $row['transaction_description'],
                $row['bank_account_id'] !== null ? (int) $row['bank_account_id'] : null
            );

            $key = ($company ?? 'NULL') . '|' . $newHash;

            // Due movimenti con la stessa nuova impronta sono doppioni già
            // presenti. Si lascia la riga con l'impronta vecchia invece di
            // farla collidere con l'altra; il perché finisce nel log.
            if (isset($seen[$key]) || $this->hashInUse($newHash, $company, $id)) {
                $skipped[] = $id;
                continue;
            }

            $seen[$key] = $id;

            if ($row['transaction_hash'] !== $newHash) {
                $this->db->table('ip_bank_transactions')
                    ->where('transaction_id', $id)
                    ->update(['transaction_hash' => $newHash]);
            }
        }

        if ($skipped !== []) {
            log_message('warning', 'Impronte bancarie non riallineate perché doppioni di un movimento già presente: {ids}.', [
                'ids' => implode(', ', $skipped),
            ]);
        }
    }

    public function down(): void
    {
        // Le impronte non tornano indietro: quella vecchia non riconosceva
        // la stessa causale scritta con le parole in ordine diverso.
    }

    private function hashInUse(string $hash, ?int $companyId, int $exceptId): bool
    {
        $builder = $this->db->table('ip_bank_transactions')
            ->where('transaction_hash', $hash)
            ->where('transaction_id !=', $exceptId)
            ->where('company_id', $companyId);

        return $builder->countAllResults() > 0;
    }
}
