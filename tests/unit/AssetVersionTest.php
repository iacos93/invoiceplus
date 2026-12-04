<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * La versione di un asset segue il contenuto, non la data di modifica.
 *
 * Con filemtime un deploy cambiava il ?v= di tutti gli asset — `git` riscrive
 * le date di ogni file scaricato — e i browser riscaricavano anche i file
 * rimasti identici: con custom.min.css sono circa trecento chilobyte a ogni
 * rilascio, per ogni utente. Con l'impronta del contenuto l'indirizzo cambia
 * solo quando cambiano i byte, che è anche ciò che la cache immutabile di un
 * anno promette.
 *
 * @internal
 */
final class AssetVersionTest extends CIUnitTestCase
{
    private string $nome;

    protected function setUp(): void
    {
        parent::setUp();

        // Un file vero sotto writable/, non un asset del repository: un test
        // che scrive in public/assets lascerebbe un file da ripulire se
        // fallisce, e AssetFreshnessTest lo vedrebbe.
        $this->nome = 'tmp_asset_version_' . bin2hex(random_bytes(4)) . '.css';
        file_put_contents(WRITEPATH . $this->nome, 'a{}');
    }

    protected function tearDown(): void
    {
        @unlink(WRITEPATH . $this->nome);

        parent::tearDown();
    }

    /** Il percorso relativo visto da public/ (FCPATH), come lo passano le viste. */
    private function relativo(): string
    {
        return '../writable/' . $this->nome;
    }

    public function testLaVersioneELImprontaDelContenuto(): void
    {
        $attesa = '?v=' . substr((string) md5_file(WRITEPATH . $this->nome), 0, 8);

        $this->assertSame($attesa, asset_version($this->relativo()));
        $this->assertMatchesRegularExpression('/^\?v=[0-9a-f]{8}$/', asset_version($this->relativo()));
    }

    public function testUnaNuovaDataNonCambiaLaVersione(): void
    {
        // È il caso del deploy: le date cambiano tutte, i byte no.
        $prima = asset_version($this->relativo());

        touch(WRITEPATH . $this->nome, time() + 3600);
        clearstatcache(true, WRITEPATH . $this->nome);

        $this->assertSame(
            $prima,
            asset_version($this->relativo()),
            'La versione segue la data di modifica: un asset intatto cambierebbe indirizzo a ogni rilascio'
        );
    }

    public function testContenutoDiversoCambiaLaVersione(): void
    {
        $prima = asset_version($this->relativo());

        file_put_contents(WRITEPATH . $this->nome, 'b{}');

        $this->assertNotSame(
            $prima,
            asset_version($this->relativo()),
            'Cambiando il file l\'indirizzo resta lo stesso: il browser servirebbe la copia vecchia'
        );
    }

    public function testUnFileAssenteNonHaVersione(): void
    {
        $this->assertSame('', asset_version('../writable/manca_' . $this->nome));
    }
}
