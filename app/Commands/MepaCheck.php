<?php

namespace App\Commands;

use App\Services\MepaCatalog;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Controllo settimanale delle categorie MePA (cron-runner): aggiorna l'elenco
 * e rinomina le famiglie quando la nuova voce è certa. Esce con errore se la
 * fonte non si legge, così il cron-runner lo segna FALLITO e riprova.
 */
class MepaCheck extends BaseCommand
{
    protected $group       = 'mepa';
    protected $name        = 'mepa:check';
    protected $description = 'Controlla le categorie MePA e aggiorna elenco e famiglie se sono cambiate.';

    public function run(array $params)
    {
        helper(['ip_helpers', 'setting']);
        $result = (new MepaCatalog())->check();

        if (!$result['ok']) {
            CLI::error('Categorie MePA: ' . $result['error']);

            return EXIT_ERROR;
        }

        CLI::write(sprintf(
            'Categorie MePA: %d nuove, %d tolte, %d famiglie rinominate.',
            count($result['added']),
            count($result['removed']),
            count($result['renamed'])
        ), 'green');

        return EXIT_SUCCESS;
    }
}
