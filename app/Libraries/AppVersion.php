<?php

namespace App\Libraries;

/**
 * La versione dell'applicazione, letta dal CHANGELOG.
 *
 * La procedura di rilascio chiude gia' `## [Non pubblicata]` con numero e
 * data: leggere quella riga evita una costante da ricordarsi di alzare a
 * parte, che prima o poi resterebbe indietro. Il file arriva sul server con il
 * codice, quindi non serve Git a runtime. Fra una release e l'altra si vede
 * l'ultima pubblicata.
 */
class AppVersion
{
    /**
     * Prima sezione numerata del changelog (es. "v0.19.0"), oppure null se il
     * file manca o non ne ha: la pagina deve uscire comunque.
     */
    public static function fromChangelog(string $path = ROOTPATH . 'CHANGELOG.md'): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $file = new \SplFileObject($path);

        // Riga per riga e fino al primo riscontro: il file cresce a ogni
        // release, la versione che serve sta in testa.
        foreach ($file as $line) {
            if (preg_match('/^## \[(v\d+(?:\.\d+)+)\]/', (string) $line, $found) === 1) {
                return $found[1];
            }
        }

        return null;
    }
}
