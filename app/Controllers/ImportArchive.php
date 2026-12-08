<?php

namespace App\Controllers;

use App\Libraries\UploadGuard;
use App\Services\InvoiceArchiveImporter;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Importazione di un archivio intero (esportazione di Fatture in Cloud o
 * pacchetto del cassetto fiscale): emesse e ricevute in un solo caricamento.
 * Lo smistamento e i limiti sono in InvoiceArchiveImporter.
 */
class ImportArchive extends BaseController
{
    protected $helpers = ['date', 'setting'];

    public function index()
    {
        return view('import/archive');
    }

    public function run()
    {
        $request = service('request');

        if ($request->getMethod() !== 'POST') {
            throw PageNotFoundException::forPageNotFound();
        }

        $file = $request->getFile('archive');

        // Un file oltre upload_max_filesize arriva come errore di upload,
        // non come file mancante: dirlo evita di far ricaricare lo stesso.
        if (!$file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
            session()->setFlashdata('alert_error', 'Nessun file selezionato.');

            return redirect()->to('/import/archive');
        }

        $reason = $file->isValid()
            ? UploadGuard::checkUploadedFile($file, UploadGuard::KIND_ARCHIVE)
            : 'caricamento non riuscito (' . $file->getErrorString() . ')';

        if ($reason !== null) {
            session()->setFlashdata('alert_error', $file->getClientName() . ': ' . $reason);

            return redirect()->to('/import/archive');
        }

        // Centinaia di fatture in una richiesta: il tempo di PHP non deve
        // interrompere l'import a metà (ogni fattura è comunque una
        // transazione a sé, e un secondo caricamento salta quelle già fatte).
        @set_time_limit(600);

        $result   = (new InvoiceArchiveImporter())->importFromPath($file->getTempName(), $file->getClientName());
        $messages = InvoiceArchiveImporter::messages($result);
        $imported = $result['sales']['imported'] + $result['purchases']['imported'];
        $seen     = $imported + $result['sales']['skipped'] + $result['purchases']['skipped'];

        session()->setFlashdata($seen ? 'alert_success' : 'alert_error', $messages['success']);

        if ($messages['problems'] !== null) {
            session()->setFlashdata('alert_error', $messages['success'] . ' ' . $messages['problems'] . '.');
        }

        if ($messages['warnings'] !== null) {
            session()->setFlashdata('alert_warning', 'Avvisi: ' . $messages['warnings'] . '.');
        }

        return redirect()->to('/import/archive');
    }
}
