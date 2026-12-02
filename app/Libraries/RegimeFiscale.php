<?php

namespace App\Libraries;

/**
 * Codici di <RegimeFiscale> della fattura elettronica e scelta di quello da
 * scrivere nel file.
 *
 * L'elenco e le descrizioni sono quelli dell'Allegato A delle specifiche
 * tecniche 1.10 (20/11/2026), che aggiunge RF21 e aggiorna i riferimenti di
 * RF13 e RF19. Lo schema che li ammette è il FatturaPA 1.2.4, in uso dall'11
 * gennaio 2027: prima di allora lo SdI scarta RF21.
 */
final class RegimeFiscale
{
    /** Primo giorno in cui RF21 è ammesso dallo schema. */
    public const RF21_FROM = '2027-01-11';

    /**
     * @return array<string, string> codice => descrizione
     */
    public static function all(): array
    {
        return [
            'RF01' => 'Ordinario',
            'RF02' => 'Contribuenti minimi',
            'RF04' => 'Produttori agricoli e attività agricole connesse',
            'RF05' => 'Vendita sali e tabacchi',
            'RF06' => 'Commercio fiammiferi',
            'RF07' => 'Editoria',
            'RF08' => 'Telefonia e telecomunicazioni',
            'RF09' => 'Rivendita documenti di viaggio e sosta',
            'RF10' => 'Intrattenimenti, giochi e altre attività',
            'RF11' => 'Agenzie di viaggio e turismo',
            'RF12' => 'Agriturismo',
            'RF13' => 'Vendite a domicilio',
            'RF14' => 'Rivendita beni usati, arte e antiquariato',
            'RF15' => 'Agenzie di vendite all\'asta di beni usati',
            'RF16' => 'IVA per cassa P.A.',
            'RF17' => 'IVA per cassa',
            'RF18' => 'Altro',
            'RF19' => 'Forfettario',
            'RF20' => 'Transfrontaliero di franchigia IVA',
            'RF21' => 'Forfetario di APS e ODV (art. 86 D.Lgs. 117/2017)',
        ];
    }

    public static function isValid(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::all());
    }

    /**
     * Il codice da scrivere nel documento.
     *
     * In ordine: quello scelto sull'azienda; il vecchio campo personalizzato
     * dell'utente, se qualcuno lo usa ancora; RF19 per chi ha la forma
     * «forfettario»; RF01 negli altri casi. Un valore non riconosciuto non
     * passa: finirebbe nel file e lo SdI scarterebbe la fattura.
     *
     * @param array<string, mixed> $company
     */
    public static function resolve(array $company, ?string $legacyCustom = null): string
    {
        $chosen = strtoupper(trim((string) ($company['company_regime_fiscale'] ?? '')));
        if (self::isValid($chosen)) {
            return $chosen;
        }

        $legacy = strtoupper(trim((string) $legacyCustom));
        if (self::isValid($legacy)) {
            return $legacy;
        }

        return (string) ($company['company_form'] ?? '') === 'forfettario' ? 'RF19' : 'RF01';
    }
}
