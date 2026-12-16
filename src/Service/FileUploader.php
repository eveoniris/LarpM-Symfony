<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\DocumentType;
use App\Enum\FolderType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

final class FileUploader
{
    private string $fileName;
    private string $storedFileName;
    private string $filePath;
    private string $projectDirectory;
    private string $extension;
    private SluggerInterface $slugger;

    public function __construct(
        string $projectDirectory,
        SluggerInterface $slugger,
        private LoggerInterface $logger,
        // Copie de chaque fichier déposé vers le site V1 (chemin absolu). Vide : pas de copie (dev, tests).
        #[Autowire(env: 'V1_COPY_DIR')]
        private string $v1CopyDirectory = '',
    ) {
        $this->storedFileName = '';
        $this->filePath = '';
        $this->fileName = '';
        $this->extension = '';
        $this->projectDirectory = $projectDirectory;
        $this->slugger = $slugger;
        $this->logger = $this->logger;
    }

    public function getExtension(): string
    {
        return $this->extension;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getStoredFileWithPath(): string
    {
        return $this->getFilePath() . '/' . $this->getStoredFileName();
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function getStoredFileName(): string
    {
        return $this->storedFileName;
    }

    /**
     * @param int|null $filenameMaxLength without 28 chars reserved for uid and extension
     *
     * @return $this
     */
    public function upload(
        UploadedFile $file,
        FolderType $folderType,
        DocumentType $docType,
        ?string $filename = null,
        ?int $filenameMaxLength = null,
        bool $useUniqueId = true,
    ): self {
        $this->extension = $file->guessExtension();

        $filenameMaxLength ??= mb_strlen($this->getOriginalFilename($file));

        $uid = $useUniqueId ? str_replace('.', '-', '-' . uniqid('', true)) : '';
        $filename ??= mb_substr($this->getOriginalFilename($file), 0, $filenameMaxLength) . $uid;

        $this->storedFileName = \sprintf('%s.%s', $filename, $this->extension);

        $this->filePath = $this->getDirectory($folderType, $docType);

        try {
            $file->move($this->filePath, $this->storedFileName);

            $this->copyToV1($folderType, $docType);
        } catch (FileException $e) {
            $this->logger->error($e);
        }

        return $this;
    }

    /**
     * Copie le fichier déposé dans le dossier du site V1, sans écraser un fichier existant.
     * Un échec est journalisé sans empêcher le dépôt, déjà fait.
     */
    private function copyToV1(FolderType $folderType, DocumentType $docType): void
    {
        if ('' === $this->v1CopyDirectory) {
            return;
        }

        $target = rtrim($this->v1CopyDirectory, '/') . '/' . $folderType->value . $docType->value . '/' . $this->storedFileName;
        if (file_exists($target)) {
            return;
        }

        try {
            (new Filesystem())->copy($this->getStoredFileWithPath(), $target);
        } catch (IOException $e) {
            // Une copie partielle ferait ignorer les dépôts suivants du même nom (file_exists).
            @unlink($target);
            $this->logger->error('Copie V1 impossible : ' . $e->getMessage());
        }
    }

    public function getOriginalFilename(UploadedFile $file, bool $unSafe = false): string
    {
        $originalFilename = pathinfo($file->getClientOriginalName(), \PATHINFO_FILENAME);

        if ($unSafe) {
            return $originalFilename;
        }

        $this->fileName = (string) $this->slugger->slug($originalFilename);

        return $this->fileName;
    }

    public function getDirectory(?FolderType $folderType, ?DocumentType $docType = null): string
    {
        return $this->getProjectDirectory() . ($folderType->value ?? '') . ($docType->value ?? '');
    }

    public function getProjectDirectory(): string
    {
        return $this->projectDirectory;
    }
}
