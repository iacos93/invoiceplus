<?php

namespace App\Controllers;

use App\Libraries\RigaRifiutataException;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;
use App\Models\IpBaseModel;
use App\Models\SettingModel;

/**
 * BaseController: carica impostazioni e lingua per tutti i controller.
 */
abstract class BaseController extends Controller
{
    /**
     * Helpers available to all extending controllers and views.
     */
    protected $helpers = ['date', 'setting']; // Add the helper file containing date_format_datepicker()

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        // Riscalda la cache delle impostazioni (equivalente di load_settings CI3)
        (new SettingModel())->loadSettings();

        // Lingua dell'utente (user_language in sessione)
        $locale = session('user_language') && session('user_language') !== 'system'
            ? session('user_language')
            : get_setting('default_language', 'it');

        // Compatibilita' con valori legacy salvati prima della correzione
        // (venivano memorizzati i nomi estesi invece dei codici locale ISO)
        $legacyMap = ['italiano' => 'it', 'italian' => 'it', 'english' => 'en'];
        if (isset($legacyMap[$locale])) {
            $locale = $legacyMap[$locale];
        }

        // Applica la lingua solo se supportata, altrimenti fallback al default
        $supported = config('App')->supportedLocales ?? ['en', 'it'];
        if (!in_array($locale, $supported, true)) {
            $locale = config('App')->defaultLocale ?? 'it';
        }

        if ($locale) {
            $request->setLocale($locale);
            \Config\Services::language()->setLocale($locale);
        }
    }

    /**
     * Salva il form e mette in flashdata il messaggio che gli spetta.
     *
     * Ogni controller con un form ripeteva lo stesso blocco: se saveRecord()
     * torna 0 metti alert_error con il riepilogo del modello, altrimenti
     * alert_success con «creato» o «aggiornato». Le uniche differenze erano i
     * testi, che restano qui in chiamata; la regola invece sta in un posto
     * solo, così un form nuovo non può più dimenticare il caso 0 e annunciare
     * un salvataggio che non c'è stato — che è il difetto che aveva reso
     * necessaria la correzione di saveRecord(). Torna l'id scritto (0 se il
     * database ha rifiutato), perché chi deve fare altro dopo il salvataggio
     * — campi personalizzati, righe del documento — lo usa per continuare.
     *
     * @param array{errore: string, creato: string, aggiornato?: string, dettaglio?: bool} $messaggi
     *        errore: prefisso del messaggio d'errore, senza i due punti;
     *        creato/aggiornato: testi di successo (con uno solo vale per
     *        entrambi, per i form che dicono la stessa cosa nei due casi);
     *        dettaglio: false per non accodare il riepilogo del modello a un
     *        errore che dice già cosa fare (es. «controlla i dati e riprova»).
     *
     * @return int l'id salvato, 0 se il database non ha scritto
     */
    protected function saveFormRecord(IpBaseModel $model, ?int $id, array $dbArray, array $messaggi): int
    {
        $savedId = (int) $model->saveRecord($id, $dbArray);

        if ($savedId === 0) {
            $errore = (string) $messaggi['errore'];

            if ($messaggi['dettaglio'] ?? true) {
                $errore .= ': ' . $model->saveErrorSummary();
            }

            session()->setFlashdata('alert_error', $errore);

            return 0;
        }

        session()->setFlashdata(
            'alert_success',
            $messaggi[$id ? 'aggiornato' : 'creato'] ?? (string) $messaggi['creato']
        );

        return $savedId;
    }

    /** Perché l'ultimo saveInTransaction() ha annullato, quando si può dire. */
    private ?string $saveRejection = null;

    /** Messaggio per un salvataggio annullato da saveInTransaction(). */
    protected function saveFailedMessage(): string
    {
        return $this->saveRejection
            ?? trans('save_rolled_back', '', 'Salvataggio non riuscito: nessuna modifica è stata salvata. Riprova.');
    }

    /**
     * Da chiamare dentro saveInTransaction() dopo il salvataggio di una riga:
     * saveItem() torna 0 quando non scrive, e ignorarlo faceva annunciare un
     * successo su un documento con una riga in meno.
     *
     * @param object $model il model che ha salvato, per il motivo del rifiuto
     * @param int    $row   posizione della riga, a partire da 1
     */
    protected function requireRowSaved(int $savedId, object $model, int $row): void
    {
        if ($savedId > 0) {
            return;
        }

        $errors = (array) $model->errors();

        // Senza errori di validazione è stato il database a rifiutare: resta
        // il messaggio generico, senza inventare un motivo.
        if ($errors === []) {
            throw new \RuntimeException('Riga ' . $row . ' non salvata');
        }

        throw new RigaRifiutataException(sprintf(
            trans('item_rejected', '', 'Nessuna modifica è stata salvata. Riga %d non valida: %s'),
            $row,
            implode(' ', $errors)
        ));
    }

    /**
     * Esegue un salvataggio fatto di più scritture: o passano tutte o nessuna.
     *
     * Si apre con transBegin() e si controlla lo stato a mano perché una query
     * rifiutata, dentro una transazione, non lancia niente: il codice prosegue
     * (su MariaDB le scritture successive riescono anche) e solo
     * transStatus() ricorda l'errore. Dall'altra parte, un'eccezione lasciava
     * la transazione aperta con transStart/transComplete soltanto.
     *
     * In caso di errore si toglie l'eventuale messaggio di successo già messo
     * in flashdata dal blocco; quello d'errore spetta al chiamante, che sa
     * dove rimandare l'utente. Il 404 invece risale com'è, dopo il rollback.
     *
     * @param callable():void $save
     *
     * @return bool false se non è stato salvato niente
     */
    protected function saveInTransaction(callable $save): bool
    {
        $db    = db_connect();
        $depth = $db->transDepth;

        $this->saveRejection = null;

        try {
            if (! $db->transBegin()) {
                throw new \RuntimeException('Transazione non avviata');
            }

            $save();

            if ($db->transStatus() === false || ! $db->transCommit()) {
                throw new \RuntimeException('Il database ha rifiutato una delle scritture');
            }
        } catch (\Throwable $e) {
            // Più di un giro se l'errore è scoppiato dentro una transazione
            // annidata (la numerazione ne apre una sua).
            while ($db->transDepth > $depth && $db->transRollback()) {
            }

            // In strict mode lo stato fallito farebbe annullare anche le
            // transazioni successive della stessa richiesta.
            if ($depth === 0) {
                $db->resetTransStatus();
            }

            session()->remove('alert_success');

            if ($e instanceof PageNotFoundException) {
                throw $e;
            }

            if ($e instanceof RigaRifiutataException) {
                $this->saveRejection = $e->getMessage();
            }

            log_message('error', 'Salvataggio annullato: {message} in {file}:{line}', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);

            return false;
        }

        // Il report finanziario può essere stato ricalcolato da un'altra
        // richiesta mentre le scritture non erano ancora confermate.
        invalidate_finance_cache();

        return true;
    }
}
