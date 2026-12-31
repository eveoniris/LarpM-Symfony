<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\InterJeu;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\User;
use App\Enum\InterJeuParticipantStatut;
use App\Enum\LogActionType;
use App\Enum\PersonnageRoleType;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Voie inter-jeu de la création de personnage, pour un joueur sans aucune participation, avec ou sans groupe :
 * autorisation à usage unique accordée par le staff, état civil complet, inter-jeu à venir.
 * La limite de personnages vivants reste celle de la création ordinaire.
 */
final readonly class CreationInterJeuService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CreationPersonnageService $creationPersonnage,
        private PersonnageService $personnageService,
    ) {
    }

    /** Renvoie le motif du refus, ou null si l'autorisation est accordée. */
    public function accorder(User $joueur, User $auteur): ?string
    {
        if ($joueur->hasParticipation()) {
            return 'Ce joueur a déjà une participation à un GN : la voie inter-jeu ne lui est pas ouverte.';
        }
        if (!$joueur->isEtatCivilComplet()) {
            return 'L\'état civil de ce joueur doit être complet avant de lui accorder une autorisation.';
        }
        if ($joueur->hasAutorisationInterJeu()) {
            return 'Ce joueur dispose déjà d\'une autorisation non utilisée.';
        }

        $joueur->accorderAutorisationInterJeu($auteur);
        $this->tracer($auteur, $joueur, 'accordee');
        $this->entityManager->flush();

        return null;
    }

    /** Renvoie false s'il n'y avait aucune autorisation à retirer. */
    public function retirer(User $joueur, User $auteur): bool
    {
        if (!$joueur->hasAutorisationInterJeu()) {
            return false;
        }

        $joueur->retirerAutorisationInterJeu();
        $this->tracer($auteur, $joueur, 'retiree');
        $this->entityManager->flush();

        return true;
    }

    /** Renvoie le motif qui interdit la création, ou null si elle est permise. */
    public function refusCreation(User $joueur, InterJeu $interJeu): ?string
    {
        if (!$joueur->hasAutorisationInterJeu()) {
            return 'Vous n\'avez pas d\'autorisation de créer un personnage en inter-jeu.';
        }
        if ($joueur->hasParticipation()) {
            return 'Vous avez déjà une participation à un GN : la voie inter-jeu ne vous est pas ouverte.';
        }
        if (!$joueur->isEtatCivilComplet()) {
            return 'Votre état civil doit être complet avant de créer un personnage.';
        }
        if ($interJeu->getDateReel() <= new DateTime('today')) {
            return 'Cet inter-jeu a déjà eu lieu : choisissez un inter-jeu à venir.';
        }
        if (!$this->personnageService->canCreatePersonnage($joueur)) {
            return 'Vous avez atteint la limite de personnages vivants.';
        }

        return null;
    }

    /**
     * Crée le personnage, l'inscrit en attente sur l'inter-jeu et consomme l'autorisation.
     * En cas d'erreur, rien n'est enregistré et l'autorisation est conservée.
     */
    public function creer(Personnage $personnage, User $joueur, InterJeu $interJeu, ?int $anneeNaissance = null): ?string
    {
        $refus = $this->refusCreation($joueur, $interJeu);
        if (null !== $refus) {
            return $refus;
        }

        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            if (!$this->consommer($joueur)) {
                $connexion->rollBack();

                return 'Votre autorisation a déjà été utilisée ou retirée.';
            }

            $erreur = $this->creationPersonnage->initialiser($personnage, $joueur, null, PersonnageRoleType::PRINCIPAL, $anneeNaissance, $this->creationPersonnage->gnDeReference());
            if (null !== $erreur) {
                $connexion->rollBack();

                return $erreur;
            }

            // La clé de l'inscription à l'inter-jeu exige l'identifiant du personnage
            $this->entityManager->flush();
            $interJeu->addPersonnage($personnage, InterJeuParticipantStatut::EN_ATTENTE);
            $joueur->retirerAutorisationInterJeu();
            $this->tracer($joueur, $joueur, 'utilisee', [
                'inter_jeu_id' => $interJeu->getId(),
                'personnage_id' => $personnage->getId(),
            ]);
            $this->entityManager->flush();
            $connexion->commit();
        } catch (\Throwable $exception) {
            $connexion->rollBack();

            throw $exception;
        }

        return null;
    }

    /**
     * Consomme l'autorisation en base : la ligne reste verrouillée jusqu'à la fin de la transaction,
     * une seconde soumission simultanée ne trouve plus rien à consommer.
     */
    private function consommer(User $joueur): bool
    {
        return 1 === $this->entityManager
            ->createQuery('UPDATE App\Entity\User u SET u.autorisationInterJeuAt = NULL, u.autorisationInterJeuPar = NULL' . ' WHERE u.id = :id AND u.autorisationInterJeuAt IS NOT NULL')
            ->setParameter('id', $joueur->getId())
            ->execute();
    }

    /** @param array<string, int|null> $donnees */
    private function tracer(User $auteur, User $joueur, string $action, array $donnees = []): void
    {
        $log = new LogAction();
        $log->setDate(new DateTime());
        $log->setType(LogActionType::ENTITY_UPDATE);
        $log->setUser($auteur);
        $log->setData(['user_id' => $joueur->getId(), 'autorisation_interjeu' => $action] + $donnees);
        $this->entityManager->persist($log);
    }
}
