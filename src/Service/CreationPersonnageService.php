<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Age;
use App\Entity\ExperienceGain;
use App\Entity\Gn;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageChronologie;
use App\Entity\User;
use App\Enum\LangueSourceType;
use App\Enum\PersonnageRoleType;
use App\Repository\AgeRepository;
use App\Repository\GnRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création d'un personnage par un joueur ou l'équipe : une seule décision par cas (refus) et les mêmes règles d'initialisation.
 *
 * - Voie GN : depuis une participation (groupe et billet), principal, relève ou substitution.
 * - Voie hors GN : état civil et au moins une participation dans un groupe principal (passée ou à venir).
 * - Le staff n'est pas soumis à la limite de personnages vivants.
 * - XP : XP de création du GN (celui de la participation, sinon le dernier GN actif) + bonus de la tranche d'âge,
 *   sans malus lié à l'âge du joueur.
 * - Âge réel : année de naissance choisie dans la tranche, sinon tirée au début de la tranche ; un âge déjà fixé
 *   (enfant héritier) n'est jamais écrasé.
 *
 * L'enfant héritier a sa propre création (HeritierService) : il n'a pas de joueur et naît à 0 an.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
// @mago-expect lint:too-many-methods
final readonly class CreationPersonnageService
{
    public const string LIBELLE_NAISSANCE = 'Naissance';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PersonnageService $personnageService,
    ) {
    }

    /** GN de référence de la création : celui de la participation, sinon le dernier GN actif. */
    public function gnDeReference(?Participant $participant = null): ?Gn
    {
        if ($participant instanceof Participant) {
            return $participant->getGn();
        }

        /** @var GnRepository $gnRepository */
        $gnRepository = $this->entityManager->getRepository(Gn::class);

        return $gnRepository->findNext();
    }

    /**
     * Années de naissance possibles dans une tranche d'âge, au calendrier du jeu.
     * La tranche s'arrête la veille de la tranche mortelle suivante (10 ans sans suivante).
     *
     * @return array{min: int, max: int}|null null sans année de jeu
     */
    public function bornesAnneeNaissance(Age $age, ?Gn $gn): ?array
    {
        $anneeJeu = $gn?->getDateJeu();
        if (null === $anneeJeu) {
            return null;
        }

        [$ageMin, $ageMax] = $this->bornesAge($age);

        return ['min' => $anneeJeu - $ageMax, 'max' => $anneeJeu - $ageMin];
    }

    /** Texte d'aide du champ « année de naissance » : les années possibles par tranche proposée à la création. */
    public function aideAnneeNaissance(?Gn $gn): ?string
    {
        $anneeJeu = $gn?->getDateJeu();
        if (!$gn instanceof Gn || null === $anneeJeu) {
            return null;
        }

        /** @var AgeRepository $ageRepository */
        $ageRepository = $this->entityManager->getRepository(Age::class);
        $ages = $ageRepository->findAllOnCreation();
        usort($ages, static fn (Age $a, Age $b): int => $a->getMinimumValue() <=> $b->getMinimumValue());

        $plages = [];
        foreach ($ages as $age) {
            $bornes = $this->bornesAnneeNaissance($age, $gn);
            if (null !== $bornes) {
                $plages[] = \sprintf('%s : de %d à %d', $age->getLabel(), $bornes['min'], $bornes['max']);
            }
        }

        return \sprintf('Facultatif, au calendrier du jeu (%s se joue en %d). Laissez vide pour une année au début de la tranche choisie. %s.', $gn->getLabel(), $anneeJeu, implode(' ; ', $plages));
    }

    /**
     * Motif de refus de la création depuis une participation, ou null si elle est possible.
     * Le verrou du groupe et le choix de la relève restent vérifiés par le contrôleur (redirections propres).
     */
    public function refusParticipation(Participant $participant, PersonnageRoleType $role): ?RefusCreationPersonnage
    {
        return match (true) {
            null === $participant->getGroupeGn() => RefusCreationPersonnage::alerte('Vous devez rejoindre un groupe sur ce GN avant de pouvoir créer votre personnage.'),
            null === $participant->getBillet() => RefusCreationPersonnage::alerte('Vous devez avoir un billet pour ce GN avant de pouvoir créer votre personnage.'),
            PersonnageRoleType::PRINCIPAL === $role && null !== $participant->getPersonnage() => RefusCreationPersonnage::redirection('Désolé, vous disposez déjà d\'un personnage.'),
            PersonnageRoleType::SUBSTITUTION === $role && !$participant->getGn()->isSubstitutionActive() => RefusCreationPersonnage::redirection(
                'Cet opus ne propose pas de personnage de substitution.',
            ),
            !$this->personnageService->canCreatePersonnage($participant->getUser()) => RefusCreationPersonnage::alerte($this->motifLimite()),
            default => null,
        };
    }

    /** Motif de refus de la création hors GN pour ce joueur, ou null si elle est possible (le staff n'est pas limité). */
    public function refusHorsGn(User $joueur): ?string
    {
        if ($this->personnageService->isStaff()) {
            return null;
        }

        $participationAvecGroupe = $joueur
            ->getParticipants()
            ->exists(static fn (int|string $cle, Participant $participant): bool => null !== $participant->getGroupeGn());

        return match (true) {
            null === $joueur->getEtatCivil() => 'Pour créer un personnage, renseignez d\'abord votre état civil.',
            !$participationAvecGroupe => 'Pour créer un personnage hors d\'un GN, il faut avoir participé (ou être inscrit) à un GN dans un groupe.'
                . ' Pour un premier personnage, inscrivez-vous à un GN : il faut être dans un groupe et avoir un billet.',
            !$this->personnageService->canCreatePersonnage($joueur) => $this->motifLimite(),
            default => null,
        };
    }

    /**
     * Initialise un personnage saisi : XP de création et bonus de tranche, âge réel et chronologie, compétences de classe,
     * langues, personnage principal du joueur. Le rôle sur la participation reste posé par l'appelant.
     *
     * L'appelant enregistre (flush) si aucune erreur n'est renvoyée. Les compétences de classe sont enregistrées
     * au fil de l'eau par CompetenceService : en cas d'échec elles sont annulées et le personnage est détaché,
     * pour ne laisser aucun personnage incomplet en base.
     *
     * @return string|null erreur à afficher, null si le personnage est prêt
     */
    // @mago-expect lint:excessive-parameter-list
    public function initialiser(
        Personnage $personnage,
        ?User $joueur = null,
        ?Participant $participant = null,
        PersonnageRoleType $role = PersonnageRoleType::PRINCIPAL,
        ?int $anneeNaissance = null,
        ?Gn $gn = null,
    ): ?string {
        $gn ??= $this->gnDeReference($participant);
        $ageFixe = null !== $personnage->getAgeReel();

        if (null !== $anneeNaissance && !$ageFixe) {
            $bornes = $this->bornesAnneeNaissance($personnage->getAge(), $gn);
            if (null === $bornes) {
                return 'Le GN n\'a pas d\'année de jeu : l\'année de naissance ne peut pas être choisie.';
            }
            if ($anneeNaissance < $bornes['min'] || $anneeNaissance > $bornes['max']) {
                return \sprintf('L\'année de naissance doit être comprise entre %d et %d pour la tranche « %s ».', $bornes['min'], $bornes['max'], $personnage->getAge()->getLabel());
            }
        }

        $joueur ??= $participant?->getUser();
        if (null === $personnage->getUser() && $joueur instanceof User) {
            $personnage->setUser($joueur);
        }

        if (!$personnage->isBracelet()) {
            $personnage->setBracelet(false);
        }

        // Compétences de classe gratuites : seule étape qui peut échouer, avant toute autre modification
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            $competenceHandler = $this->personnageService->addClasseCompetencesFamilyCreation($personnage);
        } catch (\Throwable $erreur) {
            $connexion->rollBack();

            throw $erreur;
        }
        if ($competenceHandler?->hasErrors()) {
            $connexion->rollBack();
            $this->entityManager->detach($personnage);

            return $competenceHandler->getErrorsAsString();
        }
        $connexion->commit();

        $xpCreation = $gn?->getXpCreation() ?? 0;
        $personnage->setXp($xpCreation);
        if ($xpCreation) {
            $this->historiserXp($personnage, $xpCreation, XpReportCalculateur::LIBELLE_CREATION);
        }

        // Bonus de la tranche d'âge du personnage (jamais de malus lié à l'âge du joueur)
        $bonus = $personnage->getAge()->getBonus();
        if ($bonus) {
            $personnage->addXp($bonus);
            $this->historiserXp($personnage, $bonus, XpReportCalculateur::LIBELLE_BONUS_AGE);
        }

        $anneeJeu = $gn?->getDateJeu();
        if (!$ageFixe) {
            [$ageMin, $ageMax] = $this->bornesAge($personnage->getAge());
            $ageReel =
                null !== $anneeNaissance && null !== $anneeJeu
                    ? $anneeJeu - $anneeNaissance
                    : min($ageMax, $ageMin + random_int(min: 0, max: 4));
            $personnage->setAgeReel($ageReel);

            if (null !== $anneeJeu) {
                $this->ajouterChronologie($personnage, $anneeJeu - $ageReel, self::LIBELLE_NAISSANCE);
            }
        }

        // Seul le principal joue d'emblée le GN de sa participation
        if ($participant instanceof Participant && PersonnageRoleType::PRINCIPAL === $role && null !== $anneeJeu) {
            $this->ajouterChronologie($personnage, $anneeJeu, 'Participation ' . $participant->getGn()->getLabel());
        }

        $this->ajouterLangues($personnage, $participant);

        if ($joueur instanceof User && !$joueur->getPersonnage()) {
            $joueur->setPersonnage($personnage);
            $this->entityManager->persist($joueur);
        }

        $this->entityManager->persist($personnage);

        return null;
    }

    /** @return array{int, int} âge minimum et maximum d'une tranche */
    private function bornesAge(Age $age): array
    {
        $suivante = $this->entityManager
            ->getRepository(Age::class)
            ->createQueryBuilder('a')
            ->select('MIN(a.minimumValue)')
            ->andWhere('a.minimumValue > :minimum')
            ->andWhere('a.immortel = false')
            ->setParameter('minimum', $age->getMinimumValue())
            ->getQuery()
            ->getSingleScalarResult();

        $ageMin = $age->getMinimumValue();

        return [$ageMin, null === $suivante ? $ageMin + 9 : (int) $suivante - 1];
    }

    private function ajouterLangues(Personnage $personnage, ?Participant $participant): void
    {
        $langue = $personnage->getOrigine()?->getLangue();
        if ($langue) {
            $this->persisterSiNonNull($personnage->addLangueSource($langue, LangueSourceType::ORIGINE));
        }

        foreach ($personnage->getOrigine()?->getLangues() ?? [] as $langue) {
            if ($personnage->isKnownLanguage($langue)) {
                continue;
            }
            $this->persisterSiNonNull($personnage->addLangueSource($langue, LangueSourceType::ORIGINE_SECONDAIRE));
        }

        $groupe = $participant?->getGroupeGn()?->getGroupe();
        if (null !== $groupe) {
            $this->persisterSiNonNull($personnage->addLangueGroupe($groupe));
        }
    }

    private function persisterSiNonNull(?object $entite): void
    {
        if (null !== $entite) {
            $this->entityManager->persist($entite);
        }
    }

    private function historiserXp(Personnage $personnage, int $xp, string $explication): void
    {
        $this->entityManager->persist(
            (new ExperienceGain())
                ->setExplanation($explication)
                ->setOperationDate(new DateTime('NOW'))
                ->setPersonnage($personnage)
                ->setXpGain($xp),
        );
    }

    private function ajouterChronologie(Personnage $personnage, int $annee, string $evenement): void
    {
        $this->entityManager->persist(
            (new PersonnageChronologie())
                ->setAnnee($annee)
                ->setEvenement($evenement)
                ->setPersonnage($personnage),
        );
    }

    private function motifLimite(): string
    {
        return \sprintf('Vous avez déjà %d personnages vivants, le maximum autorisé.', PersonnageService::MAX_PER_USER);
    }
}
