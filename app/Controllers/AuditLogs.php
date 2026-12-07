<?php

namespace App\Controllers;

use App\Models\AuditLogModel;
use App\Models\UserModel;
use App\Services\AuditLog;

/**
 * Registro delle modifiche: sola lettura.
 *
 * Nessuna azione di scrittura, nemmeno «svuota»: un registro che l'utente può
 * ripulire non è un registro. Le voci vecchie le toglie `audit:prune`.
 */
class AuditLogs extends BaseController
{
    protected $helpers = ['date', 'setting'];

    public function index()
    {
        $get = $this->request->getGet();

        $filtri = [
            'table'   => isset(AuditLog::ENTITA[(string) ($get['table'] ?? '')]) ? (string) $get['table'] : '',
            'action'  => in_array($get['action'] ?? '', AuditLog::AZIONI, true) ? (string) $get['action'] : '',
            'user_id' => (int) ($get['user_id'] ?? 0),
            'q'       => trim((string) ($get['q'] ?? '')),
            'from'    => $this->dateOrEmpty($get['from'] ?? ''),
            'to'      => $this->dateOrEmpty($get['to'] ?? ''),
        ];

        $model = new AuditLogModel();
        $rows  = $model->filtered($filtri)->paginate(list_per_page(), 'ip_audit_log', list_page('ip_audit_log'));

        $users = [];

        foreach ((new UserModel())->select('user_id, user_name, user_email')->orderBy('user_name')->findAll() as $u) {
            $users[(int) $u['user_id']] = trim((string) $u['user_name']) !== '' ? $u['user_name'] : $u['user_email'];
        }

        return view('audit_log/index', [
            'rows'    => $rows,
            'pager'   => $model->pager,
            'group'   => 'ip_audit_log',
            'filtri'  => $filtri,
            'users'   => $users,
        ]);
    }

    private function dateOrEmpty(mixed $v): string
    {
        $v = (string) $v;

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : '';
    }
}
