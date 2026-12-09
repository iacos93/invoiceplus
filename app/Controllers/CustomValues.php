<?php

namespace App\Controllers;

use App\Models\CustomFieldModel;
use App\Models\CustomValueModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * CustomValues controller
 *
 * Porting CI4 del controller Custom_Values (CI3).
 * Stessa logica applicativa: index (campi con conteggio valori),
 * field (valori di un campo), create/edit/delete dei valori.
 */
class CustomValues extends BaseController
{
    protected CustomValueModel $customValueModel;
    protected CustomFieldModel $customFieldModel;

    public function __construct()
    {
        $this->customValueModel = new CustomValueModel();
        $this->customFieldModel = new CustomFieldModel();
    }

    public function index()
    {
        // «Dove» come per i campi: la lista è già tutta in memoria (una riga
        // per campo con i suoi valori), quindi si taglia qui senza una query.
        $tabelle = $this->customFieldModel->customTables();
        $dove    = \App\Libraries\ListScope::scelta(
            ['dove' => service('request')->getGet('dove')],
            'dove',
            array_keys($tabelle)
        );

        $valori = $this->customValueModel->getGrouped();

        if ($dove !== '') {
            $valori = array_values(array_filter(
                $valori,
                static fn (array $riga): bool => (string) ($riga['custom_field_table'] ?? '') === $dove
            ));
        }

        $data = [
            'custom_values'      => $valori,
            'custom_value_types' => $this->customFieldModel->customValueTypes(),
            'custom_tables'      => $tabelle,
            'dove'               => $dove,
        ];

        return view('custom_values/index', $data);
    }

    public function field(int $fieldId)
    {
        $field = $this->customFieldModel->find($fieldId);

        if (!$field) {
            throw PageNotFoundException::forPageNotFound();
        }

        $data = [
            'field'    => $field,
            'elements' => $this->customValueModel->byField($fieldId),
        ];

        return view('custom_values/field', $data);
    }

    public function create(int $fieldId)
    {
        $field = $this->customFieldModel->find($fieldId);

        if (!$field) {
            throw PageNotFoundException::forPageNotFound();
        }

        $request = service('request');

        if ($request->getMethod() === 'POST') {
            if ($request->getPost('btn_cancel')) {
                return redirect()->to('/custom_values/field/' . $fieldId);
            }

            $post = $request->getPost();

            if ($this->customValueModel->validate($post)) {
                $dbArray = $this->customValueModel->dbArrayFromPost($post);

                // Il valore appartiene al campo che si sta guardando: la
                // colonna non ammette NULL e il campo non è nel form.
                $dbArray['custom_values_field'] = $fieldId;

                // saveFormRecord() e non un salvataggio diretto: se il
                // modello rifiuta la riga lo zero arriva qui e la pagina dice
                // perché, invece di annunciare un valore che non esiste.
                $savedId = $this->saveFormRecord($this->customValueModel, null, $dbArray, [
                    'errore' => 'Valore personalizzato non salvato',
                    'creato' => 'Valore personalizzato creato correttamente',
                ]);

                if ($savedId > 0) {
                    return redirect()->to('/custom_values/field/' . $fieldId);
                }
            }

            // Validazione fallita o scrittura rifiutata: ripopola i valori dal
            // post per la view
            $this->customValueModel->formValues = $post;

            $data = [
                'field'            => $field,
                'errors'           => $this->customValueModel->errors(),
                'model'            => $this->customValueModel,
                'has_order_column' => $this->customValueModel->hasOrderColumn(),
            ];

            return view('custom_values/new', $data);
        }

        $data = [
            'field'            => $field,
            'errors'           => [],
            'model'            => $this->customValueModel,
            'has_order_column' => $this->customValueModel->hasOrderColumn(),
        ];

        return view('custom_values/new', $data);
    }

    public function edit(int $id)
    {
        $value = $this->customValueModel->find($id);

        if (!$value) {
            throw PageNotFoundException::forPageNotFound();
        }

        $fieldId = (int) $value['custom_values_field'];
        $request = service('request');

        if ($request->getMethod() === 'POST') {
            if ($request->getPost('btn_cancel')) {
                return redirect()->to('/custom_values/field/' . $fieldId);
            }

            $post = $request->getPost();

            if ($this->customValueModel->validate($post)) {
                $dbArray = $this->customValueModel->dbArrayFromPost($post);

                // Questo form è solo di modifica (la creazione sta in create(),
                // con il suo messaggio): il testo vale per l'unico caso che
                // passa di qui, come quando il blocco era scritto a mano.
                $savedId = $this->saveFormRecord($this->customValueModel, $id, $dbArray, [
                    'errore' => 'Valore personalizzato non salvato',
                    'creato' => 'Valore personalizzato aggiornato correttamente',
                ]);

                if ($savedId > 0) {
                    return redirect()->to('/custom_values/field/' . $fieldId);
                }
            }

            // Validazione fallita: ripopola i valori dal post per la view
            $this->customValueModel->formValues = $post;
            $value = $post;
        } else {
            $this->customValueModel->formValues = $value;
        }

        $field = $this->customFieldModel->find($fieldId);

        $data = [
            'value'            => $value,
            'field'            => $field,
            'errors'           => $this->customValueModel->errors(),
            'model'            => $this->customValueModel,
            'has_order_column' => $this->customValueModel->hasOrderColumn(),
        ];

        return view('custom_values/edit', $data);
    }

    public function delete(int $id)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw PageNotFoundException::forPageNotFound();
        }

        $value = $this->customValueModel->find($id);

        if (!$value) {
            return redirect()->to('/custom_values');
        }

        $this->customValueModel->delete($id);
        session()->setFlashdata('alert_success', 'Valore personalizzato eliminato correttamente');

        return redirect()->to('/custom_values/field/' . $value['custom_values_field']);
    }
}