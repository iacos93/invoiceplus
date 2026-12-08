<?php

namespace App\Controllers;

use App\Libraries\BackupAlert;
use App\Libraries\MailLayout;
use App\Libraries\MailTemplate;
use App\Libraries\PublicEndpointThrottle;
use App\Models\CompanyModel;
use App\Models\InvoiceModel;
use App\Models\InvoiceRecurringModel;
use App\Services\CalendarService;
use App\Services\DocumentPdfBuilder;
use CodeIgniter\Email\Email;

/**
 * Cron controller
 *
 * Porting CI4 del controller Cron (CI3): generazione automatica delle
 * fatture ricorrenti (route pubblica /cron/recur/(:any) protetta dalla
 * cron key impostata nelle impostazioni) e polling delle ricevute SdI
 * sulla casella PEC (/cron/sdi_poll/(:any), stesso tipo di protezione).
 *
 * Si sono aggiunti i processi che la pagina "Scadenzario" promette ma che
 * nessuno eseguiva: riepilogo settimanale delle scadenze (/cron/digest) e
 * backup del database (/cron/backup). I solleciti delle fatture scadute NON
 * sono qui per scelta: si inviano a mano dalla fattura o dallo scadenzario
 * (Mailer::invoice si apre gia' come sollecito sulle fatture scadute). Tutti con la stessa protezione: URL segreto con cron key,
 * nessuna autenticazione di sessione — il cron gira senza utente.
 */
class Cron extends BaseController
{
    /**
     * Chiave cron dai canali ammessi, in ordine di preferenza:
     *
     * 1. header `X-Cron-Key`;
     * 2. header `Authorization: Bearer <chiave>`;
     * 3. parametro nel path, per i cron gia' installati con l'URL segreto.
     *
     * Gli header non finiscono nei log di accesso del webserver ne' nella
     * cronologia: il path si'. Il confronto resta cron_key_valid(), che e'
     * fail-closed e a tempo costante.
     *
     * Metodo statico e puro per poterlo provare senza una Request vera.
     *
     * @param array<string, string> $headers header gia' letti; i nomi sono
     *                                       normalizzati (case-insensitive)
     * @param string                $pathKey chiave dal path, usata come ripiego
     */
    public static function keyFromHeaders(array $headers, string $pathKey = ''): string
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            $normalized[strtolower(trim((string) $name))] = trim((string) $value);
        }

        $headerKey = $normalized['x-cron-key'] ?? '';

        if ($headerKey !== '') {
            return $headerKey;
        }

        $authorization = $normalized['authorization'] ?? '';

        if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            $bearer = trim($matches[1]);

            if ($bearer !== '') {
                return $bearer;
            }
        }

        return trim($pathKey);
    }

    /** Chiave cron della richiesta corrente (header prima del path). */
    private function cronKey(string $pathKey): string
    {
        return self::keyFromHeaders([
            'x-cron-key'    => $this->request->getHeaderLine('X-Cron-Key'),
            'authorization' => $this->request->getHeaderLine('Authorization'),
        ], $pathKey);
    }

    /**
     * Tetto per IP comune a tutte le azioni cron, applicato PRIMA della
     * chiave: anche un tentativo con chiave errata consuma il contatore.
     *
     * @return int|null secondi di Retry-After se la richiesta va rifiutata
     */
    private function throttleWait(): ?int
    {
        return PublicEndpointThrottle::guard(
            PublicEndpointThrottle::SCOPE_CRON,
            (string) $this->request->getIPAddress()
        );
    }

    /** Risposta 429 coerente per tutte le azioni cron. */
    private function tooManyRequests(int $wait): string
    {
        $this->response->setStatusCode(429)->setHeader('Retry-After', (string) $wait);

        return 'Troppe richieste: riprova più tardi';
    }

    /**
     * Lock advisory Postgres per evitare due esecuzioni sovrapposte dello
     * stesso cron (retry dopo timeout, doppia voce nel crontab, un giro
     * ancora in corso quando parte il successivo). Senza questo, recur() segue
     * un pattern leggi-poi-agisci-poi-segna senza lock: due esecuzioni
     * concorrenti possono leggere la stessa ricorrente scaduta prima che una
     * delle due scriva lo stato, generando due fatture per lo stesso periodo.
     *
     * Lock di sessione (non di transazione): si rilascia da solo a fine
     * connessione anche se il processo muore a meta', quindi un cron
     * bloccato non lascia il lock preso per sempre.
     */
    private function withCronLock(string $name, callable $work): string
    {
        $db = \Config\Database::connect();

        // Il lock esiste in forme diverse per motore: advisory lock su
        // PostgreSQL, GET_LOCK() su MySQL/MariaDB (anch'esso di sessione, si
        // libera se la connessione cade). Prima c'era solo la sintassi
        // PostgreSQL e su MySQL ogni giro di recur() finiva in errore 500.
        // SQLite (test) non ha lock con nome: un solo processo, si procede.
        [$acquire, $release] = match ($db->DBDriver) {
            'Postgre' => [
                "SELECT pg_try_advisory_lock(hashtext(?)::bigint) AS locked",
                "SELECT pg_advisory_unlock(hashtext(?)::bigint)",
            ],
            'MySQLi' => [
                'SELECT GET_LOCK(?, 0) AS locked',
                'SELECT RELEASE_LOCK(?)',
            ],
            default => [null, null],
        };

        $lockName = 'invoiceplus_cron_' . $name;

        // db_bool(): PostgreSQL restituisce 't'/'f', e (bool) 'f' è true —
        // un lock già preso da un altro giro risultava acquisito.
        if ($acquire !== null && !db_bool($db->query($acquire, [$lockName])->getRow()->locked ?? false)) {
            return 'Un\'altra esecuzione di "' . $name . '" e\' gia\' in corso, questo giro viene saltato.';
        }

        try {
            return $work();
        } finally {
            if ($release !== null) {
                $db->query($release, [$lockName]);
            }
        }
    }

    public function recur(string $cronKey)
    {
        if (($wait = $this->throttleWait()) !== null) {
            return $this->tooManyRequests($wait);
        }

        // Controllo della cron key (equivalente CI3), ora anche via header.
        if (!cron_key_valid($this->cronKey($cronKey))) {
            http_response_code(403);

            return 'Cron key non valida';
        }

        return $this->withCronLock('cron_recur', function () {
            return $this->doRecur();
        });
    }

    private function doRecur(): string
    {
        $recurringInvoices = (new InvoiceRecurringModel())->getActive();

        $created = 0;
        $failed  = 0;

        // Lettura una sola volta: è invariante rispetto al ciclo.
        $emailOnRecur = (int) get_setting('automatic_email_on_recur', 0) === 1;

        foreach ($recurringInvoices as $recurring) {
            $templateId   = (int) $recurring['invoice_id'];
            $newInvoiceId = null;

            // Un blocco per ricorrente: fattura, numero, prossima data e
            // righe passano insieme o non passano. Senza, una copia fallita
            // lasciava una fattura inviata vuota, il numero speso e il
            // periodo già avanzato. saveInTransaction() qui va bene anche
            // senza utente: la flashdata che ripulisce non esiste.
            $saved = $this->saveInTransaction(function () use ($templateId, &$newInvoiceId): void {
                $newInvoiceId = $this->generateRecurringInvoice($templateId);
            });

            if (!$saved) {
                // Il motivo è già nel log; qui si dice quale ricorrente. Le
                // altre proseguono, e questa si riprova al prossimo giro.
                log_message('error', 'Cron recur: generazione annullata per la ricorrente #' . $templateId);
                $failed++;

                continue;
            }

            if ($newInvoiceId === null) {
                continue;
            }

            $created++;

            // Email automatica se configurata. Solo a commit avvenuto: una
            // fattura spedita non si richiama indietro.
            if ($emailOnRecur) {
                try {
                    $this->sendRecurringEmail($newInvoiceId);
                } catch (\Throwable $e) {
                    // La fattura ormai esiste: l'invio si rifà a mano.
                    log_message('error', 'Cron recur: email non inviata per la fattura #' . $newInvoiceId . ': ' . $e->getMessage());
                }
            }
        }

        // return e non echo: doRecur() ora e' incapsulata in withCronLock(),
        // che deve propagare il messaggio come valore di ritorno (stesso
        // pattern degli altri metodi Cron, che gia' tornavano stringhe).
        // Con una ricorrente non generata il giro non è riuscito: un 500 fa
        // scrivere FALLITO a cron-runner.sh (curl -f) e la pagina Stato del
        // sistema lo mostra, invece di un «generate: 3» che sembrava tutto a
        // posto. Il runner non segna il giro come fatto e riprova al prossimo.
        if ($failed > 0) {
            $this->response->setStatusCode(500);
        }

        return 'Fatture ricorrenti generate: ' . $created
            . ($failed > 0 ? ', non riuscite: ' . $failed . ' (vedi il log)' : '');
    }

    /**
     * Scrive la fattura di una ricorrente. Va chiamata dentro una
     * transazione: sono più scritture che valgono solo tutte insieme.
     *
     * I model sono nuovi a ogni giro perché un'eccezione a metà query lascia
     * le condizioni nel loro builder, e le erediterebbe la ricorrente dopo.
     *
     * @return int|null id della nuova fattura; null se il modello non c'è più
     */
    private function generateRecurringInvoice(int $templateId): ?int
    {
        $invoiceModel  = new InvoiceModel();
        $sourceInvoice = $invoiceModel->getById($templateId);

        if (!$sourceInvoice) {
            return null;
        }

        // Come per solleciti e digest: l'azienda della fattura modello
        // diventa quella attiva, cosi' numerazione, casella di invio
        // (system_email_sender) e query scoped lavorano sull'azienda giusta.
        session()->set('active_company_id', (int) $sourceInvoice['company_id']);

        // Nuova fattura inviata, con numero generato. company_id va
        // copiato esplicitamente dalla fattura sorgente: in cron non c'è
        // sessione, quindi active_company_id() cadrebbe sull'azienda
        // predefinita e la ricorrente finirebbe sotto un'altra azienda.
        $dbArray = [
            'company_id'          => $sourceInvoice['company_id'],
            'client_id'           => $sourceInvoice['client_id'],
            'invoice_group_id'    => $sourceInvoice['invoice_group_id'],
            'invoice_status_id'   => 2,
            // Niente invoice_date_due: la calcola create() con i giorni di
            // pagamento del cliente. Passandola già fatta con
            // getDateDue(oggi) valeva sempre il default globale, e la
            // ricorrente scadeva diversamente dalla stessa fattura creata
            // a mano per quel cliente.
            'invoice_date_created' => date('Y-m-d'),
            'invoice_terms'        => $sourceInvoice['invoice_terms'],
            'invoice_notes'        => $sourceInvoice['invoice_notes'] ?? null,
            'invoice_discount_amount'  => $sourceInvoice['invoice_discount_amount'],
            'invoice_discount_percent' => $sourceInvoice['invoice_discount_percent'],
            'payment_method'      => $sourceInvoice['payment_method'],
        ];

        // create() genera gia' il numero per uno stato != bozza (e avanza
        // il contatore della serie): rigenerarlo qui brucerebbe un secondo
        // numero, creando buchi nella numerazione sequenziale.
        $newInvoiceId = $invoiceModel->create($dbArray);

        if (!$newInvoiceId) {
            throw new \RuntimeException('Creazione della fattura fallita');
        }

        (new InvoiceRecurringModel())->setNextRecurDate($templateId);

        // Copia TUTTE le righe, le imposte e i campi custom. In CI3 si
        // copiavano solo le righe "ricorrenti", ma ogni riga lo era per
        // default e la vista aveva l'icona per escluderla; il porting ha
        // perso l'icona e la colonna item_is_recurring e' nata a 0, cosi'
        // ogni fattura ricorrente veniva generata vuota (totale 0,00).
        // Finche' non torna un modo per escludere una riga, la ricorrente
        // e' la copia integrale del modello.
        $invoiceModel->copyInvoice($templateId, $newInvoiceId, false, true);

        return $newInvoiceId;
    }

    /**
     * Invia al cliente la fattura ricorrente appena generata
     * (pattern di Sessions::sendEmail con PDF allegato).
     */
    private function sendRecurringEmail(int $invoiceId): void
    {
        $invoiceModel = new InvoiceModel();
        $invoice      = $invoiceModel->getById($invoiceId);

        // L'invio automatico è attivo: ogni motivo per cui la fattura non
        // parte va nel log, altrimenti l'utente la crede spedita.
        if (!$invoice) {
            return;
        }

        if (empty($invoice['client_email'])) {
            log_message('warning', 'Cron recur: fattura #' . $invoiceId . ' non inviata, il cliente non ha un indirizzo email');

            return;
        }

        if (!$this->hasSender()) {
            log_message('warning', 'Cron recur: fattura #' . $invoiceId . ' non inviata, nessuna casella di invio configurata');

            return;
        }

        // Genera il PDF (bytes) salvandolo in un file temporaneo
        $html = $this->renderInvoiceHtml($invoiceId);

        if ($html === '') {
            log_message('error', 'Cron recur: fattura #' . $invoiceId . ' non inviata, PDF non generato');

            return;
        }

        $filename = (new DocumentPdfBuilder())->invoiceFilename($invoice);
        $tmpPath  = WRITEPATH . 'uploads/' . $filename;

        $pdfBytes = pdf_create($html, $filename, false);
        file_put_contents($tmpPath, $pdfBytes);

        $email = \Config\Services::email(null, false);
        $this->configureEmail($email);
        $email->setFrom(system_mail_from(), $this->companyName((int) $invoice['company_id']));
        $email->setTo($invoice['client_email']);
        $email->setSubject('Fattura ' . $invoice['invoice_number'] . ' - ' . $this->companyName((int) $invoice['company_id']));
        $testo = 'Gentile cliente, in allegato trova la fattura ' . $invoice['invoice_number'] . ".\n\n" .
            'Totale: ' . format_currency($invoice['invoice_total']) . "\n" .
            'Scadenza: ' . date_from_mysql($invoice['invoice_date_due'], true) . "\n\n" .
            'Cordiali saluti, ' . $this->companyName((int) $invoice['company_id']);

        // Stesso guscio degli invii a mano: anche la fattura ricorrente arriva
        // come un messaggio dell'azienda, non come testo nudo.
        $email->setMailType('html');
        $email->setMessage(MailLayout::wrap(
            MailTemplate::toHtml($testo),
            MailLayout::fromCompany(document_company($invoice), (string) get_setting('invoice_logo', ''))
        ));
        $email->setAltMessage($testo);
        $email->attach($tmpPath);

        // send() torna false senza eccezione quando il server di posta rifiuta:
        // prima questo caso non lasciava traccia.
        $sent = $email->send();

        @unlink($tmpPath);

        if (!$sent) {
            log_message('error', 'Cron recur: fattura #' . $invoiceId . ' non inviata, il server di posta ha rifiutato il messaggio');
        }
    }

    /**
     * HTML del PDF della fattura (stesso percorso di Invoices).
     *
     * @param string|null $templateName Template PDF esplicito (es. quello
     *                                  "in ritardo" dei solleciti); null usa
     *                                  il template predefinito delle impostazioni.
     */
    private function renderInvoiceHtml(int $invoiceId, ?string $templateName = null): string
    {
        $invoice = (new InvoiceModel())->getById($invoiceId);

        if (!$invoice) {
            return '';
        }

        // Stessa composizione del download e dell'allegato email: qui cambia
        // solo il template, che i solleciti possono forzare (es. "in ritardo").
        return (new DocumentPdfBuilder())->invoice($invoice, $templateName);
    }

    /**
     * Polling ricevute SdI dalla casella PEC di trasmissione.
     *
     * Lo SdI risponde agli invii via PEC con email di ricevuta
     * (RC/NS/NE/EC/MC/DT) aventi come allegato il file di esito
     * <CodiceEsito>_<nomefile>.xml: questo cron le importa nel registro
     * trasmissioni. Richiede l'estensione php-imap (casella IMAP
     * configurata in Impostazioni > SdI) e la cron key standard.
     *
     * Senza estensione IMAP il canale PEC resta utilizzabile, ma l'esito
     * va aggiornato a mano dalla pagina fattura (o con il webservice).
     */
    public function sdiPoll(string $cronKey)
    {
        if (($wait = $this->throttleWait()) !== null) {
            return $this->tooManyRequests($wait);
        }

        if (!cron_key_valid($this->cronKey($cronKey))) {
            http_response_code(403);

            return 'Cron key non valida';
        }

        $host     = (string) get_setting('sdi_imap_host', '');
        $username = (string) get_setting('sdi_imap_username', '');

        // Prima la configurazione, poi l'estensione: senza casella il polling
        // non serve, e un errore ogni 15 minuti per un'estensione che non
        // viene usata riempiva il log di rumore (e faceva scattare l'avviso
        // "Errori nel log" a ogni giro).
        if ($host === '' || $username === '') {
            return 'Casella IMAP SdI non configurata (Impostazioni > SdI)';
        }

        if (!function_exists('imap_open')) {
            log_message('error', 'SdI: estensione php-imap non disponibile, polling ricevute saltato');

            return 'Estensione php-imap non disponibile: installala per il polling ricevute SdI';
        }

        $password = decrypt_setting_password((string) get_setting('sdi_imap_password', ''));

        $mailbox = '{' . $host . ':993/imap/ssl}INBOX';
        $conn    = @imap_open($mailbox, $username, $password);

        if (!$conn) {
            log_message('error', 'SdI: connessione IMAP fallita (' . $host . '): ' . implode('; ', imap_errors() ?: []));

            return 'Connessione IMAP fallita';
        }

        try {
            $messages = imap_search($conn, 'UNSEEN');

            if (!$messages) {
                return 'Nessuna ricevuta in attesa';
            }

            $model    = new \App\Models\SdiTransmissionModel();
            $imported = [];

            foreach ($messages as $msgNum) {
                $overview = imap_fetch_overview($conn, $msgNum, 0);

                if (!$overview) {
                    continue;
                }

                $subject = trim((string) $overview[0]->subject);
                $name    = $this->importReceipt($conn, $msgNum, $subject, $model);

                if ($name !== '') {
                    $imported[] = $name;

                    // Le ricevute si marcano come lette solo se elaborate:
                    // un esito non riconosciuto resta in coda (altrimenti
                    // imap_search('UNSEEN') non lo riprenderebbe mai piu').
                    imap_setflag_full($conn, $msgNum, '\\Seen');
                }
            }

            // L'esito SdI è l'evoluzione di un invio: chi spedisce vuole
            // saperlo anche senza aprire l'app, soprattutto quando l'esito
            // è negativo (NS/NE) e bisogna correggere e reinviare.
            if ($imported) {
                $notified = $this->sendNotificationEmail(
                    'Ricevute SdI importate (' . count($imported) . ')',
                    "Sono state importate le seguenti ricevute SdI:\n\n"
                    . implode("\n", array_map(static fn(string $f): string => ' - ' . $f, $imported))
                );

                return 'Ricevute SdI importate: ' . count($imported)
                    . ($notified ? '' : ' (notifica email non inviata)');
            }

            return 'Ricevute SdI importate: 0';
        } finally {
            imap_close($conn);
        }
    }

    /**
     * Cerca l'allegato di esito (RC_*.xml, NS_*.xml...) e lo collega
     * alla trasmissione con lo stesso nome file. L'esito è già nel nome
     * dell'allegato, il corpo della email è solo una notifica.
     *
     * Ritorna il nome del file importato ('' se non riconosciuto).
     */
    private function importReceipt($conn, int $msgNum, string $subject, \App\Models\SdiTransmissionModel $model): string
    {
        $structure = imap_fetchstructure($conn, $msgNum);

        if (!$structure || empty($structure->parts)) {
            return '';
        }

        $parts = $structure->parts;

        for ($i = 1; $i <= count($parts); $i++) {
            $part = $parts[$i - 1];

            // Nome del file: parametro name della part o soggetto per le
            // ricevute del dominio SdI (subject = nome file).
            $filename = $this->partFilename($part) ?: $subject;

            if (!preg_match('/^(RC|NS|NE|EC|MC|DT)_(.+\.xml)$/i', $filename, $m)) {
                continue;
            }

            $base = $m[2];

            $transmission = $model->where('filename', $base)->orderBy('sdi_transmission_id', 'DESC')->first();

            if (!$transmission) {
                log_message('error', 'SdI: ricevuta ' . $filename . ' senza trasmissione corrispondente');

                continue;
            }

            $model->setEsito((int) $transmission['sdi_transmission_id'], strtoupper($m[1]),
                'Ricevuta ' . strtoupper($m[1]) . ' importata automaticamente');

            return $filename;
        }

        return '';
    }

    /** Nome file di una part MIME (filename o name, in header o parametri). */
    private function partFilename($part): string
    {
        $names = [];

        if (!empty($part->parameters)) {
            foreach ($part->parameters as $p) {
                if (strcasecmp($p->attribute, 'name') === 0) {
                    $names[] = $p->value;
                }
            }
        }

        if (!empty($part->dparameters)) {
            foreach ($part->dparameters as $p) {
                if (strcasecmp($p->attribute, 'filename') === 0) {
                    $names[] = $p->value;
                }
            }
        }

        // "encoded" filenames (RFC 2231): si leggono dalla part non
        // decodificata e si normalizzano con imap_utf8.
        foreach ($names as $name) {
            $decoded = imap_utf8($name);

            if (preg_match('/\.xml$/i', $decoded)) {
                return $decoded;
            }
        }

        return '';
    }

    /**
     * Solleciti automatici di pagamento, per le aziende che li hanno attivati.
     *
     * Opzionali a due livelli (interruttore nelle impostazioni, scelta cliente
     * per cliente) e a tetto per giro: ReminderService spiega il perché. Se ne
     * parte qualcuno, il titolare riceve un riepilogo con i numeri delle fatture
     * sollecitate: un invio automatico che nessuno vede è il modo di scoprire
     * dal cliente che sta succedendo.
     */
    public function reminders(string $cronKey)
    {
        if (($wait = $this->throttleWait()) !== null) {
            return $this->tooManyRequests($wait);
        }

        if (!cron_key_valid($this->cronKey($cronKey))) {
            http_response_code(403);

            return 'Cron key non valida';
        }

        $results = [];

        foreach ((new CompanyModel())->getAllActive() as $company) {
            session()->set('active_company_id', (int) $company['company_id']);

            if (get_setting('auto_reminders_enabled', '0') !== '1') {
                continue;
            }

            $esito = (new \App\Services\ReminderService())->run((int) $company['company_id']);

            if ($esito['inviati'] + $esito['falliti'] + $esito['rimasti'] === 0) {
                continue;
            }

            $results[] = $company['company_name'] . ': ' . $esito['inviati'] . ' inviati, ' . $esito['falliti'] . ' falliti'
                . ($esito['rimasti'] > 0 ? ', ' . $esito['rimasti'] . ' rimandati al giro successivo' : '');

            if ($esito['inviati'] > 0 || $esito['falliti'] > 0) {
                $this->notifyReminders($company['company_name'], $esito);
            }
        }

        return $results === [] ? 'Nessun sollecito da inviare' : implode("\n", $results);
    }

    /**
     * Riepilogo al titolare dei solleciti partiti (o falliti) in questo giro.
     *
     * @param array{inviati: int, falliti: int, rimasti: int, numeri: list<string>} $esito
     */
    private function notifyReminders(string $azienda, array $esito): void
    {
        $righe = [];

        if ($esito['inviati'] > 0) {
            $righe[] = 'Solleciti inviati ai clienti: ' . $esito['inviati'] . ' (fatture ' . implode(', ', $esito['numeri']) . ').';
        }

        if ($esito['falliti'] > 0) {
            $righe[] = 'Non partiti: ' . $esito['falliti'] . '. Riproverà il giro successivo; i motivi sono nel log (casella di invio, indirizzo del cliente, PDF).';
        }

        if ($esito['rimasti'] > 0) {
            $righe[] = 'Rimandati al giro successivo: ' . $esito['rimasti'] . ' (tetto di ' . \App\Services\ReminderService::MAX_PER_GIRO . ' per giro).';
        }

        $this->sendNotificationEmail(
            'Solleciti automatici — ' . $azienda,
            implode("\n\n", $righe) . "\n\nCosa partirebbe e a chi: " . site_url('reminders') . "\nPer fermarli: Impostazioni > Generali > Solleciti automatici."
        );
    }

    /**
     * Riepilogo settimanale delle scadenze, per il titolare.
     *
     * Aggrega le stesse fonti della pagina Calendario (fatture, F24,
     * attività) tramite CalendarService — è l'unica definizione di
     * "scadenza" che esista, la vista e l'email non possono divergere —
     * e spedisce una email con le scadenze dei prossimi 7 giorni e quelle
     * già scadute. Il destinatario è la impostazione cron_notify_email,
     * con ripiego sull'email del primo utente amministratore.
     */
    public function deadlineDigest(string $cronKey)
    {
        if (($wait = $this->throttleWait()) !== null) {
            return $this->tooManyRequests($wait);
        }

        if (!cron_key_valid($this->cronKey($cronKey))) {
            http_response_code(403);

            return 'Cron key non valida';
        }

        // Un riepilogo per azienda, ciascuno con la casella di invio e le
        // scadenze di quell'azienda. Prima gli eventi di tutte venivano uniti
        // in un'unica email spedita con la casella dell'ULTIMA azienda del
        // ciclo: se quella non ne aveva una, l'invio ricadeva su mail() di
        // sistema, e un'azienda leggeva le scadenze delle altre.
        $results = [];

        foreach ((new CompanyModel())->getAllActive() as $company) {
            session()->set('active_company_id', (int) $company['company_id']);

            $result = $this->sendDigestForActiveCompany();
            if ($result !== null) {
                $results[] = $company['company_name'] . ': ' . $result;
            }
        }

        return $results === [] ? 'Nessuna scadenza nel prossimo periodo' : implode("\n", $results);
    }

    /**
     * Riepilogo dell'azienda attiva; null se non ha scadenze da segnalare.
     */
    private function sendDigestForActiveCompany(): ?string
    {
        $today    = date('Y-m-d');
        $horizon  = date('Y-m-d', strtotime('+7 days'));
        $overdue  = [];
        $upcoming = [];

        foreach ((new CalendarService())->events() as $event) {
            if ($event['overdue']) {
                $overdue[] = $event;
            } elseif ($event['date'] >= $today && $event['date'] <= $horizon) {
                $upcoming[] = $event;
            }
        }

        if (!$overdue && !$upcoming) {
            return null;
        }

        $lines = [];

        if ($overdue) {
            $lines[] = 'SCADUTE:';
            foreach ($overdue as $event) {
                $days = (int) ((strtotime($today) - strtotime($event['date'])) / 86400);
                $lines[] = $this->digestLine($event, ' (ritardo ' . $days . ' gg)');
            }
            $lines[] = '';
        }

        if ($upcoming) {
            $lines[] = 'IN SCADENZA NEI PROSSIMI 7 GIORNI:';
            foreach ($upcoming as $event) {
                $lines[] = $this->digestLine($event, '');
            }
        }

        $lines[] = '';
        $lines[] = 'Cordiali saluti, ' . $this->companyName();

        $sent = $this->sendNotificationEmail(
            'Riepilogo scadenze settimanali — ' . $this->companyName(),
            implode("\n", $lines)
        );

        if (!$sent) {
            return 'riepilogo pronto ma non inviato: nessuna casella di invio, nessun destinatario o invio fallito';
        }

        return 'riepilogo inviato (' . count($overdue) . ' scadute, ' . count($upcoming) . ' in arrivo)';
    }

    /**
     * Avviso scorta minima (cron giornaliero): per ogni azienda ricalcola i
     * prodotti sotto scorta e scrive al titolare solo se qualcuno ci è appena
     * sceso. Un invio fallito non segna nulla come avvisato: al giro dopo si
     * riprova.
     */
    public function stockAlert(string $cronKey)
    {
        if (($wait = $this->throttleWait()) !== null) {
            return $this->tooManyRequests($wait);
        }

        if (!cron_key_valid($this->cronKey($cronKey))) {
            http_response_code(403);

            return 'Cron key non valida';
        }

        $results = [];

        foreach ((new CompanyModel())->getAllActive() as $company) {
            session()->set('active_company_id', (int) $company['company_id']);
            $results[] = $company['company_name'] . ': ' . $this->stockAlertForActiveCompany();
        }

        return $results === [] ? 'Nessuna azienda attiva' : implode("\n", $results);
    }

    private function stockAlertForActiveCompany(): string
    {
        $db      = db_connect();
        $db->transBegin();
        $result  = (new \App\Services\StockAlert())->refresh();

        if ($result['new'] === []) {
            $db->transCommit();

            return count($result['low']) . ' sotto scorta, nessuno nuovo';
        }

        $sent = $this->sendNotificationEmail(
            'Scorta minima: ' . count($result['new']) . ' prodotti da riordinare — ' . $this->companyName(),
            \App\Services\StockAlert::emailBody($result, $this->companyName(), site_url('stock'))
        );

        if (!$sent) {
            // Senza invio le date non si salvano: l'avviso resta da fare.
            $db->transRollback();

            return 'avviso pronto ma non inviato: nessuna casella di invio, nessun destinatario o invio fallito';
        }

        $db->transCommit();

        return 'avviso inviato (' . count($result['new']) . ' nuovi, ' . count($result['low']) . ' sotto scorta)';
    }

    /**
     * Backup del database PostgreSQL su disco (writable/backups) con rotazione.
     *
     * Richiede il binario pg_dump sul server. Il dump è in formato custom
     * compresso (-Fc) e contiene i dati fiscali completi: la directory
     * writable/backups non deve essere servita dal web server, e il backup
     * va portato fuori dal server (questo processo è una copia di lavoro,
     * non un archivio). Il restore si fa con pg_restore.
     */
    public function backup(string $cronKey)
    {
        if (($wait = $this->throttleWait()) !== null) {
            return $this->tooManyRequests($wait);
        }

        if (!cron_key_valid($this->cronKey($cronKey))) {
            http_response_code(403);

            return 'Cron key non valida';
        }

        $cfg   = config('Database');
        $group = $cfg->defaultGroup;
        $db    = $cfg->{$group} ?? [];

        // pg_dump rifiuta un server di versione maggiore della propria, e il
        // primo nel PATH non e' quello giusto quando sono installate piu'
        // versioni (Homebrew con postgresql@16 e @17 affiancati, distribuzioni
        // con il client vecchio). La versione del server serve a scegliere il
        // binario; su MySQL/MariaDB non si usa e vale 0.
        $serverMajor = 0;

        try {
            $serverVersion = (string) \Config\Database::connect()->getVersion();
            $serverMajor   = (int) $serverVersion;
        } catch (\Throwable $e) {
            log_message('error', 'Backup: versione del server non leggibile: ' . $e->getMessage());
        }

        try {
            $result = (new \App\Libraries\DatabaseBackup($db, null, $serverMajor))->dump();
        } catch (\Throwable $e) {
            log_message('error', 'Backup DB fallito: ' . $e->getMessage());

            $this->notifyBackupFailure($e->getMessage());

            return $this->backupFailed(self::backupFailureMessage());
        }

        // Un backup riuscito chiude l'allarme: il prossimo guasto avviserà
        // subito, senza aspettare che scada il freno di quello precedente.
        (new BackupAlert(WRITEPATH . 'cron'))->clear();

        $messaggio = 'Backup salvato: ' . basename($result['file'])
            . ($result['removed'] ? ' (eliminati ' . $result['removed'] . ' vecchi)' : '');

        // I file caricati (XML ricevuti, allegati, F24) non stanno nel dump.
        // Un fallimento qui NON fa fallire la richiesta: il cron-runner
        // riproverebbe tutto il backup a ogni giro, e con la rotazione a 14
        // file i dump buoni verrebbero spinti fuori in poche ore. Si avvisa
        // via email e la pagina Stato del sistema lo mostra.
        try {
            $files = (new \App\Libraries\FilesBackup())->run();

            $messaggio .= '; file: ' . basename($files['file']) . ' (' . $files['files'] . ' file'
                . ($files['removed'] ? ', eliminati ' . $files['removed'] . ' vecchi' : '') . ')';
        } catch (\Throwable $e) {
            log_message('error', 'Backup dei file fallito: ' . $e->getMessage());

            $this->notifyBackupFailure($e->getMessage(), 'dei file caricati');

            $messaggio .= '; ATTENZIONE: ' . self::backupFailureMessage('file caricati');
        }

        // Rotazione di log e debugbar: prima non la faceva nessuno, e sono le
        // uniche cartelle di writable che crescevano senza limite. Sta qui
        // perché questo è il giro giornaliero già in mano al cron: un secondo
        // endpoint da configurare non lo avrebbe chiamato nessuno.
        try {
            $pulizia = \App\Libraries\LogRotation::run();

            if ($pulizia['compressed'] || $pulizia['deleted'] || $pulizia['failed']) {
                log_message('info', 'Rotazione log: {c} compressi, {d} eliminati, {f} non riusciti', [
                    'c' => $pulizia['compressed'],
                    'd' => $pulizia['deleted'],
                    'f' => $pulizia['failed'],
                ]);
            }
        } catch (\Throwable $e) {
            // Non è un motivo per far fallire il backup.
            log_message('error', 'Rotazione log fallita: ' . $e->getMessage());
        }

        return $messaggio;
    }

    /**
     * Avvisa via email che il backup non è riuscito.
     *
     * Il fallimento finiva solo nel log e in un 500 per il cron-runner: chi
     * non guarda writable/logs non lo scopriva finché non serviva il backup.
     * La pagina Stato del sistema lo segnala, ma è passiva: va aperta.
     *
     * Il freno di BackupAlert evita una email a ogni tentativo (il runner
     * riprova a ogni giro); se l'invio non riesce non si scrive il
     * segnaposto, così il giro successivo ci riprova.
     */
    private function notifyBackupFailure(string $errore, string $cosa = 'del database'): void
    {
        $alert = new BackupAlert(WRITEPATH . 'cron');

        if (! $alert->shouldNotify()) {
            return;
        }

        $corpo = 'Il backup automatico ' . $cosa . " non è riuscito.\n\n"
            . 'Errore: ' . $errore . "\n\n"
            . "Il cron riproverà al prossimo giro. Finché non riesce, l'ultima copia valida è quella precedente.\n\n"
            . 'Stato del sistema: ' . site_url('system/status') . "\n";

        try {
            $inviata = $this->sendNotificationEmail('Backup ' . $cosa . ' fallito — ' . $this->companyName(), $corpo);
        } catch (\Throwable $e) {
            log_message('error', 'Notifica di backup fallito non inviata: ' . $e->getMessage());

            $inviata = false;
        }

        if (! $inviata) {
            return;
        }

        $alert->markNotified();

        log_message('info', 'Notifica di backup fallito inviata');
    }

    /**
     * Un backup mancato deve arrivare al chiamante come errore HTTP, non come
     * corpo 200 con la parola "fallito": tools/cron-runner.sh usa `curl -f`,
     * quindi solo un 4xx/5xx gli fa registrare FALLITO e riprovare al giro
     * successivo. Con il 200 il log diceva "ok: Backup fallito: ..." e non
     * riprovava fino al giorno dopo.
     */
    /**
     * Testo pubblico di un backup fallito: dice cosa è successo e dove
     * guardare, senza il messaggio dell'eccezione (che può contenere
     * SQLSTATE, percorsi o comandi). Il dettaglio resta nel log e nella
     * email all'amministratore.
     */
    public static function backupFailureMessage(string $cosa = ''): string
    {
        $cosa = trim($cosa);

        return 'Backup fallito' . ($cosa !== '' ? ' (' . $cosa . ')' : '')
            . '. Dettagli nel log e in Stato del sistema.';
    }

    private function backupFailed(string $message): string
    {
        $this->response->setStatusCode(500);

        return $message;
    }

    /* ------------------------------------------------------ email di sistema */

    /**
     * Invia una notifica interna (non al cliente) con il SMTP di sistema.
     * Il destinatario e l'invio stanno in SystemNotifier, condiviso con gli
     * endpoint che lo SdI chiama.
     */
    private function sendNotificationEmail(string $subject, string $body): bool
    {
        return (new \App\Libraries\SystemNotifier())->send($subject, $body);
    }

    /**
     * L'azienda attiva ha una casella di invio? Senza, build_mail_config()
     * ripiega su mail() di sistema con il mittente vuoto: dal cron significa
     * email che escono dal sendmail del server, senza firma SPF/DKIM della
     * casella aziendale, o restano in coda all'MTA locale. Meglio non inviare
     * e dirlo nel log.
     */
    private function hasSender(): bool
    {
        $sender = system_email_sender();

        if (empty($sender['sender_email'])) {
            log_message('error', 'Email automatica non inviata: nessuna casella di invio configurata per l\'azienda '
                . $this->companyName() . ' (Impostazioni > Email e mittenti)');

            return false;
        }

        return true;
    }

    /** Configura il trasporto email con la casella di sistema (ip_email_senders). */
    private function configureEmail(Email $email): void
    {
        $email->initialize(build_mail_config(system_email_sender()));
    }

    /**
     * Ragione sociale per mittente, oggetto e firma delle email automatiche.
     * Prima si leggeva get_setting('company_name'), un'impostazione che non
     * esiste piu' (i dati aziendali stanno in ip_companies): le email
     * partivano firmate "InvoicePlane" con l'oggetto troncato ("Fattura 12 - ").
     * Senza id si usa l'azienda attiva, che i cron impostano per ogni giro.
     */
    private function companyName(?int $companyId = null): string
    {
        $companyId ??= active_company_id();
        $company   = $companyId ? (new CompanyModel())->find($companyId) : null;

        return trim((string) ($company['company_name'] ?? '')) ?: 'Invoice+';
    }

    /** Riga di una scadenza nel digest (titolo, data, importo, link). */
    private function digestLine(array $event, string $suffix): string
    {
        $amount = $event['amount'] !== null ? ' — ' . format_currency($event['amount']) : '';

        return ' - ' . $event['title'] . ' (' . date_from_mysql($event['date'], true) . ')'
            . $suffix . $amount . ' — ' . $event['url'];
    }

}
