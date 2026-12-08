<?php

namespace App\Controllers;

use App\Models\FamilyModel;
use App\Services\MepaFamilies;
use App\Services\MepaCatalog;

/**
 * Families controller
 *
 * Porting CI4 del controller Families (CI3).
 * Stessa logica applicativa: index (lista), form (crea/modifica, con
 * controllo anti-duplicato sul nome famiglia), delete.
 */
class Families extends BaseController
{
    protected FamilyModel $familyModel;

    public function __construct()
    {
        $this->familyModel = new FamilyModel();
    }

    public function index()
    {
        $data = [
            'families' => $this->familyModel->getAllOrdered(list_per_page(), list_page('ip_families')),
            'pager'    => $this->familyModel->pager,
            'group'    => 'ip_families',
        ];

        return view('families/index', $data);
    }

    public function form(?int $id = null)
    {
        $request = service('request');

        if ($request->getMethod() === 'POST') {
            if ($request->getPost('btn_cancel')) {
                return redirect()->to('/families');
            }

            $post = $request->getPost();

            // Controllo anti-duplicato sul nome famiglia (solo in creazione,
            // stesso comportamento del controller CI3 originale).
            if (!$id && !empty($post['family_name']) && $this->familyModel->nameExists($post['family_name'])) {
                session()->setFlashdata('alert_error', 'Una famiglia con questo nome esiste gia\'');
                return redirect()->to('/families/form');
            }

            if ($this->familyModel->validate($post)) {
                $dbArray = $this->familyModel->dbArrayFromPost($post);

                $savedId = $this->saveFormRecord($this->familyModel, $id, $dbArray, [
                    'errore'     => 'Famiglia non salvata',
                    'creato'     => 'Famiglia creata correttamente',
                    'aggiornato' => 'Famiglia aggiornata correttamente',
                ]);

                if ($savedId > 0) {
                    return redirect()->to('/families');
                }
            }

            // Validazione fallita: ripopola i valori dal post per la view
            $this->familyModel->formValues = $post;

            $data = [
                'family_id' => $id,
                'errors'    => $this->familyModel->errors(),
                'model'     => $this->familyModel,
            ];

            return view('families/form', $data);
        }

        if ($id) {
            if (!$this->familyModel->prepForm($id)) {
                throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
            }
        }

        $data = [
            'family_id' => $id,
            'errors'    => [],
            'model'     => $this->familyModel,
        ];

        return view('families/form', $data);
    }

    public function delete(int $id)
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $this->familyModel->delete($id);
        session()->setFlashdata('alert_success', 'Famiglia eliminata correttamente');

        return redirect()->to('/families');
    }

    /**
     * Categorie MePA da spuntare: diventano famiglie con lo stesso nome, per
     * avere in Invoice+ le voci delle proprie abilitazioni. Le voci già
     * presenti come famiglie si vedono spuntate e disabilitate.
     */
    public function mepa()
    {
        $existing = array_map('strval', $this->familyModel->findColumn('family_name') ?? []);

        if (service('request')->getMethod() === 'POST') {
            return $this->createFromMepa($existing);
        }

        $catalog = (new MepaCatalog())->current();
        $flat    = array_flip(array_map('mb_strtolower', array_merge([], ...array_values($catalog))));
        $changes = json_decode((string) get_setting(MepaCatalog::KEY_CHANGES, ''), true);

        return view('families/mepa', [
            'bandi'    => $catalog,
            'existing' => array_flip(array_map('mb_strtolower', $existing)),
            'checked'  => (string) get_setting(MepaCatalog::KEY_CHECKED, ''),
            'error'    => (string) get_setting(MepaCatalog::KEY_ERROR, ''),
            'changes'  => is_array($changes) ? $changes : null,
            // Famiglie con un nome che sembra MePA ma non è più in elenco:
            // quelle che la rinomina automatica non ha potuto toccare.
            'orphans'  => array_values(array_filter($existing, static fn(string $n): bool => str_contains($n, '-Mepa') && !isset($flat[mb_strtolower($n)]))),
        ]);
    }

    /** «Controlla ora»: lo stesso controllo del cron, a richiesta. */
    public function mepaCheck()
    {
        if (service('request')->getMethod() !== 'POST') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $r = (new MepaCatalog())->check();

        if (!$r['ok']) {
            session()->setFlashdata('alert_error', sprintf(trans('mepa_check_failed', '', 'Controllo non riuscito (%s): resta l\'elenco precedente.'), $r['error']));
        } elseif ($r['added'] === [] && $r['removed'] === []) {
            session()->setFlashdata('alert_success', trans('mepa_check_same', '', 'Elenco MePA già aggiornato.'));
        } else {
            session()->setFlashdata('alert_success', sprintf(
                trans('mepa_check_changed', '', 'Elenco MePA aggiornato: %d nuove, %d tolte, %d famiglie rinominate.'),
                count($r['added']), count($r['removed']), count($r['renamed'])
            ));
        }

        return redirect()->to('/families/mepa');
    }

    /** @param list<string> $existing */
    private function createFromMepa(array $existing)
    {
        $selected = (array) (service('request')->getPost('categories') ?? []);
        $plan     = MepaFamilies::plan(array_values(array_map('strval', $selected)), $existing, (new MepaCatalog())->current());

        if ($plan['create'] === []) {
            session()->setFlashdata('alert_error', trans('mepa_none_new', '', 'Nessuna nuova famiglia: le categorie scelte esistono già o non sono state selezionate.'));

            return redirect()->to('/families/mepa');
        }

        // Tutte o nessuna: un elenco creato a metà costringerebbe a capire
        // quali voci mancano.
        $ok = $this->saveInTransaction(function () use ($plan): void {
            foreach ($plan['create'] as $nome) {
                if (! $this->familyModel->insert(['family_name' => $nome])) {
                    throw new \RuntimeException('Famiglia non salvata: ' . $nome);
                }
            }
        });

        if (! $ok) {
            session()->setFlashdata('alert_error', $this->saveFailedMessage());

            return redirect()->to('/families/mepa');
        }

        $msg = sprintf(trans('mepa_created', '', 'Famiglie create: %d.'), count($plan['create']));
        if ($plan['existing'] !== []) {
            $msg .= ' ' . sprintf(trans('mepa_skipped_existing', '', 'Già presenti, non ricreate: %d.'), count($plan['existing']));
        }
        if ($plan['unknown'] !== []) {
            $msg .= ' ' . sprintf(trans('mepa_skipped_unknown', '', 'Non riconosciute e scartate: %d.'), count($plan['unknown']));
        }
        session()->setFlashdata('alert_success', $msg);

        return redirect()->to('/families');
    }
}
