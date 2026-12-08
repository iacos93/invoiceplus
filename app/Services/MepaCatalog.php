<?php

namespace App\Services;

use App\Models\FamilyModel;
use App\Models\SettingModel;
use Config\MepaCategories;

/**
 * Elenco delle categorie MePA tenuto aggiornato da solo.
 *
 * Consip non pubblica l'elenco in un formato leggibile da un programma: i
 * PDF dei bandi cambiano nome e impaginazione. La pagina di riferimento
 * (SOURCE_URL) li raccoglie in liste per bando; il cron la legge una volta a
 * settimana, confronta con l'elenco in uso e, se è cambiato, lo sostituisce.
 *
 * Una famiglia che porta il nome di una categoria sparita viene rinominata
 * solo quando la nuova voce è inconfondibile (stessa sostanza, una sola
 * candidata): i prodotti restano agganciati alla famiglia. Le altre restano
 * com'erano e la pagina Categorie MePA le segnala. Una pagina che non si
 * legge o che sembra monca non tocca nulla: meglio un elenco vecchio di un
 * elenco vuoto.
 */
class MepaCatalog
{
    public const SOURCE_URL = 'https://www.abilitazionealmepa.it/info/come-abilitarsi-al-mepa/le-categorie-mepa-alle-quali-iscriversi/';

    public const KEY_CATALOG = 'mepa_catalog';
    public const KEY_CHECKED = 'mepa_catalog_checked';
    public const KEY_CHANGES = 'mepa_catalog_changes';
    public const KEY_ERROR   = 'mepa_catalog_error';

    /** Sotto questa soglia la pagina letta è considerata monca. */
    private const MIN_ENTRIES = 150;

    private const RENAME_SIMILARITY = 80.0;

    /**
     * Le liste del Mercato Elettronico (non quelle dello SDA, che seguono).
     *
     * @return array<string, list<string>>|null
     */
    public static function parse(string $html): ?array
    {
        $start = stripos($html, 'categorie del Mercato Elettronico');
        if ($start === false) {
            return null;
        }
        $end     = stripos($html, 'categorie del Sistema Dinamico', $start);
        $section = substr($html, $start, $end === false ? null : $end - $start);

        preg_match_all('#<summary[^>]*>(.*?)</summary>\s*<ul[^>]*>(.*?)</ul>#si', $section, $groups, PREG_SET_ORDER);

        $out   = [];
        $total = 0;
        foreach ($groups as $group) {
            $bando = self::plain(preg_replace('#<span[^>]*>.*?</span>#si', '', $group[1]) ?? '');
            preg_match_all('#<li[^>]*>(.*?)</li>#si', $group[2], $items);
            $voci = array_values(array_unique(array_filter(array_map(static fn(string $li): string => self::plain($li), $items[1]))));

            if ($bando !== '' && $voci !== []) {
                $out[$bando] = $voci;
                $total += count($voci);
            }
        }

        return $total >= self::MIN_ENTRIES ? $out : null;
    }

    /**
     * @param array<string, list<string>> $old
     * @param array<string, list<string>> $new
     *
     * @return array{added: list<string>, removed: list<string>}
     */
    public static function diff(array $old, array $new): array
    {
        $flat = static fn(array $c): array => array_values(array_unique(array_merge([], ...array_values($c))));
        $a    = $flat($old);
        $b    = $flat($new);

        return [
            'added'   => array_values(array_diff($b, $a)),
            'removed' => array_values(array_diff($a, $b)),
        ];
    }

    /**
     * Rinomine sicure: ogni voce sparita con una sola nuova voce abbastanza
     * simile, e quella nuova voce reclamata da una sola sparita.
     *
     * @param list<string> $removed
     * @param list<string> $added
     *
     * @return array<string, string> vecchio => nuovo
     */
    public static function renames(array $removed, array $added): array
    {
        $best = [];
        foreach ($removed as $old) {
            $candidates = [];
            foreach ($added as $new) {
                similar_text(mb_strtolower($old), mb_strtolower($new), $pct);
                if ($pct >= self::RENAME_SIMILARITY) {
                    $candidates[] = $new;
                }
            }
            if (count($candidates) === 1) {
                $best[$old] = $candidates[0];
            }
        }

        $claimed = array_count_values($best);

        return array_filter($best, static fn(string $new): bool => $claimed[$new] === 1);
    }

    /** @return array<string, list<string>> */
    public function current(): array
    {
        $stored = json_decode((string) (new SettingModel())->setting(self::KEY_CATALOG, ''), true);

        return is_array($stored) && $stored !== [] ? $stored : MepaCategories::BANDI;
    }

    /**
     * Legge la fonte (o l'HTML dato, nei test) e aggiorna elenco e famiglie.
     *
     * @return array{ok: bool, error?: string, added: list<string>, removed: list<string>, renamed: array<string, string>}
     */
    public function check(?string $html = null): array
    {
        $settings = new SettingModel();
        $empty    = ['added' => [], 'removed' => [], 'renamed' => []];

        try {
            $html ??= $this->fetch();
        } catch (\Throwable $e) {
            return $this->failed($settings, 'fonte non raggiungibile: ' . $e->getMessage()) + $empty;
        }

        $catalog = self::parse($html);
        if ($catalog === null) {
            return $this->failed($settings, 'pagina della fonte cambiata o incompleta: elenco non aggiornato') + $empty;
        }

        $diff    = self::diff($this->current(), $catalog);
        $renamed = [];

        if ($diff['added'] !== [] || $diff['removed'] !== []) {
            $renamed = $this->renameFamilies(self::renames($diff['removed'], $diff['added']));
            $settings->setSettings([
                self::KEY_CATALOG => json_encode($catalog, JSON_UNESCAPED_UNICODE),
                self::KEY_CHANGES => json_encode(['date' => date('Y-m-d')] + $diff + ['renamed' => $renamed], JSON_UNESCAPED_UNICODE),
            ]);
        }

        $settings->setSettings([self::KEY_CHECKED => date('Y-m-d H:i'), self::KEY_ERROR => '']);

        return ['ok' => true] + $diff + ['renamed' => $renamed];
    }

    /**
     * @param array<string, string> $renames
     *
     * @return array<string, string> quelle davvero applicate
     */
    private function renameFamilies(array $renames): array
    {
        $families = new FamilyModel();
        $done     = [];

        foreach ($renames as $old => $new) {
            $row = $families->where('family_name', $old)->first();
            if ($row && !$families->nameExists($new)
                && $families->update((int) $row['family_id'], ['family_name' => $new])) {
                $done[$old] = $new;
            }
        }

        return $done;
    }

    /** @return array{ok: false, error: string} */
    private function failed(SettingModel $settings, string $error): array
    {
        log_message('warning', 'Categorie MePA: ' . $error);
        $settings->setSettings([self::KEY_CHECKED => date('Y-m-d H:i'), self::KEY_ERROR => $error]);

        return ['ok' => false, 'error' => $error];
    }

    private function fetch(): string
    {
        $response = service('curlrequest', ['timeout' => 20, 'http_errors' => false])
            ->get(self::SOURCE_URL, ['headers' => ['User-Agent' => 'InvoicePlus (controllo categorie MePA)']]);

        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('risposta HTTP ' . $response->getStatusCode());
        }

        return (string) $response->getBody();
    }

    private static function plain(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
