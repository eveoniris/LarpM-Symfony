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
 * Dépôt de fichier : rangé sous le dossier du projet, aucune copie ailleurs (l'ancienne copie V1 est retirée).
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

    public function testFichierRangeDansLeProjetSansCopieAilleurs(): void
    {
        $source = $this->racine . '/source.txt';
        file_put_contents($source, 'contenu');
        $fichier = new UploadedFile($source, 'essai.txt', 'text/plain', null, true);

        $uploader = new FileUploader($this->racine . '/projet/', new AsciiSlugger(), $this->createStub(LoggerInterface::class));
        $uploader->upload($fichier, FolderType::Private, DocumentType::Doc, 'essai', useUniqueId: false);

        self::assertFileExists($this->racine . '/projet/private/doc/essai.txt');
        self::assertSame($this->racine . '/projet/private/doc/essai.txt', $uploader->getStoredFileWithPath());
        self::assertSame(['projet'], array_values(array_diff(scandir($this->racine) ?: [], ['.', '..'])));
    }
}
