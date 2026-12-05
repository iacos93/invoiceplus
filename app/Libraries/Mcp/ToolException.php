<?php

namespace App\Libraries\Mcp;

/**
 * Errore di un tool che il client deve leggere così com'è.
 *
 * Il server MCP non espone i dettagli delle eccezioni interne (SQLSTATE,
 * nomi di tabelle, percorsi): quelli finiscono nel log con un identificativo
 * breve. Un errore invece previsto — un id inesistente, un documento
 * bloccato, un parametro mancante o non valido — è la risposta che serve
 * all'agente per correggere la chiamata, e va restituita senza identificativo.
 *
 * Usare questa eccezione per i rifiuti deliberati; lasciare le altre
 * eccezioni a McpTools::internalError(), che le nasconde.
 */
final class ToolException extends \RuntimeException
{
}
