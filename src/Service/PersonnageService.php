<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bonus;
use App\Entity\Competence;
use App\Entity\CompetenceFamily;
use App\Entity\Domaine;
use App\Entity\Espece;
use App\Entity\Gn;
use App\Entity\GroupeLangue;
use App\Entity\Langue;
use App\Entity\Level;
use App\Entity\Loi;
use App\Entity\Message;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\PersonnageTrigger;
use App\Entity\Potion;
use App\Entity\Religion;
use App\Entity\Sort;
use App\Entity\Technologie;
use App\Entity\User;
use App\Enum\BonusType;
use App\Enum\CompetenceFamilyType;
use App\Enum\LangueSourceType;
use App\Enum\LevelType;
use App\Enum\Role;
use App\Enum\TriggerType;
use App\Repository\CompetenceFamilyRepository;
use App\Repository\DomaineRepository;
use App\Repository\EspeceRepository;
use App\Repository\GroupeGnRepository;
use App\Repository\LangueRepository;
use App\Repository\LevelRepository;
use App\Repository\LoiRepository;
use App\Repository\PersonnageRepository;
use App\Repository\ReligionRepository;
use App\Repository\SortRepository;
use App\Repository\TechnologieRepository;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Exception;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class PersonnageService
{
    public const string HUMAN_ESPECE_NOM = 'Humain';

    public const /* int */ MAX_PER_USER = 3;

    /** Libellé de la langue donnée aux personnages qui n'en ont aucune. */
    public const string LANGUE_PAR_DEFAUT_LABEL = 'Aquilonien';

    /** @var array<string, mixed> */
    public array $columnDefinitions = [
        'colId' => [
            'label' => '#',
            'fieldName' => 'id',
            'sortFieldName' => 'id',
            'tooltip' => 'Numéro d\'identifiant',
            'colMd' => 'col-md-1',
            'css' => 'col-md-1 align-middle text-center',
        ],
        'colStatut' => [
            'label' => 'Statut',
            'fieldName' => 'status',
            'sortFieldName' => 'status',
            'tooltip' => 'Statut',
            'canOrder' => false,
            'colMd' => 'col-md-1',
            'css' => 'col-md-1 align-middle text-center',
        ],
        'colNom' => [
            'label' => 'Nom',
            'fieldName' => 'nom',
            'sortFieldName' => 'nom',
            'tooltip' => 'Nom et surnom du personnage',
            'css' => 'align-middle',
        ],
        'colClasse' => [
            'label' => 'Classe',
            'fieldName' => 'classe',
            'sortFieldName' => 'classe',
            'tooltip' => 'Classe du personnage',
            'css' => 'align-middle',
        ],
        'colGroupe' => [
            'label' => 'Groupe',
            'fieldName' => 'groupe',
            'sortFieldName' => 'groupe',
            'tooltip' => 'Dernier GN - Groupe participant',
            'css' => 'align-middle',
        ],
        'colRenommee' => [
            'label' => 'Renommée',
            'fieldName' => 'renomme',
            'sortFieldName' => 'renomme',
            'tooltip' => 'Points de renommée',
            'css' => 'col-md-1 align-middle text-center',
        ],
        'colPugilat' => [
            'label' => 'Pugilat',
            'fieldName' => 'pugilat',
            'sortFieldName' => 'pugilat',
            'canOrder' => false,
            'tooltip' => 'Points de pugilat',
            'css' => 'col-md-1 align-middle text-center',
        ],
        'colHeroisme' => [
            'label' => 'Héroïsme',
            'fieldName' => 'heroisme',
            'sortFieldName' => 'heroisme',
            'tooltip' => 'Points d\'héroisme',
            'css' => 'col-md-1 align-middle text-center',
        ],
        'colUser' => [
            'label' => 'Utilisateur',
            'fieldName' => 'user',
            'sortFieldName' => 'user',
            'tooltip' => 'Liste des utilisateurs (Nom et prénom) par GN',
            'css' => 'align-middle',
        ],
        'colXp' => [
            'label' => 'Points d\'expérience',
            'fieldName' => 'xp',
            'sortFieldName' => 'xp',
            'tooltip' => 'Points d\'expérience actuels sur le total max possible',
            'css' => 'col-md-1 align-middle text-center',
        ],
        'colHasAnomalie' => [
            'label' => 'Ano.',
            'fieldName' => 'hasAnomalie',
            'sortFieldName' => 'hasAnomalie',
            'tooltip' => 'Une pastille orange indique une anomalie',
            'css' => 'col-md-1 align-middle text-center',
        ],
    ];

    public function __construct(
        protected readonly EntityManagerInterface $entityManager,
        protected readonly ValidatorInterface $validator,
        protected readonly CompetenceService $competenceService,
        protected readonly GroupeService $groupeService,
        protected readonly Security $security,
        protected readonly ConditionsService $conditionsService,
        protected readonly DataFormatterService $dataFormatterService,
        protected readonly LoggerInterface $logger,
        protected readonly PersonnageRessourceService $personnageRessourceService,
        private readonly PersonnageRepository $personnageRepository,
        private readonly ReligionRepository $religionRepository,
        private readonly LevelRepository $levelRepository,
        private readonly GroupeGnRepository $groupeGnRepository,
        private readonly LangueRepository $langueRepository,
        private readonly CompetenceFamilyRepository $competenceFamilyRepository,
        private readonly DomaineRepository $domaineRepository,
        private readonly SortRepository $sortRepository,
        private readonly TechnologieRepository $technologieRepository,
        private readonly EspeceRepository $especeRepository,
        private readonly LoiRepository $loiRepository,
    ) {
    }

    public function addClasseCompetencesFamilyCreation(Personnage $personnage): ?CompetenceService
    {
        $personnage->setIsCreation(true);

        // ajout des compétences acquises à la création
        foreach ($personnage->getClasse()->getCompetenceFamilyCreations() as $competenceFamily) {
            /* @phpstan-ignore booleanNot.alwaysFalse */
            if (!($firstCompetence = $competenceFamily->getFirstCompetence())) {
                continue;
            }

            $competenceHandler = $this->addCompetence($personnage, $firstCompetence, true);
            if ($competenceHandler->hasErrors()) {
                return $competenceHandler;
            }
        }

        return null;
    }

    /**
     * Ajoute une compétence à un personnage existant.
     *
     * Si cela est impossible remonte un tableau d'erreur
     */
    public function addCompetence(
        Personnage $personnage,
        Competence $competence,
        bool $gratuite = false,
    ): CompetenceService {
        return $this->getCompetenceHandler($personnage, $competence)->addCompetence($gratuite ? CompetenceService::COUT_GRATUIT : $this->getCompetenceCout($personnage, $competence));
    }

    /**
     * Attribue les prières manquantes à un prêtre dont la religion vient d'être définie.
     * Couvre le cas où la prêtrise a été obtenue via la classe (sans religion à ce moment-là).
     */
    public function giveMissingPretrisePreieres(Personnage $personnage): void
    {
        $religion = $personnage->getMainReligion();
        if (!$religion) {
            return;
        }

        $maxPriereLevel = 0;
        foreach ($personnage->getCompetences() as $competence) {
            if (CompetenceFamilyType::PRIESTHOOD->value !== $competence->getCompetenceFamily()?->getCompetenceFamilyType()?->value) {
                continue;
            }
            $maxPriereLevel = max($maxPriereLevel, $competence->getLevel()?->getIndex() ?? 0);
        }

        if (0 === $maxPriereLevel) {
            return;
        }

        foreach ($religion->getSpheres() as $sphere) {
            foreach ($sphere->getPrieres() as $priere) {
                if ($personnage->hasPriere($priere) || $priere->getNiveau() > $maxPriereLevel) {
                    continue;
                }
                $priere->addPersonnage($personnage);
                $personnage->addPriere($priere);
            }
        }
    }

    /**
     * Personnages proposables comme personnage actif sur LarpManager : les vivants du
     * joueur, du plus récemment joué au plus ancien.
     *
     * Les scénaristes et l'organisation ne sont pas limités en nombre ; pour les
     * autres la liste est tronquée, au-delà elle devient illisible dans le menu.
     *
     * @return array<int, Personnage>
     */
    public function getPersonnagesActifsProposables(?User $user = null, ?int $limit = 5): array
    {
        $user ??= $this->security->getUser();

        if (!$user instanceof User) {
            return [];
        }

        if ($this->security->isGranted(Role::SCENARISTE->value) || $this->security->isGranted(Role::ORGA->value) || $this->security->isGranted(Role::ADMIN->value)) {
            $limit = null;
        }

        $vivants = [];
        foreach ($user->getPersonnages() as $personnage) {
            if (!$personnage->getVivant()) {
                continue;
            }

            $vivants[] = $personnage;
        }

        usort($vivants, static fn (Personnage $a, Personnage $b) => ($b->getLastParticipant()?->getId() ?? 0) <=> ($a->getLastParticipant()?->getId() ?? 0));

        return null === $limit ? $vivants : \array_slice($vivants, 0, $limit);
    }

    public function hasPersonnages(?User $user = null): bool
    {
        $user ??= $this->security->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var PersonnageRepository $personnageRepository */
        $personnageRepository = $this->personnageRepository;

        return 0 < $personnageRepository->countUser($user);
    }

    public function countUnreadMessages(?User $user = null): int
    {
        $user ??= $this->security->getUser();
        if (!$user instanceof User) {
            return 0;
        }

        return (int) $this->entityManager
            ->createQuery('SELECT COUNT(m.id) FROM App\Entity\Message m WHERE m.userRelatedByDestinataire = :user AND (m.lu = false OR m.lu IS NULL)')
            ->setParameter('user', $user)
            ->getSingleScalarResult();
    }

    /** @return list<Message> messages importants non lus de l'utilisateur connecté, les plus récents d'abord */
    public function findImportantUnreadMessages(): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return [];
        }

        /** @var list<Message> $messages */
        $messages = $this->entityManager
            ->createQuery('SELECT m FROM App\Entity\Message m WHERE m.userRelatedByDestinataire = :user AND m.important = true AND (m.lu = false OR m.lu IS NULL) ORDER BY m.id DESC')
            ->setParameter('user', $user)
            ->setMaxResults(3)
            ->getResult();

        return $messages;
    }

    public function canCreatePersonnage(?User $user): bool
    {
        $user ??= $this->security->getUser();
        if (!$user instanceof User) {
            return false;
        }

        // Le staff (admin, orga, scénariste, gestion) n'est pas soumis à la limite par utilisateur
        if ($this->isStaff()) {
            return true;
        }

        /** @var PersonnageRepository $personnageRepository */
        $personnageRepository = $this->personnageRepository;

        return self::MAX_PER_USER > $personnageRepository->countUser($user);
    }

    /**
     * L'utilisateur connecté fait-il partie du staff exempté de la limite de personnages ?
     */
    public function isStaff(): bool
    {
        return (
            $this->security->isGranted(Role::ADMIN->value)
            || $this->security->isGranted(Role::ORGA->value)
            || $this->security->isGranted(Role::SCENARISTE->value)
            || $this->security->isGranted(Role::GESTION->value)
        );
    }

    public function canTeachCompetence(Personnage $personnage, Competence $competence): bool
    {
        return $personnage->isKnownCompetence($competence) && $personnage->hasCompetenceLevel($competence->getCompetenceFamily()?->getCompetenceFamilyType(), LevelType::EXPERT);
    }

    /**
     * Fournis le handler qui attribut les bonus d'une compétence.
     */
    public function getCompetenceHandler(Personnage $personnage, Competence $competence): CompetenceService
    {
        return $this->competenceService->getCompetenceService($competence)->setPersonnage($personnage);
    }

    /**
     * @return Collection<int, Competence>
     */
    public function getApprentissageCompetences(Personnage $personnage): Collection
    {
        $competences = $this->getAvailableCompetences($personnage);

        // Remove competences after Expert
        /**
         * @var Competence $competence
         */
        foreach ($competences as $key => $competence) {
            if ($competence->getLevel()?->getIndex() <= Level::NIVEAU_4) {
                continue;
            }

            unset($competences[$key]);
        }

        return $competences;
    }

    /**
     * Calcul le cout d'une compétence en fonction de la classe du personnage.
     */
    public function getCompetenceCout(Personnage $personnage, Competence $competence): int
    {
        return $this->getCompetenceHandler($personnage, $competence)->getCompetenceCout();
    }

    /**
     * Détail des bonus (origine, merveille) qui réduisent le coût d'achat de cette compétence, pour affichage.
     *
     * @return array<int, array{type: string, bonus: Bonus, valeur: int}>
     */
    public function getCompetenceGainDetails(Personnage $personnage, Competence $competence): array
    {
        $service = $this->getCompetenceHandler($personnage, $competence);

        $gains = [];
        foreach ($service->getOrigineBonusDetails() as $detail) {
            $gains[] = ['type' => 'origine', ...$detail];
        }
        foreach ($service->getMerveilleBonusDetails() as $detail) {
            $gains[] = ['type' => 'merveille', ...$detail];
        }

        return $gains;
    }

    /**
     * Récupére la liste de toutes les religions non connues du personnage.
     *
     * @return ArrayCollection<int, Religion>
     */
    public function getAvailableReligions(
        Personnage $personnage,
        #[SensitiveParameter]
        bool $withSecret = false,
    ): ArrayCollection {
        $availableReligions = new ArrayCollection();

        $repo = $this->religionRepository;
        $religions = $withSecret ? $repo->findAllOrderedByLabel() : $repo->findAllPublicOrderedByLabel();

        foreach ($religions as $religion) {
            if ($this->knownReligion($personnage, $religion)) {
                continue;
            }

            $availableReligions->add($religion);
        }

        return $availableReligions;
    }

    public function knownReligion(Personnage $personnage, Religion $religion): bool
    {
        $personnageReligions = $personnage->getPersonnagesReligions();

        foreach ($personnageReligions as $personnageReligion) {
            if ($personnageReligion->getReligion() === $religion) {
                return true;
            }
        }

        return false;
    }

    /** Nombre de personnages inscrits au GN qui possèdent la compétence (compteur des pages de compétence). */
    public function getNombrePersonnagesCompetenceGn(Competence $competence, ?Gn $gn): int
    {
        if (!$gn instanceof Gn) {
            return 0;
        }

        /** @var PersonnageRepository $personnageRepository */
        $personnageRepository = $this->personnageRepository;

        return (int) $personnageRepository
            ->findByElement('competences', $competence, $gn)
            ->select('COUNT(DISTINCT p.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return Collection<int, Personnage>
     */
    public function getPersonnages(User $user): Collection
    {
        return $user->getPersonnages();
    }

    /**
     * @return Collection<int, Competence>
     */
    public function getAllCompetences(Personnage $personnage): Collection
    {
        $all = new ArrayCollection();
        try {
            foreach ($personnage->getCompetences() as $competence) {
                // Handle Alchemy replace text
                if ($competence->isAlchemy()) {
                    $potions = $this->getPotionsDepart($personnage, $competence->getLevelType());

                    $potionsApprentie = $this->getPotionsDepart($personnage, LevelType::APPRENTICE);
                    $potionsInitie = $this->getPotionsDepart($personnage, LevelType::INITIATED);

                    $competence->setMateriel(str_replace(
                        ['{POTION}', '{POTION_APPRENTI}', '{POTION_INITIE}', '{CARTE}'],
                        [
                            implode(', ', $potions),
                            implode(', ', $potionsApprentie),
                            implode(', ', $potionsInitie),
                            '3212' . $personnage->getId(),
                        ],
                        $competence->getMateriel(),
                    ));
                }
                $all->add($competence);
            }
        } catch (Exception $exception) {
            $all = new ArrayCollection();

            // dump($exception);
        }
        foreach ($this->personnageRessourceService->getAllBonus($personnage, BonusType::COMPETENCE) as $bonus) {
            if (!$bonus->isCompetence()) {
                continue;
            }

            // Si aucune n'est valide, on passe au bonus suivant
            // if (!$this->conditionsService->isAllConditionsValid($personnage, $bonus->getConditions())) {
            //    continue;
            // }

            // On récupère les éventuelles données de bonus à donner de type "competence"
            $competencesBonus = $bonus->getDataAsList('competence');

            // itself
            if (empty($competencesBonus)) {
                $competencesBonus = [$bonus];
            }

            // On résoud chaque possibilité
            foreach ($competencesBonus as $competenceBonus) {
                $isItSelf = $competenceBonus instanceof Bonus;
                $conditionsDataSet = $isItSelf ? $competenceBonus->getConditions() : $competenceBonus;

                if (!$this->conditionsService->isValidConditions($personnage, $conditionsDataSet, $this, isDataSet: !$isItSelf)) { // looking a condition key in an array
                    continue;
                }

                if ($bonus->getCompetence()) {
                    $all->add($bonus->getCompetence());
                    continue;
                }

                // On utilise les données brutes du bonus en attendant leur existence en réel "Competence".
                $competence = new Competence();
                $competence->setDescription($bonus->getDescription());

                // cas spéciaux description
                $competence->setDescription($bonus->getDescription());
                if ($description = $this->conditionsService->getKeyValue('description', $conditionsDataSet)) {
                    $competence->setDescription($description);
                }

                // cas spéciaux index/level
                $index = $bonus->getData('index', Level::NIVEAU_1);
                if ($level = $this->conditionsService->getKeyValue('level', $conditionsDataSet)) {
                    $index = $level;
                } elseif ($level = $this->conditionsService->getKeyValue('index', $conditionsDataSet)) {
                    $index = $level;
                }

                if (is_numeric($index)) {
                    $competence->setLevel($this->levelRepository->findOneBy(['index' => $index]));
                } else {
                    $competence->setLevel($this->levelRepository->findOneBy(['label' => $index]));
                }

                $materiel = $bonus->getData('materiel', null);
                if ($mat = $this->conditionsService->getKeyValue('materiel', $conditionsDataSet)) {
                    $materiel = $mat;
                }
                if (!empty($materiel) && \is_string($materiel)) {
                    // do not use description $materiel = $bonus->getDescription();
                    $competence->setMateriel($materiel);
                }

                $family = new CompetenceFamily();
                $family->setId($bonus->getId() * -1);

                $titre = $bonus->getTitre();
                if ($tit = $this->conditionsService->getKeyValue('titre', $conditionsDataSet)) {
                    $titre = $tit;
                }
                if ($bonus->getOrigine()) {
                    $titre = "Bonus d'origine : " . $personnage->getOrigine()?->getNom();
                }
                if (empty($titre)) {
                    $titre = $bonus->getTitre();
                }

                $family->setLabel($titre);
                $competence->setCompetenceFamily($family);

                $this->addCompetenceToAll($competence, $all);
            }
        }

        return $all;
    }

    /**
     * @return array<int, string>
     */
    protected function getPotionsDepart(Personnage $personnage, LevelType $level): array
    {
        $potions = [];

        // A des potions de départ
        /** @var Potion $potion */
        foreach ((array) $personnage->getLastParticipant()?->getPotionsDepartByLevel($level->getIndex()) as $potion) {
            $potions[] = $potion->getLabel();
        }

        // N'a pas de potion de départ
        if (empty($potions)) {
            foreach ((array) $personnage->getPotionsNiveau($level->getIndex()) as $potion) {
                $potions[] = $potion->getLabel();
            }
        }

        return $potions;
    }

    /** @return array<int, int> */
    public function getPotionsNiveaux(Personnage $personnage): array
    {
        $max = $personnage->getCompetenceNiveau(CompetenceFamilyType::ALCHEMY);

        if ($max < 1) {
            return [];
        }

        if ($max === 1) {
            return [1];
        }

        return range(Level::NIVEAU_1, $max, 1);
    }

    public function getTitre(?Personnage $personnage, ?Gn $gn = null): ?string
    {
        if (!$personnage) {
            return null;
        }

        return $this->groupeGnRepository->getTitres($personnage, $gn);
    }

    /** @param Collection<int, Competence> $all */
    private function addCompetenceToAll(Competence $competence, Collection $all): void
    {
        /** @var Competence $existing */
        foreach ($all as $existing) {
            if ($existing->getId() === $competence->getId() && $existing->getLabel() === $competence->getLabel()) {
                return;
            }
        }

        $all->add($competence);
    }

    /**
     * @return Collection<int, PersonnageLangues>
     */
    public function getAllLangues(Personnage $personnage): Collection
    {
        // Copie : on ne doit pas ajouter les langues de bonus à la collection Doctrine du personnage
        /** @var ArrayCollection<int, PersonnageLangues> $all */
        $all = new ArrayCollection($personnage->getPersonnageLangues()->toArray());

        foreach ($this->languesDeBonus($personnage) as $ligne) {
            $this->addLangueToAll($personnage, $ligne['langue'], $all, $ligne['bonus']);
        }

        return $all;
    }

    /**
     * Anomalies de langues du personnage. Une langue donnée par un de ses bonus (origine, groupe, merveille, personnel)
     * n'est pas « en trop », même si elle a aussi été ajoutée à la main sur le personnage.
     */
    public function languesAnomaliesMessage(Personnage $personnage): string
    {
        $message = $personnage->getLanguesAnomaliesMessage();
        if (!str_contains($message, 'en trop')) {
            return $message;
        }

        $ids = [];
        foreach ($this->languesDeBonus($personnage) as $ligne) {
            $id = $ligne['langue']->getId();
            if (null !== $id) {
                $ids[] = $id;
            }
        }

        return [] === $ids ? $message : $personnage->getLanguesAnomaliesMessage($ids);
    }

    /**
     * Langues que donnent les bonus actifs du personnage, conditions vérifiées.
     *
     * @return list<array{langue: Langue, bonus: Bonus}>
     */
    private function languesDeBonus(Personnage $personnage): array
    {
        $langues = [];

        /** @var Bonus $bonus */
        foreach ($this->personnageRessourceService->getAllBonus($personnage, BonusType::LANGUE) as $bonus) {
            if (!$bonus->isLanguage()) {
                continue;
            }

            // Si aucune n'est valide, on passe au bonus suivant
            // if (!$this->conditionsService->isAllConditionsValid($personnage, $bonus->getConditions())) {
            //    continue;
            // }

            // On récupère les éventuelles données de bonus à donner de type "langue"
            $languesBonus = $bonus->getDataAsList('langue');

            // On résoud chaque possibilité
            foreach ($languesBonus as $langueBonus) {
                // Rien à donner ?
                $id = $this->conditionsService->getKeyValue('id', $langueBonus);
                if (empty($id) || !is_numeric($id)) {
                    continue;
                }

                if (!$this->conditionsService->isValidConditions($personnage, $langueBonus, $this, isDataSet: true)) {
                    continue;
                }

                // Attribution
                $langue = $this->langueRepository->find($id);

                if (!$langue) {
                    // Generate one
                    $langue = new Langue();
                    $langue->setDescription($bonus->getDescription());
                    $langue->setLabel($bonus->getTitre());
                    $langue->setSecret(true);
                    $groupeLangue = new GroupeLangue();
                    $groupeLangue->setCouleur('Aucune');
                    $langue->setGroupeLangue($groupeLangue);
                }

                $langues[] = ['langue' => $langue, 'bonus' => $bonus];
            }
        }

        return $langues;
    }

    /**
     * Langues du personnage sans doublon : une entrée par langue, avec la source qui prime
     * (origine > origine secondaire > groupe > littérature > maître / bonus > admin)
     * et les autres sources conservées pour information.
     *
     * @return list<array{principal: PersonnageLangues, autres: list<PersonnageLangues>}>
     */
    public function getAllLanguesUnique(Personnage $personnage): array
    {
        $groups = [];
        foreach ($this->getAllLangues($personnage) as $personnageLangue) {
            $langue = $personnageLangue->getLangue();
            $key = $langue?->getId() ?? 'label:' . $langue?->getLabel();
            $groups[$key][] = $personnageLangue;
        }

        $result = [];
        foreach ($groups as $rows) {
            usort($rows, static fn (PersonnageLangues $a, PersonnageLangues $b): int => LangueSourceType::priorityOf($a->getSource()) <=> LangueSourceType::priorityOf($b->getSource()));
            $principal = array_shift($rows);
            $result[] = ['principal' => $principal, 'autres' => $rows];
        }

        return $result;
    }

    /** @param Collection<int, PersonnageLangues> $all */
    private function addLangueToAll(Personnage $personnage, Langue $langue, Collection $all, Bonus $bonus): void
    {
        /** @var PersonnageLangues $existing */
        foreach ($all as $existing) {
            if ($existing->getLangue()?->getId() === $langue->getId() && $existing->getLangue()?->getLabel() === $langue->getLabel()) {
                return;
            }
        }

        $personnageLangue = new PersonnageLangues();
        $personnageLangue->setPersonnage($personnage);
        $personnageLangue->setLangue($langue);
        $personnageLangue->setSource($bonus->getSourceTmp() ?: 'BONUS');
        $all->add($personnageLangue);
    }

    public function canSeeCompetence(Personnage $personnage, Competence $competence): bool
    {
        return $personnage->isKnownCompetence($competence) || $this->isAvailableCompetences($personnage, $competence);
    }

    public function isAvailableCompetences(Personnage $personnage, Competence $competence): bool
    {
        return $this->getAvailableCompetences($personnage)->contains($competence);
    }

    /**
     * @return ArrayCollection<int, Competence>
     */
    public function getAvailableCompetences(Personnage $personnage, bool $avecSecretes = false): ArrayCollection
    {
        $availableCompetences = new ArrayCollection();

        // les compétences de niveau supérieur sont disponibles
        $currentCompetences = $personnage->getCompetences();
        foreach ($currentCompetences as $competence) {
            $nextCompetence = $competence->getNext();
            if ($nextCompetence && !$currentCompetences->contains($nextCompetence)) {
                $availableCompetences->add($nextCompetence);
            }
        }

        // les compétences inconnues du personnage sont disponibles au niveau 1
        $unknownCompetences = $this->getUnknownCompetences($personnage);
        foreach ($unknownCompetences as $competence) {
            $availableCompetences->add($competence);
        }

        // règle SEC-01 : une compétence secrète n'est proposée qu'à l'organisation (elle les attribue)
        // ou pour progresser dans une famille que le personnage possède déjà
        if (!$avecSecretes) {
            $availableCompetences = $availableCompetences->filter(
                fn (Competence $competence): bool => !$competence->isSecret() || $this->knownCompetenceFamily($personnage, $competence->getCompetenceFamily()),
            );
        }

        // trie des competences disponibles
        $elements = $availableCompetences->toArray();
        uasort($elements, static fn ($a, $b) => $a->getLabel() <=> $b->getLabel());

        return new ArrayCollection($elements);
    }

    /**
     * @return ArrayCollection<int, Competence>
     */
    public function getUnknownCompetences(Personnage $personnage): ArrayCollection
    {
        $unknownCompetences = new ArrayCollection();

        $competenceFamilies = $this->competenceFamilyRepository->findAll();

        foreach ($competenceFamilies as $competenceFamily) {
            if ($this->knownCompetenceFamily($personnage, $competenceFamily)) {
                continue;
            }

            $competence = $competenceFamily->getFirstCompetence();
            $unknownCompetences->add($competence);
        }

        return $unknownCompetences;
    }

    public function knownCompetenceFamily(Personnage $personnage, CompetenceFamily $competenceFamily): bool
    {
        foreach ($personnage->getCompetences() as $competence) {
            if ($competence->getCompetenceFamily() === $competenceFamily) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retourne la liste des toutes les religions inconnues d'un personnage.
     *
     * @return ArrayCollection<int, Religion>
     */
    public function getAvailableDescriptionReligion(Personnage $personnage): ArrayCollection
    {
        $availableDescriptionReligions = new ArrayCollection();

        $repo = $this->religionRepository;
        $religions = $repo->findAll();

        /** @var Religion $religion */
        foreach ($religions as $religion) {
            if (!(!$personnage->getReligions()->contains($religion) && !$religion->isSecret())) {
                continue;
            }

            $availableDescriptionReligions->add($religion);
        }

        return $availableDescriptionReligions;
    }

    /**
     * Trouve tous les domaines de magie non connus d'un personnage.
     *
     * @return ArrayCollection<int, Domaine>
     */
    public function getAvailableDomaines(Personnage $personnage): ArrayCollection
    {
        $availableDomaines = new ArrayCollection();

        $repo = $this->domaineRepository;
        $domaines = $repo->findAll();

        foreach ($domaines as $domaine) {
            if ($personnage->isKnownDomaine($domaine)) {
                continue;
            }

            $availableDomaines->add($domaine);
        }

        return $availableDomaines;
    }

    /**
     * Sorts d'un domaine montrés en exemple au choix du domaine (règle SEC-01) :
     * niveau accessible au personnage, sans les sorts secrets qu'il ne possède pas déjà.
     *
     * @return list<Sort>
     */
    public function getSortsExemples(Domaine $domaine, Personnage $personnage): array
    {
        $niveauMagie = $personnage->getCompetenceNiveau('Magie');
        $exemples = [];

        foreach ($domaine->getSorts() as $sort) {
            if ($sort->getNiveau() > $niveauMagie) {
                continue;
            }

            if ($sort->getSecret() && !$personnage->getSorts()->contains($sort)) {
                continue;
            }

            $exemples[] = $sort;
        }

        return $exemples;
    }

    /**
     * @return ArrayCollection<int, Langue>
     */
    public function getAvailableLangues(Personnage $personnage, int $diffusion = 0): ArrayCollection
    {
        $availableLangues = new ArrayCollection();

        $repo = $this->langueRepository;
        $langues = $repo->findBy([], ['label' => 'ASC']);

        foreach ($langues as $langue) {
            if ($langue->getSecret()) {
                continue;
            }

            if ($langue->getDiffusion() === $diffusion && !$personnage->isKnownLanguage($langue)) {
                $availableLangues->add($langue);
            }
        }

        return $availableLangues;
    }

    /**
     * Trouve tous les sorts non connus d'un personnage en fonction du niveau du sort.
     *
     * @return ArrayCollection<int, Sort>
     */
    public function getAvailableSorts(Personnage $personnage, int $niveau): ArrayCollection
    {
        /** @var ArrayCollection<int, Sort> $availableSorts */
        $availableSorts = new ArrayCollection();

        $repo = $this->sortRepository;
        $sorts = $repo->findByNiveau($niveau);

        foreach ($sorts as $sort) {
            if ($personnage->isKnownSort($sort)) {
                continue;
            }

            $availableSorts[] = $sort;
        }

        return $availableSorts;
    }

    /**
     * Trouve toutes les technologies non connues d'un personnage.
     *
     * @return ArrayCollection<int, Technologie>
     */
    public function getAvailableTechnologies(Personnage $personnage): ArrayCollection
    {
        $availableTechnologies = new ArrayCollection();

        /** @var TechnologieRepository $repo */
        $repo = $this->technologieRepository;
        $technologies = $repo->findPublicOrderedByLabel();

        foreach ($technologies as $technologie) {
            if ($personnage->isKnownTechnologie($technologie)) {
                continue;
            }

            $availableTechnologies->add($technologie);
        }

        return $availableTechnologies;
    }

    public function getHumanEspece(): Espece
    {
        return $this->findHumanEspece();
    }

    /** L'espèce par défaut (« Humain », sinon l'id 1) ne peut pas être supprimée. */
    public function isHumanEspece(Espece $espece): bool
    {
        $human = $this->findHumanEspece();

        return $human instanceof Espece && null !== $human->getId() && $human->getId() === $espece->getId();
    }

    public function getHumanEspeceId(): ?int
    {
        return $this->findHumanEspece()?->getId();
    }

    private function findHumanEspece(): ?Espece
    {
        $especeRepository = $this->especeRepository;

        return $especeRepository->findOneBy(['nom' => self::HUMAN_ESPECE_NOM]) ?? $especeRepository->findOneBy(['id' => 1]);
    }

    /**
     * Fourni la dernière compétence acquise par un presonnage.
     */
    public function getLastCompetence(Personnage $personnage): ?Competence
    {
        $competence = null;
        $operationDate = null;

        foreach ($personnage->getExperienceUsages() as $experienceUsage) {
            if (!$personnage->getCompetences()->contains($experienceUsage->getCompetence())) {
                continue;
            }

            if (!$operationDate || $operationDate < $experienceUsage->getOperationDate()) {
                $operationDate = $experienceUsage->getOperationDate();
                $competence = $experienceUsage->getCompetence();
            }
        }

        return $competence;
    }

    /**
     * @return array<int, Loi>|Collection<int, Loi>
     */
    public function getLois(Personnage $personnage): array|Collection
    {
        // Toutes les lois pour un expert
        if ($personnage->hasCompetenceLevel(CompetenceFamilyType::POLITICAL, LevelType::APPRENTICE)) {
            return $this->loiRepository->findAll();
        }

        return new ArrayCollection();
    }

    public function addPersonnageTrigger(
        Personnage $personnage,
        TriggerType $triggerType,
        bool $flush = false,
        ?Gn $gn = null,
    ): PersonnageTrigger {
        $trigger = new PersonnageTrigger();
        $trigger->setPersonnage($personnage);
        $trigger->setTag($triggerType);
        $trigger->setDone(false);
        $trigger->setGn($gn);
        $trigger->setCreatedAt(new DateTime());
        $this->entityManager->persist($trigger);

        if ($flush) {
            $this->entityManager->flush();
        }

        return $trigger;
    }

    public function addDefaultLangue(Personnage $personnage, bool $flush = false): void
    {
        $langueRepository = $this->langueRepository;
        $hasOne = false;

        // On force les personnages sans langue à avoir Aquilonien (retrouvée par son libellé, pas par son identifiant)
        $baseLangue = $langueRepository->findOneBy(['label' => self::LANGUE_PAR_DEFAUT_LABEL]);

        // Ajout des langues en fonction de l'origine du personnage
        $langue = $personnage->getOrigine()?->getLangue();
        if ($langue) {
            $hasOne = true;
            $personnageLangue = $personnage->addLangueSource($langue, LangueSourceType::ORIGINE);
            if (null !== $personnageLangue) {
                $this->entityManager->persist($personnageLangue);
            }
        }

        // Ajout des langues secondaires lié à l'origine du personnage
        foreach ($personnage->getOrigine()?->getLangues() ?? [] as $langue) {
            if ($personnage->isKnownLanguage($langue)) {
                continue;
            }

            $hasOne = true;
            $personnageLangue = $personnage->addLangueSource($langue, LangueSourceType::ORIGINE_SECONDAIRE);
            if (null !== $personnageLangue) {
                $this->entityManager->persist($personnageLangue);
            }
        }

        // Ajout de la langue du groupe
        $personnageLangue = $personnage->addLangueGroupe($personnage->getGroupe());
        if (null !== $personnageLangue) {
            $hasOne = true;
            $this->entityManager->persist($personnageLangue);
        }

        if (!$hasOne && $baseLangue) {
            $personnageLangue = $personnage->addLangueSource($baseLangue, LangueSourceType::ADMIN);
            if (null !== $personnageLangue) {
                $this->entityManager->persist($personnageLangue);
            }
        }

        if ($flush) {
            $this->entityManager->flush();
        }
    }

    /**
     * Paramètres d'affichage d'une liste de personnages (personnage/search.twig, sans le filtre), triée et paginée selon l'adresse.
     *
     * @param array<string, mixed> $routeParams
     * @param array<int, string>   $columnKeys
     * @param array<string, mixed> $additionalViewParams
     *
     * @return array<string, mixed>
     */
    public function getSearchViewParameters(
        Request $request,
        string $routeName,
        array $routeParams,
        array $columnKeys,
        array $additionalViewParams,
        QueryBuilder $query,
    ): array {
        $orderBy = $request->query->getString('order_by');
        $orderDir = 'DESC' === $request->query->get('order_dir') ? 'DESC' : 'ASC';
        // Tri SQL limité aux colonnes de Personnage : un champ calculé (statut, héroïsme...) ou inconnu faisait planter la requête
        $champTri = $this->entityManager->getClassMetadata(Personnage::class)->hasField($orderBy) ? $orderBy : 'id';

        $paginator = $this->personnageRepository->findPaginatedQuery(
            $query->orderBy($query->getRootAliases()[0] . '.' . $champTri, $orderDir)->getQuery(),
            (int) ($request->query->get('limit') ?: 50),
            (int) ($request->query->get('page') ?: 1),
        );

        // récupère les colonnes à afficher
        if (empty($columnKeys)) {
            // on prend l'ordre par défaut
            $columnDefinitions = $this->columnDefinitions;
        } else {
            // on reconstruit le tableau dans l'ordre demandé
            $columnDefinitions = [];
            foreach ($columnKeys as $columnKey) {
                if (!\array_key_exists($columnKey, $this->columnDefinitions)) {
                    continue;
                }

                $columnDefinitions[] = $this->columnDefinitions[$columnKey];
            }
        }

        return array_merge($additionalViewParams, [
            'paginator' => $paginator,
            'columnDefinitions' => $columnDefinitions,
            'formPath' => $routeName,
            'formParams' => $routeParams,
        ]);
    }

    public function hasEspece(Personnage $personnage, Espece $espece): bool
    {
        foreach ($personnage->getEspeces() as $especePersonnage) {
            if ($especePersonnage->getId() === $espece->getId()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Langue connue du personnage, bonus (origine, groupe...) compris.
     */
    public function isKnownLangue(Personnage $personnage, Langue $langue): bool
    {
        foreach ($this->getAllLangues($personnage) as $personnageLangue) {
            if ($personnageLangue->getLangue()?->getId() === $langue->getId()) {
                return true;
            }
        }

        return false;
    }

    public function isKnownLoi(Personnage $personnage, Loi $loi): bool
    {
        // We currently only work on the competence level
        return $personnage->hasCompetenceLevel(CompetenceFamilyType::POLITICAL, LevelType::APPRENTICE);
    }

    /** @param array<string, mixed>|null $data */
    public function prettifyData(?array $data): string
    {
        if (null === $data) {
            return '';
        }

        // need decorator ?

        return $this->dataFormatterService->format($data);
    }

    /** @return int XP réellement remboursée */
    public function removeCompetence(
        Personnage $personnage,
        Competence $competence,
        bool $gratuite = false,
    ): int {
        $rembourse = $gratuite ? CompetenceService::COUT_GRATUIT : $this->getXpPayee($personnage, $competence);
        $this->getCompetenceHandler($personnage, $competence)->removeCompetence($rembourse);

        return $rembourse;
    }

    /**
     * XP réellement payée pour détenir la compétence : le dernier usage enregistré, 0 pour une compétence offerte.
     * Le remboursement ne doit pas recalculer le coût actuel (classe, bonus d'origine ou de merveille ont pu changer).
     */
    public function getXpPayee(Personnage $personnage, Competence $competence): int
    {
        $payee = 0;
        $derniere = null;
        foreach ($personnage->getExperienceUsages() as $usage) {
            if ($usage->getCompetence()?->getId() !== $competence->getId()) {
                continue;
            }

            $date = $usage->getOperationDate();
            if (null === $derniere || $derniere <= $date) {
                $derniere = $date;
                $payee = $usage->getXpUse();
            }
        }

        return $payee;
    }
}
