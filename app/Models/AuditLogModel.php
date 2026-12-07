<?php

namespace App\Models;

/**
 * Righe del registro delle modifiche.
 *
 * Si scrive solo da App\Services\AuditLog e non si modifica mai: nessun
 * allowedFields per l'update, nessuna rotta che cancelli. L'unica rimozione è
 * la potatura per età (`audit:prune`).
 */
class AuditLogModel extends IpBaseModel
{
    protected $table            = 'ip_audit_log';
    protected $primaryKey       = 'audit_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'company_id', 'user_id', 'user_label', 'source', 'action',
        'entity_table', 'entity_id', 'entity_label', 'changes', 'created_at',
    ];

    /**
     * Voci dell'azienda attiva, dalla più recente, con i filtri della pagina.
     *
     * @param array{table?: string, action?: string, user_id?: int, q?: string, from?: string, to?: string} $filters
     */
    public function filtered(array $filters): static
    {
        $this->scopeToCompany();

        if (($filters['table'] ?? '') !== '') {
            $this->where('entity_table', $filters['table']);
        }

        if (($filters['action'] ?? '') !== '') {
            $this->where('action', $filters['action']);
        }

        if (($filters['user_id'] ?? 0) > 0) {
            $this->where('user_id', (int) $filters['user_id']);
        }

        if (($filters['from'] ?? '') !== '') {
            $this->where('created_at >=', $filters['from'] . ' 00:00:00');
        }

        if (($filters['to'] ?? '') !== '') {
            $this->where('created_at <=', $filters['to'] . ' 23:59:59');
        }

        if (($filters['q'] ?? '') !== '') {
            $this->likeExpression("CONCAT_WS(' ', entity_label, user_label, changes)", mb_strtolower($filters['q']));
        }

        return $this->orderBy('audit_id', 'DESC');
    }
}
