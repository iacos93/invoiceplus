<?php

namespace App\Commands;

use App\Libraries\UploadGuard;
use App\Services\InvoiceArchiveImporter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Lo stesso import di Importa / Esporta > Importa archivio fatture, da riga
 * di comando. Serve quando l'archivio supera il limite di caricamento del
 * server web (client_max_body_size, upload_max_filesize): un anno di Fatture
 * in Cloud con i PDF dentro pesa facilmente qualche decina di MB.
 */
class InvoicesImportArchive extends BaseCommand
{
    protected $group       = 'Manutenzione';
    protected $name        = 'invoices:import-archive';
    protected $description = 'Importa uno ZIP di fatture elettroniche emesse e ricevute (per esempio l\'esportazione di Fatture in Cloud).';
    protected $usage       = 'invoices:import-archive <file.zip> [--company=<id>]';
    protected $arguments   = ['file' => 'Archivio ZIP, oppure un singolo XML o .p7m'];
    protected $options     = ['--company' => 'Azienda a cui intestare i documenti (predefinita: quella principale)'];

    public function run(array $params)
    {
        helper(['setting', 'date']);

        $path = (string) ($params[0] ?? '');

        if ($path === '' || !is_file($path)) {
            CLI::error('File non trovato: ' . $path);

            return EXIT_ERROR;
        }

        $reason = UploadGuard::check(UploadGuard::KIND_ARCHIVE, $path, basename($path));

        if ($reason !== null) {
            CLI::error($reason);

            return EXIT_ERROR;
        }

        $company = (int) CLI::getOption('company');

        if ($company > 0) {
            session()->set('active_company_id', $company);
        }

        $result   = (new InvoiceArchiveImporter())->importFromPath($path, basename($path));
        $messages = InvoiceArchiveImporter::messages($result);

        CLI::write('Azienda ' . active_company_id() . ': ' . $messages['success'], 'green');
        CLI::write($result['ignored'] . ' altri file ignorati (PDF, fogli di calcolo, allegati).');

        foreach (['not_sent' => 'Mai trasmesse, non importate', 'warnings' => 'Da controllare', 'rejected' => 'Rifiutati', 'failed' => 'Non leggibili'] as $key => $label) {
            foreach ($result[$key] as $line) {
                CLI::write('  ' . $label . ': ' . $line, $key === 'failed' || $key === 'rejected' ? 'red' : 'yellow');
            }
        }

        return $result['failed'] === [] && $result['rejected'] === [] ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
