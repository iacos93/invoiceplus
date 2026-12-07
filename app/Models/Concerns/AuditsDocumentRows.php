<?php

namespace App\Models\Concerns;

/**
 * Registro delle modifiche per le righe di un documento (fattura, preventivo,
 * DDT): ogni riga scritta finisce come modifica del *documento*, con il nome
 * della riga davanti al campo.
 *
 * Una voce «riga 4812 modificata» non dice a chi appartiene; una voce
 * «Fattura 2026/0012: riga «Consulenza», prezzo 100 → 120» sì. Il modello che
 * usa il trait dichiara in auditParent() tabella, chiave e colonna del numero
 * del documento padre.
 */
trait AuditsDocumentRows
{
    /** @var array<string, array{label: string, company_id: ?int}|null> documenti già letti in questa richiesta */
    private static array $auditParents = [];

    /**
     * @return array{table: string, key: string, number: string, fk: string}
     */
    abstract protected function auditParent(): array;

    protected function auditTarget(array $row): ?array
    {
        $spec = $this->auditParent();
        $id   = (int) ($row[$spec['fk']] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $chiave = $spec['table'] . '#' . $id;

        if (! array_key_exists($chiave, self::$auditParents)) {
            $doc = $this->db->table($spec['table'])->select($spec['number'] . ', company_id')
                ->where($spec['key'], $id)->get()->getRowArray();

            self::$auditParents[$chiave] = $doc === null ? null : [
                'label'      => trim((string) ($doc[$spec['number']] ?? '')) !== '' ? (string) $doc[$spec['number']] : '#' . $id,
                'company_id' => isset($doc['company_id']) ? (int) $doc['company_id'] : null,
            ];
        }

        if (self::$auditParents[$chiave] === null) {
            return null;
        }

        $nome = trim((string) ($row['item_name'] ?? ''));

        return [
            'table'      => $spec['table'],
            'id'         => $id,
            'label'      => self::$auditParents[$chiave]['label'],
            'company_id' => self::$auditParents[$chiave]['company_id'],
            'prefix'     => 'Riga «' . ($nome !== '' ? mb_substr($nome, 0, 40) : '#' . ($row[$this->primaryKey] ?? '?')) . '»',
        ];
    }

    protected function auditColumns(array $row): array
    {
        return array_filter(
            $row,
            static fn ($v, $k): bool => preg_match('/(_id|_order|_date_added|_recurring)$/', (string) $k) !== 1,
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
