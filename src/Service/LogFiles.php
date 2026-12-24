<?php

declare(strict_types=1);

namespace App\Service;

use SplFileObject;

/**
 * Fichiers d'un même journal : ceux datés par la rotation (nom-AAAA-MM-JJ.log) et le nom sans date.
 */
final readonly class LogFiles
{
    private const int CHUNK_SIZE = 8192;

    public function __construct(
        private string $logFile,
    ) {
    }

    /**
     * Fichiers lisibles, du plus récent au plus ancien.
     *
     * @return list<string>
     */
    public function lisibles(): array
    {
        $dated = glob(preg_replace('/\.log$/', replacement: '', subject: $this->logFile) . '-????-??-??.log');
        $dated = false === $dated ? [] : $dated;
        rsort($dated);

        return array_values(array_filter([...$dated, $this->logFile], static fn (string $file): bool => is_file($file) && is_readable($file)));
    }

    /**
     * Lignes de tous les fichiers, de la plus récente à la plus ancienne.
     *
     * @return \Generator<int, string>
     */
    public function lignesInversees(): \Generator
    {
        foreach ($this->lisibles() as $file) {
            // pas de yield from : les clés se répètent d'un fichier à l'autre
            foreach ($this->lireALEnvers($file) as $line) {
                yield $line;
            }
        }
    }

    /**
     * Génère les lignes d'un fichier de la dernière à la première, en lisant par blocs depuis la fin.
     *
     * @return \Generator<int, string>
     */
    private function lireALEnvers(string $path): \Generator
    {
        $file = new SplFileObject($path, 'rb');
        $position = (int) $file->getSize();
        $buffer = '';

        while ($position > 0) {
            $read = min(self::CHUNK_SIZE, $position);
            $position -= $read;
            $file->fseek($position);
            $buffer = (string) $file->fread($read) . $buffer;

            $parts = explode("\n", $buffer);
            // le premier morceau peut être incomplet : on le garde pour le bloc suivant
            $buffer = (string) array_shift($parts);

            for ($i = \count($parts) - 1; $i >= 0; --$i) {
                yield $parts[$i];
            }
        }

        if ('' !== $buffer) {
            yield $buffer;
        }
    }
}
