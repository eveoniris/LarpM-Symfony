<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Déploiement en cours : même drapeau et même durée de validité que public/index.php (503).
 */
class ModeMaintenance
{
    private const int DUREE_MAXIMALE = 900;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @phpstan-impure le drapeau change pendant la vie des processus longs */
    public function estActif(): bool
    {
        $drapeau = $this->projectDir . '/var/maintenance.flag';
        // Processus longs : le drapeau apparaît et disparaît pendant leur exécution.
        clearstatcache(true, $drapeau);

        return is_file($drapeau) && (time() - (int) filemtime($drapeau)) < self::DUREE_MAXIMALE;
    }
}
