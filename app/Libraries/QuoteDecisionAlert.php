<?php

namespace App\Libraries;

use App\Models\ClientModel;
use App\Services\AuditLog;

/**
 * Avviso al titolare quando un cliente approva o rifiuta un preventivo.
 *
 * Prima la decisione cambiava lo stato e basta: chi aveva mandato il
 * preventivo lo scopriva solo riaprendo l'elenco, magari giorni dopo. Una
 * risposta del cliente è il momento in cui si deve agire (preparare la
 * fattura, o richiamare), quindi arriva una mail, e la decisione resta anche
 * nel registro delle modifiche con chi l'ha presa e da dove.
 *
 * Mai una conseguenza sulla decisione: il cliente ha già risposto, e una mail
 * non partita non può trasformarla in un errore sulla sua pagina.
 */
final class QuoteDecisionAlert
{
    /**
     * @return array{subject: string, body: string}
     */
    public static function compose(bool $approvato, string $numero, string $cliente, string $totale, string $azienda, string $url): array
    {
        $quale = 'Il preventivo ' . $numero . ($cliente !== '' ? ' (' . $cliente . ')' : '');

        $testa = $approvato
            ? $quale . ' è stato APPROVATO dal cliente' . ($totale !== '' ? ', per un totale di ' . $totale : '') . '.'
            : $quale . ' è stato RIFIUTATO dal cliente.';

        $coda = $approvato
            ? 'Cosa fare: puoi trasformarlo in fattura dalla pagina del preventivo.'
            : 'Cosa fare: se vuoi capire il motivo, contatta il cliente; il preventivo resta consultabile ma non più approvabile.';

        return [
            'subject' => 'Preventivo ' . $numero . ($approvato ? ' approvato' : ' rifiutato') . ' — ' . $azienda,
            'body'    => $testa . "\n\n" . $coda . "\n\nApri il preventivo: " . $url . "\n\n" . $azienda,
        ];
    }

    /**
     * Registra la decisione e avvisa il titolare. Non lancia.
     *
     * @param array<string, mixed> $quote riga di ip_quotes prima della decisione
     */
    public static function afterDecision(array $quote, bool $approvato): void
    {
        try {
            $client  = ! empty($quote['client_id']) ? (new ClientModel())->find((int) $quote['client_id']) : null;
            $cliente = $client ? format_client($client) : '';
            $numero  = (string) ($quote['quote_number'] ?: '#' . $quote['quote_id']);
            $azienda = ! empty($quote['company_id']) ? (int) $quote['company_id'] : null;

            AuditLog::record(
                'update',
                'ip_quotes',
                (int) $quote['quote_id'],
                ['quote_status_id' => [(string) $quote['quote_status_id'], $approvato ? '4' : '5']],
                $numero,
                $azienda,
                self::attore($cliente),
            );

            if ($azienda !== null) {
                session()->set('active_company_id', $azienda);
            }

            $db  = \Config\Database::connect();
            $tot = $db->table('ip_quote_amounts')->select('quote_total')->where('quote_id', (int) $quote['quote_id'])->get()->getRowArray();

            $notifier = new SystemNotifier();
            $mail     = self::compose(
                $approvato,
                $numero,
                $cliente,
                $tot ? format_currency($tot['quote_total']) : '',
                $notifier->companyName(),
                site_url('quotes/view/' . (int) $quote['quote_id']),
            );

            $notifier->send($mail['subject'], $mail['body']);
        } catch (\Throwable $e) {
            log_message('error', 'Avviso di decisione sul preventivo {id} non inviato: {msg}', [
                'id' => $quote['quote_id'] ?? '?', 'msg' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Chi ha deciso: il cliente collegato al portale o, dal link pubblico,
     * il nome del cliente stesso.
     *
     * @return array{user_id: ?int, user_label: ?string, source: string}
     */
    private static function attore(string $cliente): array
    {
        $a = AuditLog::attore();

        if ($a['source'] === 'portale') {
            return $a;
        }

        return ['user_id' => null, 'user_label' => $cliente !== '' ? mb_substr($cliente, 0, 190) : null, 'source' => 'link'];
    }
}
