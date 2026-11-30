<?php

use App\Libraries\FatturaPreview;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * I messaggi di validazione non devono tornare in inglese e l'anteprima XML
 * non deve chiedere file che non esistono.
 *
 * @internal
 */
final class ValidationItalianaTest extends CIUnitTestCase
{
    public function testOgniMessaggioDelFrameworkHaLaVersioneItaliana(): void
    {
        $en = require SYSTEMPATH . 'Language/en/Validation.php';
        $it = require APPPATH . 'Language/it/Validation.php';

        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($it))));
    }

    public function testAnteprimaMinisterialeSenzaImmagineMancante(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<p:FatturaElettronica xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" versione="FPR12">'
            . '<FatturaElettronicaHeader/><FatturaElettronicaBody/></p:FatturaElettronica>';

        $result = (new FatturaPreview())->render($xml, 'ade');

        $this->assertTrue($result['ok'], $result['error'] ?? '');
        $this->assertStringNotContainsString('logo_sdi_trasparente', (string) ($result['html'] ?? ''));
    }
}
