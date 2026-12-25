<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Competence;
use App\Entity\ExperienceGain;
use App\Entity\Genre;
use App\Entity\Gn;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageSecondaire;
use App\Entity\PersonnagesReligions;
use App\Entity\PersonnageTrigger;
use App\Entity\Territoire;
use App\Enum\CompetenceFamilyType;
use App\Enum\LevelType;
use App\Enum\TriggerType;
use App\Repository\AgeRepository;
use App\Repository\ClasseRepository;
use App\Repository\GnRepository;
use App\Repository\ParticipantRepository;
use App\Repository\PersonnageRepository;
use App\Repository\ReligionLevelRepository;
use App\Repository\RenommeHistoryRepository;
use App\Repository\TerritoireRepository;
use App\Service\Competence\LitteratureService;
use Closure;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Generator;
use Psr\Log\LoggerInterface;

/**
 * Effets appliqués aux personnages au verrouillage d'un GN : renommée de noblesse, bonus de littérature, effets des sanctuaires, personnage et langue par défaut.
 */
final class PersonnageVerrouillageGnService
{
    /** Libellé (insensible à la casse) de la construction qui porte un sanctuaire. */
    public const string CONSTRUCTION_SANCTUAIRE_LABEL = 'sanctuaire';

    /** Rang (colonne `index`) du niveau de religion donné par un sanctuaire : le premier, « Pratiquant ». */
    public const int RELIGION_NIVEAU_SANCTUAIRE_INDEX = 1;

    /** Libellé (insensible à la casse) de la classe donnée aux joueurs sans personnage. */
    public const string CLASSE_PAR_DEFAUT_LABEL = 'soldat';

    /** Libellé de l'âge donné aux personnages créés par défaut. */
    public const string AGE_PAR_DEFAUT_LABEL = 'Jeune';

    /** Libellés des genres tirés au sort pour les personnages créés par défaut. */
    public const string GENRE_MASCULIN_LABEL = 'Masculin';
    public const string GENRE_FEMININ_LABEL = 'Feminin';

    /**
     * Archétype (PersonnageSecondaire) dont les compétences sont données aux personnages créés par défaut : le Guerrier.
     * Aucune colonne stable ne le désigne (il n'a ni code ni libellé propre) : identifiant de référence, à garder
     * synchronisé avec les données de référence.
     */
    public const int PERSONNAGE_SECONDAIRE_COMPETENCES_ID = 1;

    /** Archétype (PersonnageSecondaire) attribué aux participants qui n'en ont pas, même remarque. Facultatif : s'il est absent, il n'est pas attribué, sans erreur. */
    public const int PERSONNAGE_SECONDAIRE_PAR_DEFAUT_ID = 1;

    /** Territoire de repli des personnages par défaut dont le groupe n'a pas de territoire (obligatoire dans ce cas : `Personnage::$territoire` est typée non nullable). */
    public const int TERRITOIRE_REPLI_ID = 1;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly CompetenceService $competenceService,
        private readonly PersonnageService $personnageService,
        private readonly GnRepository $gnRepository,
        private readonly ParticipantRepository $participantRepository,
        private readonly RenommeHistoryRepository $renommeHistoryRepository,
        private readonly ReligionLevelRepository $religionLevelRepository,
        private readonly TerritoireRepository $territoireRepository,
        private readonly ClasseRepository $classeRepository,
        private readonly AgeRepository $ageRepository,
        private readonly PersonnageRepository $personnageRepository,
    ) {
    }

    /** Attribut 2 pts de renommé pour les nobles experts */
    /**
     * @param ?Closure(Personnage, string, string): void $onGain appelée pour chaque gain réellement donné (personnage, compétence, gain)
     */
    public function lockGnGiveNoblityGnRenomme(?Gn $gn = null, int $pts = 2, bool $asGenerator = false, ?Closure $onGain = null): Generator
    {
        $gnRepository = $this->gnRepository;
        /** @var ParticipantRepository $participantRepository */
        $participantRepository = $this->participantRepository;
        /** @var RenommeHistoryRepository $renommeHistoryRepository */
        $renommeHistoryRepository = $this->renommeHistoryRepository;

        $gn ??= $gnRepository->findNext() ?? throw new \LogicException('Aucun GN à venir.');

        $i = 0;
        foreach ($participantRepository->findAllByCompentenceFamilyLevel($gn, CompetenceFamilyType::NOBILITY, LevelType::EXPERT) as $participant) {
            ++$i;
            if (!($personnage = $participant->getPersonnage())) {
                $this->logger->warning(\sprintf('Participant %d do not have a personnage', $participant->getId()));

                continue;
            }

            $explication = \sprintf('LH%d - Expert Noblesse', $gn->getId());

            if (
                $renommeHistory = $renommeHistoryRepository->findOneBy([
                    'personnage' => $personnage->getId(),
                    'explication' => $explication,
                ])
            ) {
                // skip as already done
                continue;
            }

            // it's only persist and do not flush data
            $this->competenceService->setPersonnage($personnage)->addRenomme($pts, $explication);
            $this->logger->info(\sprintf('Add %d points to personnage %d', $pts, $personnage->getId()));
            $this->entityManager->flush();
            $onGain?->__invoke($personnage, 'Noblesse', \sprintf('%d points de renommée', $pts));

            if ($asGenerator) {
                yield $i;
            }

            // Optimize batch
            if (0 === ($i % 50)) {
                // Actually cause a trouble in entity graph
                // $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
    }

    /** Don des effets compétences littérature par GN */
    /**
     * @param ?Closure(Personnage, string, string): void $onGain appelée pour chaque gain réellement donné (personnage, compétence, gain)
     */
    public function lockGnGiveLiteratureGnBonus(?Gn $gn = null, bool $asGenerator = false, ?Closure $onGain = null): Generator
    {
        $gnRepository = $this->gnRepository;
        /** @var ParticipantRepository $participantRepository */
        $participantRepository = $this->participantRepository;

        $gn ??= $gnRepository->findNext() ?? throw new \LogicException('Aucun GN à venir.');

        // Later optimise get ALL with at least one level and then do bonus per level

        // Initie : Vous connaissez un Sort et une Recette Alchimique de niveau Apprenti par GN.
        // Expert : Vous connaissez un Sort et une Recette Alchimique de niveau Initié par GN.
        // Maitre : Vous connaissez un Sort et une Recette Alchimique de niveau Expert par GN.
        // Grand Maître: Vous connaissez un Sort et une Recette Alchimique de niveau Maître par GN.

        // Niveau de la compétence => tags du sort et de la recette donnés par GN
        $i = 0;
        foreach (LitteratureService::CHOICE_TAGS as $levelIndex => [$sortTag, $potionTag]) {
            $level = LevelType::getFromIndex($levelIndex);
            foreach ($participantRepository->findAllByCompentenceFamilyLevel($gn, CompetenceFamilyType::LITERATURE, $level) as $participant) {
                ++$i;
                if (!($personnage = $participant->getPersonnage())) {
                    $this->logger->warning(\sprintf('Participant %d do not have a personnage', $participant->getId()));

                    continue;
                }

                // un trigger donné pour ce GN (actif ou consommé) n'est pas redonné
                $alreadyGiven = static fn (TriggerType $tag): bool => $personnage
                    ->getAllPersonnageTriggers()
                    ->exists(static fn (int $key, PersonnageTrigger $trigger): bool => $trigger->getTag() === $tag && $trigger->getGn()?->getId() === $gn->getId());
                $donnes = [];
                foreach ([$sortTag, $potionTag] as $tag) {
                    if ($alreadyGiven($tag)) {
                        continue;
                    }

                    // le trigger donné à l'achat (consommé ou non) tient lieu de premier GN joué
                    $achat = $personnage
                        ->getAllPersonnageTriggers()
                        ->findFirst(static fn (int $key, PersonnageTrigger $trigger): bool => $trigger->getTag() === $tag && $trigger->isAchatNonRattache());
                    if ($achat instanceof PersonnageTrigger) {
                        $achat->setGn($gn);

                        continue;
                    }

                    $this->personnageService->addPersonnageTrigger($personnage, $tag, false, $gn);
                    $donnes[] = str_replace('permet de choisir ', '', $tag->getDescription());
                }
                $this->entityManager->flush();
                $this->logger->info(\sprintf('Add %s and %s choice to personnage %d', $sortTag->value, $potionTag->value, $personnage->getId()));

                if ([] !== $donnes && null !== $onGain) {
                    $onGain($personnage, 'Littérature', 'la possibilité de choisir ' . implode(' et ', $donnes));
                }

                if ($asGenerator) {
                    yield $i;
                }
            }
        }
        $this->entityManager->flush();
    }

    private function isInsensibleAuxSanctuaires(Personnage $personnage): bool
    {
        foreach ($personnage->getPersonnagesReligions() as $personnageReligion) {
            if ($personnageReligion->getReligion()?->isInsensibleSanctuaire()) {
                return true;
            }
        }

        return false;
    }

    public function lockGnGiveSanctuaireGnEffect(bool $asGenerator = false): Generator
    {
        // All players in groups attached to territories with a sanctuaire get the first level
        // of that sanctuaire's religion (and so do players in culturally adjacent territories).
        // Excluded: dead personnages, those already knowing the religion, fanatiques, and those knowing
        // a religion flagged "insensible aux sanctuaires" (deistes).

        /* old configuration until lh8 $config = [
         * // Zath
         * // aucun
         * // Anu
         * 3 => [
         * 23,
         * 38,
         * 56,
         * 105,
         * ],
         * // Bel
         * 5 => [66],
         * // Bori
         * 6 => [
         * 17,
         * 27,
         * 28,
         * 99,
         * 108,
         * 137,
         * 139,
         * ],
         *
         * // Crom
         * 7 => [
         * 17,
         * 26,
         * 27,
         * 28,
         * ],
         * // Culte ancêtre
         * 8 => [
         * 23,
         * 26,
         * 29,
         * 30,
         * 52,
         * 116,
         * 124,
         * 145,
         * ],
         * // Erlik
         * 10 => [
         * 1,
         * 40,
         * 45,
         * 72,
         * 80,
         * 82,
         * 126,
         * 133,
         * ],
         * // Isthar
         * 12 => [
         * 21,
         * 48,
         * 49,
         * 52,
         * 61,
         * 62,
         * 125,
         * ],
         * // Mitra
         * 14 => [
         * 4,
         * 5,
         * 9,
         * 11,
         * 13,
         * 14,
         * 21,
         * 55,
         * 56,
         * 57,
         * 58,
         * 59,
         * 107,
         * 137,
         * 146,
         * ],
         *
         * // Set
         * 15 => [52, 61, 62],
         *
         * // Yun
         * 19 => [40, 45, 82, 126],
         *
         * // Ymir
         * 18 => [89, 132],
         * // Ereshkigal
         * 28 => [40, 130],
         * ];*/

        $religionLevel = null;

        /** @var Territoire[] $territoires */
        $territoires = $this->territoireRepository
            ->createQueryBuilder('t')
            ->join('t.constructions', 'c')
            ->where('t.sanctuaireReligion IS NOT NULL')
            ->andWhere('LOWER(c.label) = :label')
            ->setParameter('label', self::CONSTRUCTION_SANCTUAIRE_LABEL)
            ->getQuery()
            ->getResult();

        $i = 0;
        foreach ($territoires as $territoire) {
            $religion = $territoire->getSanctuaireReligion();

            if (!$religion) {
                continue;
            }

            // Collect the territory's own groupe + groupes of cultural border territories
            $groupes = [];
            if ($territoire->getGroupe()) {
                $groupes[] = $territoire->getGroupe();
            }
            foreach ($territoire->getFrontaliersCulturels() as $frontalier) {
                if (!$frontalier->getGroupe()) {
                    continue;
                }

                $groupes[] = $frontalier->getGroupe();
            }

            foreach ($groupes as $groupe) {
                $this->logger->info(\sprintf('Adding first level of %s religion to groupe %s (sanctuaire on %s)', $religion->getLabel(), $groupe->getNom(), $territoire->getNom()));

                /** @var Personnage $personnage */
                foreach ($groupe->getPersonnages() as $personnage) {
                    if (!$personnage->getVivant()) {
                        $this->logger->info(\sprintf('Personnage %d is dead, skipped', $personnage->getId()));
                        continue;
                    }
                    if ($this->personnageService->knownReligion($personnage, $religion)) {
                        $this->logger->info(\sprintf('Personnage %d already knows this religion', $personnage->getId()));
                        continue;
                    }
                    if ($this->isInsensibleAuxSanctuaires($personnage)) {
                        $this->logger->info(\sprintf('Personnage %d is not affected by sanctuaires, skipped', $personnage->getId()));
                        continue;
                    }
                    if ($personnage->isFanatique()) {
                        $this->logger->info(\sprintf('Personnage %d is fanatique, skipped', $personnage->getId()));
                        continue;
                    }

                    $religionLevel ??= $this->religionLevelRepository->findOneBy(['index' => self::RELIGION_NIVEAU_SANCTUAIRE_INDEX]) ?? throw new \LogicException(\sprintf(
                        'Niveau de religion de rang %d introuvable : impossible de donner les effets de sanctuaire.',
                        self::RELIGION_NIVEAU_SANCTUAIRE_INDEX,
                    ));

                    $personnageReligion = new PersonnagesReligions();
                    $personnageReligion->setPersonnage($personnage);
                    $personnageReligion->setReligion($religion);
                    $personnageReligion->setReligionLevel($religionLevel);
                    $this->entityManager->persist($personnageReligion);
                    $this->entityManager->flush();

                    ++$i;
                    if ($asGenerator) {
                        yield ++$i;
                    }
                }
            }
        }
    }

    public function lockGnSetDefaultCharacter(?Gn $gn = null): void
    {
        $gn ??= $this->gnRepository->findNext() ?? throw new \LogicException('Aucun GN à venir.');

        $participants = $this->participantRepository->findAllWithoutPersonnage($gn);
        if ([] === $participants) {
            return;
        }

        // Données de référence résolues seulement s'il y a quelque chose à créer, avec une erreur claire si elles manquent
        $personnageSecondaire = $this->entityManager->getRepository(PersonnageSecondaire::class)->find(self::PERSONNAGE_SECONDAIRE_COMPETENCES_ID) ?? throw $this->referenceIntrouvable(\sprintf(
            'archétype (PersonnageSecondaire) n°%d',
            self::PERSONNAGE_SECONDAIRE_COMPETENCES_ID,
        ));
        // On force les joueurs sans personnage à être Soldat
        $classe = $this->classeRepository->findOneByLabel(self::CLASSE_PAR_DEFAUT_LABEL) ?? throw $this->referenceIntrouvable(\sprintf('classe « %s »', self::CLASSE_PAR_DEFAUT_LABEL));
        $age = $this->ageRepository->findOneBy(['label' => self::AGE_PAR_DEFAUT_LABEL]) ?? throw $this->referenceIntrouvable(\sprintf('âge « %s »', self::AGE_PAR_DEFAUT_LABEL));
        $genreRepository = $this->entityManager->getRepository(Genre::class);
        $genreM = $genreRepository->findOneBy(['label' => self::GENRE_MASCULIN_LABEL]) ?? throw $this->referenceIntrouvable(\sprintf('genre « %s »', self::GENRE_MASCULIN_LABEL));
        $genreF = $genreRepository->findOneBy(['label' => self::GENRE_FEMININ_LABEL]) ?? throw $this->referenceIntrouvable(\sprintf('genre « %s »', self::GENRE_FEMININ_LABEL));
        $territoire = $this->territoireRepository->find(self::TERRITOIRE_REPLI_ID);

        /** @var Participant $participant */
        foreach ($participants as $participant) {
            if (!($personnage = $participant->getPersonnage())) {
                $groupe = $participant->getGroupe();

                $personnage = new Personnage();
                $personnage
                    ->setClasse($classe)
                    ->setAge($age)
                    ->setNom($participant->getUser()?->getDisplayName() ?? 'Nanoc')
                    ->setGroupe($participant->getGroupe())
                    ->setGenre(1 === random_int(1, 2) ? $genreM : $genreF)
                    ->setUser($participant->getUser())
                    ->setXp($participant->getGn()->getXpCreation())
                    ->setTerritoire($groupe?->getTerritoire() ?? $territoire ?? throw $this->referenceIntrouvable(\sprintf('territoire n°%d', self::TERRITOIRE_REPLI_ID)));

                // Langue
                $this->personnageService->addDefaultLangue($personnage, false);

                // historique
                $historique = new ExperienceGain();
                $historique->setExplanation('Création de votre personnage');
                $historique->setOperationDate(new DateTime('NOW'));
                $historique->setPersonnage($personnage);
                $historique->setXpGain($participant->getGn()->getXpCreation());
                $this->entityManager->persist($historique);

                // Ajout des points d'expérience gagné grace à l'age
                $xpAgeBonus = $personnage->getAge()->getBonus();
                if ($xpAgeBonus) {
                    $personnage->addXp($xpAgeBonus);
                    $historique = new ExperienceGain();
                    $historique->setExplanation("Bonus lié à l'age");
                    $historique->setOperationDate(new DateTime('NOW'));
                    $historique->setPersonnage($personnage);
                    $historique->setXpGain($xpAgeBonus);
                    $this->entityManager->persist($historique);
                }

                // TODO chronologie Naissance et Participation

                $participant->setPersonnage($personnage);
            }

            /** @var Competence $competence */
            foreach ($personnageSecondaire->getCompetences() as $competence) {
                if ($personnage->isKnownCompetence($competence)) {
                    continue;
                }

                $this->personnageService->addCompetence($personnage, $competence);
            }

            $this->entityManager->persist($personnage);
            $this->entityManager->persist($participant);
            $this->entityManager->flush();
        }
        $this->entityManager->flush();
    }

    public function lockGnSetDefaultLangue(?Gn $gn = null): void
    {
        $gnRepository = $this->gnRepository;
        $personnageRepository = $this->personnageRepository;
        $gn ??= $gnRepository->findNext() ?? throw new \LogicException('Aucun GN à venir.');

        $cache = 0;
        /** @var Personnage $personnage */
        foreach ($personnageRepository->findAllWithoutLangue($gn) as $personnage) {
            $this->personnageService->addDefaultLangue($personnage, false);

            if (++$cache > 50) {
                $cache = 0;
                $this->entityManager->flush();
            }
        }
        $this->entityManager->flush();
    }

    private function referenceIntrouvable(string $description): \LogicException
    {
        return new \LogicException(\sprintf('Donnée de référence introuvable : %s. Vérifier les données de référence (voir les constantes de %s).', $description, self::class));
    }

    public function lockGnSetDefaultSecondCharacter(?Gn $gn = null): void
    {
        $gnRepository = $this->gnRepository;
        $personnageSecondaireRepository = $this->entityManager->getRepository(PersonnageSecondaire::class);
        $participantRepository = $this->participantRepository;
        $gn ??= $gnRepository->findNext() ?? throw new \LogicException('Aucun GN à venir.');

        $participants = $participantRepository->findAllWithoutPersonnageSecondaire($gn);
        if ([] === $participants) {
            return;
        }

        // Archétype par défaut absent : on ne l'attribue pas (la colonne est facultative), sans erreur
        $personnageSecondaire = $personnageSecondaireRepository->find(self::PERSONNAGE_SECONDAIRE_PAR_DEFAUT_ID);
        if (!$personnageSecondaire instanceof PersonnageSecondaire) {
            return;
        }

        // On force les personnages sans personnage secondaire à être soldat
        $cache = 0;
        foreach ($participants as $participant) {
            $participant->setPersonnageSecondaire($personnageSecondaire);
            $this->entityManager->persist($participant);

            if (++$cache > 50) {
                $cache = 0;
                $this->entityManager->flush();
            }
        }
        $this->entityManager->flush();
    }
}
