<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Gn;
use App\Entity\LogAction;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnagesReligions;
use App\Entity\ReligionLevel;
use App\Entity\User;
use App\Enum\LogActionType;
use App\Repository\LogActionRepository;
use App\Repository\ReligionLevelRepository;
use DateTime;
use DateTimeInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

/**
 * Règle REL-03 : entre deux GN, un personnage vivant peut changer d'un seul palier (en plus ou en moins) le niveau
 * d'une seule de ses religions, une seule fois.
 *
 * La fenêtre « entre deux GN » s'ouvre au début du dernier GN joué par le personnage (participation avec billet,
 * GN commencé) et se rouvre au début du GN suivant. Sans GN joué, la fenêtre court depuis toujours : une seule
 * modification tant que le personnage n'a pas joué. La trace est le LogAction MODIFY_RELIGION_LEVEL.
 */
final readonly class PersonnageReligionNiveauService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogActionRepository $logActionRepository,
        private ReligionLevelRepository $religionLevelRepository,
        private PersonnageService $personnageService,
    ) {
    }

    /** Début du dernier GN joué (commencé, avec billet), null si le personnage n'a jamais joué. */
    public function getDebutDernierGnJoue(Personnage $personnage, ?DateTimeInterface $maintenant = null): ?DateTimeInterface
    {
        $maintenant ??= new DateTime();
        $debut = null;

        /** @var Participant $participant */
        foreach ($personnage->getParticipants() as $participant) {
            if (null === $participant->getBillet()) {
                continue;
            }
            $dateDebut = $participant->getGn()->getDateDebut();
            if (null === $dateDebut || $dateDebut > $maintenant) {
                continue;
            }
            if (null === $debut || $dateDebut > $debut) {
                $debut = $dateDebut;
            }
        }

        return $debut;
    }

    /** La modification de cette période a-t-elle déjà été faite ? */
    public function aDejaModifie(Personnage $personnage, ?DateTimeInterface $maintenant = null): bool
    {
        return $this->logActionRepository->hasModificationNiveauReligion(
            (int) $personnage->getId(),
            $this->getDebutDernierGnJoue($personnage, $maintenant),
        );
    }

    /**
     * Raison du refus (en français) ou null si le palier demandé est autorisé.
     *
     * @param int $sens +1 pour monter d'un palier, -1 pour descendre
     */
    public function refus(Personnage $personnage, PersonnagesReligions $lien, int $sens, ?DateTimeInterface $maintenant = null): ?string
    {
        if (!\in_array($sens, [1, -1], true)) {
            return 'Sens de modification invalide.';
        }
        if (!$personnage->getVivant()) {
            return 'Un personnage mort ne peut pas modifier sa religion.';
        }
        if ($lien->getPersonnage()->getId() !== $personnage->getId()) {
            return 'Cette religion n\'appartient pas à ce personnage.';
        }
        if ($this->aDejaModifie($personnage, $maintenant)) {
            return 'Vous avez déjà modifié un niveau de religion depuis le début de votre dernier GN. Une nouvelle modification sera possible au début du prochain GN que vous jouerez.';
        }
        if ($lien->isVerrouille()) {
            return 'Cette religion est verrouillée : contactez votre orga.';
        }
        if ($lien->getReligion()?->isSans()) {
            return 'Être sans religion ne permet pas d\'être plus que pratiquant.';
        }

        $actuel = $lien->getReligionLevel()->getIndex();
        $cible = $actuel + $sens;
        if (null === $this->religionLevelRepository->findOneBy(['index' => $cible])) {
            return 1 === $sens ? 'Cette religion est déjà au niveau maximum.' : 'Cette religion est déjà au niveau minimum.';
        }

        if (1 === $sens) {
            return $this->refusMontee($personnage, $lien, $cible);
        }

        return $this->refusDescente($personnage, $lien, $actuel);
    }

    private function refusMontee(Personnage $personnage, PersonnagesReligions $lien, int $cible): ?string
    {
        // Un Fanatique n'a qu'une seule religion : on ne supprime jamais d'autres religions par cette voie.
        if (3 === $cible && $personnage->getPersonnagesReligions()->count() > 1) {
            return 'Devenir Fanatique fait perdre toutes les autres religions : cette modification n\'est pas possible ici, contactez votre orga.';
        }
        // Une seule religion au niveau Fervent.
        if (2 === $cible) {
            foreach ($personnage->getPersonnagesReligions() as $autre) {
                if ($autre->getId() !== $lien->getId() && 2 === $autre->getReligionLevel()->getIndex()) {
                    return 'Vous êtes déjà Fervent d\'une autre religion.';
                }
            }
        }

        return null;
    }

    private function refusDescente(Personnage $personnage, PersonnagesReligions $lien, int $actuel): ?string
    {
        // Un prêtre doit garder une religion Fervent ou Fanatique pour recevoir ses prières.
        if ($actuel >= 2 && $personnage->isPriest()) {
            foreach ($personnage->getPersonnagesReligions() as $autre) {
                if ($autre->getId() !== $lien->getId() && $autre->getReligionLevel()->getIndex() >= 2) {
                    return null;
                }
            }
            if ($actuel - 1 < 2) {
                return 'Un prêtre doit garder une religion au niveau Fervent ou Fanatique pour recevoir ses prières.';
            }
        }

        return null;
    }

    /**
     * Applique le changement d'un palier et le journalise. Le refus doit avoir été vérifié avant.
     *
     * @param int $sens +1 pour monter d'un palier, -1 pour descendre
     */
    public function appliquer(Personnage $personnage, PersonnagesReligions $lien, int $sens, ?User $auteur, ?DateTimeInterface $maintenant = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($personnage, $lien, $sens, $auteur, $maintenant): void {
            // Verrou sur le personnage : deux requêtes simultanées se suivent, la seconde voit le log de la première.
            $this->entityManager->lock($personnage, LockMode::PESSIMISTIC_WRITE);

            $raison = $this->refus($personnage, $lien, $sens, $maintenant);
            if (null !== $raison) {
                throw new InvalidArgumentException($raison);
            }

            $ancien = $lien->getReligionLevel();
            /** @var ReligionLevel $nouveau */
            $nouveau = $this->religionLevelRepository->findOneBy(['index' => $ancien->getIndex() + $sens]);
            $gn = $this->getDernierGnJoue($personnage, $this->getDebutDernierGnJoue($personnage, $maintenant));

            $lien->setReligionLevel($nouveau);

            $log = new LogAction();
            $log->setDate(DateTime::createFromInterface($maintenant ?? new DateTime()));
            $log->setUser($auteur);
            $log->setType(LogActionType::MODIFY_RELIGION_LEVEL);
            $log->setData([
                'data' => [
                    'personnage_id' => $personnage->getId(),
                    'religion_id' => $lien->getReligion()?->getId(),
                    'ancien_niveau' => $ancien->getIndex(),
                    'nouveau_niveau' => $nouveau->getIndex(),
                    'gn_id' => $gn?->getId(),
                ],
                'class' => $lien::class,
            ]);
            $this->entityManager->persist($log);
            $this->entityManager->flush();
        });

        // Monter au niveau Fervent ou Fanatique donne les prières manquantes d'un prêtre.
        if (1 === $sens && $lien->getReligionLevel()->getIndex() >= 2) {
            $this->personnageService->giveMissingPretrisePreieres($personnage);
            $this->entityManager->flush();
        }
    }

    private function getDernierGnJoue(Personnage $personnage, ?DateTimeInterface $debut): ?Gn
    {
        if (null === $debut) {
            return null;
        }
        foreach ($personnage->getParticipants() as $participant) {
            if (null !== $participant->getBillet() && $participant->getGn()->getDateDebut() == $debut) {
                return $participant->getGn();
            }
        }

        return null;
    }
}
