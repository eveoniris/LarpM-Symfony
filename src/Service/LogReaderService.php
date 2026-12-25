<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lit les dernières entrées des logs de l'environnement courant (texte en dev, JSON en prod).
 * En prod les fichiers sont datés par jour (prod-AAAA-MM-JJ.log) ; le nom sans date reste lu.
 */
class LogReaderService
{
    private readonly LogFiles $files;

    public function __construct(
        #[Autowire('%kernel.logs_dir%/%kernel.environment%.log')]
        private readonly string $logFile,
    ) {
        $this->files = new LogFiles($logFile);
    }

    /**
     * Fichier le plus récent, ou le nom sans date s'il n'y en a aucun.
     */
    public function getFilename(): string
    {
        return $this->files->lisibles()[0] ?? $this->logFile;
    }

    public function exists(): bool
    {
        return [] !== $this->files->lisibles();
    }

    /**
     * Retourne au plus $limit entrées correspondant aux filtres, de la plus récente à la plus ancienne.
     *
     * @param list<string> $levels niveaux acceptés (vide = tous)
     *
     * @return list<array{datetime: string, level: string, channel: string, message: string, url: string, route: string, context: string, raw: string}>
     */
    public function read(int $limit = 200, array $levels = [], string $search = ''): array
    {
        $levels = array_map(strtoupper(...), $levels);
        $search = mb_strtolower($search);
        $entries = [];

        foreach ($this->files->lignesInversees() as $line) {
            if ('' === trim($line)) {
                continue;
            }

            if ('' !== $search && !str_contains(mb_strtolower($line), $search)) {
                continue;
            }

            $entry = LogLineParser::parse($line);
            if ([] !== $levels && !\in_array($entry['level'], $levels, true)) {
                continue;
            }

            $entries[] = $entry;
            if (\count($entries) >= $limit) {
                break;
            }
        }

        return $entries;
    }

    /**
     * Vide tous les fichiers de log de l'environnement.
     */
    public function clear(): void
    {
        foreach ($this->files->lisibles() as $file) {
            file_put_contents($file, '');
        }
    }
}
