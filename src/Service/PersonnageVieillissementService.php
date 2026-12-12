<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\PersonnageChronologie;
use App\Entity\User;
use App\Enum\CompetenceFamilyType;
use App\Enum\LevelType;
use App\Enum\LogActionType;
use App\Repository\LogActionRepository;
use App\Repository\PersonnageRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Generator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Vieillissement des personnages entre deux GN et mort de vieillesse.
 */
final class PersonnageVieillissementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly GroupeService $groupeService,
        private readonly Security $security,
        private readonly PersonnageRepository $personnageRepository,
        private readonly LogActionRepository $logActionRepository,
    ) {
    }

    /**
     * @param int $year   nombre d'années prises par tous les personnages
     * @param int $maxAge age maximum de base pour les mortels
     *
     * Add year to personnage age, update age range and then test if personnage die because of old age
     */
    public function vieillirTous(int $year = 5, int $maxAge = 60, bool $force = false): Generator
    {
        $this->logger->info('Starting to update age of all personnage');

        $personnageRepository = $this->personnageRepository;
        $logActionReprository = $this->logActionRepository;
        $lastActionDate = $logActionReprository->getLastAgingActionDate();
        $dateJeu = $this->groupeService->getLastDoneSessionGn()?->getDateJeu() ?? 1000;

        if (!$force && $lastActionDate && $dateJeu === $lastActionDate) {
            $this->logger->warning("L'action de vieillir a déjà été faite. On vérifie les morts, sinon utiliser le paramètre 'force'");
        } else {
            $result = $personnageRepository->vieillirAll($year);

            $log = new LogAction();
            $log->setDate(new DateTime());
            $log->setType(LogActionType::AGING_CHARACTERS);
            $currentUser = $this->security->getUser();
            $log->setUser($currentUser instanceof User ? $currentUser : null);
            $log->setData(['gn_date' => $dateJeu]);
            $this->entityManager->persist($log);
            $this->entityManager->flush();

            $this->logger->info(\sprintf('Age of all personnage updated, %d affected', $result->rowCount()));

            yield $result;
        }

        // Check die on over 60
        $this->logger->info('Check if personnage die from an old age');
        $i = 0;
        // Le refresh ci-dessous écraserait les modifications en attente d'un personnage : on les enregistre d'abord.
        $this->entityManager->flush();
        foreach ($personnageRepository->findAllElder($maxAge) as $personnage) {
            // vieillirAll() passe par du SQL : un personnage déjà chargé garderait son ancien âge sans ce rechargement.
            $this->entityManager->refresh($personnage);
            if ($this->checkDieOfOldAge($personnage, $maxAge)) {
                ++$i;
            }

            yield $personnage;
            unset($personnage);
            gc_collect_cycles();
        }
        $this->logger->info(\sprintf('Done, %d personnages has died', $i));
    }

    /**
     * Le personnage atteint 60 ans (age rang 5 ou 6).
     */
    public function checkDieOfOldAge(Personnage $personnage, int $baseAgeLimit = 60): bool
    {
        // In v1 we test Token; new rules in V2
        if (!$personnage->getVivant()) {
            // Bas heu non ...
            return false;
        }

        $ageLimit = $baseAgeLimit;

        if ($personnage->getAge()->isImmortel()) {
            return false;
        }

        if ($personnage->hasCompetenceLevel(CompetenceFamilyType::SURVIVAL, LevelType::MASTER)) {
            $ageLimit += 10;
        }

        if ($personnage->hasCompetenceLevel(CompetenceFamilyType::SURVIVAL, LevelType::GRAND_MASTER)) {
            $ageLimit += 20;
        }

        // Max use of Fruits And Vegetables is 2 for now
        $nbFruitsAndVegetables = min($personnage->getNbFruitEtLegumesUsed(), 2);
        $ageLimit += max($nbFruitsAndVegetables, 0) * 5;

        // Jetons : malédiction, potion, bénédiction...
        foreach ($personnage->getPersonnageHasTokens() as $jeton) {
            $ageLimit += $jeton->getAnneesEsperance();
        }

        if ($personnage->getAgeReel() < $ageLimit) {
            $this->logger->info(\sprintf(
                'Le personnage %d %s a atteint %d ans pour une espérance de vie de %d ans',
                $personnage->getId(),
                $personnage->getNom(),
                $personnage->getAgeReel(),
                $ageLimit,
            ));

            return false;
        }

        // Still there? Well it's time to die
        $personnage->setVivant(false);

        // let randomize a little
        $randLastAge = $personnage->getAgeReel() - $baseAgeLimit;
        $dateKill = 0;
        if ($randLastAge > 0) {
            $dateKill = random_int(1, 4);
            $personnage->setAgeReel($personnage->getAgeReel() - $dateKill);
        }
        $lastGn = $this->groupeService->getLastDoneSessionGn()?->getDateJeu() ?? 1000;
        $anneeGN = max($personnage->getLastParticipantGn()?->getDateJeu() ?? 0, $lastGn) + $dateKill;
        $this->entityManager->persist($personnage);
        $personnageChronologie = new PersonnageChronologie();
        $personnageChronologie->setAnnee($anneeGN);
        $personnageChronologie->setEvenement('Mort de vieillesse');
        $personnageChronologie->setPersonnage($personnage);
        $this->entityManager->persist($personnageChronologie);
        $this->entityManager->flush();

        return true;
    }
}
