<?php

namespace App\Libraries;

/**
 * PNG di un logo SVG per la testata delle email.
 *
 * Gmail e Outlook non disegnano gli SVG: un logo vettoriale arriverebbe come un
 * riquadro rotto. Il file originale non si tocca — serve ai PDF e alle pagine,
 * dove l'SVG va benissimo — e la conversione avviene qui, una volta sola: il
 * PNG resta in cache finché il disegno non cambia, così l'invio di un'email non
 * rifà il lavoro a ogni destinatario.
 *
 * Due convertitori, nell'ordine: Imagick dove c'è (in produzione è installato),
 * altrimenti rsvg-convert (comodo in sviluppo). Se non c'è né l'uno né l'altro
 * il logo vettoriale resta fuori dall'email: meglio la sola ragione sociale di
 * un'immagine rotta.
 *
 * Il convertitore è iniettabile perché i test non devono dipendere da cosa è
 * installato sulla macchina che li esegue.
 */
class SvgRasterizer
{
    /** Altezza del PNG: il doppio dei 48 px della testata, per gli schermi retina. */
    private const HEIGHT = 96;

    /** Sotto writable/cache, che la copia di sicurezza non porta con sé. */
    private const CACHE_DIR = 'cache/logo-email';

    /** @var null|callable(string):?string */
    private $converter;

    private ?string $cacheDir;

    private ?bool $available = null;

    private static ?self $shared = null;

    /**
     * @param null|callable(string):?string $converter solo per i test: restituisce i byte PNG, null se non sa
     * @param null|string                   $cacheDir  solo per i test: cartella dove lasciare il PNG
     */
    public function __construct(?callable $converter = null, ?string $cacheDir = null)
    {
        $this->converter = $converter;
        $this->cacheDir  = $cacheDir;
    }

    public static function shared(): self
    {
        return self::$shared ??= new self();
    }

    /**
     * Solo per i test: il CI non ha per forza Imagick né rsvg-convert, e una
     * prova sulla rotta non deve saltare a seconda della macchina.
     */
    public static function replaceShared(?self $rasterizer): void
    {
        self::$shared = $rasterizer;
    }

    public function available(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }

        if ($this->converter !== null) {
            return $this->available = true;
        }

        // Non basta che l'estensione ci sia: Imagick senza il delegato SVG
        // accetta la classe e poi fallisce sul disegno. Chiedergli i formati
        // che sa leggere evita di spedire un indirizzo che risponderà 404.
        if (extension_loaded('imagick')) {
            try {
                if (\Imagick::queryFormats('SVG') !== []) {
                    return $this->available = true;
                }
            } catch (\Throwable) {
                // Imagick rotto o senza formati: si prova con rsvg.
            }
        }

        return $this->available = self::rsvg() !== null;
    }

    /**
     * Percorso del PNG del disegno, convertito e messo in cache se serve.
     *
     * Null se il file non si legge, se contiene riferimenti a risorse esterne
     * (durante la conversione il server le andrebbe a prendere) o se nessun
     * convertitore è disponibile.
     */
    public function pngFor(string $path): ?string
    {
        if (!$this->available()) {
            return null;
        }

        $svg = @file_get_contents($path);

        if ($svg === false || !self::isSelfContained($svg)) {
            return null;
        }

        $cacheDir = $this->cacheDir ?? WRITEPATH . self::CACHE_DIR;
        $png      = $cacheDir . '/' . md5($svg) . '.png';

        if (is_file($png) && @filesize($png) > 0) {
            return $png;
        }

        $bytes = $this->convert($svg);

        if ($bytes === null || $bytes === '') {
            return null;
        }

        if (!is_dir($cacheDir) && !mkdir($cacheDir, 0775, true) && !is_dir($cacheDir)) {
            return null;
        }

        // Scrittura atomica: due email che partono insieme non devono
        // consegnare un PNG a metà.
        $tmp = $png . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($tmp, $bytes) === false || !@rename($tmp, $png)) {
            @unlink($tmp);

            return null;
        }

        return $png;
    }

    private function convert(string $svg): ?string
    {
        if ($this->converter !== null) {
            return ($this->converter)($svg);
        }

        if (extension_loaded('imagick')) {
            try {
                $image = new \Imagick();
                $image->setBackgroundColor(new \ImagickPixel('transparent'));
                $image->readImageBlob($svg);
                $image->setImageFormat('png32');
                $image->thumbnailImage(0, self::HEIGHT);

                return $image->getImageBlob();
            } catch (\Throwable) {
                // Delegato SVG assente: si prova con rsvg-convert.
            }
        }

        return $this->rsvgConvert($svg);
    }

    private function rsvgConvert(string $svg): ?string
    {
        $rsvg = self::rsvg();

        if ($rsvg === null || !function_exists('proc_open')) {
            return null;
        }

        $pipes   = [];
        $process = @proc_open(
            [$rsvg, '--height=' . self::HEIGHT, '--format=png'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        if (!is_resource($process)) {
            return null;
        }

        fwrite($pipes[0], $svg);
        fclose($pipes[0]);
        $png = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return $code === 0 && is_string($png) && $png !== '' ? $png : null;
    }

    /**
     * Un disegno che si regge da solo: i riferimenti interni (`#gradiente`) e
     * le immagini incorporate (`data:`) vanno bene, un indirizzo no. Senza
     * questo controllo Imagick, durante la conversione, leggerebbe dal server
     * o dalla rete ciò che l'SVG gli dice di leggere.
     */
    private static function isSelfContained(string $svg): bool
    {
        return preg_match(
            '/\b(?:xlink:)?href\s*=\s*["\'](?!#|data:)[^"\']*["\']/i',
            $svg
        ) !== 1;
    }

    private static ?string $rsvgPath = null;

    private static bool $rsvgSearched = false;

    private static function rsvg(): ?string
    {
        if (self::$rsvgSearched) {
            return self::$rsvgPath;
        }

        self::$rsvgSearched = true;

        $dirs = array_filter(explode(PATH_SEPARATOR, (string) getenv('PATH')));
        $dirs = array_unique(array_merge($dirs, ['/usr/bin', '/usr/local/bin', '/opt/homebrew/bin']));

        foreach ($dirs as $dir) {
            $candidate = rtrim($dir, '/') . '/rsvg-convert';

            if (is_file($candidate) && is_executable($candidate)) {
                return self::$rsvgPath = $candidate;
            }
        }

        return null;
    }
}
