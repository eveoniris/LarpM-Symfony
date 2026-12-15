<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Rgpd;

use App\Enum\PersonnageChoix;
use App\Service\Rgpd\AnonymisationService;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Double de test : l'anonymisation échoue pour un compte donné, pour vérifier qu'une panne
 * sur une demande n'empêche pas le traitement des suivantes.
 */
final class AnonymisationEchouante extends AnonymisationService
{
    public function __construct(
        Connection $connection,
        private readonly int $idCasse,
    ) {
        parent::__construct($connection);
    }

    // @mago-expect lint:excessive-parameter-list
    public function executer(
        int $userId,
        array $blocs,
        array $choixPersonnages = [],
        PersonnageChoix $choixParDefaut = PersonnageChoix::CONSERVER,
        bool $simulation = false,
        ?DateTimeImmutable $now = null,
    ): array {
        if ($userId === $this->idCasse) {
            throw new \RuntimeException('Panne simulée');
        }

        return parent::executer($userId, $blocs, $choixPersonnages, $choixParDefaut, $simulation, $now);
    }
}
