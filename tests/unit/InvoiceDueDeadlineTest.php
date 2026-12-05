<?php

use App\Models\InvoiceModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il giorno limite del filtro «scadenze entro N giorni».
 *
 * È il solo pezzo del filtro con una regola da sbagliare: oggi più N giorni,
 * con oggi stesso compreso e senza estremo iniziale — quello che è più vecchio
 * è già in ritardo e resta dentro. La data si calcola in PHP perché Postgre e
 * MariaDB scrivono l'aritmetica dei giorni in due modi diversi.
 *
 * Le prove guardano il settimo e il trentesimo giorno, il cambio di mese e di
 * anno, e le finestre che il menu non offre.
 *
 * @internal
 */
final class InvoiceDueDeadlineTest extends CIUnitTestCase
{
    public function testTheDeadlineIsTodayPlusTheDays(): void
    {
        $this->assertSame('2099-03-17', InvoiceModel::scadenzaEntro('7', '2099-03-10'));
        $this->assertSame(
            '2099-04-09',
            InvoiceModel::scadenzaEntro('30', '2099-03-10'),
            'Trenta giorni sono un giorno limite, non una seconda settimana'
        );
    }

    public function testTheDeadlineCrossesMonthAndYear(): void
    {
        $this->assertSame('2100-01-04', InvoiceModel::scadenzaEntro('7', '2099-12-28'));
        $this->assertSame(
            '2100-03-02',
            InvoiceModel::scadenzaEntro('30', '2100-01-31'),
            'Gennaio più trenta giorni finisce a marzo, non a febbraio'
        );
    }

    public function testOnlyTheAdmittedWindowsExist(): void
    {
        $this->assertNull(InvoiceModel::scadenzaEntro('', '2099-03-10'));
        $this->assertNull(InvoiceModel::scadenzaEntro('14', '2099-03-10'), 'Una finestra non prevista dal menu non è un filtro');
        $this->assertNull(InvoiceModel::scadenzaEntro('all', '2099-03-10'));
    }

    public function testAnUnreadableDayIsNotADeadline(): void
    {
        $this->assertNull(InvoiceModel::scadenzaEntro('7', 'non-una-data'));
    }
}
