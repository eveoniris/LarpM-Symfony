<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bonus;
use App\Entity\Espece;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Bonus d'espèce : copiés en personnage_bonus (source ESPECE) pour chaque membre.
 *
 * La propagation à tous les membres d'une espèce est dans EspeceBonusPropagation.
 */
class EspeceBonusService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * À l'attribution d'une espèce à un personnage : copie ses bonus actifs (sans doublon).
     */
    public function applyEspeceBonuses(Personnage $personnage, Espece $espece): void
    {
        foreach ($espece->getEspeceBonus() as $especeBonus) {
            if (!$especeBonus->isValid() || $this->possedeDeja($personnage, $espece, $especeBonus->getBonus())) {
                continue;
            }

            $this->entityManager->persist(self::nouvelleLigne($personnage, $espece, $especeBonus->getBonus()));
        }
    }

    public function removeEspeceBonuses(Personnage $personnage, Espece $espece): void
    {
        foreach ($personnage->getPersonnageBonus() as $personnageBonus) {
            if ($personnageBonus->getEspece() === $espece) {
                $this->entityManager->remove($personnageBonus);
            }
        }
    }

    public static function nouvelleLigne(Personnage $personnage, Espece $espece, ?Bonus $bonus): PersonnageBonus
    {
        return (new PersonnageBonus())
            ->setPersonnage($personnage)
            ->setBonus($bonus)
            ->setEspece($espece)
            ->setSource(PersonnageBonusSource::ESPECE)
            ->setStatus(Status::ACTIVE)
            ->setCreationDate(new DateTime());
    }

    private function possedeDeja(Personnage $personnage, Espece $espece, ?Bonus $bonus): bool
    {
        foreach ($personnage->getPersonnageBonus() as $personnageBonus) {
            if ($personnageBonus->getEspece() === $espece && $personnageBonus->getBonus() === $bonus) {
                return true;
            }
        }

        return false;
    }
}
