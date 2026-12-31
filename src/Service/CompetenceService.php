<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bonus;
use App\Entity\Classe;
use App\Entity\Competence;
use App\Entity\CompetenceFamily;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\Level;
use App\Entity\LogAction;
use App\Entity\Merveille;
use App\Entity\Personnage;
use App\Entity\PersonnageTrigger;
use App\Entity\RenommeHistory;
use App\Entity\User;
use App\Enum\CompetenceFamilyType;
use App\Enum\LogActionType;
use App\Enum\TriggerType;
use App\Service\Competence\AlchimieService;
use App\Service\Competence\ArtisantService;
use App\Service\Competence\LitteratureService;
use App\Service\Competence\MagieService;
use App\Service\Competence\NoblesseService;
use App\Service\Competence\PretriseService;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class CompetenceService
{
    public const ERR_CODE_XP = 1;
    public const ERR_CODE_LEARN = 2;

    public const COUT_GRATUIT = 0;
    public const COUT_DEFAUT = -1;

    /** @var array<int, array<string, mixed>> */
    private static array $classesCompetencesFamilies = [];
    protected ?Competence $competence;
    protected ?CompetenceFamily $competenceFamily;
    protected ?Level $competenceLevel;
    protected ?Personnage $personnage;
    protected ?Classe $classe;
    /** @var array<int|string, string> */
    protected array $errors;
    protected bool $hasBonus = false;
    /** Ligne d'historique de l'achat en cours, à laquelle ses effets sont rattachés ; null hors achat */
    private ?ExperienceUsage $experienceUsage = null;

    /** Au retrait, autorise le repli sur les déclencheurs sans lien vers un achat. */
    private bool $repliSansLien = true;

    public function __construct(
        protected readonly EntityManagerInterface $entityManager,
        protected readonly UrlGeneratorInterface $urlGenerator,
        protected readonly Security $security,
        protected readonly ConditionsService $conditionService,
    ) {
        $this->init();
    }

    public function init(?Personnage $personnage = null, ?Competence $competence = null): self
    {
        $this->reset()->setPersonnage($personnage)->setCompetence($competence);

        return $this;
    }

    public function reset(): self
    {
        $this->experienceUsage = null;

        return $this
            ->resetErrors()
            ->setCompetence(null)
            ->setPersonnage(null)
            ->setClasse(null)
            ->setCompetenceLevel(null)
            ->setCompetenceFamily(null);
    }

    final public function resetErrors(): self
    {
        $this->errors = [];

        return $this;
    }

    public function addCompetence(int $cout = self::COUT_DEFAUT): self
    {
        if (!$this->canLearn($cout)) {
            return $this;
        }

        return $this->enregistrerAjout($cout);
    }

    /**
     * Ajout sans les prérequis de la compétence (ex. Prêtrise sans religion Fervent), réservé aux corrections de données :
     * l'XP est consommée et les bonus donnés comme pour un achat normal.
     */
    final public function addCompetenceSansPrerequis(int $cout): self
    {
        return $this->enregistrerAjout($cout);
    }

    private function enregistrerAjout(int $cout): self
    {
        // Pré-Ajout en base
        $this->getPersonnage()->addCompetence($this->getCompetence());
        $this->getCompetence()->addPersonnage($this->getPersonnage());

        try {
            // Consommation d'expérience et historisation
            $this->consumeXP($cout);

            // Attribution des bonus spécifique à la compétence
            $this->giveBonus();
        } finally {
            $this->experienceUsage = null;
        }

        $log = new LogAction();
        $log->setDate(new DateTime());
        $log->setType(LogActionType::ADD_COMPETENCE);
        $currentUser = $this->security->getUser();
        $log->setUser($currentUser instanceof User ? $currentUser : null);
        $log->setData([
            'competence_id' => $this->getCompetence()->getId(),
            'personnage_id' => $this->getPersonnage()->getId(),
            'cost' => $cout,
        ]);

        // Enregistrement en base du lot
        $this->entityManager->persist($log);
        $this->entityManager->persist($this->getCompetence());
        $this->entityManager->persist($this->getPersonnage());
        $this->entityManager->flush();

        return $this;
    }

    /**
     * Indique si une class de compétence héritée peut être apprise
     * Si le cout n'est pas précisé, on prend le cout par défaut de la compétence pour la classe du personnage
     * Si le cout vaut 0 on considère alors que la compétence est gratuite ou offerte.
     */
    final public function canLearn(int $cout = self::COUT_DEFAUT): bool
    {
        if ($cout < 0) {
            $cout = $this->getCompetenceCout();
        }

        // Si un personnage à un XP négatif. Il ne peut apprendre que des gratuites
        if ($cout > 0 && ($this->getPersonnage()->getXp() - $cout) < 0) {
            $this->addError("Vous n'avez pas suffisamment de points d'expérience pour acquérir cette compétence.", self::ERR_CODE_XP);
        }

        $this->validateApprendre();

        return !$this->hasErrors();
    }

    /**
     * Calcul le cout d'une compétence en fonction de la classe du personnage.
     */
    public function getCompetenceCout(bool $baseOnly = false): int
    {
        $bonusCout = 0;
        if (!$baseOnly) {
            $bonusCout = $this->getBonusCout();
        }

        if (Level::NIVEAU_1 === $this->getCompetenceLevel()->getIndex() && $this->getClasse()->getCompetenceFamilyCreations()->contains($this->getCompetenceFamily())) {
            return 0;
        }

        if ($this->getClasse()->getCompetenceFamilyFavorites()->contains($this->getCompetenceFamily())) {
            return max($this->getCompetenceLevel()->getCoutFavori() - $bonusCout, 0);
        }

        if ($this->getClasse()->getCompetenceFamilyNormales()->contains($this->getCompetenceFamily())) {
            return max($this->getCompetenceLevel()->getCout() - $bonusCout, 0);
        }

        return max($this->getCompetenceLevel()->getCoutMeconu() - $bonusCout, 0);
    }

    public function getBonusCout(): int
    {
        return $this->getOrigineBonusCout() + $this->getMerveilleBonusCout() + $this->getApprentissageBonusCout();
    }

    public function getOrigineBonusCout(): int
    {
        return array_sum(array_column($this->getOrigineBonusDetails(), 'valeur'));
    }

    /** @return array<int, array{bonus: Bonus, valeur: int}> */
    public function getOrigineBonusDetails(): array
    {
        $details = [];

        // On ne prend que les bonus encore actif et acquis à la première participation
        foreach ($this->getPersonnage()->getOrigine()?->getValideOrigineBonus() ?? [] as $origineBonus) {
            if (!$origineBonus) {
                continue;
            }

            $bonus = $origineBonus?->getBonus();
            if (null === $bonus || !$this->getPersonnage()->isOrigineBonusActive($bonus)) {
                continue;
            }

            // Dans ce service, nous ne traitons que les bonus de type XP
            // Enfin, nous vérifions que le bonus est pour une compétence donnée ou non.
            if (
                $bonus->isXp()
                // null === $bonus->getCompetence() || TODO : at this time we do not allow to give xp to ALL competences
                && $this->getCompetence()->getId() === $bonus->getCompetence()?->getId()
            ) {
                $details[] = ['bonus' => $bonus, 'valeur' => $bonus->getValeur()];
            }
        }

        return $details;
    }

    public function getPersonnage(): Personnage
    {
        if (!isset($this->personnage)) {
            throw new RuntimeException('Personnage is not set');
        }

        return $this->personnage;
    }

    public function setPersonnage(?Personnage $personnage): self
    {
        $this->personnage = $personnage;

        if ($personnage) {
            $this->classe = $personnage->getClasse();
        }

        return $this;
    }

    public function getCompetence(): Competence
    {
        if (!isset($this->competence)) {
            throw new RuntimeException('Competence is not set');
        }

        return $this->competence;
    }

    public function setCompetence(?Competence $competence): self
    {
        $this->competence = $competence;
        if ($competence) {
            $this->setCompetenceFamily($competence->getCompetenceFamily());
            $this->setCompetenceLevel($competence->getLevel());
        }

        return $this;
    }

    public function getMerveilleBonusCout(): int
    {
        return array_sum(array_column($this->getMerveilleBonusDetails(), 'valeur'));
    }

    /** @return array<int, array{bonus: Bonus, valeur: int}> */
    public function getMerveilleBonusDetails(): array
    {
        $details = [];
        $territoires = $this->getPersonnage()->getLastParticipant()?->getGroupe()?->getTerritoires() ?? new ArrayCollection();

        foreach ($territoires as $territoire) {
            /** @var Merveille $merveille */
            foreach ($territoire->getMerveilles() as $merveille) {
                if (!$merveille->isActive()) {
                    continue;
                }

                $bonus = $merveille->getBonus();

                if (!$bonus || !$bonus->isValid()) {
                    continue;
                }

                foreach ([$this->getPersonnage(), $this->getCompetence()->getCompetenceFamily()] as $entity) {
                    if (!$this->isValidConditions($entity, $bonus->getJsonData()['condition'] ?? [])) {
                        continue 2; // next merveille
                    }
                }

                // Dans ce service, nous ne traitons que les bonus de type XP
                // Enfin, nous vérifions que le bonus est pour une compétence donnée ou non.
                if ($bonus->isXp() && (null === $bonus->getCompetence() || $this->getCompetence()->getId() === $bonus->getCompetence()->getId())) {
                    $valeur = 0;

                    // Valeur minimum : la réduction ne doit jamais faire descendre le coût sous ce plancher
                    if (null !== ($min = $bonus->getJsonData()['min'] ?? null)) {
                        $baseCost = $this->getCompetenceCout(baseOnly: true);
                        if ($baseCost > $min) {
                            $valeur = min($bonus->getValeur(), $baseCost - $min);
                        }
                    } elseif ($bonus->getJsonData()['COMPETENCE_FAMILLE'] ?? null) {
                        $bonusJsonData = $bonus->getJsonData()['COMPETENCE_FAMILLE'];
                        $family = $this->getCompetenceFamily();
                        $canApply = false;
                        if (($bonusJsonData['id'] ?? null) === $family->getId()) {
                            $canApply = true;
                        }
                        if (strtoupper($bonusJsonData['type'] ?? '') === strtoupper($family->getCompetenceFamilyType()->value ?? '')) {
                            $canApply = true;
                        }

                        // On considère le cout de compétence comme favorite
                        // On retire donc 1xp de cout en normal, 2 en méconnue
                        if ($canApply && 'FAVORITE' === $bonusJsonData['value']) {
                            // CAS NORMAL
                            if ($this->isNormale($this->getPersonnage()->getClasse(), $this->getCompetenceFamily())) {
                                $valeur += abs($this->getCompetenceLevel()->getCoutFavori() - $this->getCompetenceLevel()->getCout());
                            }
                            // CAS MECONNUE
                            if ($this->isMeconnue($this->getPersonnage()->getClasse(), $this->getCompetenceFamily())) {
                                $valeur += abs($this->getCompetenceLevel()->getCoutMeconu() - $this->getCompetenceLevel()->getCoutFavori());
                            }
                        }
                    } else {
                        $valeur = $bonus->getValeur();
                    }

                    if ($valeur > 0) {
                        $details[] = ['bonus' => $bonus, 'valeur' => $valeur];
                    }
                }
            }
        }

        return $details;
    }

    public function getCompetenceFamily(): CompetenceFamily
    {
        if (!isset($this->competenceFamily)) {
            throw new RuntimeException('Competence family is not set');
        }

        return $this->competenceFamily;
    }

    public function setCompetenceFamily(?CompetenceFamily $competenceFamily): self
    {
        $this->competenceFamily = $competenceFamily;

        return $this;
    }

    /** @param array<string, mixed> $conditions */
    protected function isValidConditions(Personnage|CompetenceFamily $entity, array $conditions): bool
    {
        return $this->conditionService->isValidConditions($entity, $conditions, $this);
    }

    public function isNormale(Classe $classe, CompetenceFamily $competenceFamily): bool
    {
        return $this->isCompetenceFamilyTypeOf('normale', $classe, $competenceFamily);
    }

    private function isCompetenceFamilyTypeOf(string $type, Classe $classe, CompetenceFamily $competenceFamily): bool
    {
        if (!isset(self::$classesCompetencesFamilies[(int) $classe->getId()][$type])) {
            self::$classesCompetencesFamilies[(int) $classe->getId()][$type] = match ($type) {
                'normale' => $classe->getCompetenceFamilyNormales(),
                'meconnue' => ['*'], // not in others
                'creation' => $classe->getCompetenceFamilyCreations(),
                'favorite' => $classe->getCompetenceFamilyFavorites(),
                default => [],
            };
        }

        if ('meconnue' === $type) {
            return (
                !$this->isCompetenceFamilyTypeOf('normale', $classe, $competenceFamily)
                && !$this->isCompetenceFamilyTypeOf('favorite', $classe, $competenceFamily)
                && !$this->isCompetenceFamilyTypeOf('creation', $classe, $competenceFamily)
            );
        }

        /** @var CompetenceFamily $competenceFamilyType */
        foreach (self::$classesCompetencesFamilies[(int) $classe->getId()][$type] as $competenceFamilyType) {
            if ($competenceFamily->getId() === $competenceFamilyType->getid()) {
                return true;
            }
        }

        return false;
    }

    public function getClasse(): Classe
    {
        if (!isset($this->classe)) {
            throw new RuntimeException('Classe is not set');
        }

        return $this->classe;
    }

    public function setClasse(?Classe $classe): self
    {
        $this->classe = $classe;

        return $this;
    }

    public function getCompetenceLevel(): Level
    {
        if (!isset($this->competenceLevel)) {
            throw new RuntimeException('Competence level is not set');
        }

        return $this->competenceLevel;
    }

    public function setCompetenceLevel(?Level $competenceLevel): self
    {
        $this->competenceLevel = $competenceLevel;

        return $this;
    }

    public function isMeconnue(Classe $classe, CompetenceFamily $competenceFamily): bool
    {
        return $this->isCompetenceFamilyTypeOf('meconnue', $classe, $competenceFamily);
    }

    public function getApprentissageBonusCout(): int
    {
        return \count($this->getPersonnage()->getApprentissage($this->getCompetence()));
    }

    final public function addError(string $error, ?int $code = null): void
    {
        $code ? ($this->errors[$code] = $error) : ($this->errors[] = $error);
    }

    /**
     * Étendre cette méthode et appeler $this->addError() au besoin.
     */
    protected function validateApprendre(): void
    {
    }

    final public function hasErrors(): bool
    {
        return !empty($this->errors);
    }

    /**
     * Consomme les points d'xp d'un personnage et historise l'usage
     * Si le cout vaut 0 alors la compétence a été offerte.
     */
    public function consumeXP(int $cout): self
    {
        $this->getPersonnage()->setXp($this->getPersonnage()->getXp() - $cout);

        $historique = new ExperienceUsage();
        $historique->setOperationDate(new DateTime('NOW'));
        $historique->setXpUse($cout);
        $historique->setCompetence($this->getCompetence());
        $historique->setPersonnage($this->getPersonnage());
        $this->entityManager->persist($historique);
        $this->experienceUsage = $historique;

        // Keep other learning for the next level
        $cost = $this->getCompetenceCout(true) - $this->getBonusCout(); // can be < 0 if the bonus is too high
        $apprentissagesAvailable = $this->getPersonnage()->getApprentissage($this->getCompetence());

        while ($cost >= 0) {
            --$cost;
            if (!($apprentissage = $apprentissagesAvailable->current())) {
                break;
            }
            $apprentissage->setDateUsage(new DateTime('NOW'));
            $apprentissage->setExperienceUsage($historique);
            $this->entityManager->persist($apprentissage);
            $apprentissagesAvailable->next();
        }

        return $this;
    }

    /**
     * Donne les bonus de la compétence au personnage.
     */
    final public function giveBonus(): void
    {
        if (!$this->canGetBonus()) {
            return;
        }

        $this->give();
    }

    /**
     * Détermine si le personnage peut recevoir des bonus.
     */
    public function canGetBonus(): bool
    {
        return $this->hasBonus();
    }

    /**
     * Indique si une class de compétence héritée donne droit à des bonus.
     */
    public function hasBonus(): bool
    {
        return $this->hasBonus;
    }

    protected function give(): void
    {
        throw new RuntimeException('Method "give" is not implemented for competence:' . static::class);
    }

    protected function getExperienceUsage(): ?ExperienceUsage
    {
        return $this->experienceUsage;
    }

    public function addRenomme(int $value, string $explication): self
    {
        $this->getPersonnage()->addRenomme($value);
        $renommeHistory = new RenommeHistory();
        $renommeHistory->setRenomme($value);
        $renommeHistory->setExplication($explication);
        $renommeHistory->setPersonnage($this->getPersonnage());
        $renommeHistory->setExperienceUsage($this->getExperienceUsage());
        $this->entityManager->persist($renommeHistory);

        return $this;
    }

    public function getCompetenceService(Competence $competence): self
    {
        $service = match ($competence->getCompetenceFamily()?->getCompetenceFamilyType()?->value) {
            CompetenceFamilyType::PRIESTHOOD->value => $this->getService(PretriseService::class),
            CompetenceFamilyType::NOBILITY->value => $this->getService(NoblesseService::class),
            CompetenceFamilyType::ALCHEMY->value => $this->getService(AlchimieService::class),
            CompetenceFamilyType::MAGIC->value => $this->getService(MagieService::class),
            CompetenceFamilyType::CRAFTSMANSHIP->value => $this->getService(ArtisantService::class),
            CompetenceFamilyType::LITERATURE->value => $this->getService(LitteratureService::class),
            default => $this,
        };

        return $service->setCompetence($competence);
    }

    public function getService(string $class): self
    {
        /** @var self $service */
        $service = new $class($this->entityManager, $this->urlGenerator, $this->security, $this->conditionService);

        return $service;
    }

    /** @return array<int|string, string> */
    final public function getErrors(): array
    {
        return $this->errors;
    }

    final public function getErrorsAsString(): string
    {
        return implode(', ' . \PHP_EOL, $this->errors);
    }

    /**
     * @return ArrayCollection<int, Competence>
     */
    public function getOrigineBonusCompetences(?Personnage $personnage = null): ArrayCollection
    {
        $competences = new ArrayCollection();
        $personnage ??= $this->getPersonnage();

        foreach ($personnage->getOrigine()?->getValideOrigineBonus() ?? [] as $origineBonus) {
            $bonus = $origineBonus->getBonus();
            if (null !== $bonus && $bonus->isCompetence() && null !== $bonus->getCompetence() && $personnage->isOrigineBonusActive($bonus)) {
                $competences->add($bonus->getCompetence());
            }
        }

        return $competences;
    }

    public function isCreation(Classe $classe, CompetenceFamily $competenceFamily): bool
    {
        return $this->isCompetenceFamilyTypeOf('creation', $classe, $competenceFamily);
    }

    public function isFavorite(Classe $classe, CompetenceFamily $competenceFamily): bool
    {
        return $this->isCompetenceFamilyTypeOf('favorite', $classe, $competenceFamily);
    }

    /**
     * Retire la compétence : l'usage qui l'a payée est rayé et exactement son XP est rendue. Sans usage à rayer
     * (compétence offerte) ou sur demande de retrait gratuit d'une compétence payée, rien n'est rendu et un gain
     * nul garde la trace du retrait.
     *
     * @param bool $gratuite ne rien rendre
     *
     * @param ExperienceUsage|null $cible    achat visé par l'admin ; par défaut le plus récent
     * @param bool                 $horsOrdre retrait d'un autre achat que le dernier : les déclencheurs sans lien
     *                                        sont conservés, rien ne dit qu'ils viennent de cet achat
     *
     * @return int XP rendue
     */
    public function removeCompetence(bool $gratuite = false, ?ExperienceUsage $cible = null, bool $horsOrdre = false): int
    {
        $this->repliSansLien = !$horsOrdre;

        return (int) $this->entityManager->wrapInTransaction(function () use ($gratuite, $cible): int {
            $personnage = $this->getPersonnage();
            $competence = $this->getCompetence();
            // À lire avant de retirer la compétence et d'écrire un gain.
            $usage = $cible ?? $personnage->getUsageARembourser($competence);
            $rendu = 0;

            // Achat en double, ou compétence déjà absente de la fiche : on rend l'XP, les effets restent.
            if (null !== $cible && (!$personnage->getCompetences()->contains($competence) || \count($personnage->getAchatsActifs($competence)) > 1)) {
                return $this->rembourserSeul($cible);
            }

            $personnage->removeCompetence($competence);
            $competence->removePersonnage($personnage);

            if (null === $usage || $gratuite && $usage->getXpUse() > 0) {
                $this->giveXP(self::COUT_GRATUIT, 'Suppression de la compétence ' . $competence->getLabel());
            } else {
                $rendu = $this->rembourser($usage);
            }

            // removeRules() retrouve les déclencheurs de cet achat par son usage.
            $this->experienceUsage = $usage;
            $this->removeBonus();

            $this->entityManager->persist($competence);
            $this->entityManager->persist($personnage);

            return $rendu;
        });
    }

    /** Raye l'achat, rend son XP et son apprentissage. */
    private function rembourser(ExperienceUsage $usage): int
    {
        $personnage = $this->getPersonnage();
        $rendu = (int) $usage->getXpUse();
        $usage->setDeletedAt(new DateTime('NOW'));
        $personnage->setXp($personnage->getXp() + $rendu);
        $this->rendreApprentissages($usage);

        return $rendu;
    }

    private function rembourserSeul(ExperienceUsage $usage): int
    {
        $rendu = $this->rembourser($usage);
        foreach ($this->getPersonnage()->getPersonnageTriggers() as $trigger) {
            if ($trigger->getExperienceUsage() === $usage && !$trigger->isDone() && !$trigger->isDeleted() && PersonnageTrigger::SOURCE_ACHAT !== $trigger->getSource()) {
                $trigger->consume('Compétence retirée');
            }
        }

        $this->entityManager->persist($this->getPersonnage());

        return $rendu;
    }

    /** L'apprentissage utilisé pour cet achat redevient disponible. */
    private function rendreApprentissages(ExperienceUsage $usage): void
    {
        foreach ($this->getPersonnage()->getApprentissages() as $apprentissage) {
            if ($apprentissage->getExperienceUsage() === $usage) {
                $apprentissage->setDateUsage(null);
                $apprentissage->setExperienceUsage(null);
            }
        }
    }

    public function giveXP(int $cout, string $explanation): self
    {
        $this->getPersonnage()->setXp($this->getPersonnage()->getXp() + $cout);

        $historique = new ExperienceGain();
        $historique->setOperationDate(new DateTime('NOW'));
        $historique->setXpGain($cout);
        $historique->setExplanation($explanation);
        $historique->setPersonnage($this->getPersonnage());
        $this->entityManager->persist($historique);

        return $this;
    }

    final public function removeBonus(): void
    {
        if (!$this->canGetBonus()) {
            return;
        }

        $this->remove();
    }

    protected function remove(): void
    {
        throw new RuntimeException('Method "remove" is not implemented for competence:' . static::class);
    }

    public function removeRenomme(int $value, string $explication): self
    {
        if ($value > 0) {
            $value *= -1;
        }
        $this->getPersonnage()->removeRenomme($value);
        $renommeHistory = new RenommeHistory();
        $renommeHistory->setDate(new DateTime('NOW'));
        $renommeHistory->setRenomme($value);
        $renommeHistory->setExplication($explication);
        $renommeHistory->setPersonnage($this->getPersonnage());
        $this->entityManager->persist($renommeHistory);

        return $this;
    }

    /** @param array<int, array<string, int>> $rules */
    protected function applyRules(array $rules): void
    {
        $rule = $rules[$this->getCompetence()->getLevel()?->getIndex() ?? -1] ?? [];
        if (empty($rule)) {
            return;
        }
        foreach ($rule as $tagName => $nb) {
            while ($nb-- > 0) {
                $trigger = new PersonnageTrigger();
                $trigger->setPersonnage($this->getPersonnage());
                $trigger->setTag($tagName);
                $trigger->setDone(false);
                $trigger->setCreatedAt(new DateTime());
                $trigger->setExperienceUsage($this->getExperienceUsage());
                $this->entityManager->persist($trigger);
            }
        }
    }

    /**
     * Retire les déclencheurs que applyRules() a donnés pour le niveau : pour chaque tag, au plus le nombre prévu
     * de déclencheurs encore en attente (ni faits ni consommés), les plus récents d'abord. Les choix déjà faits et
     * les achats de Littérature (traités par LitteratureService) ne sont pas touchés. Quand des déclencheurs sont
     * rattachés à l'usage retiré, eux seuls sont concernés.
     *
     * @param array<int, array<string, int>> $rules
     */
    protected function removeRules(array $rules): void
    {
        $rule = $rules[$this->getCompetence()->getLevel()?->getIndex() ?? -1] ?? [];
        if (empty($rule)) {
            return;
        }

        // Les déclencheurs de règle n'ont pas de source : deux déclencheurs en attente du même tag donnés par deux
        // compétences sont le même choix pour le joueur, en consommer un ou l'autre revient au même.
        // Ordre inverse de la collection (ordre d'id) : les plus récents d'abord.
        $enAttente = array_reverse(array_filter(
            $this->getPersonnage()->getPersonnageTriggers()->toArray(),
            static fn (PersonnageTrigger $trigger): bool => !$trigger->isDone() && !$trigger->isDeleted() && PersonnageTrigger::SOURCE_ACHAT !== $trigger->getSource(),
        ));

        $usage = $this->getExperienceUsage();
        $rattache = static fn (PersonnageTrigger $trigger): bool => null !== $usage && $trigger->getExperienceUsage() === $usage;
        if ($this->getPersonnage()->getPersonnageTriggers()->exists(static fn (int $i, PersonnageTrigger $trigger): bool => $rattache($trigger))) {
            foreach (array_filter($enAttente, $rattache) as $trigger) {
                $trigger->consume('Compétence retirée');
            }

            return;
        }

        if (!$this->repliSansLien) {
            return;
        }

        // Achat sans lien (antérieur au suivi) : ne pas toucher aux déclencheurs d'un autre achat.
        $enAttente = array_filter($enAttente, static fn (PersonnageTrigger $trigger): bool => null === $trigger->getExperienceUsage());

        foreach ($rule as $tagName => $nb) {
            foreach ($enAttente as $trigger) {
                if ($nb <= 0) {
                    break;
                }

                $tag = $trigger->getTag();
                if (($tag instanceof TriggerType ? $tag->value : $tag) !== $tagName) {
                    continue;
                }

                $trigger->consume('Compétence retirée');
                --$nb;
            }
        }
    }
}
