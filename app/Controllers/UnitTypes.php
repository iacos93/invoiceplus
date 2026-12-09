<?php

namespace App\Controllers;

use App\Models\UnitTypeModel;
use App\Services\UnitTypeCatalog;

/**
 * Tipologie delle unità di misura: elenco, creazione, rinomina, ordine ed
 * eliminazione. Il codice con cui le unità ricordano la tipologia non si
 * modifica, perché è quello scritto in ip_units.unit_type.
 */
class UnitTypes extends BaseController
{
    protected UnitTypeModel $typeModel;

    public function __construct()
    {
        $this->typeModel = new UnitTypeModel();
    }

    public function index()
    {
        return view('unit_types/index', [
            'types' => $this->typeModel->getAllOrdered(),
        ]);
    }

    public function form(?int $id = null)
    {
        $request = service('request');

        if ($request->getMethod() === 'POST') {
            if ($request->getPost('btn_cancel')) {
                return redirect()->to('/unit_types');
            }

            $post = $request->getPost();

            if ($this->typeModel->validate($post)) {
                $dbArray = $this->typeModel->dbArrayFromPost($post);
                $dbArray['unit_type_order'] = (int) ($dbArray['unit_type_order'] ?? 0);

                $row = $id ? $this->typeModel->find($id) : null;

                if ($id && ! $row) {
                    throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
                }

                $dbArray['unit_type_code'] = $row
                    ? (string) $row['unit_type_code']
                    : $this->typeModel->freshCode((string) ($dbArray['unit_type_name'] ?? ''));

                $savedId = $this->saveFormRecord($this->typeModel, $id, $dbArray, [
                    'errore'     => 'Tipologia non salvata',
                    'creato'     => 'Tipologia creata correttamente',
                    'aggiornato' => 'Tipologia aggiornata correttamente',
                ]);

                if ($savedId > 0) {
                    return redirect()->to('/unit_types');
                }
            }

            // Validazione fallita: ripopola i valori dal post per la view
            $this->typeModel->formValues = $post;

            return view('unit_types/form', [
                'type_id' => $id,
                'errors'  => $this->typeModel->errors(),
                'model'   => $this->typeModel,
            ]);
        }

        if ($id) {
            if (! $this->typeModel->prepForm($id)) {
                throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
            }
        }

        return view('unit_types/form', [
            'type_id' => $id,
            'errors'  => [],
            'model'   => $this->typeModel,
        ]);
    }

    public function delete(int $id)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $row = $this->typeModel->find($id);

        if (! $row) {
            session()->setFlashdata('alert_error', 'Tipologia non trovata');

            return redirect()->to('/unit_types');
        }

        $code = (string) $row['unit_type_code'];

        // "Altro" raccoglie le unità senza tipo: eliminarlo non svuota niente,
        // ricomparirebbe al primo elenco con dentro le stesse unità.
        if ($code === UnitTypeCatalog::ALTRO) {
            session()->setFlashdata('alert_error', '«Altro» raccoglie le unità senza tipologia e non si elimina');

            return redirect()->to('/unit_types');
        }

        $usate = $this->typeModel->unitsUsing($code);

        if ($usate > 0) {
            session()->setFlashdata('alert_error', sprintf(
                'Tipologia non eliminata: la usano %d unità. Cambia prima la loro tipologia.',
                $usate
            ));

            return redirect()->to('/unit_types');
        }

        $this->typeModel->delete($id);
        session()->setFlashdata('alert_success', 'Tipologia eliminata correttamente');

        return redirect()->to('/unit_types');
    }
}
