<?php

namespace App\Libraries;

/**
 * L'email d'invito al portale clienti.
 *
 * Esce con il guscio delle altre email (MailLayout) e dalla casella di
 * sistema, come il reset password. Il corpo sta in body(), separato
 * dall'invio, così il testo si verifica senza un server di posta.
 */
final class PortalInviteMail
{
    public function subject(string $azienda): string
    {
        return trans('portal_invite_subject', '', 'Accesso al portale clienti') . ' · ' . $azienda;
    }

    public function body(string $link, string $nome, string $azienda, string $scade): string
    {
        return view('emails/portal_invite', [
            'link'    => $link,
            'nome'    => $nome,
            'azienda' => $azienda,
            'scade'   => $scade,
        ]);
    }

    public function send(string $to, string $link, string $nome, string $scade): bool
    {
        $sender = system_email_sender();

        if (empty($sender['sender_email'])) {
            log_message('error', 'Invito al portale non inviato: nessuna casella di invio configurata (Impostazioni > Email e mittenti)');

            return false;
        }

        $azienda = (new SystemNotifier())->companyName();
        $html    = MailLayout::wrap(
            $this->body($link, $nome, $azienda, $scade),
            MailLayout::fromCompany(active_company(), (string) get_setting('invoice_logo', ''))
        );

        $email = \Config\Services::email(null, false);
        $email->initialize(build_mail_config($sender));
        $email->setFrom(system_mail_from(), $azienda);
        $email->setTo($to);
        $email->setSubject($this->subject($azienda));
        $email->setMailType('html');
        $email->setMessage($html);
        $email->setAltMessage((new EmailTracking())->htmlToText($html));

        return $email->send();
    }
}
