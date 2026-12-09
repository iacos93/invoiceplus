<?php

namespace App\Services;

use App\Libraries\FatturaXml;
use App\Libraries\FatturaXmlStore;
use App\Models\SupplierProductLinkModel;

/**
 * Riallinea «righe da caricare» sulle spese già registrate.
 *
 * Il conteggio sta sulla spesa (expense_stock_pending) e lo scrive chi la
 * salva: quando cambia che cosa è merce, le spese di prima restano segnate per
 * righe che oggi non lo sono più (i riferimenti a DDT e ordini, il riempitivo
 * «-», le righe a importo zero) e continuano a chiedere un prodotto. Qui il
 * conto si rifà con le regole di adesso, dalle righe dell'XML in archivio.
 *
 * Non passa da active_company_id(): lo chiama la migrazione, dove non c'è
 * nessuna azienda in sessione, e l'azienda di ogni spesa arriva dalla riga.
 */
class StockPendingSync
{
    private FatturaXmlStore $store;
    private FatturaXml $xml;
    private SupplierProductLinkModel $links;
    private PurchaseStockLoader $loader;

    public function __construct()
    {
        $this->store  = new FatturaXmlStore();
        $this->xml    = new FatturaXml();
        $this->links  = new SupplierProductLinkModel();
        $this->loader = new PurchaseStockLoader();
    }

    /**
     * @return array{checked: int, changed: int, no_xml: int}
     */
    public function run(): array
    {
        $rows = db_connect()->table('ip_expenses')
            ->select('expense_id, company_id, supplier_id, expense_stock_pending')
            ->where('expense_stock_pending >', 0)
            ->orderBy('expense_id', 'ASC')
            ->get()->getResultArray();

        $stats = ['checked' => 0, 'changed' => 0, 'no_xml' => 0];

        foreach ($rows as $expense) {
            $stats['checked']++;
            $pending = $this->pendingFor($expense);

            // Una spesa senza XML in archivio (scritta a mano) non ha righe da
            // ricontare: il suo conteggio resta quello che era.
            if ($pending === null) {
                $stats['no_xml']++;

                continue;
            }

            if ($pending === (int) $expense['expense_stock_pending']) {
                continue;
            }

            db_connect()->table('ip_expenses')
                ->where('expense_id', (int) $expense['expense_id'])
                ->update(['expense_stock_pending' => $pending]);

            $stats['changed']++;
        }

        return $stats;
    }

    /**
     * Righe ancora da abbinare secondo le regole di oggi, o null se la spesa
     * non ha un XML in archivio.
     *
     * @param array<string, mixed> $expense
     */
    public function pendingFor(array $expense): ?int
    {
        $expenseId = (int) ($expense['expense_id'] ?? 0);
        $companyId = (int) ($expense['company_id'] ?? 0);
        $xml       = $this->store->get($expenseId);

        if ($xml === null) {
            return null;
        }

        $lines = $this->xml->parseIssued($xml)['lines'] ?? [];
        $plan  = StockReceiving::plan(
            $lines,
            $this->links->forSupplier((int) ($expense['supplier_id'] ?? 0), $companyId),
            $this->loader->loadedLines($expenseId, $companyId)
        );

        return StockReceiving::pending($plan);
    }
}
