<?php

use App\Services\AttachmentStore;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Un allegato è il file più la sua riga: o ci sono entrambi, o l'utente sa
 * che non è stato caricato.
 *
 * @internal
 */
final class AttachmentStoreTest extends CIUnitTestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir() . '/allegato_' . bin2hex(random_bytes(4)) . '.pdf';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    public function testFileERigaScrittiNessunErrore(): void
    {
        $errore = AttachmentStore::save(
            fn (): bool => file_put_contents($this->path, 'x') !== false,
            static fn (): int => 7,
            $this->path
        );

        $this->assertNull($errore);
        $this->assertFileExists($this->path);
    }

    public function testFileNonSpostatoNessunaRiga(): void
    {
        $registrato = false;

        $errore = AttachmentStore::save(
            static fn (): bool => throw new RuntimeException('disco pieno'),
            static function () use (&$registrato): int {
                $registrato = true;

                return 7;
            },
            $this->path
        );

        $this->assertNotNull($errore);
        $this->assertFalse($registrato, 'La riga è stata scritta per un file che non c\'è');
    }

    public function testRigaRifiutataToglieIlFile(): void
    {
        $errore = AttachmentStore::save(
            fn (): bool => file_put_contents($this->path, 'x') !== false,
            static fn (): int => 0,
            $this->path
        );

        $this->assertNotNull($errore);
        $this->assertFileDoesNotExist($this->path);
    }
}
