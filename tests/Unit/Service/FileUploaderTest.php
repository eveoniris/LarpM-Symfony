<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\DocumentType;
use App\Enum\FolderType;
use App\Service\FileUploader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Copie V1 des fichiers déposés : chemin absolu V1_COPY_DIR, vide = pas de copie,
 * un échec de copie est journalisé sans faire échouer le dépôt.
 */
#[Group('unit')]
final class FileUploaderTest extends TestCase
{
    private string $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/fileuploader-' . uniqid('', true);
        mkdir($this->racine . '/projet', 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->racine);
    }

    public function testSansDossierV1AucuneCopie(): void
    {
        $uploader = $this->uploader('');
        $uploader->upload($this->fichier(), FolderType::Private, DocumentType::Doc, 'essai', useUniqueId: false);

        self::assertFileExists($this->racine . '/projet/private/doc/essai.txt');
        self::assertDirectoryDoesNotExist($this->racine . '/v1');
    }

    public function testCopieVersLeDossierV1(): void
    {
        $uploader = $this->uploader($this->racine . '/v1/');
        $uploader->upload($this->fichier(), FolderType::Private, DocumentType::Doc, 'essai', useUniqueId: false);

        self::assertFileExists($this->racine . '/projet/private/doc/essai.txt');
        self::assertFileExists($this->racine . '/v1/private/doc/essai.txt');
    }

    public function testFichierV1ExistantNonEcrase(): void
    {
        mkdir($this->racine . '/v1/private/doc', 0o777, true);
        file_put_contents($this->racine . '/v1/private/doc/essai.txt', 'ancien');

        $uploader = $this->uploader($this->racine . '/v1');
        $uploader->upload($this->fichier(), FolderType::Private, DocumentType::Doc, 'essai', useUniqueId: false);

        self::assertSame('ancien', file_get_contents($this->racine . '/v1/private/doc/essai.txt'));
    }

    public function testEchecDeCopieJournaliseSansBloquerLeDepot(): void
    {
        // Un fichier à la place du dossier V1 : la copie ne peut pas créer ses dossiers.
        file_put_contents($this->racine . '/v1', 'pas un dossier');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringStartsWith('Copie V1 impossible'));

        $uploader = $this->uploader($this->racine . '/v1', $logger);
        $uploader->upload($this->fichier(), FolderType::Private, DocumentType::Doc, 'essai', useUniqueId: false);

        self::assertFileExists($this->racine . '/projet/private/doc/essai.txt');
    }

    private function uploader(string $dossierV1, ?LoggerInterface $logger = null): FileUploader
    {
        return new FileUploader($this->racine . '/projet/', new AsciiSlugger(), $logger ?? $this->createStub(LoggerInterface::class), $dossierV1);
    }

    private function fichier(): UploadedFile
    {
        $source = $this->racine . '/source-' . uniqid() . '.txt';
        file_put_contents($source, 'contenu');

        return new UploadedFile($source, 'essai.txt', 'text/plain', null, true);
    }
}
