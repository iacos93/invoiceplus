<?php

namespace App\Services;

use App\Controllers\Mailer;
use App\Libraries\EmailTracking;
use App\Libraries\MailLayout;
use App\Libraries\MailTemplate;
use App\Models\EmailTemplateModel;
use App\Models\InvoiceModel;

/**
 * Solleciti automatici di pagamento: chi, quando, e l'invio.
 *
 * Sono opzionali a due livelli — un interruttore nelle impostazioni e la scelta
 * cliente per cliente — perché un sollecito è una decisione su una relazione,
 * non su una fattura: una scuola che paga a 90 giorni non va trattata come un
 * privato in ritardo. Per questo il programma non sceglie da solo i
 * destinatari, e la pagina «Solleciti in programma» mostra cosa partirebbe
 * prima che parta.
 *
 * La regola è una funzione pura (`decide()`), così la pagina di anteprima e
 * l'invio non possono divergere.
 */
final class ReminderService
{
    public const INVIO     = 'invio';
    public const ATTESA    = 'attesa';
    public const ESCLUSA   = 'esclusa';

    /** Tetto per giro e per azienda: attivare la funzione con molte fatture scadute non deve spedire una raffica. */
    public const MAX_PER_GIRO = 30;

    /**
     * @return array{days_after: int, repeat_days: int, max: int}
     */
    public static function params(): array
    {
        $valore = static fn (string $chiave, int $predefinito): int => max(1, (int) get_setting($chiave, $predefinito) ?: $predefinito);

        return [
            'days_after'  => $valore('auto_reminders_days_after', 7),
            'repeat_days' => $valore('auto_reminders_repeat_days', 14),
            'max'         => $valore('auto_reminders_max', 3),
        ];
    }

    /**
     * Cosa fare di una fattura scaduta di un cliente che ha scelto i solleciti.
     *
     * @param array<string, mixed>                                $fattura riga dei candidati
     * @param array{days_after: int, repeat_days: int, max: int}  $p
     *
     * @return array{stato: string, quando: ?string, motivo: ?string}
     */
    public static function decide(array $fattura, array $p, string $oggi): array
    {
        if (trim((string) ($fattura['client_email'] ?? '')) === '') {
            return ['stato' => self::ESCLUSA, 'quando' => null, 'motivo' => 'Il cliente non ha un indirizzo email'];
        }

        $inviati = (int) ($fattura['invoice_reminder_count'] ?? 0);

        if ($inviati >= $p['max']) {
            return ['stato' => self::ESCLUSA, 'quando' => null, 'motivo' => 'Raggiunto il massimo di ' . $p['max'] . ' solleciti'];
        }

        $primo = (new \DateTimeImmutable((string) $fattura['invoice_date_due']))->modify('+' . $p['days_after'] . ' days');
        $ultimo = trim((string) ($fattura['invoice_last_reminder_sent'] ?? ''));

        // Anche un sollecito mandato a mano conta: il successivo parte dopo
        // l'intervallo, non il giorno dopo.
        $quando = $ultimo !== ''
            ? max($primo, (new \DateTimeImmutable($ultimo))->modify('+' . $p['repeat_days'] . ' days'))
            : $primo;

        $data = $quando->format('Y-m-d');

        return ['stato' => $data <= $oggi ? self::INVIO : self::ATTESA, 'quando' => $data, 'motivo' => null];
    }

    /**
     * Fatture scadute e aperte dei clienti che hanno scelto i solleciti, con la
     * decisione già presa. Ristrette all'azienda indicata, o a quella attiva.
     *
     * @return list<array<string, mixed>>
     */
    public function plan(?int $companyId = null, ?string $oggi = null): array
    {
        $oggi ??= date('Y-m-d');
        $p      = self::params();
        $db     = \Config\Database::connect();

        $builder = $db->table('ip_invoices i')
            ->select('i.invoice_id, i.invoice_number, i.invoice_date_due, i.invoice_last_reminder_sent, i.invoice_reminder_count, '
                . 'i.company_id, i.client_id, a.invoice_balance, c.client_name, c.client_surname, c.client_email')
            ->join('ip_invoice_amounts a', 'a.invoice_id = i.invoice_id')
            ->join('ip_clients c', 'c.client_id = i.client_id')
            ->whereNotIn('i.invoice_status_id', [1, 4])
            ->where('a.invoice_balance >', 0)
            ->where('i.invoice_date_due <', $oggi)
            ->where('c.client_auto_reminders', 'yes')
            ->orderBy('i.invoice_date_due', 'ASC');

        if ($companyId !== null) {
            $builder->where('i.company_id', $companyId);
        } else {
            scope_builder_to_company($builder, 'i');
        }

        $out = [];

        foreach ($builder->get()->getResultArray() as $fattura) {
            $out[] = $fattura + ['decisione' => self::decide($fattura, $p, $oggi)];
        }

        return $out;
    }

    /**
     * Invia i solleciti dovuti oggi per un'azienda.
     *
     * @return array{inviati: int, falliti: int, rimasti: int, numeri: list<string>}
     */
    public function run(int $companyId, ?string $oggi = null): array
    {
        $esito = ['inviati' => 0, 'falliti' => 0, 'rimasti' => 0, 'numeri' => []];

        $dovuti = array_values(array_filter(
            $this->plan($companyId, $oggi),
            static fn (array $f): bool => $f['decisione']['stato'] === self::INVIO,
        ));

        foreach ($dovuti as $i => $fattura) {
            if ($i >= self::MAX_PER_GIRO) {
                $esito['rimasti'] = count($dovuti) - $i;
                break;
            }

            if ($this->send((int) $fattura['invoice_id'], $oggi)) {
                $esito['inviati']++;
                $esito['numeri'][] = (string) ($fattura['invoice_number'] ?: '#' . $fattura['invoice_id']);
            } else {
                $esito['falliti']++;
            }
        }

        return $esito;
    }

    /**
     * Compone e spedisce il sollecito di una fattura, come la schermata
     * manuale: stesso template «in ritardo» (o il testo predefinito), stesso
     * PDF, stesso tracciamento. Se parte, registra data e numero di solleciti.
     */
    public function send(int $invoiceId, ?string $oggi = null): bool
    {
        $oggi ??= date('Y-m-d');
        $model   = new InvoiceModel();
        $fattura = $model->getById($invoiceId);

        if (! $fattura || trim((string) ($fattura['client_email'] ?? '')) === '') {
            return false;
        }

        // Come nei cron: senza sessione l'azienda attiva è quella della fattura,
        // da cui dipendono casella di invio, logo e template.
        if (! empty($fattura['company_id'])) {
            session()->set('active_company_id', (int) $fattura['company_id']);
        }

        $sender = system_email_sender();

        if (empty($sender['sender_email'])) {
            log_message('warning', 'Solleciti automatici: fattura #' . $invoiceId . ' non sollecitata, nessuna casella di invio configurata');

            return false;
        }

        $mailer     = new Mailer();
        $templateId = (int) get_setting('email_invoice_template_overdue', 0);
        $template   = ($templateId ? (new EmailTemplateModel())->find($templateId) : null) ?: Mailer::defaultReminderTemplate();
        $dati       = $mailer->invoiceTemplateData($fattura);

        $subject = $mailer->parseTemplate((string) ($template['email_template_subject'] ?? ''), $dati, false);
        $body    = $mailer->parseTemplate(htmlspecialchars_decode((string) ($template['email_template_body'] ?? '')), $dati);

        $email = \Config\Services::email(null, false);
        $email->initialize(build_mail_config($sender));
        $email->setFrom(system_mail_from(), (string) ($sender['sender_name'] ?? ''));
        $email->setTo((string) $fattura['client_email']);
        $email->setSubject($subject);

        $pdfTemplate = (string) get_setting('pdf_invoice_template_overdue', '') ?: (string) get_setting('pdf_invoice_template', 'default');
        $builder     = new \App\Services\DocumentPdfBuilder();
        $nomeFile    = $builder->invoiceFilename($fattura);
        $percorso    = WRITEPATH . 'uploads/' . $nomeFile;

        // Un sollecito senza la fattura da pagare è peggio di nessun sollecito:
        // se il PDF non si genera, non parte niente e il giro successivo riprova.
        try {
            file_put_contents($percorso, pdf_create($builder->invoice($fattura, $pdfTemplate), $nomeFile, false));
        } catch (\Throwable $e) {
            log_message('error', 'Solleciti automatici: PDF della fattura #' . $invoiceId . ' non generato: ' . $e->getMessage());

            return false;
        }

        $email->attach($percorso);

        $tracking = new EmailTracking();
        $track    = $tracking->start(EmailTracking::TYPE_INVOICE, $invoiceId, (string) $fattura['client_email'], $subject, (int) ($fattura['company_id'] ?? 0) ?: null);
        $html     = MailLayout::wrap(
            MailTemplate::toHtml($body),
            MailLayout::fromCompany(document_company($fattura), (string) get_setting('invoice_logo', '')),
            $track !== null ? $tracking->privacyNotice() : '',
        );

        if ($track !== null) {
            $html = $tracking->appendPixel($html, $track);
        }

        $email->setMailType('html');
        $email->setMessage($html);
        $email->setAltMessage($tracking->altMessage($body, $track));

        $inviata = $email->send();

        @unlink($percorso);

        if ($track !== null) {
            $inviata ? $tracking->markSent((int) $track['track_id']) : $tracking->discard((int) $track['track_id']);
        }

        if (! $inviata) {
            log_message('error', 'Solleciti automatici: fattura #' . $invoiceId . ' non sollecitata, il server di posta ha rifiutato il messaggio');

            return false;
        }

        $model->update($invoiceId, [
            'invoice_last_reminder_sent' => $oggi,
            'invoice_reminder_count'     => (int) ($fattura['invoice_reminder_count'] ?? 0) + 1,
        ]);

        return true;
    }
}
