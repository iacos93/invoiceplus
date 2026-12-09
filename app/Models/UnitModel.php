<?php

namespace App\Models;

use App\Services\UnitTypeCatalog;

/**
 * UnitModel
 *
 * Porting CI4 del modulo units (CI3: Mdl_Units).
 * Tabella e struttura invariate rispetto all'originale, per compatibilita'
 * con il database esistente e con l'app CI3 durante la transizione.
 */
class UnitModel extends IpBaseModel
{
    protected $table            = 'ip_units';
    protected $primaryKey       = 'unit_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    // Le tipologie non sono piu' un elenco scritto qui: stanno in ip_unit_types
    // (Modelli > Unita' > Tipologie) e le regole dei gruppi sono in
    // UnitTypeCatalog. unit_type conserva il codice della tipologia.

    protected $allowedFields = [
        'unit_name',
        'unit_name_plrl',
        'unit_type',
    ];

    protected $validationRules = [
        'unit_name'      => 'required|max_length[50]',
        'unit_name_plrl' => 'required|max_length[50]',
        'unit_type'      => 'permit_empty',
    ];

    protected $validationMessages = [
        'unit_name' => [
            'required' => 'Il nome dell\'unita\' e\' obbligatorio',
        ],
        'unit_name_plrl' => [
            'required' => 'Il nome plurale dell\'unita\' e\' obbligatorio',
        ],
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /**
     * Unita' raggruppate per tipologia, nell'ordine scelto in Modelli >
     * Unita' > Tipologie, pronte per essere rese come <optgroup> nei <select>
     * delle righe documento. Ogni gruppo ha 'label' ed 'units' (lista vuota se
     * nessuna unita' di quella tipologia). Le unita' senza tipo o con un
     * codice che non esiste piu' finiscono in "Altro".
     *
     * @return array<string, array{label: string, units: array}>
     */
    public function getGroupedByType(): array
    {
        return UnitTypeCatalog::group(
            $this->orderBy('unit_name', 'ASC')->findAll(),
            (new UnitTypeModel())->labels()
        );
    }

    /**
     * Lista ordinata come nell'originale CI3 (default_order_by), ristretta al
     * tipo scelto nella testata.
     *
     * «Altro» vale quello che la colonna mostra sotto Altro: le unità senza
     * tipo e quelle con un tipo che l'app non conosce, che i gruppi mettono
     * lì. Filtrare solo unit_type = 'altro' lasciava fuori proprio quelle
     * righe, e la lista sembrava sbagliata.
     *
     * @param array<string, string> $filters
     */
    public function getAllOrdered(?int $perPage = null, int $page = 1, array $filters = []): array
    {
        $tipo   = (string) ($filters['type'] ?? '');
        $codici = array_keys((new UnitTypeModel())->labels());

        if ($tipo === UnitTypeCatalog::ALTRO) {
            // Tutti i tipi noti tranne «altro»: una riga che non è in questo
            // elenco (o è vuota) finisce nella colonna sotto Altro.
            $noti = array_values(array_diff($codici, [UnitTypeCatalog::ALTRO]));

            if ($noti !== []) {
                $this->groupStart()
                     ->where('unit_type', null)
                     ->orWhere('unit_type', '')
                     ->orWhereNotIn('unit_type', $noti)
                     ->groupEnd();
            }
        } elseif (in_array($tipo, $codici, true)) {
            $this->where('unit_type', $tipo);
        }

        $this->orderBy('unit_name', 'ASC');

        return $this->listFetch($perPage, $page);
    }

    /**
     * Verifica se esiste gia' un'unita' con lo stesso nome
     * (equivalente al check anti-duplicato nel controller CI3).
     */
    public function nameExists(string $unitName): bool
    {
        return $this->where('unit_name', $unitName)->countAllResults() > 0;
    }
}
