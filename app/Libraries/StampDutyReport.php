<?php

namespace App\Libraries;

use App\Models\F24Model;
use App\Models\ItemModel;
use App\Models\UserCustomModel;
use App\Services\StampDutyService;

/**
 * Legge fatture e deleghe dell'azienda attiva e le passa a StampDutyService.
 */
class StampDutyReport
{
    /**
     * @param int|null $companyId l'azienda da leggere; null = quella attiva.
     *     Serve ai cron, che girano senza sessione: sommare più soggetti in un
     *     unico bollo darebbe una delega che nessuno deve versare.
     *
     * @return array<int, array<string, mixed>> i quattro trimestri, ognuno con
     *     la delega già registrata ('f24', null se manca)
     */
    public function forYear(int $year, ?int $companyId = null): array
    {
        $companyId ??= active_company_id();
        $builder = db_connect()->table('ip_invoices')
            ->select('ip_invoices.*, ip_invoice_amounts.invoice_total')
            ->join('ip_invoice_amounts', 'ip_invoice_amounts.invoice_id = ip_invoices.invoice_id', 'left')
            ->where('ip_invoices.invoice_status_id !=', 1)
            ->where('ip_invoices.invoice_date_created >=', $year . '-01-01')
            ->where('ip_invoices.invoice_date_created <=', $year . '-12-31');

        if ($companyId) {
            $builder->where('ip_invoices.company_id', $companyId);
        }

        $invoices = $builder->get()->getResultArray();
        $items    = (new ItemModel())->getByInvoices(array_column($invoices, 'invoice_id'));
        $quarters = [];

        foreach ($invoices as $invoice) {
            $due = StampDutyService::dueOn(
                $invoice,
                $items[(int) $invoice['invoice_id']] ?? [],
                $this->zeroRateNatura((int) $invoice['user_id'])
            );

            if ($due <= 0) {
                continue;
            }

            $quarter = intdiv((int) substr((string) $invoice['invoice_date_created'], 5, 2) - 1, 3) + 1;

            $quarters[$quarter] ??= ['count' => 0, 'amount' => 0.0];
            $quarters[$quarter]['count']++;
            $quarters[$quarter]['amount'] += $due;
        }

        $schedule = StampDutyService::schedule($year, $quarters);
        $f24      = (new F24Model())->scopeToCompany($companyId)
            ->whereIn('f24_period', array_column($schedule, 'period'))
            ->findAll();
        $byPeriod = array_column($f24, null, 'f24_period');

        foreach ($schedule as &$row) {
            $row['f24'] = $byPeriod[$row['period']] ?? null;
        }
        unset($row);

        return $schedule;
    }

    /** @var array<int, string|null> */
    private array $natura = [];

    /**
     * Natura globale delle righe a 0%: è un campo personalizzato dell'utente
     * indicato da .env, letto come lo legge FatturaPaXmlService.
     */
    private function zeroRateNatura(int $userId): ?string
    {
        if (array_key_exists($userId, $this->natura)) {
            return $this->natura[$userId];
        }

        $fieldId = env('IT_UTENTE_NATURA_IVA0_ID');
        $row     = $fieldId
            ? (new UserCustomModel())->where('user_id', $userId)->where('user_custom_fieldid', $fieldId)->first()
            : null;

        return $this->natura[$userId] = ($row['user_custom_fieldvalue'] ?? '') ?: null;
    }
}
