<?php

namespace App\Libraries;

/**
 * Impaginazione grafica delle email in uscita.
 *
 * Fino a ieri il corpo di un modello partiva così com'era: un testo nudo in un
 * client di posta, senza intestazione né firma, che accanto a un messaggio di
 * un fornitore sembrava una nota scritta a mano. Qui il corpo viene messo in
 * un guscio comune: testata con logo e ragione sociale, foglio bianco largo
 * 600 px, piè di pagina con i dati dell'azienda. È la stessa impaginazione
 * dell'anteprima dei modelli, così quello che si vede nel form è quello che
 * arriva al cliente.
 *
 * Il guscio è una tabella con stili in linea, non un foglio di stile esterno:
 * Gmail, Outlook e i client mobili buttano via i CSS che non conoscono, le
 * griglie e i margini dei div, mentre una tabella larga 600 px con il padding
 * nelle celle regge ovunque. Il corpo del modello non viene toccato: entra
 * intero nella cella centrale.
 *
 * Un corpo che è già un documento HTML completo (con `<html>`) non viene
 * incapsulato: chi l'ha scritto ci ha messo il proprio stile e annidarlo in un
 * secondo documento lo lascerebbe senza effetto.
 */
final class MailLayout
{
    /** Pila di caratteri dei client di posta: senza grazie, mai Times. */
    private const FONT = "-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,Helvetica,sans-serif";

    /**
     * Stili che stanno nel `<head>`. In linea resta quello che serve al
     * guscio; qui c'è la presentazione del corpo, che è la parte che dipende
     * dai tag scritti nel modello (`<p>`, `<ul>`, `<blockquote>`).
     */
    private const CSS = <<<'CSS'
        body { margin: 0; padding: 0; background: #eef1f5; }
        table { border-collapse: collapse; }
        img { border: 0; outline: none; text-decoration: none; }
        a { color: #0b6cb0; }
        .ip-mail-body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, Helvetica, sans-serif;
            font-size: 15px;
            line-height: 1.6;
            color: #1f2328;
            overflow-wrap: anywhere;
        }
        .ip-mail-body p { margin: 0 0 14px; }
        .ip-mail-body p:last-child { margin-bottom: 0; }
        .ip-mail-body h1, .ip-mail-body h2, .ip-mail-body h3 {
            margin: 22px 0 12px;
            line-height: 1.3;
            color: #111827;
        }
        .ip-mail-body ul, .ip-mail-body ol { margin: 0 0 14px; padding-left: 22px; }
        .ip-mail-body li { margin: 0 0 6px; }
        .ip-mail-body img { max-width: 100%; height: auto; }
        .ip-mail-body table { width: 100%; }
        .ip-mail-body blockquote {
            margin: 0 0 14px;
            padding: 8px 0 8px 14px;
            border-left: 3px solid #d7dde5;
            color: #4b5563;
        }
        @media (max-width: 620px) {
            .ip-mail-wrap { width: 100% !important; }
            .ip-mail-pad { padding-left: 20px !important; padding-right: 20px !important; }
        }
        CSS;

    /**
     * Dati dell'azienda come li mostra il guscio, ricavati da una riga di
     * `ip_companies` (o da un insieme di esempio).
     *
     * `$globalLogo` è il logo delle Impostazioni: vale quando l'azienda non ne
     * ha uno proprio, come sui PDF (`LogoUpload::pick`). Passarlo da fuori
     * tiene questa classe leggibile senza database nei test.
     *
     * `$rasterizer` serve ai test che devono decidere se un logo SVG è
     * convertibile, senza dipendere da cosa è installato sulla macchina.
     *
     * @param array<string, mixed> $company
     * @return array{name: string, address: string, details: list<string>, logo: string}
     */
    public static function fromCompany(
        array $company,
        string $globalLogo = '',
        ?SvgRasterizer $rasterizer = null
    ): array {
        $name = trim((string) ($company['company_name'] ?? ''));

        $citta = trim(implode(' ', array_filter([
            trim((string) ($company['company_zip'] ?? '')),
            trim((string) ($company['company_city'] ?? '')),
        ])));

        $provincia = trim((string) ($company['company_state'] ?? ''));

        if ($citta !== '' && $provincia !== '') {
            $citta .= ' (' . $provincia . ')';
        }

        $paese = strtoupper(trim((string) ($company['company_country'] ?? '')));

        $address = implode(', ', array_filter([
            trim((string) ($company['company_address_1'] ?? '')),
            $citta,
            $paese !== '' && $paese !== 'IT' ? $paese : '',
        ]));

        $partitaIva = trim((string) ($company['company_vat_id'] ?? ''));
        $codiceFiscale = trim((string) ($company['company_tax_code'] ?? ''));

        $details = [];

        if ($partitaIva !== '') {
            $details[] = trans('vat_id_short', '', 'P. IVA') . ' ' . $partitaIva;
        }

        // Per le società partita IVA e codice fiscale coincidono: ripeterlo
        // nel piè di pagina è rumore.
        if ($codiceFiscale !== '' && $codiceFiscale !== $partitaIva) {
            $details[] = trans('tax_code', '', 'Codice fiscale') . ' ' . $codiceFiscale;
        }

        foreach ([$company['company_phone'] ?? '', $company['company_email'] ?? ''] as $contatto) {
            $contatto = trim((string) $contatto);

            if ($contatto !== '') {
                $details[] = $contatto;
            }
        }

        return [
            'name'    => $name,
            'address' => $address,
            'details' => $details,
            'logo'    => self::logoUrl($company, $globalLogo, $rasterizer),
        ];
    }

    /**
     * Il corpo dentro il documento completo da spedire.
     *
     * `$footerNotice` è un'informativa per il destinatario: sta in fondo al
     * piè di pagina, senza CSS esterno come il resto del messaggio.
     *
     * @param array{name?: string, address?: string, details?: list<string>, logo?: string} $company
     */
    public static function wrap(string $body, array $company = [], string $footerNotice = ''): string
    {
        if (stripos($body, '<html') !== false) {
            return $body;
        }

        $name    = trim((string) ($company['name'] ?? ''));
        $address = trim((string) ($company['address'] ?? ''));
        $logo    = trim((string) ($company['logo'] ?? ''));
        $details = array_values(array_filter(array_map(
            static fn ($valore): string => trim((string) $valore),
            (array) ($company['details'] ?? [])
        ), static fn (string $valore): bool => $valore !== ''));

        $intestazione = '';

        if ($logo !== '') {
            // Larghezza e altezza in linea perché Outlook non legge il CSS:
            // senza, un logo 1200 px sfonderebbe il foglio.
            $intestazione .= '<img src="' . esc($logo, 'attr') . '" alt="' . esc($name, 'attr') . '"'
                . ' width="150" style="display:block;width:auto;max-width:150px;max-height:48px;margin:0 0 12px;border:0;">';
        }

        if ($name !== '') {
            $intestazione .= '<div style="font-size:17px;font-weight:600;line-height:1.35;color:#111827;">'
                . esc($name) . '</div>';
        }

        if ($address !== '') {
            $intestazione .= '<div style="margin-top:2px;font-size:12px;line-height:1.5;color:#64748b;">'
                . esc($address) . '</div>';
        }

        $testata = '';

        if ($intestazione !== '') {
            $testata = '<tr><td class="ip-mail-pad" style="padding:24px 32px 18px;font-family:' . self::FONT . ';">'
                . $intestazione
                . '</td></tr>'
                . '<tr><td style="padding:0 32px;">'
                . '<div style="height:1px;background:#e5e7eb;font-size:0;line-height:0;">&nbsp;</div>'
                . '</td></tr>';
        }

        $pie = '';

        if ($name !== '' || $address !== '' || $details !== [] || $footerNotice !== '') {
            $righe = [];

            if ($name !== '') {
                $righe[] = '<strong style="color:#475569;">' . esc($name) . '</strong>';
            }

            if ($address !== '') {
                $righe[] = esc($address);
            }

            if ($details !== []) {
                $righe[] = implode(' &nbsp;·&nbsp; ', array_map(
                    static fn (string $dettaglio): string => esc($dettaglio),
                    $details
                ));
            }

            if ($footerNotice !== '') {
                $righe[] = '<div style="margin-top:8px;font-size:11px;line-height:1.5;color:#64748b;">'
                    . esc($footerNotice) . '</div>';
            }

            $pie = '<tr><td class="ip-mail-pad" style="padding:18px 32px 22px;background:#f6f8fa;'
                . 'border-top:1px solid #e5e7eb;border-radius:0 0 8px 8px;font-family:' . self::FONT . ';'
                . 'font-size:12px;line-height:1.6;color:#64748b;">'
                . implode('<br>', $righe)
                . '</td></tr>';
        }

        $lingua = (string) service('request')->getLocale();

        return '<!DOCTYPE html>' . "\n"
            . '<html lang="' . esc($lingua !== '' ? $lingua : 'it', 'attr') . '">' . "\n"
            . '<head>' . "\n"
            . '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
            // L'email resta chiara come la carta di un documento: i client che
            // forzano il tema scuro non devono inventare colori su questo.
            . '<meta name="color-scheme" content="light only">' . "\n"
            . '<meta name="supported-color-schemes" content="light">' . "\n"
            . '<style>' . self::CSS . '</style>' . "\n"
            . '</head>' . "\n"
            . '<body style="margin:0;padding:0;background:#eef1f5;">' . "\n"
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef1f5;">'
            . '<tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"'
            . ' class="ip-mail-wrap" style="width:100%;max-width:600px;background:#ffffff;'
            . 'border:1px solid #dfe4ea;border-radius:8px;">'
            . '<tr><td style="height:4px;background:#0b6cb0;border-radius:8px 8px 0 0;'
            . 'font-size:0;line-height:0;">&nbsp;</td></tr>'
            . $testata
            . '<tr><td class="ip-mail-pad" style="padding:26px 32px 30px;">'
            . '<div class="ip-mail-body" style="font-family:' . self::FONT . ';font-size:15px;'
            . 'line-height:1.6;color:#1f2328;overflow-wrap:anywhere;">' . $body . '</div>'
            . '</td></tr>'
            . $pie
            . '</table>'
            . '</td></tr></table>' . "\n"
            . '</body>' . "\n"
            . '</html>';
    }

    /**
     * URL pubblico del logo da mettere nella testata.
     *
     * I loghi vivono in `writable/uploads`, che il web non serve: nel messaggio
     * serve un indirizzo raggiungibile dal client di posta del destinatario, e
     * il data URI non è un'opzione (Gmail non lo mostra). La rotta
     * `logo/company/{id}` legge il file dal database, non dall'URL, e il `?v=`
     * è l'impronta del contenuto: la cache lunga non serve un logo vecchio
     * dopo una sostituzione.
     *
     * Niente estensione nell'indirizzo: davanti all'applicazione c'è un nginx
     * che serve da sé i file con estensione di un asset e risponde 404 prima
     * di arrivare a PHP, quindi `logo/company/3.png` non funzionerebbe in
     * produzione. La cache lunga la mette la rotta, non la regola sugli asset.
     *
     * Un logo SVG va bene come sorgente — la rotta lo serve convertito in PNG,
     * che è l'unico formato che i client di posta disegnano. La conversione si
     * fa già qui, prima di scrivere l'indirizzo nel messaggio: se il disegno
     * non si lascia convertire meglio la testata con il solo nome che
     * un'immagine che il destinatario vedrà rotta. Il PNG resta in cache, così
     * la seconda email non rifà il lavoro.
     */
    private static function logoUrl(
        array $company,
        string $globalLogo,
        ?SvgRasterizer $rasterizer = null
    ): string {
        $id = (int) ($company['company_id'] ?? 0);

        if ($id <= 0) {
            return '';
        }

        $png = LogoUpload::emailPng(
            LogoUpload::pick($company, 'invoice_logo', $globalLogo),
            $rasterizer
        );

        if ($png === null) {
            return '';
        }

        return site_url('logo/company/' . $id) . '?v=' . substr((string) md5_file($png), 0, 8);
    }
}
