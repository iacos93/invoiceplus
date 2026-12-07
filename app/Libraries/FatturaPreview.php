<?php

namespace App\Libraries;

/**
 * Anteprima leggibile di una fattura elettronica.
 *
 * Il tracciato FatturaPA e' XML: per leggerlo si applica un foglio di stile
 * XSLT, esattamente come fanno i portali di consultazione. Ne esistono due
 * diffusi e questa classe li tratta allo stesso modo:
 *
 *   - 'ade'  — foglio di stile dell'Agenzia delle Entrate (versione ministeriale)
 *   - 'invoiceplus' — foglio «Invoice+», compatto, ridisegnato dall'anteprima
 *
 * I file .xsl stanno in app/Libraries/fatturapa/xsl/ con i nomi indicati in
 * STYLES. Se uno manca, l'anteprima lo dice invece di fallire in modo oscuro.
 */
class FatturaPreview
{
    /**
     * Fogli di stile riconosciuti.
     *
     * 'file'  e' il nome canonico, quello con cui il foglio viene pubblicato.
     * 'match' e' una regex sul nome del file: lo stesso foglio circola con nomi
     *         diversi a seconda di dove lo si preleva.
     *         Basta copiare il .xsl nella cartella: se il nome combacia con il
     *         pattern viene riconosciuto lo stesso, senza doverlo rinominare.
     *
     * @var array<string, array{label: string, file: string, match: string, source: string}>
     */
    public const STYLES = [
        'ade' => [
            'label'  => 'Agenzia delle Entrate',
            'badge'  => 'Ministeriale',
            'desc'   => 'Tracciato ufficiale ordinario',
            // Nome del file come pubblicato da fatturapa.gov.it: e' quello della
            // Fattura Ordinaria 1.2.3, in vigore dal 1 aprile 2025. Rende anche
            // i documenti 1.2.x precedenti (stesso namespace .../fatture/v1.2).
            'file'   => 'Foglio_di_stile_fattura_ordinaria_ver1.2.3.xsl',
            'match'  => '/(ordinaria|fatturapa).*\.xsl$/i',
            'source' => 'https://www.fatturapa.gov.it/it/norme-e-regole/documentazione-fattura-elettronica/formato-fatturapa/',
        ],
        // Il disegno non viene dal .xsl ma da invoicePlusSheetCss(), applicato
        // all'HTML che il foglio produce.
        'invoiceplus' => [
            'label'  => 'Invoice+',
            'badge'  => 'Compatto',
            'desc'   => 'Layout compatto di Invoice+',
            'file'   => 'Foglio_di_stile_InvoicePlus.xsl',
            'match'  => '/invoice-?plus.*\.xsl$/i',
            'source' => '',
        ],
    ];

    // Predefinito: quello dell'Agenzia delle Entrate, l'unico che si possa
    // installare scaricando un singolo file dalla fonte ufficiale.
    public const DEFAULT_STYLE = 'ade';

    public function stylesheetDir(): string
    {
        return APPPATH . 'Libraries/fatturapa/xsl/';
    }

    /**
     * Stili disponibili, con il flag di presenza del file .xsl.
     *
     * @return array<string, array{label: string, file: string, source: string, installed: bool}>
     */
    public function styles(): array
    {
        $out = [];

        foreach (self::STYLES as $key => $style) {
            $style['installed'] = is_file($this->stylesheetDir() . $style['file']);
            $out[$key]          = $style;
        }

        return $out;
    }

    /**
     * Percorso del foglio di stile installato per questo stile, o null.
     * Prima il nome canonico, poi qualunque .xsl nella cartella il cui nome
     * combaci con il pattern dello stile.
     */
    public function resolve(string $style): ?string
    {
        if (!isset(self::STYLES[$style])) {
            return null;
        }

        $exact = $this->stylesheetDir() . self::STYLES[$style]['file'];

        if (is_file($exact)) {
            return $exact;
        }

        foreach ((array) glob($this->stylesheetDir() . '*.[xX][sS][lL]') as $candidate) {
            if (preg_match(self::STYLES[$style]['match'], basename((string) $candidate))) {
                return (string) $candidate;
            }
        }

        return null;
    }

    public function isInstalled(string $style): bool
    {
        return $this->resolve($style) !== null;
    }

    /**
     * Trasforma l'XML in HTML con il foglio di stile scelto.
     *
     * @return array{ok: bool, html?: string, error?: string, style: string}
     */
    public function render(string $xml, string $style = self::DEFAULT_STYLE): array
    {
        $style = isset(self::STYLES[$style]) ? $style : self::DEFAULT_STYLE;

        if (!extension_loaded('xsl')) {
            return ['ok' => false, 'style' => $style, 'error' => 'Estensione PHP ext-xsl non attiva: senza non e\' possibile applicare il foglio di stile.'];
        }

        if (!$this->isInstalled($style)) {
            return [
                'ok'    => false,
                'style' => $style,
                // Percorso relativo: quello assoluto esponeva l'albero del
                // server in pagina e non stava su una riga.
                'error' => 'Foglio di stile "' . self::STYLES[$style]['label'] . '" non installato: manca '
                    . 'app/Libraries/fatturapa/xsl/' . self::STYLES[$style]['file'],
            ];
        }

        if (trim($xml) === '') {
            return ['ok' => false, 'style' => $style, 'error' => 'Nessun XML da mostrare.'];
        }

        // L'XML puo' arrivare da terzi (fattura di acquisto ricevuta): niente
        // entita' esterne, e al foglio di stile si vieta l'accesso a rete e
        // filesystem. Senza questi vincoli un documento ostile potrebbe farsi
        // leggere file locali dal processore XSLT.
        $previous = libxml_use_internal_errors(true);

        $doc = new \DOMDocument();
        $ok  = $doc->loadXML($xml, LIBXML_NONET);

        if (!$ok) {
            $msg = $this->firstLibxmlError() ?: 'XML non leggibile.';
            libxml_clear_errors();
            libxml_use_internal_errors($previous);

            return ['ok' => false, 'style' => $style, 'error' => 'XML non valido: ' . $msg];
        }

        $xsl = new \DOMDocument();
        if (!$xsl->load((string) $this->resolve($style), LIBXML_NONET)) {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);

            return ['ok' => false, 'style' => $style, 'error' => 'Foglio di stile non leggibile.'];
        }

        $proc = new \XSLTProcessor();

        if (defined('XSL_SECPREF_WRITE_FILE')) {
            $proc->setSecurityPrefs(
                XSL_SECPREF_WRITE_FILE | XSL_SECPREF_CREATE_DIRECTORY | XSL_SECPREF_WRITE_NETWORK | XSL_SECPREF_READ_NETWORK
            );
        }

        $proc->importStylesheet($xsl);
        $html = @$proc->transformToXml($doc);

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($html === false || $html === null || trim((string) $html) === '') {
            return ['ok' => false, 'style' => $style, 'error' => 'Il foglio di stile non ha prodotto output per questo documento.'];
        }

        return ['ok' => true, 'style' => $style, 'html' => self::injectPreviewChrome((string) $html)];
    }

    /**
     * Antepone un <style> minimo all'HTML del foglio di stile prima di
     * incorporarlo nell'iframe sandbox.
     *
     * I fogli di stile non emettono ne' sfondo ne' centratura,
     * quindi il documento veniva incollato in alto a sinistra dell'iframe —
     * su un monitor largo, meta' schermo restava vuota a destra. Qui non si
     * conosce la struttura interna del foglio (tabella o div, larghezza
     * fissa o 100%), quindi niente selettori di classe: si centra con
     * flexbox sul <body> (funziona qualunque sia il markup del figlio, se ha
     * una larghezza intrinseca) e si tratta il figlio diretto come un foglio
     * A4 bianco appoggiato su un canvas neutro, per l'effetto "pagina" —
     * coerente col timbro "ANTEPRIMA" ruotato gia' presente nella barra
     * sopra l'iframe.
     *
     * Il canvas e' trasparente: dietro si vede il fondo dell'iframe, che e'
     * la scrivania del tema (--ip-preview-bg, come nell'anteprima PDF). Il
     * documento non conosce il tema, quindi il titolo fuori dal foglio usa un
     * grigio che si legge sia sul fondo chiaro sia su quello scuro. Il foglio
     * resta bianco con ombra morbida.
     *
     * Il tag viene anteposto senza cercare <head>/<body>: un <style> in testa
     * a un frammento HTML e' comunque valido e applicato dal parser del
     * browser, quindi funziona a prescindere da come il foglio strutturi il
     * resto del documento.
     */
    private static function injectPreviewChrome(string $html): string
    {
        // Il foglio ministeriale resta fedele all'originale; entrambi i fogli
        // stanno su una pagina chiara.
        $style = '<style>'
            . 'html{background:transparent;color-scheme:light;-webkit-print-color-adjust:exact;print-color-adjust:exact;}'
            . 'body{margin:0;padding:24px 16px;box-sizing:border-box;'
            . 'font-family:Arial,Helvetica,sans-serif;background:transparent;color:#000;}'
            . '/* Agenzia delle Entrate */'
            . '#fattura-container{width:100%;max-width:1100px;margin:0 auto;box-sizing:border-box;}'
            . '#fattura-elettronica{width:100% !important;max-width:1100px !important;margin:0 auto !important;box-sizing:border-box !important;}'
            . '#fattura-elettronica h1{color:#6b7280;font-family:Arial,Helvetica,sans-serif;text-align:left;padding:15px 0 10px 0;margin:0;font-size:26px;font-weight:bold;}'
            . '#fattura-elettronica div.page{background-color:#ffffff !important;border:1px solid #cccccc !important;border-radius:3px !important;box-shadow:0 2px 12px rgba(0,0,0,0.12) !important;margin:16px 0 32px 0 !important;padding:36px 40px !important;box-sizing:border-box !important;}'
            . '#fattura-elettronica table{max-width:100%;border-collapse:collapse;}'
            . self::invoicePlusSheetCss()
            . '@media (max-width:768px){body{padding:10px 6px;}#fattura-elettronica div.page{padding:20px 14px !important;margin:10px 0 20px 0 !important;}#fattura-elettronica.page{padding:18px 14px !important;overflow-x:auto;}#fattura-elettronica h1{font-size:20px;}#fattura-elettronica table.tbFoglio{font-size:11px;}}'
            . '@media print{body{background:#fff;padding:0;}#fattura-elettronica h1{color:#1a1a1a;}#fattura-elettronica div.page{box-shadow:none !important;border:none !important;margin:0 !important;padding:20px 0 !important;}#fattura-elettronica.page{box-shadow:none !important;border:none !important;margin:0 !important;padding:0 !important;}}'
            . '</style>';

        // Il foglio ministeriale chiede come filigrana il logo dello SdI con
        // un indirizzo relativo: il file non c'è e il documento non è nostro,
        // quindi ogni anteprima faceva una richiesta finita in 404. Si toglie
        // la dichiarazione dall'HTML prodotto, senza toccare il .xsl.
        $html = (string) preg_replace('/background:\s*url\(\s*[\'"]?logo_sdi_trasparente\.jpg[^;}]*;?/i', '', $html);

        if (preg_match('/<\\/head\\s*>/i', $html)) {
            return (string) preg_replace('/<\\/head\\s*>/i', $style . '</head>', $html, 1);
        }

        return $style . $html;
    }


    /**
     * Il disegno del foglio «Invoice+», applicato all'HTML che il foglio
     * produce. Il .xsl genera tabelle con bordi neri a ogni cella e misure in
     * pixel pensate per una pagina da 800px: qui la stessa struttura diventa
     * un documento leggibile, senza toccare il file. Ogni selettore usa classi
     * che solo questo foglio emette (#fattura-elettronica.page, .tbFoglio,
     * .tbTitolo, .tdHead): il foglio ministeriale non ne è toccato.
     *
     * Il CSS sta in un nowdoc invece che in una catena di stringhe: è una
     * tabella dichiarativa, e scritta così si legge e si confronta con quello
     * che il browser mostra. Gli spazi si comprimono prima di restituirla.
     */
    private static function invoicePlusSheetCss(): string
    {
        $css = <<<'CSS'
/* Foglio: carattere di sistema (il .xsl chiede Segoe UI, che c'è solo su
   Windows), 12px per i dati, 11px per le intestazioni. Su uno schermo stretto
   il foglio scorre invece di tagliare l'ultima colonna degli articoli. */
#fattura-elettronica.page {
  background: #fff !important; color: #1f2430;
  border: 1px solid #dde1e7 !important; border-radius: 8px !important;
  box-shadow: 0 2px 14px rgba(15, 23, 42, .10) !important;
  margin: 16px auto 32px !important; padding: 36px 40px !important;
  max-width: 1000px !important; width: 100% !important; min-width: 0 !important;
  box-sizing: border-box !important; overflow-x: auto;
  font-family: system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif !important;
  font-size: 12px; line-height: 1.45;
}
#fattura-elettronica.page .tableHead,
#fattura-elettronica.page .tx-small,
#fattura-elettronica.page table.tbNoBorder { font-size: 12px !important; }
#fattura-elettronica.page .tx-xsmall { font-size: 11px !important; }

/* Le tabelle dichiarano 800px fissi: prendono la larghezza del foglio. */
#fattura-elettronica #tbHeader,
#fattura-elettronica table.tbFoglio,
#fattura-elettronica table.tbTitolo,
#fattura-elettronica table.tbNoBorder { width: 100% !important; max-width: 100% !important; }

/* Emittente e cliente: due schede affiancate su un fondo tenue al posto
   delle due celle con il bordo nero. Le etichette restano nel testo del
   foglio («Codice fiscale: …»): si attenuano, e il valore in <span> prende
   peso. Le righe che il foglio lascia vuote non occupano spazio. */
#fattura-elettronica #tbHeader {
  border: 0 !important; border-collapse: separate !important;
  border-spacing: 12px 0 !important; margin: 0 -12px 8px !important;
  width: calc(100% + 24px) !important; max-width: none !important;
}
#fattura-elettronica .tdHead {
  height: auto !important; vertical-align: top !important;
  background: #f6f8fa; border: 1px solid #e3e7ec !important; border-radius: 8px;
  padding: 14px 16px !important; color: #5b6472;
  overflow-wrap: anywhere;
}
#fattura-elettronica .tableHead td { padding: 0 !important; }
#fattura-elettronica .headContent { margin: 0 0 2px !important; }
#fattura-elettronica .headContent:empty { display: none; }
#fattura-elettronica .headContent span { color: #1f2430; font-weight: 600; }
/* «Comune: <span>…</span> Provincia: <span>…</span>» sta tutto dentro un
   altro span: quello esterno resta testo d'etichetta. */
#fattura-elettronica .headContent > span:has(span) { color: inherit; font-weight: 400; }
#fattura-elettronica .headContent span span { color: #1f2430; font-weight: 600; }
#fattura-elettronica .headerLabel {
  display: block; margin-bottom: 8px; color: #0b6cb0 !important;
  font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em;
}

/* Tabelle: niente griglia. Intestazioni piccole in maiuscoletto su un filo,
   righe separate da una linea sottile, cifre allineate a destra e in
   colonna. Il layout automatico stringe le colonne di cifre sul dato e lascia
   alla descrizione il resto. */
#fattura-elettronica table.tbFoglio {
  table-layout: auto !important; border-collapse: collapse !important; margin: 0;
}
#fattura-elettronica table.tbFoglio,
#fattura-elettronica table.tbFoglio tbody { border: 0 !important; }
#fattura-elettronica table.tbFoglio th {
  width: auto !important; background: transparent !important; color: #5b6472 !important;
  font-size: 10.5px !important; font-weight: 600 !important; line-height: 1.3;
  text-transform: uppercase; letter-spacing: .04em; text-align: left;
  padding: 8px 8px 6px !important; vertical-align: bottom;
  border: 0 !important; border-bottom: 1.5px solid #cfd5dd !important;
  overflow-wrap: normal; word-break: normal;
}
#fattura-elettronica table.tbFoglio td {
  font-size: 12px !important; padding: 7px 8px !important; color: #1f2430;
  border: 0 !important; border-bottom: 1px solid #eceff3 !important;
  font-variant-numeric: tabular-nums; overflow-wrap: break-word;
}
#fattura-elettronica table.tbFoglio th:first-child,
#fattura-elettronica table.tbFoglio td:first-child { padding-left: 0 !important; }
#fattura-elettronica table.tbFoglio th:last-child,
#fattura-elettronica table.tbFoglio td:last-child { padding-right: 0 !important; }
#fattura-elettronica th.perc, #fattura-elettronica th.perc2,
#fattura-elettronica th.import, #fattura-elettronica th.import2,
#fattura-elettronica th.ximport { text-align: right !important; }
#fattura-elettronica table.tbFoglio td.import,
#fattura-elettronica table.tbFoglio td.import2,
#fattura-elettronica table.tbFoglio td.ximport,
#fattura-elettronica table.tbFoglio td.data { white-space: nowrap; }
#fattura-elettronica table.tbFoglio td:has(> div.import) { text-align: right; white-space: nowrap; }

/* Articoli (l'unica tabella con la colonna quantità): la descrizione ha lo
   spazio maggiore, il codice può spezzarsi ovunque. */
#fattura-elettronica table.tbFoglio:has(th.import2) th:nth-child(2) { width: 52% !important; }
#fattura-elettronica table.tbFoglio:has(th.import2) th:first-child { width: 14% !important; }
#fattura-elettronica table.tbFoglio:has(th.import2) td:first-child { overflow-wrap: anywhere; }

/* Titolo di sezione (Riepiloghi IVA e totali): una riga blu su un filo, non
   un'intestazione di tabella colorata. */
#fattura-elettronica table.tbTitolo { margin: 0; }
#fattura-elettronica table.tbTitolo th {
  background: transparent !important; border: 0 !important;
  border-bottom: 2px solid #0b6cb0 !important; color: #0b6cb0 !important;
  font-size: 11px !important; font-weight: 700 !important;
  text-transform: uppercase; letter-spacing: .06em; text-align: left;
  padding: 0 0 6px !important;
}
#fattura-elettronica .separa { height: 22px !important; }

/* Le intestazioni di bollo e totale stanno nel corpo della tabella dei
   riepiloghi: si staccano dalla riga sopra con un po' d'aria. */
#fattura-elettronica table.tbFoglio tbody th { padding-top: 14px !important; }

/* Il totale documento è la cifra che si cerca: l'ultima cella della riga sotto
   l'unica intestazione che finisce con un th colspan=4. */
#fattura-elettronica table.tbFoglio tr:has(> th[colspan="4"]:last-child) > th:last-child {
  color: #0b6cb0 !important; text-align: right !important;
}
#fattura-elettronica table.tbFoglio tr:has(> th[colspan="4"]:last-child) + tr > td:last-child {
  font-size: 16px !important; font-weight: 700; color: #0f172a;
  background: #eef5fb; border-bottom: 2px solid #0b6cb0 !important;
  padding: 10px 12px !important;
}

@media (max-width: 768px) {
  #fattura-elettronica.page { padding: 18px 14px !important; }
  #fattura-elettronica #tbHeader,
  #fattura-elettronica #tbHeader > tbody,
  #fattura-elettronica #tbHeader > tbody > tr,
  #fattura-elettronica #tbHeader .tdHead { display: block; width: auto !important; }
  #fattura-elettronica #tbHeader { margin: 0 0 8px !important; }
  #fattura-elettronica #tbHeader .tdHead + .tdHead { margin-top: 10px; }
}

/* In stampa il foglio finisce su carta: niente fondi né ombre, linee scure. */
@media print {
  #fattura-elettronica.page { box-shadow: none !important; border: 0 !important; border-radius: 0 !important; }
  #fattura-elettronica .tdHead { background: #fff; border-color: #9aa2ac !important; }
  #fattura-elettronica table.tbFoglio th { border-bottom-color: #000 !important; }
  #fattura-elettronica table.tbFoglio td { border-bottom-color: #9aa2ac !important; }
}
CSS;

        // Commenti fuori e spazi compressi: il CSS finisce in ogni anteprima.
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

        return trim((string) preg_replace('/\s+/', ' ', $css));
    }

    /**
     * Estrae i campi chiave della fattura dall'XML, per mostrarli come
     * "cifre da registro" sopra l'anteprima senza dover aprire il foglio di
     * stile. La lettura e' indipendente dal namespace (usa local-name()), cosi'
     * funziona sia su FatturaPA 1.2 che su varianti di prefisso.
     *
     * @return array{tipo: string, numero: string, data: string, totale: string, imponibile: string, imposta: string, cedente: string, cessionario: string, progressivo: string, formato: string}
     */
    public function summary(string $xml): array
    {
        $empty = [
            'tipo'        => '',
            'numero'      => '',
            'data'        => '',
            'totale'      => '',
            'imponibile'  => '',
            'imposta'     => '',
            'cedente'     => '',
            'cessionario' => '',
            'progressivo' => '',
            'formato'     => '',
        ];

        if (trim($xml) === '') {
            return $empty;
        }

        $previous = libxml_use_internal_errors(true);
        $doc      = new \DOMDocument();

        if (!$doc->loadXML($xml, LIBXML_NONET)) {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);

            return $empty;
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($doc);
        $text  = static function (string $path) use ($xpath): string {
            $parts = array_map(
                static fn(string $n): string => "*[local-name()='" . str_replace("'", '', $n) . "']",
                explode('/', trim($path, '/'))
            );
            $nodes = $xpath->query('//' . implode('/', $parts));

            return ($nodes && $nodes->length) ? trim((string) $nodes->item(0)->textContent) : '';
        };

        // DatiRiepilogo puo' essere multiplo: si sommano imponibile e imposta.
        $sum = static function (string $path) use ($xpath): float {
            $parts = array_map(
                static fn(string $n): string => "*[local-name()='" . str_replace("'", '', $n) . "']",
                explode('/', trim($path, '/'))
            );
            $nodes = $xpath->query('//' . implode('/', $parts));
            $tot   = 0.0;
            if ($nodes) {
                foreach ($nodes as $n) {
                    $tot += (float) str_replace(',', '.', (string) $n->textContent);
                }
            }

            return $tot;
        };

        $tipoCode = $text('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/TipoDocumento');

        // Le somme su DatiRiepilogo tornano come float: le si riformatta a 2
        // decimali come stringa, coerentemente con i campi testuali grezzi.
        $imponibile = $sum('FatturaElettronicaBody/DatiBeniServizi/DatiRiepilogo/ImponibileImporto');
        $imposta    = $sum('FatturaElettronicaBody/DatiBeniServizi/DatiRiepilogo/Imposta');

        return [
            'tipo'        => self::documentTypeLabel($tipoCode),
            'numero'      => $text('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Numero'),
            'data'        => $text('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Data'),
            'totale'      => $text('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/ImportoTotaleDocumento'),
            'imponibile'  => $imponibile > 0
                ? sprintf('%.2f', $imponibile)
                : $text('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/ImportoTotaleDocumento'),
            'imposta'     => $imposta > 0 ? sprintf('%.2f', $imposta) : '',
            'cedente'     => $text('FatturaElettronicaHeader/CedentePrestatore/DatiAnagrafici/Anagrafica/Denominazione')
                ?: $text('FatturaElettronicaHeader/CedentePrestatore/DatiAnagrafici/Anagrafica/Nome') . ' ' . $text('FatturaElettronicaHeader/CedentePrestatore/DatiAnagrafici/Anagrafica/Cognome'),
            'cessionario' => $text('FatturaElettronicaHeader/CessionarioCommittente/DatiAnagrafici/Anagrafica/Denominazione')
                ?: $text('FatturaElettronicaHeader/CessionarioCommittente/DatiAnagrafici/Anagrafica/Nome') . ' ' . $text('FatturaElettronicaHeader/CessionarioCommittente/DatiAnagrafici/Anagrafica/Cognome'),
            'progressivo' => $text('FatturaElettronicaHeader/DatiTrasmissione/ProgressivoInvio'),
            'formato'     => $text('FatturaElettronicaHeader/DatiTrasmissione/FormatoTrasmissione'),
        ];
    }

    /**
     * Etichetta italiana del TipoDocumento FatturaPA (TD01= Fattura, …).
     */
    public static function documentTypeLabel(string $code): string
    {
        $map = [
            'TD01' => 'Fattura',
            // Codici delle specifiche tecniche SdI: le etichette erano
            // sfasate di una riga (TD03 "nota di credito", TD04 "nota di
            // debito"), e l'anteprima di una nota di credito la chiamava
            // nota di debito.
            'TD02' => 'Acconto / anticipo su fattura',
            'TD03' => 'Acconto / anticipo su parcella',
            'TD04' => 'Nota di credito',
            'TD05' => 'Nota di debito',
            'TD06' => 'Parcella',
            'TD16' => 'Integrazione/ Reverse charge',
            'TD17' => 'Integrazione acquisto servizi',
            'TD18' => 'Integrazione acquisto beni',
            'TD19' => 'Integrazione autofattura',
            'TD20' => 'Autofattura per regolarizzazione',
            'TD21' => 'Autofattura per splafonamento',
            'TD22' => 'Estrazione da deposito IVA',
            'TD23' => 'Estrazione da deposito IVA (accisa)',
            'TD24' => 'Termine di cessazione sospensione',
            'TD25' => 'Trasformazione del fallimento',
            'TD26' => 'Fattura per acquisto da San Marino',
            'TD27' => 'Trasferimento beni terzo',
            'TD28' => 'Acquisto da PA (reverse charge)',
        ];

        return $map[$code] ?? ($code !== '' ? $code : '');
    }

    private function firstLibxmlError(): string
    {
        foreach (libxml_get_errors() as $e) {
            return trim($e->message) . ' (riga ' . $e->line . ')';
        }

        return '';
    }
}
