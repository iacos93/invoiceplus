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
     * Le forme aziendali per cui un codice vale.
     *
     * La forma dice il regime di tassazione del reddito: RF19 è il forfettario
     * e non convive con nessun altro codice, perché chi ne usufruisce non può
     * adottare un regime speciale IVA (art. 1, comma 57, lett. b), L.
     * 190/2014). RF01 è l'ordinario delle altre due forme, che possono però
     * usare anche gli altri codici compatibili — RF04–RF15, RF17, RF18,
     * RF20 — perché quelli dipendono dall'attività e non dalla forma.
     *
     * Restano fuori tre codici che nessuna delle forme previste può usare:
     * RF02 (contribuenti minimi: solo persone fisiche e non più accessibile),
     * RF16 (IVA per cassa della P.A.: è una regola delle fatture alla
     * pubblica amministrazione, non il regime dell'azienda) e RF21
     * (forfetario di APS e ODV, ammesso dall'11 gennaio 2027). Non compaiono
     * nella tendina; un valore rimasto da prima viene scartato come gli altri
     * incompatibili.
     *
     * @return list<string>
     */
    public static function formsFor(string $code): array
    {
        return match (strtoupper(trim($code))) {
            'RF19' => ['forfettario'],
            'RF01', 'RF04', 'RF05', 'RF06', 'RF07', 'RF08', 'RF09', 'RF10',
            'RF11', 'RF12', 'RF13', 'RF14', 'RF15', 'RF17', 'RF18', 'RF20'
                => ['semplificato', 'societa_capitali'],
            default => [],
        };
    }

    /**
     * I codici che la tendina può offrire per una forma aziendale.
     *
     * @return array<string, string> codice => descrizione
     */
    public static function forForm(?string $form): array
    {
        // Forma assente o sconosciuta = quella che il resto dell'applicazione
        // usa come ripiego (FinanceReport::forYear), così la tendina non
        // resta vuota su un'azienda creata prima che il campo esistesse.
        $form = in_array($form, ['forfettario', 'semplificato', 'societa_capitali'], true)
            ? $form
            : 'semplificato';

        return array_filter(
            self::all(),
            static fn (string $codice): bool => in_array($form, self::formsFor($codice), true),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Il codice che la forma produce da sola, quando non ne è stato scelto uno.
     */
    public static function automaticForForm(?string $form): string
    {
        return (string) $form === 'forfettario' ? 'RF19' : 'RF01';
    }

    /**
     * Il codice da salvare per la forma scelta, e quello scartato.
     *
     * «auto» è la voce dell'automatico e si salva come vuoto. Un codice valido
     * ma di un'altra forma non si salva: è la forma l'ultima parola, e quel
     * codice uscirebbe nel file. Il secondo valore dice quale è stato
     * scartato (null se nessuno), così la scheda può avvisare invece di
     * correggere in silenzio. Un codice fuori elenco resta com'è: lo rifiuta
     * la validazione dell'azienda.
     *
     * @return array{0: string, 1: string|null}
     */
    public static function normalize(?string $code, ?string $form): array
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '' || $code === 'AUTO') {
            return ['', null];
        }

        if (self::isValid($code) && ! self::fitsForm($code, $form)) {
            return ['', $code];
        }

        return [$code, null];
    }

    /**
     * Se un codice può stare con la forma aziendale scelta.
     *
     * Vuoto (automatico) va sempre bene; un codice fuori elenco no.
     */
    public static function fitsForm(?string $code, ?string $form): bool
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' || array_key_exists($code, self::forForm($form));
    }

    /**
     * Il codice da scrivere nel documento.
     *
     * In ordine: quello scelto sull'azienda; il vecchio campo personalizzato
     * dell'utente, se qualcuno lo usa ancora; RF19 per chi ha la forma
     * «forfettario»; RF01 negli altri casi. Un valore non riconosciuto non
     * passa: finirebbe nel file e lo SdI scarterebbe la fattura. Lo stesso
     * vale per un codice rimasto da una forma precedente (un RF19 su una
     * società di capitali): è come se non fosse stato scelto, perché la forma
     * è l'ultima parola.
     *
     * @param array<string, mixed> $company
     */
    public static function resolve(array $company, ?string $legacyCustom = null): string
    {
        $form   = $company['company_form'] ?? null;
        $chosen = strtoupper(trim((string) ($company['company_regime_fiscale'] ?? '')));

        if (self::isValid($chosen) && self::fitsForm($chosen, $form)) {
            return $chosen;
        }

        $legacy = strtoupper(trim((string) $legacyCustom));
        if (self::isValid($legacy) && self::fitsForm($legacy, $form)) {
            return $legacy;
        }

        return self::automaticForForm($form);
    }
}
