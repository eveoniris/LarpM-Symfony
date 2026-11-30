<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Gn;
use App\Repository\GnRepository;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * GN visé par une commande : celui de l'argument « gn », sinon le GN par défaut de la commande.
 * Un id inconnu est une erreur : on ne se rabat jamais sur un autre GN.
 */
trait GnArgumentTrait
{
    /** @param callable(GnRepository): ?Gn $parDefaut */
    private function resoudreGn(InputInterface $input, SymfonyStyle $io, GnRepository $gnRepository, callable $parDefaut): ?Gn
    {
        $gnId = $this->texteArgument($input, 'gn');
        if ('' === $gnId) {
            $gn = $parDefaut($gnRepository);
            if (!$gn instanceof Gn) {
                $io->error('Aucun GN par défaut trouvé : préciser l\'id du GN.');
            }

            return $gn;
        }

        $gn = ctype_digit($gnId) ? $gnRepository->find((int) $gnId) : null;
        if (!$gn instanceof Gn) {
            $io->error(\sprintf('GN %s introuvable.', $gnId));

            return null;
        }

        return $gn;
    }

    /** Entier positif lu dans un argument (les arguments arrivent en texte), null si la valeur est invalide. */
    private function entierPositif(InputInterface $input, string $argument): ?int
    {
        $valeur = $this->texteArgument($input, $argument);

        return ctype_digit($valeur) && (int) $valeur > 0 ? (int) $valeur : null;
    }

    private function texteArgument(InputInterface $input, string $argument): string
    {
        /** @var scalar|null $valeur */
        $valeur = $input->getArgument($argument);

        return trim((string) $valeur);
    }
}
