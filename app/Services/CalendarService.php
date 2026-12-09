<?php

namespace App\Services;

use App\Libraries\StampDutyReport;
use App\Models\CompanyModel;
use App\Models\F24Model;
use App\Models\InvoiceModel;
use App\Models\TaskModel;

/**
 * CalendarService — aggrega le scadenze dell'app in una forma unica.
 *
 * Tre fonti che oggi vivono in pagine separate (Scadenzario, F24, Attività)
 * e non si vedono mai insieme: qui diventano una lista di eventi omogenei,
 * usata sia dalla pagina Calendario sia dal feed .ics. Un solo posto dove
 * "cos'è una scadenza" è definito, cosi' la vista e l'export non possono
 * divergere.
 */
class CalendarService
{
    /**
     * Fasce dell'elenco, per distanza dalla scadenza: la stessa divisione del
     * vecchio Scadenzario (scadute, entro 7 giorni, entro 30, oltre).
     *
     * @var array<string, array{label: string, class: string}>
     */
    public const BUCKETS = [
        'overdue' => ['label' => 'Scadute',        'class' => 'danger'],
        'week'    => ['label' => 'Entro 7 giorni', 'class' => 'warning'],
        'month'   => ['label' => 'Entro 30 giorni', 'class' => 'info'],
        'later'   => ['label' => 'Oltre 30 giorni', 'class' => 'neutral'],
    ];

    /**
     * Tutte le scadenze aperte, in un'unica lista.
     *
     * @return list<array{
     *     type: string, id: int, date: string, title: string,
     *     amount: float|null, overdue: bool, url: string
     * }>
     */
    public function events(): array
    {
        $events = [];

        foreach ((new InvoiceModel())->getDueSchedule() as $row) {
            $events[] = [
                'type'    => 'invoice',
                // Le rate hanno id negativo e distinto: nel feed .ics l'UID
                // nasce da tipo e id.
                'id'      => empty($row['installment'])
                    ? (int) $row['invoice_id']
                    : -((int) $row['invoice_id'] * 100 + (int) $row['installment']),
                'date'    => substr((string) $row['invoice_date_due'], 0, 10),
                'title'   => trans('invoice', '', 'Fattura') . ' '
                    . ($row['invoice_number'] ?: ('#' . $row['invoice_id']))
                    . (empty($row['installment']) ? '' : ' (' . trans('installment', '', 'Rata') . ' ' . $row['installment'] . '/' . $row['installment_count'] . ')')
                    . ' — ' . trim($row['client_name'] . ' ' . $row['client_surname']),
                'amount'  => (float) $row['invoice_balance'],
                'overdue' => (int) $row['days_overdue'] > 0,
                'url'     => site_url('invoices/view/' . $row['invoice_id']),
                // Per l'elenco: i comandi «Incassa» e «Sollecita» e il totale
                // della fattura. Griglia e feed .ics non li leggono.
                'invoice_id' => (int) $row['invoice_id'],
                'total'      => (float) $row['invoice_total'],
                'paid'       => (float) $row['invoice_paid'],
                'can_remind' => !empty($row['client_email']),
            ];
        }

        foreach ((new F24Model())->getAll(0, 'open') as $row) {
            $events[] = [
                'type'    => 'f24',
                'id'      => (int) $row['f24_id'],
                'date'    => substr((string) $row['f24_due_date'], 0, 10),
                'title'   => 'F24' . ($row['f24_period'] ? ' — ' . $row['f24_period'] : ''),
                'amount'  => $row['f24_amount'] !== null ? (float) $row['f24_amount'] : null,
                'overdue' => $row['f24_due_date'] < date('Y-m-d'),
                'url'     => site_url('f24/form/' . $row['f24_id']),
            ];
        }

        // Solo attività aperte con scadenza: is_overdue è già calcolato dalla
        // stessa regola corretta di TaskModel (fatturata non è mai in ritardo).
        foreach ((new TaskModel())->getAllWithProject('all') as $row) {
            if ((int) $row['task_status'] === 4 || empty($row['task_finish_date'])) {
                continue;
            }

            $events[] = [
                'type'    => 'task',
                'id'      => (int) $row['task_id'],
                'date'    => substr((string) $row['task_finish_date'], 0, 10),
                'title'   => trans('tasks', '', 'Attività') . ' — ' . $row['task_name'],
                'amount'  => $row['task_price'] !== null ? (float) $row['task_price'] : null,
                'overdue' => !empty($row['is_overdue']),
                'url'     => site_url('tasks/form/' . $row['task_id']),
            ];
        }

        // Bollo virtuale: il trimestre compare finché non ha la sua delega;
        // da lì in poi è la riga F24 a fare da scadenza, senza doppioni.
        $report    = new StampDutyReport();
        $companies = active_company_id()
            ? [active_company_id()]
            : array_map('intval', array_column((new CompanyModel())->findAll(), 'company_id'));

        foreach ($companies as $companyId) {
            foreach ([(int) date('Y') - 1, (int) date('Y')] as $year) {
                foreach ($report->forYear($year, $companyId) as $quarter) {
                    if ($quarter['amount'] <= 0 || $quarter['f24'] !== null) {
                        continue;
                    }

                    $events[] = [
                        'type'    => 'f24',
                        // Negativo: non deve coincidere con l'id di una delega,
                        // perché nel feed .ics l'UID nasce da tipo e id.
                        'id'      => -($companyId * 100000 + $year * 10 + $quarter['quarter']),
                        'date'    => $quarter['deadline'],
                        'title'   => $quarter['period'],
                        'amount'  => $quarter['amount'],
                        'overdue' => $quarter['deadline'] < date('Y-m-d'),
                        'url'     => site_url('stamp_duty?year=' . $year),
                    ];
                }
            }
        }

        usort($events, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);

        return $events;
    }

    /**
     * Le scadenze dell'elenco, raggruppate per fascia di ritardo.
     *
     * Pura: riceve gli eventi e la data di oggi. La fascia dipende dai giorni
     * fra oggi e la scadenza, non dal flag `overdue` della fonte: una
     * scadenza di oggi non è scaduta, e una attività in ritardo lo è per
     * data come una fattura. Le fasce restano nell'ordine di BUCKETS anche
     * vuote, così la vista le stampa sempre nella stessa sequenza.
     *
     * @param list<array<string, mixed>> $events
     *
     * @return array<string, array{label: string, class: string, events: list<array<string, mixed>>, total: float, count: int}>
     */
    public function agingBuckets(array $events, string $today): array
    {
        $buckets = [];

        foreach (self::BUCKETS as $key => $meta) {
            $buckets[$key] = $meta + ['events' => [], 'total' => 0.0, 'count' => 0];
        }

        $base = new \DateTimeImmutable($today);

        foreach ($events as $event) {
            // Giorni mancanti alla scadenza: negativo = in ritardo.
            $left = (int) $base->diff(new \DateTimeImmutable($event['date']))->format('%r%a');

            $key = match (true) {
                $left < 0   => 'overdue',
                $left <= 7  => 'week',
                $left <= 30 => 'month',
                default     => 'later',
            };

            $buckets[$key]['events'][] = $event + ['days_left' => $left];
            $buckets[$key]['total']   += (float) ($event['amount'] ?? 0);
            $buckets[$key]['count']++;
        }

        return $buckets;
    }

    /**
     * Una pagina dell'elenco, tagliata sulla sequenza delle righe nell'ordine
     * delle fasce. Si pagina dopo aver diviso: conteggio e totale di ogni
     * fascia restano quelli di tutte le sue scadenze, e una pagina a cavallo
     * di due fasce mostra il pezzo di ciascuna. Le fasce senza righe in
     * questa pagina restano con `events` vuoto, e la vista le salta.
     *
     * Prima l'elenco stampava tutte le scadenze aperte in una volta: con
     * qualche centinaio di fatture la pagina si allungava senza fine.
     *
     * @param array<string, array{events: list<array<string, mixed>>, total: float, count: int}> $buckets
     *
     * @return array<string, array{events: list<array<string, mixed>>, total: float, count: int}>
     */
    public function pageBuckets(array $buckets, int $page, int $perPage): array
    {
        $perPage = max(1, $perPage);
        $first   = (max(1, $page) - 1) * $perPage;
        $last    = $first + $perPage;
        $offset  = 0;

        foreach ($buckets as $key => $bucket) {
            $size = count($bucket['events']);
            $from = max(0, $first - $offset);
            $to   = min($size, $last - $offset);

            $buckets[$key]['events'] = $to > $from
                ? array_slice($bucket['events'], $from, $to - $from)
                : [];

            $offset += $size;
        }

        return $buckets;
    }

    /**
     * I numeri in testa all'elenco: quante scadenze aperte, quanto c'è da
     * incassare e quanto di quel credito è già scaduto.
     *
     * Le ultime due riguardano solo le fatture. La pagina junta scadenze da
     * incassare e da versare (F24, bollo), e sommarle in una cifra sola diceva
     * poco: «Scaduto» arrivava a mettere insieme imposte da versare e crediti
     * da incassare. F24 e bollo restano nelle fasce, col loro totale.
     *
     * @param array<string, array{events: list<array<string, mixed>>, total: float, count: int}> $buckets
     *
     * @return array{open: int, receivable: float, overdue: float}
     */
    public function agingSummary(array $buckets): array
    {
        $summary = ['open' => 0, 'receivable' => 0.0, 'overdue' => 0.0];

        foreach ($buckets as $key => $bucket) {
            $summary['open'] += $bucket['count'];

            foreach ($bucket['events'] as $event) {
                if ($event['type'] !== 'invoice') {
                    continue;
                }

                $amount = (float) ($event['amount'] ?? 0);
                $summary['receivable'] += $amount;

                if ($key === 'overdue') {
                    $summary['overdue'] += $amount;
                }
            }
        }

        return $summary;
    }

    /**
     * Solo le scadenze di un tipo ('invoice', 'f24', 'task'); un tipo vuoto o
     * sconosciuto le lascia tutte.
     *
     * @param list<array<string, mixed>> $events
     *
     * @return list<array<string, mixed>>
     */
    public function filterByType(array $events, string $type): array
    {
        if (!in_array($type, ['invoice', 'f24', 'task'], true)) {
            return $events;
        }

        return array_values(array_filter($events, static fn (array $e): bool => $e['type'] === $type));
    }

    /**
     * Solo le scadenze dell'anno indicato, per data di scadenza; 0 o negativo
     * le lascia tutte.
     *
     * Era nel controller, dove non si poteva provare senza HTTP. L'anno arriva
     * dalla barra in alto (selected_year()): 0 = tutti gli anni.
     *
     * @param list<array<string, mixed>> $events
     *
     * @return list<array<string, mixed>>
     */
    public function filterByYear(array $events, int $year): array
    {
        if ($year <= 0) {
            return $events;
        }

        return array_values(array_filter(
            $events,
            static fn (array $e): bool => (int) substr((string) $e['date'], 0, 4) === $year
        ));
    }

    /**
     * Eventi raggruppati per giorno (Y-m-d), per la griglia mensile.
     *
     * Riceve gli eventi già letti: la pagina li carica una volta sola, per la
     * griglia e per il riepilogo del mese.
     *
     * @param list<array<string, mixed>> $events
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function byDay(array $events): array
    {
        $byDay = [];

        foreach ($events as $event) {
            $byDay[$event['date']][] = $event;
        }

        return $byDay;
    }

    /**
     * Eventi come feed iCalendar (RFC 5545), tutti a giornata intera.
     *
     * Sola lettura per costruzione: genera solo VEVENT, non ne legge mai.
     * Un client CalDAV o Google Calendar che sottoscrive questo URL non può
     * scrivere nulla nell'app — il rischio di un sync bidirezionale rotto
     * (eventi duplicati, cancellazioni propagate per errore) non esiste
     * perché qui non c'è nessun "indietro".
     *
     * @param list<array{type: string, id: int, date: string, title: string, amount: float|null, overdue: bool, url: string}> $events
     */
    public function toIcs(array $events, string $calendarName): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Invoice+//Calendario Scadenze//IT',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $this->escape($calendarName),
            // Suggerimento di aggiornamento per i client che lo rispettano
            // (Google e Apple Calendario tra questi): senza, la sottoscrizione
            // resta comunque valida ma il client sceglie da solo la cadenza.
            'X-PUBLISHED-TTL:PT6H',
            'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
        ];

        foreach ($events as $event) {
            $date = str_replace('-', '', $event['date']);

            // UID stabile: lo stesso evento deve avere lo stesso UID a ogni
            // rigenerazione del feed, altrimenti ogni sync lo ricrea come
            // nuovo invece di aggiornarlo.
            $uid = $event['type'] . '-' . $event['id'] . '@invoiceplane.local';

            $summary = $event['title'];
            if ($event['amount'] !== null) {
                // Non format_currency(): legge il formato numerico dalle
                // impostazioni (query al database), e la generazione del feed
                // deve poter girare — ed essere testata — senza. Stesso motivo
                // per cui FinanceService non lo usa (vedi il suo commento).
                $summary .= ' (' . $this->money($event['amount']) . ')';
            }
            if ($event['overdue']) {
                $summary = '⚠ ' . $summary;
            }

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $uid;
            $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z');
            // VALUE=DATE: evento a giornata intera, non un orario preciso —
            // le scadenze di questa app non ne hanno uno.
            $lines[] = 'DTSTART;VALUE=DATE:' . $date;
            $lines[] = 'SUMMARY:' . $this->escape($summary);
            $lines[] = 'URL:' . $event['url'];
            $lines[] = 'STATUS:CONFIRMED';
            $lines[] = 'TRANSP:TRANSPARENT';
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        // CRLF e piegatura righe a 75 ottetti: RFC 5545 le richiede entrambe,
        // e Google Calendar scarta silenziosamente le righe che le violano
        // invece di segnalare un errore — un evento sparirebbe senza spiegazione.
        return implode("\r\n", array_map([$this, 'fold'], $lines)) . "\r\n";
    }

    /** Importo in un evento: fisso in euro, non dal formato delle impostazioni. */
    private function money(float $value): string
    {
        return '€' . number_format($value, 2, ',', '.');
    }

    /** Escape dei caratteri riservati iCalendar (RFC 5545 §3.3.11). */
    private function escape(string $value): string
    {
        return str_replace(
            ["\\", "\n", ",", ";"],
            ["\\\\", "\\n", "\\,", "\\;"],
            $value
        );
    }

    /** Piega una riga oltre i 75 ottetti con continuazione a spazio iniziale. */
    private function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $chunks = [];
        $rest   = $line;

        while (strlen($rest) > 75) {
            // Il taglio e' a ottetti (lo impone la RFC), ma non deve cadere in
            // mezzo a un carattere UTF-8: un titolo con un accento nel punto
            // sbagliato produceva una sequenza non valida a cavallo delle due
            // righe, e Google Calendar scarta in silenzio le righe malformate,
            // quindi l'evento spariva dal feed senza alcun errore. Si arretra
            // finche' il byte successivo e' di continuazione (10xxxxxx).
            $take = 75;

            while ($take > 0 && (ord($rest[$take]) & 0xC0) === 0x80) {
                $take--;
            }

            $chunks[] = substr($rest, 0, $take);
            $rest     = ' ' . substr($rest, $take);
        }
        $chunks[] = $rest;

        return implode("\r\n", $chunks);
    }
}
