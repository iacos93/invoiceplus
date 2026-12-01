<?php

namespace App\Services;

/**
 * Comunicazione delle liquidazioni periodiche IVA (LIPE): il file XML di un
 * trimestre, da firmare e trasmettere dal portale «Fatture e Corrispettivi».
 *
 * Puro, senza database: riceve il frontespizio e i totali dei periodi. I
 * controlli seguono le specifiche tecniche IVP18; non sono gestiti la
 * liquidazione di gruppo, la subfornitura, i versamenti auto UE e i crediti
 * d'imposta.
 */
class LipeXmlService
{
    private const NS     = 'urn:www.agenziaentrate.gov.it:specificheTecniche:sco:ivp';
    private const SCHEMA = APPPATH . 'Libraries/lipe/schema/';

    private \DOMDocument $dom;

    /**
     * I moduli di un trimestre dalle righe di VatService::settle().
     *
     * @param list<array<string, mixed>>                     $periods tutte le righe dell'anno
     * @param array<int, array{active: float, passive: float}> $taxable imponibili per numero di periodo
     *
     * @return list<array<string, mixed>>
     */
    public static function modules(array $periods, array $taxable, int $quarter, string $periodicity): array
    {
        $quarterly = $periodicity === VatService::QUARTERLY;
        $out       = [];

        foreach ($periods as $period) {
            $index = (int) $period['index'];

            if (($quarterly ? $index : intdiv($index - 1, 3) + 1) !== $quarter) {
                continue;
            }

            // Il quarto trimestre dei trimestrali si indica con 5: il saldo
            // passa dalla dichiarazione annuale e il rigo VP14 resta vuoto.
            $annual  = $quarterly && $quarter === 4;
            $net     = round($period['debit'] - $period['credit'], 2);
            $first   = $index === 1;
            $advance = (float) ($period['advance'] ?? 0);
            $interest = $quarterly && !$annual ? (float) $period['interest'] : 0.0;
            $due = round($net + $period['previous_debt'] + $interest - $period['previous_credit'] - $advance, 2);

            $out[] = [
                'month'          => $quarterly ? null : $index,
                'quarter'        => $quarterly ? ($annual ? 5 : $quarter) : null,
                'active'         => (float) ($taxable[$index]['active'] ?? 0),
                'passive'        => (float) ($taxable[$index]['passive'] ?? 0),
                'debit'          => (float) $period['debit'],
                'credit'         => (float) $period['credit'],
                'vat_due'        => $net >= 0 ? $net : null,
                'vat_credit'     => $net < 0 ? -$net : null,
                'previous_debt'  => (float) $period['previous_debt'],
                // Il credito che entra nel primo periodo viene dall'anno prima.
                'period_credit'  => $first ? 0.0 : (float) $period['previous_credit'],
                'year_credit'    => $first ? (float) $period['previous_credit'] : 0.0,
                'interest'       => $interest,
                'advance'        => $advance,
                'to_pay'         => $annual ? null : max(0.0, $due),
                'to_credit'      => $annual ? null : max(0.0, -$due),
            ];
        }

        return $out;
    }

    /**
     * @param array{tax_code: string, vat_id: string, year: int, declarant: string, role: string} $header
     * @param list<array<string, mixed>>                                                          $modules
     */
    public function build(array $header, int $quarter, array $modules): string
    {
        if ($modules === []) {
            throw new \InvalidArgumentException('Nessun periodo da comunicare');
        }

        $this->dom               = new \DOMDocument('1.0', 'UTF-8');
        $this->dom->formatOutput = true;

        $root = $this->dom->createElementNS(self::NS, 'iv:Fornitura');
        $this->dom->appendChild($root);

        $intro = $this->add($root, 'Intestazione');
        $this->add($intro, 'CodiceFornitura', 'IVP18');

        if ($header['declarant'] !== '') {
            $this->add($intro, 'CodiceFiscaleDichiarante', $header['declarant']);
            $this->add($intro, 'CodiceCarica', $header['role']);
        }

        $communication = $this->add($root, 'Comunicazione');
        $communication->setAttribute('identificativo', sprintf('%05d', $quarter));

        $front = $this->add($communication, 'Frontespizio');
        $this->add($front, 'CodiceFiscale', $header['tax_code']);
        $this->add($front, 'AnnoImposta', (string) $header['year']);
        $this->add($front, 'PartitaIVA', $header['vat_id']);

        if ($header['declarant'] !== '') {
            $this->add($front, 'CFDichiarante', $header['declarant']);
            $this->add($front, 'CodiceCaricaDichiarante', $header['role']);
        }

        $this->add($front, 'FirmaDichiarazione', '1');

        $data = $this->add($communication, 'DatiContabili');

        foreach ($modules as $number => $row) {
            $module = $this->add($data, 'Modulo');
            $this->add($module, 'NumeroModulo', (string) ($number + 1));

            if ($row['month'] !== null) {
                $this->add($module, 'Mese', (string) $row['month']);
            } else {
                $this->add($module, 'Trimestre', (string) $row['quarter']);
            }

            $this->add($module, 'TotaleOperazioniAttive', self::amount($row['active']));
            $this->add($module, 'TotaleOperazioniPassive', self::amount($row['passive']));
            $this->add($module, 'IvaEsigibile', self::amount($row['debit']));
            $this->add($module, 'IvaDetratta', self::amount($row['credit']));
            $this->optional($module, 'IvaDovuta', $row['vat_due'], true);
            $this->optional($module, 'IvaCredito', $row['vat_credit'], true);
            $this->optional($module, 'DebitoPrecedente', $row['previous_debt']);
            $this->optional($module, 'CreditoPeriodoPrecedente', $row['period_credit']);
            $this->optional($module, 'CreditoAnnoPrecedente', $row['year_credit']);
            $this->optional($module, 'InteressiDovuti', $row['interest']);

            if ($row['advance'] > 0) {
                // 1 = metodo storico, l'unico che l'applicazione calcola.
                $this->add($module, 'Metodo', '1');
                $this->add($module, 'Acconto', self::amount($row['advance']));
            }

            // Uno solo dei due: quello diverso da zero, o il debito a zero.
            if ($row['to_pay'] !== null) {
                $credit = $row['to_credit'] > 0;
                $this->add($module, $credit ? 'ImportoACredito' : 'ImportoDaVersare', self::amount($credit ? $row['to_credit'] : $row['to_pay']));
            }
        }

        return (string) $this->dom->saveXML();
    }

    /** Nome del file: paese, codice fiscale, tipo «LI» e progressivo. */
    public static function filename(string $taxCode, int $year, int $quarter): string
    {
        return 'IT' . $taxCode . '_LI_' . substr((string) $year, 2) . sprintf('%03d', $quarter) . '.xml';
    }

    /** @return list<string> errori dello schema ufficiale; vuoto se il file è valido */
    public function validate(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $loader   = libxml_get_external_entity_loader();
        libxml_clear_errors();

        // Gli schemi si richiamano fra cartelle diverse e da w3.org: si
        // leggono le copie locali, per nome, e la rete resta chiusa.
        libxml_set_external_entity_loader(static function (?string $public, string $system) {
            $name = basename($system);

            if ($name === 'xmldsig-core-schema.xsd') {
                return APPPATH . 'Libraries/fatturapa/schema/' . $name;
            }

            return is_file(self::SCHEMA . $name) ? self::SCHEMA . $name : null;
        });

        try {
            $document = new \DOMDocument();
            $valid    = $document->loadXML($xml, LIBXML_NONET)
                && $document->schemaValidate(self::SCHEMA . 'fornituraIvp_2018_v1.xsd');

            return $valid ? [] : array_values(array_unique(array_map(
                static fn(\LibXMLError $error): string => trim(preg_replace('/\{[^}]*\}/', '', $error->message) ?? ''),
                libxml_get_errors()
            )));
        } finally {
            libxml_set_external_entity_loader($loader);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function amount(float $value): string
    {
        return number_format($value, 2, ',', '');
    }

    private function optional(\DOMElement $parent, string $name, ?float $value, bool $keepZero = false): void
    {
        if ($value !== null && ($keepZero || round($value, 2) != 0.0)) {
            $this->add($parent, $name, self::amount($value));
        }
    }

    private function add(\DOMElement $parent, string $name, ?string $value = null): \DOMElement
    {
        $node = $this->dom->createElementNS(self::NS, 'iv:' . $name);

        if ($value !== null) {
            $node->appendChild($this->dom->createTextNode($value));
        }

        $parent->appendChild($node);

        return $node;
    }
}
