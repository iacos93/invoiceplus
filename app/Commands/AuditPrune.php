<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Toglie dal registro delle modifiche le voci più vecchie di N mesi.
 *
 * È l'unico modo di cancellare il registro: dall'interfaccia non c'è. Il
 * default (24 mesi) copre i due esercizi che un controllo fiscale guarda
 * indietro; chi vuole tenere tutto non lo lancia.
 */
class AuditPrune extends BaseCommand
{
    protected $group       = 'Invoice+';
    protected $name        = 'audit:prune';
    protected $description = 'Elimina le voci del registro modifiche più vecchie di N mesi (default 24).';
    protected $usage       = 'audit:prune [mesi]';
    protected $arguments   = ['mesi' => 'Anzianità minima delle voci da eliminare, in mesi (almeno 6)'];

    public function run(array $params)
    {
        $mesi = (int) ($params[0] ?? 24);

        if ($mesi < 6) {
            CLI::error('Il registro si conserva per almeno 6 mesi.');

            return EXIT_USER_INPUT;
        }

        $limite = date('Y-m-d H:i:s', strtotime("-{$mesi} months"));
        $db     = \Config\Database::connect();
        $db->table('ip_audit_log')->where('created_at <', $limite)->delete();

        CLI::write('Eliminate ' . $db->affectedRows() . " voci anteriori a {$limite}.");

        return EXIT_SUCCESS;
    }
}
