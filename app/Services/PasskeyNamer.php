<?php

namespace App\Services;

/**
 * Il nome con cui una passkey compare nell'elenco dell'utente.
 *
 * Prima lo scriveva l'utente in un campo accanto al pulsante, e chi lo
 * lasciava vuoto si ritrovava la passkey col proprio nome e cognome: due
 * passkey, due righe identiche, e nessun modo di capire quale togliere. Ora
 * il nome lo compone il programma da quello che sa al momento della
 * registrazione — browser, sistema e data — e se esiste già uguale aggiunge
 * un numero.
 *
 * Pura: riceve la stringa dello user agent e la data già formattata, così si
 * prova senza richiesta HTTP.
 */
final class PasskeyNamer
{
    /**
     * @param list<string> $esistenti nomi già presenti per lo stesso utente
     */
    public static function name(string $userAgent, string $data, array $esistenti = []): string
    {
        $browser = self::browser($userAgent);
        $sistema = self::sistema($userAgent);

        $dove = match (true) {
            $browser !== '' && $sistema !== '' => $browser . ' su ' . $sistema,
            $browser !== ''                    => $browser,
            $sistema !== ''                    => $sistema,
            default                            => 'Passkey',
        };

        $base = $dove . ' · ' . $data;
        $nome = $base;

        for ($n = 2; in_array($nome, $esistenti, true); $n++) {
            $nome = $base . ' (' . $n . ')';
        }

        return $nome;
    }

    private static function browser(string $ua): string
    {
        // L'ordine conta: Edge e Opera dichiarano anche Chrome, e Chrome
        // dichiara anche Safari.
        return match (true) {
            str_contains($ua, 'Edg/'), str_contains($ua, 'EdgA/'), str_contains($ua, 'EdgiOS/') => 'Edge',
            str_contains($ua, 'OPR/'), str_contains($ua, 'Opera')                                 => 'Opera',
            str_contains($ua, 'Firefox/'), str_contains($ua, 'FxiOS/')                           => 'Firefox',
            str_contains($ua, 'Chrome/'), str_contains($ua, 'CriOS/')                            => 'Chrome',
            str_contains($ua, 'Safari/')                                                         => 'Safari',
            default                                                                              => '',
        };
    }

    private static function sistema(string $ua): string
    {
        // iPhone e iPad prima di Mac: l'iPad con la «versione desktop» dice
        // Macintosh, ma il caso comune dichiara il proprio nome.
        return match (true) {
            str_contains($ua, 'iPhone')                          => 'iPhone',
            str_contains($ua, 'iPad')                            => 'iPad',
            str_contains($ua, 'Android')                         => 'Android',
            str_contains($ua, 'CrOS')                            => 'ChromeOS',
            str_contains($ua, 'Macintosh'), str_contains($ua, 'Mac OS X') => 'Mac',
            str_contains($ua, 'Windows')                         => 'Windows',
            str_contains($ua, 'Linux')                           => 'Linux',
            default                                              => '',
        };
    }
}
