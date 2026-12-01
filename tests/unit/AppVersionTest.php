<?php

use App\Libraries\AppVersion;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * La versione nel piede della sidebar viene dal CHANGELOG: se la forma delle
 * intestazioni cambiasse sparirebbe in silenzio.
 *
 * @internal
 */
final class AppVersionTest extends CIUnitTestCase
{
    public function testSaltaLaSezioneNonPubblicataEPrendeLaPiuRecente(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'changelog');
        file_put_contents($path, "# Registro\n\n## [Non pubblicata]\n\n- voce\n\n"
            . "## [v0.20.1] — 2026-12-02\n\n## [v0.20.0] — 2026-12-01\n");

        $this->assertSame('v0.20.1', AppVersion::fromChangelog($path));

        unlink($path);
    }

    public function testSenzaFileNonMostraNulla(): void
    {
        $this->assertNull(AppVersion::fromChangelog(sys_get_temp_dir() . '/changelog-che-non-esiste.md'));
    }

    public function testIlChangelogDelProgettoDichiaraUnaVersione(): void
    {
        $this->assertNotNull(AppVersion::fromChangelog());
    }
}
