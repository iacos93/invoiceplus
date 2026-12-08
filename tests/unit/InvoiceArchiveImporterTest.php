<?php

use App\Services\InvoiceArchiveImporter;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Quali voci di un archivio sono fatture e quali restano fuori, senza
 * database: nomi come quelli dell'esportazione di Fatture in Cloud.
 *
 * @internal
 */
final class InvoiceArchiveImporterTest extends CIUnitTestCase
{
    public function testLeVociFattura(): void
    {
        $this->assertTrue(InvoiceArchiveImporter::isInvoiceEntry('Export/acquisti elettronici/10_ottobre/IT09876543217_abc.xml.p7m'));
        // Nome lungo troncato dal gestionale: resta un .p7m.
        $this->assertTrue(InvoiceArchiveImporter::isInvoiceEntry('Export/acquisti elettronici/09_settembre/IT09876543217A2026_x.xm.p7m'));
        $this->assertTrue(InvoiceArchiveImporter::isInvoiceEntry('IT01234567897_1.XML'));
        $this->assertFalse(InvoiceArchiveImporter::isInvoiceEntry('Export/fatture/01_gennaio/Fattura_1.pdf'));
        $this->assertFalse(InvoiceArchiveImporter::isInvoiceEntry('Export/lista clienti.xlsx'));
        $this->assertFalse(InvoiceArchiveImporter::isInvoiceEntry('Export/preventivi/allegati/Allegati.zip'));
        $this->assertFalse(InvoiceArchiveImporter::isInvoiceEntry('__MACOSX/Export/._IT01234567897_1.xml'));
        $this->assertFalse(InvoiceArchiveImporter::isInvoiceEntry('Export/._IT01234567897_1.xml'));
    }

    public function testLeFattureMaiTrasmesse(): void
    {
        $this->assertTrue(InvoiceArchiveImporter::isNotSent('Export/fatture elettroniche non inviate/12_dicembre/IT01234567897_1.xml'));
        $this->assertFalse(InvoiceArchiveImporter::isNotSent('Export/fatture elettroniche inviate/12_dicembre/Principale/IT01234567897_1.xml'));
        $this->assertFalse(InvoiceArchiveImporter::isNotSent('Export/note di credito elettroniche inviate/04_aprile/IT01234567897_2.xml'));
        // Il nome del file non conta, solo la cartella.
        $this->assertFalse(InvoiceArchiveImporter::isNotSent('Export/acquisti/non inviata.xml'));
    }

    public function testIMessaggiDiconoCosaNonEEntrato(): void
    {
        $result = [
            'sales'     => ['imported' => 3, 'skipped' => 1, 'created' => 2],
            'purchases' => ['imported' => 5, 'skipped' => 0, 'created' => 0],
            'not_sent'  => ['a.xml', 'b.xml'],
            'ignored'   => 40,
            'failed'    => ['c.xml: XML non leggibile'],
            'rejected'  => [],
            'warnings'  => [],
        ];

        $messages = InvoiceArchiveImporter::messages($result);

        $this->assertSame('Importate 3 fatture emesse (1 già presenti), 2 nuovi clienti e 5 fatture ricevute.', $messages['success']);
        $this->assertSame('1 non leggibili: c.xml: XML non leggibile', $messages['problems']);
        $this->assertStringContainsString('2 fatture mai trasmesse', (string) $messages['warnings']);
    }
}
