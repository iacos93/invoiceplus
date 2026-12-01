<?php

namespace App\Libraries;

/**
 * Il model ha rifiutato una riga di documento: il salvataggio va annullato per
 * intero. Il messaggio è scritto per l'utente, a differenza di quello delle
 * altre eccezioni che finisce solo nel log.
 */
class RigaRifiutataException extends \RuntimeException
{
}
