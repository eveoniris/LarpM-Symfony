<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Age;
use App\Entity\Personnage;
use App\Entity\PersonnageHasToken;
use App\Entity\Token;
use App\Repository\AgeRepository;
use Doctrine\ORM\EntityManagerInterface;
use SensitiveParameter;

/**
 * Jetons modifiant l'âge réel ou l'espérance de vie d'un personnage (potion, malédiction, bénédiction...).
 * La tranche d'âge se déduit de l'âge réel, sauf pour les tranches immortelles, qui sont conservées.
 */
final readonly class JetonAgeService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AgeRepository $ageRepository,
        private PersonnageVieillissementService $vieillissementService,
    ) {
    }

    /**
     * Pose un jeton ; sans valeur donnée, l'effet par défaut du jeton s'applique.
     *
     * @return bool vrai si le personnage en meurt de vieillesse
     */
    public function poser(
        Personnage $personnage,
        #[SensitiveParameter]
        Token $token,
        ?int $anneesAge = null,
        ?int $anneesEsperance = null,
        ?string $motif = null,
    ): bool {
        $jeton = (new PersonnageHasToken())
            ->setPersonnage($personnage)
            ->setToken($token)
            ->setAnneesAge($this->decalerAge($personnage, $anneesAge ?? $token->getAnneesAge()))
            ->setAnneesEsperance($anneesEsperance ?? $token->getAnneesEsperance())
            ->setMotif($motif);
        $personnage->addPersonnageHasToken($jeton);
        $this->entityManager->persist($jeton);
        $this->entityManager->flush();

        return $this->vieillissementService->checkDieOfOldAge($personnage);
    }

    /** Annule un jeton : l'âge réel retrouve les années données ou prises. Un mort n'est pas ramené à la vie. */
    public function retirer(PersonnageHasToken $jeton): void
    {
        $personnage = $jeton->getPersonnage();
        $this->decalerAge($personnage, -$jeton->getAnneesAge());
        $personnage->removePersonnageHasToken($jeton);
        $this->entityManager->remove($jeton);
        $this->entityManager->flush();
    }

    /** Décale l'âge réel (jamais sous 0 an) et renvoie le décalage réellement appliqué. */
    private function decalerAge(Personnage $personnage, int $annees): int
    {
        if (0 === $annees) {
            return 0;
        }

        $avant = (int) $personnage->getAgeReel();
        $apres = max(0, $avant + $annees);
        $personnage->setAgeReel($apres);

        if (!$personnage->getAge()->isImmortel()) {
            $tranche = $this->ageRepository->findOneByAgeReel($apres);
            // Aucune tranche aussi jeune : on garde la tranche actuelle
            if ($tranche instanceof Age) {
                $personnage->setAge($tranche);
            }
        }

        return $apres - $avant;
    }
}
