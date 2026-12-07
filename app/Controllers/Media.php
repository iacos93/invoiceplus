<?php

namespace App\Controllers;

use App\Libraries\LogoUpload;
use App\Models\CompanyModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Immagini dell'interfaccia che vivono in writable/uploads.
 *
 * La cartella scrivibile non è servita dal web, e i loghi ci stanno dentro:
 * finora finivano nelle pagine come data URI, cioè ~33 KB di base64 per ogni
 * immagine, rispediti a ogni caricamento e mai in cache del browser (un PNG in
 * base64 si comprime anche male). Il PDF ha bisogno del data URI — dompdf legge
 * dal filesystem e non fa richieste HTTP — ma la pagina no: qui il file esce da
 * una rotta, con ETag e cache lunga, e l'HTML resta leggero.
 *
 * Serve i loghi della schermata di accesso e quello del documento per le email
 * in uscita: un client di posta non può leggere `writable/uploads`, e il data
 * URI lo mostrano pochi (Gmail lo blocca), quindi il marchio nella testata
 * dell'email passa da un indirizzo pubblico. Il nome del file non arriva mai
 * dall'URL: per l'accesso si legge dalle impostazioni, per l'azienda dalla sua
 * scheda, quindi la rotta non può servire altro.
 */
class Media extends BaseController
{
    /** Le varianti richiedibili, ciascuna con l'impostazione che la contiene. */
    private const LOGOS = [
        'login'      => 'login_logo',
        'login-dark' => 'login_logo_dark',
    ];

    private const MIMES = [
        'gif'  => 'image/gif',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'svg'  => 'image/svg+xml',
    ];

    public function logo(string $variant = 'login'): ResponseInterface
    {
        // Un'eventuale estensione resta ammessa e viene ignorata: i vecchi
        // indirizzi (logo/login.svg) possono essere ancora in una pagina in
        // cache, ma la rotta serve sempre lo stesso file. Gli URL nuovi non la
        // portano, perché davanti all'applicazione un nginx intercetta i
        // percorsi con estensione di un asset e non li fa arrivare a PHP.
        $variant = preg_replace('/\.(png|jpe?g|gif|svg)$/i', '', $variant) ?? $variant;

        if (!isset(self::LOGOS[$variant])) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->serve(logo_path((string) get_setting(self::LOGOS[$variant], '')));
    }

    /**
     * Logo della testata delle email: quello dell'azienda che emette il
     * documento, con ripiego sul logo delle Impostazioni.
     *
     * L'id è l'unica parte che arriva dall'URL; l'estensione è ammessa ma non
     * serve (l'indirizzo generato non la porta: davanti all'applicazione un
     * nginx intercetta i percorsi con estensione di un asset e risponde 404
     * prima di PHP). Il file lo sceglie la scheda azienda, e il Content-Type
     * viene dal file servito, non dall'indirizzo.
     *
     * Un logo SVG esce come PNG (`SvgRasterizer`): i client di posta non lo
     * disegnerebbero, e il formato lo decide chi sa mostrarlo, non chi carica
     * il file. Se la conversione non è possibile la rotta risponde 404, e la
     * testata dell'email resta con la sola ragione sociale.
     */
    public function companyLogo(string $file): ResponseInterface
    {
        if (!preg_match('/^(\d+)(?:\.[a-z0-9]+)?$/i', $file, $trovato)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $company = (new CompanyModel())->find((int) $trovato[1]);

        if (!$company) {
            throw PageNotFoundException::forPageNotFound();
        }

        $png = LogoUpload::emailPng(LogoUpload::pick(
            $company,
            'invoice_logo',
            (string) get_setting('invoice_logo', '')
        ));

        if ($png === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->serve($png);
    }

    /**
     * Il file del logo, con la risposta HTTP comune alle due rotte.
     */
    private function serve(?string $path): ResponseInterface
    {
        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $data      = @file_get_contents($path);

        if ($data === false) {
            throw PageNotFoundException::forPageNotFound();
        }

        // L'ETag cambia quando cambia il file: chi ha in cache la versione
        // vecchia se ne accorge anche se l'URL non portava il ?v=.
        $etag      = '"' . md5($data) . '"';
        $richiesta = service('request')->getHeaderLine('If-None-Match');

        if ($richiesta === $etag) {
            return $this->response->setStatusCode(304)->setHeader('ETag', $etag);
        }

        foreach (self::headersFor($extension) as $nome => $valore) {
            $this->response->setHeader($nome, $valore);
        }

        return $this->response
            ->setHeader('ETag', $etag)
            ->setHeader('Cache-Control', 'public, max-age=31536000, immutable')
            ->setBody($data);
    }

    /**
     * Intestazioni del file servito, per estensione.
     *
     * Un SVG aperto da solo, all'indirizzo del logo, è un documento dello
     * stesso dominio dell'app: se contenesse uno script girerebbe con i suoi
     * permessi, e la politica generale lo lascerebbe passare ('unsafe-inline').
     * Il filtro al caricamento è la prima difesa; questa è quella che non
     * dipende dal riconoscere lo script. Il sandbox toglie l'esecuzione e
     * l'origine, default-src 'none' ogni caricamento; dentro un <img>, dove il
     * logo si usa davvero, nessuna delle due cambia il disegno. La politica
     * generale si aggiunge dopo come seconda: il browser le applica entrambe.
     *
     * @return array<string, string>
     */
    public static function headersFor(string $extension): array
    {
        $headers = [
            'Content-Type'           => self::MIMES[$extension] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($extension === 'svg') {
            $headers['Content-Security-Policy'] = "sandbox; default-src 'none'; style-src 'unsafe-inline'";
        }

        return $headers;
    }
}
