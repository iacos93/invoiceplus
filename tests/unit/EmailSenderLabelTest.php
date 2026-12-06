<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Etichetta del selettore «Casella email di sistema».
 *
 * Nome e indirizzo del mittente sono dati inseriti dall'utente: la tendina li
 * stampa con esc(), quindi la stringa deve contenere le parentesi angolari
 * vere. Con `&lt;`/`&gt;` già scritti nel testo, esc() codifica l'entities e il
 * browser mostra i caratteri `&lt;` e `&gt;` invece delle parentesi.
 *
 * @internal
 */
final class EmailSenderLabelTest extends CIUnitTestCase
{
    public function testIlSelettoreMostraLeParentesiNonLeEntita(): void
    {
        // I parametri dei partial con $this->include() arrivano come options
        // di render(), non come dati della view: la regressione deve usare
        // lo stesso canale della pagina vera.
        $html = (string) view('email_senders/_system_sender_option', [], [
            'sender' => [
                'sender_id'        => 7,
                'sender_name'      => 'Mittente <Prova>',
                'sender_email'     => 'noreply@example.test',
                'sender_smtp_host' => 'smtp.example.test',
            ],
            'selected' => 7,
        ]);

        // Il browser legge il testo dopo aver decodificato le entità una volta:
        // è quello che si vede nella tendina, non il sorgente della pagina.
        $etichetta = html_entity_decode(trim(strip_tags($html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertSame('Mittente <Prova> <noreply@example.test> — smtp.example.test', $etichetta);
        $this->assertStringNotContainsString('&lt;', $etichetta, 'Nel testo dell\'opzione compaiono entità invece delle parentesi');
        $this->assertStringNotContainsString('&gt;', $etichetta, 'Nel testo dell\'opzione compaiono entità invece delle parentesi');
        $this->assertStringContainsString('value="7"', $html, 'Manca il valore dell\'opzione');
        $this->assertStringContainsString('selected', $html, 'La casella scelta non risulta selezionata');
    }
}
