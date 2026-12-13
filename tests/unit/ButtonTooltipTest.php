<?php

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * I pulsanti a sola icona (e quelli la cui etichetta non dice destinazione o
 * conseguenza) portano il nome nel title: è il testo del tooltip Bootstrap,
 * acceso da ip-layout.js e ip-pjax.js. Un title nuovo su un pulsante senza
 * marcatore resterebbe il suggerimento nativo del browser — lento, senza
 * tema e invisibile da tastiera — mentre gli altri pulsanti avrebbero
 * quello dell'app. Questo test tiene insieme le due cose: ogni title su un
 * elemento a forma di pulsante deve avere il suo marcatore, data-bs-toggle
 * "tooltip" oppure la classe tip dove data-bs-toggle è già di un altro
 * plugin (confirm, dropdown).
 *
 * Restano fuori di proposito: le voci dei menu a tendina (il testo è già
 * visibile nella voce), i collegamenti di testo e gli span/badge di stato,
 * il cui title è il dato troncato o la spiegazione di uno stato, non il nome
 * di un comando. E il layout di accesso (layout/auth.php e le sue pagine):
 * non carica il bundle Bootstrap, lì il title nativo è l'unico possibile.
 */
final class ButtonTooltipTest extends CIUnitTestCase
{
    /**
     * Classi che rendono un elemento "a forma di pulsante" anche senza .btn:
     * i comandi a icona propri (preferito, finestre della dashboard, copia...).
     */
    private const BUTTON_CLASSES = [
        'btn',
        'ip-fav-toggle',
        'ip-window-btn',
        'ip-doc-icon',
        'ip-xml-switch__btn',
        'ip-item-row__',
        'ip-fisc-code__copy',
        'ip-company-card__',
        'ip-copy-btn',
        'ip-secret-copy',
        'ip-theme-toggle',
        'ip-topbar-link',
        'ip-user-button',
        'ip-icon-menu',
        'ip-more-toggle',
        'ip-recon-delete',
        'tax-extra-remove',
        'ip-passkey-item__delete',
        'ip-expense-stock',
        'ip-quote-invoice-ref',
        'btn-close',
        'ip-badge-tag',
    ];

    /** Pagine nel layout di accesso: niente Bootstrap, solo title nativo. */
    private const NO_BOOTSTRAP = [
        'Views/layout/auth.php',
        'Views/sessions/session_login.php',
    ];

    public function testOgniTitleSuUnPulsanteHaIlTooltip(): void
    {
        $files = array_merge(
            glob(APPPATH . 'Views/**/*.php') ?: [],
            glob(APPPATH . 'Views/*.php') ?: [],
            [APPPATH . 'Helpers/ip_helpers.php']
        );

        $violations = [];
        foreach (array_unique($files) as $file) {
            $relative = str_replace(APPPATH, '', $file);
            if (in_array($relative, self::NO_BOOTSTRAP, true)) {
                continue;
            }
            $source = (string) file_get_contents($file);
            foreach ($this->titlesOnButtons($source) as $offset) {
                if (!$this->hasTooltipMarker($source, $offset)) {
                    $line = substr_count(substr($source, 0, $offset), "\n") + 1;
                    $violations[] = $relative . ':' . $line;
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            'Pulsanti con title ma senza tooltip Bootstrap: ' . implode(', ', $violations)
        );
    }

    public function testLeFrecceDelCalendarioDiconoIlMese(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Views/calendar/index.php');

        $this->assertStringContainsString('data-bs-toggle="tooltip" title="\' . esc($prevMonthLabel', $source);
        $this->assertStringContainsString('data-bs-toggle="tooltip" title="\' . esc($nextMonthLabel', $source);
    }

    public function testPiegaEdEspandiDellaDashboardSeguonoLoStato(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Views/dashboard/index.php');

        // Nome e tooltip si scambiano con lo stato, non restano fermi alla
        // prima dicitura come faceva il vecchio title.
        $this->assertStringContainsString('data-label-hide=', $source);
        $this->assertStringContainsString('data-label-collapse=', $source);
        // Bootstrap 5 non ha setTitle: il testo si aggiorna riscrivendo
        // data-bs-original-title, dove il title viene spostato all'accensione.
        $this->assertStringContainsString('setButtonLabel(foldBtn', $source);
        $this->assertStringContainsString('setButtonLabel(expBtn', $source);
        $this->assertStringContainsString("setAttribute('data-bs-original-title', label)", $source);
    }

    /**
     * Offset di ogni title= che appartiene a un'apertura <button>/<a> a forma
     * di pulsante. La verifica è testuale perché i pulsanti stanno in stringhe
     * PHP concatenate e in <template>: renderizzare ogni pagina per cercarli
     * costerebbe un database per un controllo di forma.
     *
     * @return list<int>
     */
    private function titlesOnButtons(string $source): array
    {
        $offsets = [];
        if (!preg_match_all('/(?<![\w-])title=/', $source, $matches, PREG_OFFSET_CAPTURE)) {
            return $offsets;
        }

        foreach ($matches[0] as [, $offset]) {
            $tagStart = max(
                (int) strrpos(substr($source, 0, $offset), '<button'),
                (int) strrpos(substr($source, 0, $offset), '<a ')
            );
            if ($tagStart === false || $offset - $tagStart > 900) {
                continue;
            }

            $before = substr($source, $tagStart, $offset - $tagStart);
            // Un'altra apertura nel mezzo, o la chiusura dell'elemento
            // precedente, vuol dire che il title non è di questo tag.
            if (str_contains($before, '</button>') || str_contains($before, '</a>')
                || str_contains($before, 'dropdown-item')) {
                continue;
            }

            foreach (self::BUTTON_CLASSES as $class) {
                if (str_contains($before, $class)) {
                    $offsets[] = $offset;
                    break;
                }
            }
        }

        return $offsets;
    }

    /**
     * Il marcatore sta nell'apertura del tag: data-bs-toggle="tooltip" prima o
     * dopo il title, oppure la classe tip quando data-bs-toggle è già preso.
     * La finestra si ferma alla chiusura dell'elemento, così il marcatore del
     * pulsante accanto non copre questo.
     */
    private function hasTooltipMarker(string $source, int $titleOffset): bool
    {
        $tagStart = max(
            (int) strrpos(substr($source, 0, $titleOffset), '<button'),
            (int) strrpos(substr($source, 0, $titleOffset), '<a ')
        );
        $window = substr($source, $tagStart, 1200);

        foreach (['</button>', '</a>'] as $close) {
            $end = strpos($window, $close, $titleOffset - $tagStart);
            if ($end !== false) {
                $window = substr($window, 0, $end);
                break;
            }
        }

        return str_contains($window, 'data-bs-toggle="tooltip"')
            || preg_match('/\btip\b/', $window) === 1;
    }
}
