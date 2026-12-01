<?php

namespace App\Controllers;

use App\Models\ProjectModel;
use App\Models\TaskModel;
use App\Models\TaxRateModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Tasks controller
 *
 * Porting CI4 del controller Tasks (CI3).
 * Stessa logica applicativa: index (lista attività con progetto e
 * flag is_overdue), form (crea/modifica con valori predefiniti per
 * le nuove attività), delete.
 */
class Tasks extends BaseController
{
    protected TaskModel $taskModel;

    public function __construct()
    {
        $this->taskModel = new TaskModel();
    }

    public function index()
    {
        $query = (string) service('request')->getUri()->getQuery();

        return redirect()->to('/tasks/status/all' . ($query !== '' ? '?' . $query : ''));
    }

    public function status(string $status = 'all')
    {
        $ordine = \App\Libraries\ListSort::leggi(['status', 'name', 'finish', 'project', 'price']);

        $data = [
            'tasks'         => $this->taskModel->getAllWithProject($status, list_per_page(), list_page('ip_tasks'), $ordine['sort'], $ordine['dir']),
            'sort'          => $ordine['sort'],
            'dir'           => $ordine['dir'],
            'status'        => $status,
            'task_statuses' => $this->taskModel->statuses(),
            // Aggregato globale voluto: serve ai pulsanti di filtro, non alla pagina.
            'summary'       => $this->taskModel->getStatusCounts(),
            'pager'         => $this->taskModel->pager,
            'group'         => 'ip_tasks',
        ];

        return view('tasks/index', $data);
    }

    public function form(?int $id = null)
    {
        $request = service('request');

        if ($request->getMethod() === 'POST') {
            if ($request->getPost('btn_cancel')) {
                return redirect()->to('/tasks');
            }

            $post = $request->getPost();

            // Perimetro azienda anche in scrittura: la GET controlla già
            // l'appartenenza, ma il POST con lo stesso id la scavalcherebbe
            // (update() filtra solo per chiave primaria).
            if ($id && !$this->taskModel->findScoped($id)) {
                throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
            }

            // Attività già fatturata: sola lettura (come il form CI3, che
            // disabilitava i campi). Il guard sta qui, lato server, perché
            // un POST diretto non deve poterla modificare.
            if ($id) {
                $existing = $this->taskModel->find($id);
                if ($existing && (int) $existing['task_status'] === 4) {
                    session()->setFlashdata('alert_error', trans('info_task_readonly'));

                    return redirect()->to('/tasks/form/' . $id);
                }
            }

            // Il progetto deve essere dell'azienda attiva: il perimetro
            // dell'attività passa da progetto e cliente, quindi un id pescato
            // altrove farebbe comparire l'attività nella lista di un'altra
            // azienda. Un id inesistente lo scarta la stessa ricerca.
            $projectId = (int) ($post['project_id'] ?? 0);

            if ($projectId > 0 && !(new ProjectModel())->findScoped($projectId)) {
                $this->taskModel->formValues = $post;

                return $this->renderForm($id, [
                    'project_id' => 'Il progetto scelto non esiste o non è di questa azienda',
                ]);
            }

            if ($this->taskModel->validate($post)) {
                $dbArray = $this->taskModel->dbArrayFromPost($post);

                $savedId = $this->saveFormRecord($this->taskModel, $id, $dbArray, [
                    'errore'     => "Attivita' non salvata",
                    'creato'     => "Attivita' creata correttamente",
                    'aggiornato' => "Attivita' aggiornata correttamente",
                ]);

                if ($savedId > 0) {
                    return redirect()->to('/tasks');
                }
            }

            // Validazione fallita: ripopola i valori dal post per la view
            $this->taskModel->formValues = $post;

            return $this->renderForm($id, $this->taskModel->errors());
        }

        if ($id) {
            // findScoped(): il perimetro dell'attivita' passa da progetto e
            // cliente, ip_tasks non ha company_id.
            if (!$this->taskModel->findScoped($id) || !$this->taskModel->prepForm($id)) {
                throw PageNotFoundException::forPageNotFound();
            }

            // Data in formato di visualizzazione
            $this->taskModel->formValues['task_finish_date'] = date_from_mysql($this->taskModel->formValue('task_finish_date'));
        } else {
            // Nuova attività: valori predefiniti (come prep_form() CI3),
            // con il progetto già selezionato se si arriva dal pulsante
            // "Nuova attività" del dettaglio progetto (?project_id=).
            $preselectedProject = (int) service('request')->getGet('project_id');
            $this->taskModel->formValues = [
                'task_finish_date' => date_from_mysql(date('Y-m-d')),
                'task_price'       => get_setting('default_hourly_rate'),
                'task_status'      => 1,
                'project_id'       => $preselectedProject ?: '',
            ];
        }

        return $this->renderForm($id, []);
    }

    private function renderForm(?int $id, array $errors)
    {
        $data = [
            'task_id'       => $id,
            'errors'        => $errors,
            'model'         => $this->taskModel,
            // Solo i progetti dell'azienda attiva: l'elenco completo offriva
            // anche quelli di un'altra, e il POST li rifiuta (il perimetro
            // dell'attività passa da progetto e cliente). ip_projects non ha
            // company_id — il progetto è dell'azienda del suo cliente — quindi
            // il perimetro va chiesto alla tabella dei clienti.
            'projects'      => (new ProjectModel())
                ->select('ip_projects.*', false)
                ->join('ip_clients', 'ip_clients.client_id = ip_projects.client_id', 'left')
                ->scopeToCompany(null, 'ip_clients')
                ->orderBy('ip_projects.project_name', 'ASC')
                ->findAll(),
            'tax_rates'     => (new TaxRateModel())->findAll(),
            'task_statuses' => $this->taskModel->statuses(),
        ];

        return view('tasks/form', $data);
    }

    public function delete(int $id)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw PageNotFoundException::forPageNotFound();
        }

        if (!$this->taskModel->findScoped($id)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $this->taskModel->delete($id);
        session()->setFlashdata('alert_success', "Attivita' eliminata correttamente");

        return redirect()->to('/tasks');
    }
}