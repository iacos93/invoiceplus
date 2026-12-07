<?php

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Le liste del portale clienti diventano schede su telefono, e lì la data e
 * il saldo si leggono solo grazie all'etichetta presa da data-label: senza,
 * la scheda mostrava una data rossa senza dire che era la scadenza e due
 * importi uguali senza dire che il secondo era il saldo. Le liste dell'area
 * riservata le avevano già; queste no.
 *
 * @internal
 */
final class GuestListLabelsTest extends CIUnitTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function viste(): iterable
    {
        yield 'fatture' => ['guest/invoices_index.php'];
        yield 'preventivi' => ['guest/quotes_index.php'];
        yield 'pagamenti' => ['guest/payments_index.php'];
    }

    #[DataProvider('viste')]
    public function testCelleConEtichettaSuTelefono(string $vista): void
    {
        $sorgente = (string) file_get_contents(APPPATH . 'Views/' . $vista);

        preg_match_all('/<td\b[^>]*data-cell="(due|balance)"[^>]*>/', $sorgente, $celle);

        $this->assertNotEmpty($celle[0], $vista . ': nessuna cella di scadenza o saldo trovata.');

        foreach ($celle[0] as $tag) {
            $this->assertStringContainsString('data-label=', $tag, $vista . ': cella senza etichetta per la scheda su telefono: ' . $tag);
        }
    }
}
