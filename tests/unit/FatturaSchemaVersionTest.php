<?php

use App\Libraries\FatturaXml;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Lo schema ufficiale cambia a una data: va scelto quello in vigore.
 *
 * @internal
 */
final class FatturaSchemaVersionTest extends CIUnitTestCase
{
    public function testLaVersioneDipendeDallaData(): void
    {
        $this->assertStringEndsWith('FatturaPA_1.2.3.xsd', FatturaXml::schemaPath('2027-01-10'));
        $this->assertStringEndsWith('FatturaPA_1.2.4.xsd', FatturaXml::schemaPath('2027-01-11'));
        $this->assertFileExists(FatturaXml::schemaPath('2026-12-01'));
        $this->assertFileExists(FatturaXml::schemaPath('2028-01-01'));
    }

    public function testEntrambiGliSchemiSiCaricanoSenzaRete(): void
    {
        $previous = libxml_use_internal_errors(true);
        $loader   = libxml_get_external_entity_loader();

        libxml_set_external_entity_loader(static fn (?string $public, string $system) => str_ends_with($system, 'xmldsig-core-schema.xsd')
            ? dirname(FatturaXml::schemaPath()) . '/xmldsig-core-schema.xsd'
            : (preg_match('#^(https?|ftp)://#i', $system) ? null : $system));

        try {
            foreach (['2026-12-01', '2027-06-01'] as $date) {
                libxml_clear_errors();
                $document = new DOMDocument();
                $document->loadXML('<x/>');
                $document->schemaValidate(FatturaXml::schemaPath($date));
                $messages = implode(' ', array_map(static fn ($e) => $e->message, libxml_get_errors()));

                // L'errore atteso è sul documento di prova, non sullo schema.
                $this->assertStringContainsString("'x'", $messages, $date);
                $this->assertStringNotContainsString('failed to load', $messages, $date);
            }
        } finally {
            libxml_set_external_entity_loader($loader);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
