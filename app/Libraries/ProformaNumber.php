<?php

namespace App\Libraries;

/**
 * Serie delle proforma: PF-n/anno per azienda, unica fra preventivi e fatture
 * in bozza. Il numero si assegna la prima volta e poi resta quello.
 */
class ProformaNumber
{
    private const SOURCES = [
        'ip_quotes'   => 'quote',
        'ip_invoices' => 'invoice',
    ];

    /**
     * @param array<string, mixed> $document riga del documento, con company_id
     *
     * @return array{number: string, date: string}
     */
    public static function assign(string $table, array $document): array
    {
        $prefix = self::SOURCES[$table] ?? throw new \InvalidArgumentException('Documento non ammesso');

        if (!empty($document[$prefix . '_proforma_number'])) {
            return [
                'number' => $document[$prefix . '_proforma_number'],
                'date'   => (string) $document[$prefix . '_proforma_date'],
            ];
        }

        $db   = db_connect();
        $year = date('Y');
        $last = 0;

        foreach (self::SOURCES as $source => $column) {
            $rows = $db->table($source)
                ->select($column . '_proforma_number AS number')
                ->where('company_id', $document['company_id'])
                ->like($column . '_proforma_number', '/' . $year, 'before')
                ->get()->getResultArray();

            foreach ($rows as $row) {
                if (preg_match('/^PF-(\d+)\//', (string) $row['number'], $match)) {
                    $last = max($last, (int) $match[1]);
                }
            }
        }

        $assigned = ['number' => 'PF-' . ($last + 1) . '/' . $year, 'date' => date('Y-m-d')];

        $db->table($table)->where($prefix . '_id', $document[$prefix . '_id'])->update([
            $prefix . '_proforma_number' => $assigned['number'],
            $prefix . '_proforma_date'   => $assigned['date'],
        ]);

        return $assigned;
    }
}
