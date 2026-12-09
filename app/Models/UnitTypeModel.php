<?php

namespace App\Models;

use App\Services\UnitTypeCatalog;

/**
 * Tipologie delle unità di misura (Pezzi, Peso, Lunghezza, ...).
 *
 * Ogni unità porta il codice della sua tipologia in unit_type, quindi il
 * codice non cambia mai: si modificano il nome che si legge e la posizione nei
 * menu. Le regole del codice e dei gruppi stanno in UnitTypeCatalog.
 */
class UnitTypeModel extends IpBaseModel
{
    protected $table            = 'ip_unit_types';
    protected $primaryKey       = 'unit_type_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'unit_type_code',
        'unit_type_name',
        'unit_type_order',
    ];

    protected $validationRules = [
        'unit_type_name'  => 'required|max_length[50]',
        'unit_type_order' => 'permit_empty|is_natural',
    ];

    protected $validationMessages = [
        'unit_type_name' => [
            'required' => 'Il nome della tipologia è obbligatorio',
        ],
        'unit_type_order' => [
            'is_natural' => 'L\'ordine è un numero intero, da 0 in su',
        ],
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /**
     * Tipologie nell'ordine scelto dall'utente; a parità di ordine decide
     * l'ordine di creazione, così l'elenco non si muove da solo.
     */
    public function getAllOrdered(): array
    {
        return $this->orderBy('unit_type_order', 'ASC')
                    ->orderBy('unit_type_id', 'ASC')
                    ->findAll();
    }

    /**
     * Etichette per i menu e per gli elenchi: codice => nome.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        return UnitTypeCatalog::labels($this->getAllOrdered());
    }

    /**
     * Codice libero ricavato dal nome. In modifica il codice della riga stessa
     * non conta fra i presi: rinominare una tipologia non deve creare un
     * doppione di se stessa.
     */
    public function freshCode(string $name, ?int $exceptId = null): string
    {
        $presi = [];

        foreach ($this->getAllOrdered() as $row) {
            if ($exceptId !== null && (int) $row['unit_type_id'] === $exceptId) {
                continue;
            }

            $presi[] = (string) $row['unit_type_code'];
        }

        return UnitTypeCatalog::codeFromName($name, $presi);
    }

    /**
     * Quante unità usano questa tipologia: una tipologia in uso non si
     * elimina, altrimenti quelle unità finirebbero tutte in "Altro".
     */
    public function unitsUsing(string $code): int
    {
        return (new UnitModel())->where('unit_type', $code)->countAllResults();
    }
}
