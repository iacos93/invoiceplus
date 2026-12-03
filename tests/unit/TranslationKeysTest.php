<?php

declare(strict_types=1);

use App\Services\CalendarService;
use PHPUnit\Framework\TestCase;

/**
 * Le traduzioni devono esistere in tutte le lingue.
 *
 * trans() ha un ripiego scritto nel punto della chiamata, quasi sempre in
 * italiano: una chiave dimenticata non si vede in italiano e in inglese lascia
 * la scritta italiana, senza errori. Ne mancavano quasi cento. Questo test le
 * cerca nel codice; le chiavi composte a runtime (trans($etichetta)) restano
 * fuori, perché non si possono leggere dal sorgente: le fasce delle Scadenze,
 * composte da CalendarService::BUCKETS, le controlla il test dedicato.
 *
 * @internal
 */
final class TranslationKeysTest extends TestCase
{
    private const LINGUE = ['it', 'en'];

    public function testOgniChiaveUsataEsisteInTutteLeLingue(): void
    {
        $usate = $this->chiaviUsate();
        $this->assertGreaterThan(500, count($usate), 'La scansione del codice non trova le chiavi.');

        foreach (self::LINGUE as $lingua) {
            $mancanti = array_diff_key($usate, $this->traduzioni($lingua));

            $this->assertSame([], $mancanti, "Chiavi usate ma assenti in app/Language/{$lingua}/ip_lang.php");
        }
    }

    public function testLeLingueHannoLeStesseChiaviEGliStessiSegnaposto(): void
    {
        $it = $this->traduzioni('it');
        $en = $this->traduzioni('en');

        $this->assertSame([], array_keys(array_diff_key($it, $en)), 'Chiavi solo in italiano');
        $this->assertSame([], array_keys(array_diff_key($en, $it)), 'Chiavi solo in inglese');

        // Un %s perso in una traduzione fa fallire sprintf() solo in quella lingua.
        $segnaposto = static function (string $testo): array {
            preg_match_all('/(?<!%)%(?:\d+\$)?[sd]/', str_replace('%%', '', $testo), $m);
            sort($m[0]);

            return $m[0];
        };

        $diversi = [];

        foreach ($it as $chiave => $testo) {
            if ($segnaposto((string) $testo) !== $segnaposto((string) $en[$chiave])) {
                $diversi[] = $chiave;
            }
        }

        $this->assertSame([], $diversi, 'Segnaposto diversi fra italiano e inglese');
    }

    public function testLeFasceDelleScadenzeHannoLaTraduzione(): void
    {
        // La vista compone la chiave ('schedule_' . $bucketKey), quindi la
        // scansione del codice non la vede: senza queste chiavi la pagina
        // Scadenze in inglese mostrava il ripiego italiano di BUCKETS.
        foreach (self::LINGUE as $lingua) {
            $traduzioni = $this->traduzioni($lingua);

            foreach (array_keys(CalendarService::BUCKETS) as $fascia) {
                $this->assertArrayHasKey(
                    'schedule_' . $fascia,
                    $traduzioni,
                    "Chiave schedule_{$fascia} assente in app/Language/{$lingua}/ip_lang.php"
                );
            }
        }

        $en = $this->traduzioni('en');

        foreach (CalendarService::BUCKETS as $fascia => $meta) {
            $this->assertNotSame(
                $meta['label'],
                $en['schedule_' . $fascia],
                "La traduzione inglese di schedule_{$fascia} è rimasta in italiano"
            );
        }
    }

    /** @return array<string, mixed> */
    private function traduzioni(string $lingua): array
    {
        return require APPPATH . "Language/{$lingua}/ip_lang.php";
    }

    /**
     * Chiavi scritte per esteso in trans('…') e lang('ip_lang.…'), con il
     * primo punto in cui compaiono. Si leggono i token e non il testo, così
     * commenti e metodi omonimi non contano.
     *
     * @return array<string, string>
     */
    private function chiaviUsate(): array
    {
        $chiavi = [];
        $file   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APPPATH, FilesystemIterator::SKIP_DOTS));

        foreach ($file as $percorso) {
            $percorso = (string) $percorso;

            if (! str_ends_with($percorso, '.php') || str_starts_with($percorso, APPPATH . 'Language')) {
                continue;
            }

            $token = array_values(array_filter(
                PhpToken::tokenize((string) file_get_contents($percorso)),
                static fn (PhpToken $t): bool => ! $t->isIgnorable()
            ));

            for ($i = 0, $n = count($token) - 3; $i < $n; $i++) {
                $funzione = ltrim($token[$i]->text, '\\');

                if (($funzione !== 'trans' && $funzione !== 'lang')
                    || $token[$i + 1]->text !== '('
                    || $token[$i + 2]->id !== T_CONSTANT_ENCAPSED_STRING
                    || ! in_array($token[$i + 3]->text, [')', ','], true)
                    || ($i > 0 && in_array($token[$i - 1]->text, ['->', '::', 'function'], true))) {
                    continue;
                }

                $chiave = substr($token[$i + 2]->text, 1, -1);

                if ($funzione === 'lang') {
                    if (! str_starts_with($chiave, 'ip_lang.')) {
                        continue;
                    }

                    $chiave = substr($chiave, 8);
                }

                $chiavi[$chiave] ??= substr($percorso, strlen(APPPATH)) . ':' . $token[$i]->line;
            }
        }

        return $chiavi;
    }
}
