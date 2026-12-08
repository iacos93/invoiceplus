<?php

namespace App\Services;

use App\Models\ExpenseCategoryModel;
use App\Models\ExpenseModel;
use App\Models\SupplierModel;

/**
 * Categoria di una spesa che arriva senza una scelta esplicita.
 *
 * Ordine: la scelta di chi registra (form, import con categoria, regola
 * bancaria) vince sempre; poi la categoria abituale scritta nella scheda del
 * fornitore; poi l'ultima categoria usata per lo stesso fornitore, che copre
 * i fornitori mai configurati; per ultima la predefinita del canale (quella
 * delle fatture ricevute dallo SdI). Una categoria cancellata nel frattempo
 * non vale: l'inserimento della spesa fallirebbe sul vincolo.
 *
 * pick() è la regola pura; resolve() legge fornitore e storico dentro il
 * perimetro dell'azienda attiva.
 */
final class SupplierExpenseCategory
{
    /**
     * @return array{id: ?int, auto: bool} auto è vero quando la categoria
     *         non l'ha scelta una persona
     */
    public static function pick(?int $explicit, ?int $supplierDefault, ?int $lastUsed, ?int $fallback): array
    {
        if ($explicit !== null && $explicit > 0) {
            return ['id' => $explicit, 'auto' => false];
        }

        foreach ([$supplierDefault, $lastUsed, $fallback] as $candidate) {
            if ($candidate !== null && $candidate > 0) {
                return ['id' => $candidate, 'auto' => true];
            }
        }

        return ['id' => null, 'auto' => false];
    }

    /**
     * @return array{id: ?int, auto: bool}
     */
    public function resolve(?int $explicit, ?int $supplierId, ?int $fallback = null): array
    {
        $exists = static function (?int $id): ?int {
            return $id !== null && $id > 0 && (new ExpenseCategoryModel())->find($id) !== null ? $id : null;
        };

        if (($explicit = $exists($explicit)) !== null) {
            return ['id' => $explicit, 'auto' => false];
        }

        $default = null;
        $last    = null;

        if ($supplierId !== null && $supplierId > 0) {
            $supplier = (new SupplierModel())->findScoped($supplierId);
            $default  = $exists(isset($supplier['supplier_expense_category_id']) ? (int) $supplier['supplier_expense_category_id'] : null);

            if ($default === null && $supplier !== null) {
                $last = $exists($this->lastUsed($supplierId));
            }
        }

        return self::pick(null, $default, $last, $exists($fallback));
    }

    private function lastUsed(int $supplierId): ?int
    {
        $row = (new ExpenseModel())->scopeToCompany()
            ->select('expense_category_id')
            ->where('supplier_id', $supplierId)
            ->where('expense_category_id IS NOT NULL', null, false)
            ->orderBy('expense_date', 'DESC')
            ->orderBy('expense_id', 'DESC')
            ->first();

        return $row === null ? null : (int) $row['expense_category_id'];
    }
}
