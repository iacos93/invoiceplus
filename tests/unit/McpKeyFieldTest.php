<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Il campo della chiave MCP: niente segreto nell'HTML, e un testo onesto.
 *
 * Il ciphertext non deve mai finire nella pagina (attributo value, data-*,
 * JSON di esempio): chiunque apra il sorgente o un backup della pagina avrebbe
 * il segreto. Il campo parte quindi sempre vuoto e si riempie solo per ajax —
 * con la chiave appena generata (mcp/ajax/get_key) o con quella configurata,
 * che arriva quando si preme Copia (mcp/ajax/reveal_key).
 *
 * Lo stato lo calcola il parziale, non glielo passa la pagina: quando arrivava
 * da fuori, il campo diceva «nessuna chiave configurata» mentre il badge in
 * cima diceva attivo.
 *
 * @internal
 */
final class McpKeyFieldTest extends CIUnitTestCase
{
    private const CIPHERTEXT = 'enc2:QUESTO-E-IL-CIFRATO-DA-NON-MOSTRARE';

    public function testIlCiphertextNonFinisceNellHtml(): void
    {
        helper('ip_helpers');

        $html = view('mcp/_key_field');

        $this->assertStringNotContainsString('enc2:', $html);
        $this->assertStringNotContainsString(self::CIPHERTEXT, $html);
    }

    public function testIlCampoParteSempreVuoto(): void
    {
        helper('ip_helpers');

        $html = view('mcp/_key_field');

        $this->assertMatchesRegularExpression('/id="mcp_key"[^>]*value=""/s', $html);
    }

    public function testIlPulsanteCopiaEDisegnatoAccantoAlCampo(): void
    {
        helper('ip_helpers');

        $html = view('mcp/_key_field');

        $this->assertStringContainsString('id="btn_copy_mcp_key"', $html);
        $this->assertStringContainsString('id="btn_generate_mcp_key"', $html);
    }

    /**
     * La chiave in .env (mcp.key) è quella che il server /mcp confronta: con il
     * database vuoto l'integrazione è comunque attiva, e il campo non deve dire
     * il contrario.
     */
    public function testLaChiaveInEnvContaComeConfigurata(): void
    {
        helper('ip_helpers');

        $_ENV['mcp.key'] = 'CHIAVE-DA-ENV';

        try {
            $html = html_entity_decode(view('mcp/_key_field'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } finally {
            unset($_ENV['mcp.key']);
        }

        $this->assertStringContainsString('premi Copia per mostrarla e copiarla', $html);
        $this->assertStringNotContainsString('Nessuna chiave configurata', $html);
    }

    /**
     * Con mcp.key in .env il server confronta sempre quel valore: «Genera»
     * scriverebbe una chiave nuova nel database che nessuno userebbe.
     */
    public function testConChiaveInEnvGeneraDisabilitatoECambiaIlTestoDiAiuto(): void
    {
        helper('ip_helpers');

        $html = $this->conChiaveEnv('CHIAVE-DA-ENV', static fn (): string => view('mcp/_key_field'));
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertSame(1, preg_match('/id="btn_generate_mcp_key"[^>]*disabled/s', $html));
        $this->assertStringContainsString('definita in .env (mcp.key)', $html);
        $this->assertStringNotContainsString('Rigenerarla invalida subito', $html);
    }

    public function testSenzaChiaveInEnvGeneraRestaAbilitato(): void
    {
        helper('ip_helpers');

        $html = $this->conChiaveEnv(null, static fn (): string => view('mcp/_key_field'));

        $this->assertSame(0, preg_match('/id="btn_generate_mcp_key"[^>]*disabled/s', $html));
        $this->assertStringContainsString(
            'Rigenerarla invalida subito',
            html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );
    }

    public function testIlTestoDelCampoDistingueChiavePresenteEAssente(): void
    {
        helper('ip_helpers');

        // Con una chiave si copia quella che c'è: rigenerarla sconnetterebbe i
        // client già configurati, quindi il campo non manda a rigenerare.
        $this->assertStringContainsString('premi Copia per mostrarla e copiarla', mcp_key_placeholder(true));
        $this->assertStringNotContainsString('rigenerala per vederne una nuova', mcp_key_placeholder(true));

        $this->assertStringContainsString('Nessuna chiave configurata', mcp_key_placeholder(false));
        $this->assertStringNotContainsString('premi Copia', mcp_key_placeholder(false));
    }

    /**
     * env() legge $_ENV, $_SERVER e getenv(): il test ripristina tutti e tre,
     * perché i test girano nello stesso processo e uno stato leftover
     * farebbe passare o fallire il caso sbagliato a seconda dell'ordine.
     *
     * @param callable(): string $callback
     */
    private function conChiaveEnv(?string $key, callable $callback): string
    {
        $vecchioEnv    = $_ENV['mcp.key'] ?? null;
        $vecchioServer = $_SERVER['mcp.key'] ?? null;
        $vecchioGetenv = getenv('mcp.key');

        try {
            if ($key === null) {
                putenv('mcp.key');
                unset($_ENV['mcp.key'], $_SERVER['mcp.key']);
            } else {
                $_ENV['mcp.key'] = $key;
                unset($_SERVER['mcp.key']);
            }

            return $callback();
        } finally {
            putenv('mcp.key');
            unset($_ENV['mcp.key'], $_SERVER['mcp.key']);

            if ($vecchioEnv !== null) {
                $_ENV['mcp.key'] = $vecchioEnv;
            }
            if ($vecchioServer !== null) {
                $_SERVER['mcp.key'] = $vecchioServer;
            }
            if ($vecchioGetenv !== false) {
                putenv('mcp.key=' . $vecchioGetenv);
            }
        }
    }
}
