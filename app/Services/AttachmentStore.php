<?php

namespace App\Services;

/**
 * Salva un allegato: il file sul disco e la sua riga in ip_uploads, o nessuno
 * dei due.
 *
 * Prima la riga si scriveva per prima e nessuno dei due esiti si guardava: con
 * il disco pieno o la cartella non scrivibile l'utente leggeva «File caricato
 * correttamente», l'elenco mostrava l'allegato e il download rispondeva 404.
 * L'ordine adesso è il file prima della riga, perché un file senza riga si
 * toglie senza conseguenze, mentre una riga senza file promette qualcosa che
 * non c'è. Le due operazioni arrivano come funzioni, così la regola si prova
 * senza HTTP né database.
 */
final class AttachmentStore
{
    /**
     * @param callable(): bool $move   sposta il file caricato; vero se c'è riuscito
     * @param callable(): int  $record scrive la riga; id della riga, 0 se rifiutata
     *
     * @return string|null il motivo per cui l'allegato non è stato salvato, null se salvato
     */
    public static function save(callable $move, callable $record, string $diskPath): ?string
    {
        try {
            $moved = (bool) $move();
        } catch (\Throwable $e) {
            log_message('error', 'Allegato non spostato in ' . $diskPath . ': ' . $e->getMessage());
            $moved = false;
        }

        if (!$moved || !is_file($diskPath)) {
            return 'Il file non si è potuto salvare sul server: allegato non caricato';
        }

        try {
            $id = (int) $record();
        } catch (\Throwable $e) {
            log_message('error', 'Allegato non registrato: ' . $e->getMessage());
            $id = 0;
        }

        if ($id <= 0) {
            // Il file è già sul disco: senza la sua riga nessuno lo vedrebbe
            // né lo cancellerebbe, e bloccherebbe un nuovo caricamento con lo
            // stesso nome («Esiste già un file con questo nome»).
            @unlink($diskPath);

            return 'L\'allegato non si è potuto registrare: allegato non caricato';
        }

        return null;
    }
}
