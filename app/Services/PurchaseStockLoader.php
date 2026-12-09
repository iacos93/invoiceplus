<?php

namespace App\Services;

use App\Models\StockMovementModel;
use App\Models\SupplierProductLinkModel;

/**
 * Scrive i carichi decisi da StockReceiving: dall'importatore (in automatico,
 * solo righe già collegate) e dalla pagina «Carica a magazzino».
 */
class PurchaseStockLoader
{
    private StockMovementModel $movements;
    private SupplierProductLinkModel $links;

    public function __construct()
    {
        $this->movements = new StockMovementModel();
        $this->links     = new SupplierProductLinkModel();
    }

    /**
     * @param int|null $companyId azienda esplicita: il riallineamento dei
     *                            conteggi gira da riga di comando, senza sessione
     *
     * @return list<int> indici delle righe della spesa già caricate
     */
    public function loadedLines(int $expenseId, ?int $companyId = null): array
    {
        $rows = $this->movements->scopeToCompany($companyId)
            ->select('expense_line')
            ->where('expense_id', $expenseId)
            ->where('expense_line IS NOT NULL')
            ->findAll();

        return array_map(static fn(array $r): int => (int) $r['expense_line'], $rows);
    }

    /**
     * Carica le righe già collegate a un prodotto e non ancora caricate.
     * Tutte o nessuna; torna quante.
     *
     * @param array<string, mixed>       $expense
     * @param list<array<string, mixed>> $lines
     */
    public function autoLoad(array $expense, array $lines): int
    {
        $supplierId = (int) ($expense['supplier_id'] ?? 0);
        $links      = $this->links->forSupplier($supplierId);

        if ($links === [] || $lines === []) {
            return 0;
        }

        $rows = array_values(array_filter(
            StockReceiving::plan($lines, $links, $this->loadedLines((int) $expense['expense_id'])),
            static fn(array $r): bool => $r['status'] === StockReceiving::STATUS_LINKED
        ));

        if ($rows === []) {
            return 0;
        }

        $db = db_connect();
        $db->transBegin();

        try {
            foreach ($rows as $row) {
                $this->insertLoad($expense, (int) $row['product_id'], $row['load'], substr((string) $expense['expense_date'], 0, 10), $row['index']);
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('carico rifiutato dal database');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return count($rows);
    }

    /**
     * Una nota di credito del fornitore (TD04, TD08: importo registrato in
     * negativo dall'importatore) restituisce merce: le sue righe escono dal
     * magazzino invece di entrare.
     *
     * @param array<string, mixed> $expense
     */
    public static function isCreditNote(array $expense): bool
    {
        return (float) ($expense['expense_total'] ?? 0) < 0 || (float) ($expense['expense_amount'] ?? 0) < 0;
    }

    /**
     * Un movimento dalla spesa: carico per una fattura, scarico per una nota
     * di credito. Lancia se la scrittura viene rifiutata.
     */
    public function insertLoad(array $expense, int $productId, float $quantity, string $date, ?int $line): void
    {
        $credit = self::isCreditNote($expense);
        $ok     = $this->movements->insert([
            'company_id'    => (int) $expense['company_id'],
            'product_id'    => $productId,
            'movement_date' => $date,
            'movement_type' => $credit ? StockService::UNLOAD : StockService::LOAD,
            'quantity'      => number_format($credit ? -abs($quantity) : abs($quantity), 4, '.', ''),
            'movement_note' => mb_substr(trim(($credit ? 'Reso: ' : '') . $expense['supplier_name'] . ' ' . $expense['expense_number']), 0, 190),
            'expense_id'    => (int) $expense['expense_id'],
            'expense_line'  => $line,
        ]);

        if (!$ok) {
            throw new \RuntimeException('carico non salvato');
        }
    }

    /**
     * Carica le righe riconosciute e annota quante restano da abbinare: è il
     * giro dell'import. Torna le righe caricate.
     *
     * @param array<string, mixed>       $expense
     * @param list<array<string, mixed>> $lines
     */
    public function process(array $expense, array $lines): int
    {
        $loaded = $this->autoLoad($expense, $lines);
        $this->refreshPending($expense, $lines);

        return $loaded;
    }

    /**
     * Ricalcola le righe ancora da abbinare della spesa (null senza righe):
     * l'elenco spese e il magazzino le segnalano.
     *
     * @param array<string, mixed>       $expense
     * @param list<array<string, mixed>> $lines
     */
    public function refreshPending(array $expense, array $lines): void
    {
        $id      = (int) $expense['expense_id'];
        $plan    = StockReceiving::plan($lines, $this->links->forSupplier((int) ($expense['supplier_id'] ?? 0)), $this->loadedLines($id));
        $pending = $lines === [] ? null : StockReceiving::pending($plan);

        if (!(new \App\Models\ExpenseModel())->skipValidation(true)->update($id, ['expense_stock_pending' => $pending])) {
            throw new \RuntimeException('righe da caricare non annotate');
        }
    }

    /**
     * «Non caricare» sull'intera fattura: ricorda come ignorate le righe ancora
     * da abbinare e ricalcola il conteggio. Torna le righe segnate. Senza
     * fornitore l'abbinamento non si può ricordare e il conteggio tornerebbe
     * uguale: si azzera direttamente. Da chiamare in una transazione.
     *
     * @param array<string, mixed>       $expense
     * @param list<array<string, mixed>> $lines
     */
    public function dismissUnknown(array $expense, array $lines): int
    {
        $plan  = StockReceiving::plan($lines, $this->links->forSupplier((int) ($expense['supplier_id'] ?? 0)), $this->loadedLines((int) $expense['expense_id']));
        $count = 0;

        foreach ($plan as $row) {
            if ($row['status'] === StockReceiving::STATUS_UNKNOWN) {
                $this->remember($expense, $row['key'], 0);
                $count++;
            }
        }

        $this->refreshPending($expense, $lines);
        $this->refreshSupplierPending($expense);

        if ((int) ($expense['supplier_id'] ?? 0) === 0
            && !(new \App\Models\ExpenseModel())->skipValidation(true)->update((int) $expense['expense_id'], ['expense_stock_pending' => null])) {
            throw new \RuntimeException('righe da caricare non annotate');
        }

        return $count;
    }

    /**
     * Ricalcola le altre fatture dello stesso fornitore ancora segnate da
     * abbinare. Un collegamento scritto su una fattura vale anche per le altre,
     * ma il loro conteggio sta sulla propria riga e non si aggiornava: l'elenco
     * restava con fatture già scartate, e «Non caricare» non trovava più nulla
     * da scartare. Le fatture senza XML in archivio restano come sono.
     *
     * @param array<string, mixed> $expense la spesa appena salvata: già ricalcolata dal chiamante
     */
    public function refreshSupplierPending(array $expense): void
    {
        $supplierId = (int) ($expense['supplier_id'] ?? 0);

        if ($supplierId <= 0) {
            return;
        }

        $altre = db_connect()->table('ip_expenses')
            ->select('expense_id, supplier_id')
            ->where('supplier_id', $supplierId)
            ->where('company_id', $expense['company_id'] ?? null)
            ->where('expense_stock_pending >', 0)
            ->where('expense_id !=', (int) $expense['expense_id'])
            ->get()->getResultArray();

        $store = new \App\Libraries\FatturaXmlStore();
        $xml   = new \App\Libraries\FatturaXml();

        foreach ($altre as $altra) {
            $contenuto = $store->get((int) $altra['expense_id']);
            $righe     = $contenuto === null ? [] : ($xml->parseIssued($contenuto)['lines'] ?? []);

            if ($righe !== []) {
                $this->refreshPending($altra, $righe);
            }
        }
    }

    public function remember(array $expense, string $key, int $productId, float $factor = 1.0): void
    {
        $supplierId = (int) ($expense['supplier_id'] ?? 0);

        if ($supplierId > 0 && $key !== ''
            && !$this->links->remember((int) $expense['company_id'], $supplierId, $key, $productId, $factor)) {
            throw new \RuntimeException('collegamento non salvato');
        }
    }
}
