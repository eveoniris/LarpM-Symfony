<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeInterface;
use DateTimeImmutable;
use App\Enum\BonusPeriode;
use App\Enum\CompetenceFamilyType;
use App\Enum\DocumentType;
use App\Enum\FolderType;
use App\Enum\LangueSourceType;
use App\Enum\LevelType;
use App\Enum\PersonnageBonusSource;
use App\Enum\TriggerType;
use App\Repository\PersonnageRepository;
use App\Service\FileUploader;
use App\Service\XpReportCalculateur;
use App\Trait\EntityFileUploadTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Entity;
use Exception;
use Override;
use Stringable;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Constraints as Assert;

#[Entity(repositoryClass: PersonnageRepository::class)]
class Personnage extends BasePersonnage implements Stringable
{
    use EntityFileUploadTrait;

    public Personnage $personnageChoosen;

    // For some FormBuilder search
    #[Assert\File(maxSize: 6_000_000)]
    #[Assert\Image(minWidth: 200, minHeight: 200)]
    protected ?UploadedFile $file;
    protected bool $isCreation = false;
    private ?BaseGroupeGn $baseGroupeGn = null;

    /**
     * Constructeur.
     */
    public function __construct()
    {
        parent::__construct();
        $this->setXp(0);
        $this->setVivant(true);
        $this->initFile();
    }

    public function initFile(): self
    {
        return $this
            ->setDocumentType(DocumentType::Photos)
            ->setFolderType(FolderType::Trombine)
            // DocumentUrl is set to 255 maxLength, UniqueId is 23 length, extension is 4
            ->setFilenameMaxLength(255 - 24 - 4);
    }

    public function getDocumentUrl(): ?string
    {
        return $this->getTrombineUrl() ?: null;
    }

    /**
     * Affichage.
     */
    public function __toString(): string
    {
        return (string) $this->getPublicName();
    }

    /**
     * Apprentissages que ce personnage a donnés, sans les supprimés.
     *
     * @return list<PersonnageApprentissage>
     */
    public function getApprentissagesDonnes(): array
    {
        return array_values(array_filter($this->getapprentissageEnseignants()->toArray(), static fn (PersonnageApprentissage $apprentissage): bool => null === $apprentissage->getDeletedAt()));
    }

    /**
     * Chronologie saisie et apprentissages reçus (utilisés ou non), fusionnés à l'affichage et triés par année.
     * À année égale, les évènements saisis passent en premier ; sans année, en dernier.
     *
     * @return list<array{annee: ?int, evenement: ?PersonnageChronologie, apprentissage: ?PersonnageApprentissage}>
     */
    public function getChronologieAvecApprentissages(): array
    {
        $lignes = [];
        foreach ($this->getPersonnageChronologie() as $evenement) {
            $lignes[] = ['annee' => $evenement->getAnnee(), 'evenement' => $evenement, 'apprentissage' => null];
        }

        foreach ($this->getApprentissages() as $apprentissage) {
            $lignes[] = [
                'annee' => $apprentissage->getDateEnseignement(),
                'evenement' => null,
                'apprentissage' => $apprentissage,
            ];
        }

        usort($lignes, static fn (array $a, array $b): int => ($a['annee'] ?? PHP_INT_MAX) <=> ($b['annee'] ?? PHP_INT_MAX));

        return $lignes;
    }

    /**
     * Fourni le surnom si celui-ci a été précisé
     * sinon fourni le nom.
     */
    public function getPublicName(): string
    {
        if ('' !== $this->getSurnom() && '0' !== $this->getSurnom()) {
            return $this->getSurnom();
        }

        return $this->getNom();
    }

    /**
     * Ajoute des points d'héroisme à un personnage.
     */
    public function addHeroisme(int $heroisme): static
    {
        $this->setHeroisme($this->getHeroisme() + $heroisme);

        return $this;
    }

    /**
     * Fourni le score d'héroïsme.
     */
    public function getHeroisme(): int
    {
        $heroisme = 0;

        if ($this->getCompetenceNiveau(CompetenceFamilyType::AGILITY) >= LevelType::INITIATED->getIndex()) {
            ++$heroisme;
        }

        if ($this->getCompetenceNiveau(CompetenceFamilyType::ONE_HANDED_WEAPON) >= LevelType::EXPERT->getIndex()) {
            ++$heroisme;
        }

        if ($this->getCompetenceNiveau(CompetenceFamilyType::TWO_HANDED_WEAPON) >= LevelType::INITIATED->getIndex()) {
            ++$heroisme;
        }

        if ($this->getCompetenceNiveau(CompetenceFamilyType::PROTECTION) >= LevelType::MASTER->getIndex()) {
            ++$heroisme;
        }

        if ($this->getCompetenceNiveau(CompetenceFamilyType::SAVAGERY) >= LevelType::APPRENTICE->getIndex()) {
            ++$heroisme;
        }

        foreach ($this->getHeroismeHistories() as $heroismeHistory) {
            $heroisme += $heroismeHistory->getHeroisme();
        }

        return $heroisme;
    }

    /**
     * Fourni le niveau d'une compétence d'un personnage.
     */
    public function getCompetenceNiveau(string|CompetenceFamilyType $label): int
    {
        if ($label instanceof CompetenceFamilyType) {
            $competences = $this->getCompetencesFromFamilyType($label);
        } elseif ($type = CompetenceFamilyType::getFromLabel($label)) {
            $competences = $this->getCompetencesFromFamilyType($type);
        } else {
            $competences = $this->getCompetencesByFamilyLabel($label);
        }

        $niveau = 0;
        foreach ($competences as $competence) {
            $niveau = max($niveau, $competence->getLevel()?->getIndex());
        }

        return $niveau;
    }

    /**
     * @return Competence[]
     */
    public function getCompetencesFromFamilyType(CompetenceFamilyType $type): array
    {
        $competences = [];
        try {
            foreach ($this->getCompetences() as $competence) {
                if ($competence->getCompetenceFamily()?->getId() !== $type->getId()) {
                    continue;
                }

                $competences[] = $competence;
            }
        } catch (Exception $e) {
            // LOG $e ?
        }

        return $competences;
    }

    /** @return array<int, Competence> */
    public function getCompetencesByFamilyLabel(string $label): array
    {
        $competences = [];
        try {
            foreach ($this->getCompetences() as $competence) {
                if ($competence->getLabel() !== $label) {
                    continue;
                }

                $competences[] = $competence;
            }
        } catch (Exception $e) {
            // LOG $e ?
        }

        return $competences;
    }

    public function getLabel(): string
    {
        return $this->getIdName();
    }

    public function getIdName(): string
    {
        return $this->getId() . ' - ' . $this->getNameSurname();
    }

    public function getNameSurname(): string
    {
        return $this->getNom() . (empty(trim($this->getSurnom())) ? '' : ' - ') . $this->getSurnom();
    }

    /**
     * Ajoute des points de pugilat à un personnage.
     */
    public function addPugilat(int $pugilat): static
    {
        $this->setPugilat((int) ($this->getPugilat() + $pugilat));

        return $this;
    }

    /**
     * Fourni le score de pugilat.
     */
    public function getPugilat(): int|float
    {
        if (isset($this->pugilat)) {
            return $this->pugilat;
        }

        $this->pugilat = (int) (
            1
            + $this->getCompetencePugilat(CompetenceFamilyType::AGILITY)
            + $this->getCompetencePugilat(CompetenceFamilyType::RANGED_WEAPONS)
            + $this->getCompetencePugilat(CompetenceFamilyType::ONE_HANDED_WEAPON)
            + $this->getCompetencePugilat(CompetenceFamilyType::TWO_HANDED_WEAPON)
            + $this->getCompetencePugilat(CompetenceFamilyType::POLEARMS)
            + $this->getCompetencePugilat(CompetenceFamilyType::ARMOR)
            + $this->getCompetencePugilat(CompetenceFamilyType::SNEAK_ATTACK)
            + $this->getCompetencePugilat(CompetenceFamilyType::PROTECTION)
            + $this->getCompetencePugilat(CompetenceFamilyType::RESISTANCE)
            + $this->getCompetencePugilat(CompetenceFamilyType::SAVAGERY)
            + $this->getCompetencePugilat(CompetenceFamilyType::STRATEGY)
            + $this->getCompetencePugilat(CompetenceFamilyType::SURVIVAL)
        );

        // Forge au niveau Initié ajoute 5 points
        if ($this->getCompetenceNiveau(CompetenceFamilyType::FORGE) >= 2) {
            $this->pugilat += 5;
        }

        // Sauvagerie au niveau Initié ajoute 5 points
        if ($this->getCompetenceNiveau(CompetenceFamilyType::SAVAGERY) >= 2) {
            $this->pugilat += 5;
        }

        foreach ($this->getPugilatHistories() as $pugilatHistory) {
            $this->pugilat += $pugilatHistory->getPugilat();
        }

        return $this->pugilat;
    }

    /**
     * Fourni le niveau d'une compétence pour le score de pugilat.
     */
    public function getCompetencePugilat(CompetenceFamilyType|string $label): int|float
    {
        $niveau = 0;
        foreach ($this->getCompetences() as $competence) {
            if ($label instanceof CompetenceFamilyType && $competence->getCompetenceFamily()?->getCompetenceFamilyType()?->getId() === $label->getId()) {
                $niveau += $competence->getLevel()?->getIndex();
            } elseif ($label instanceof CompetenceFamilyType && $competence->getCompetenceFamily()?->getId() === $label->getId()) {
                $niveau += $competence->getLevel()?->getIndex();
            } elseif ($competence->getCompetenceFamily()?->getLabel() === $label) {
                $niveau += $competence->getLevel()?->getIndex();
            }
        }

        return $niveau;
    }

    /**
     * Ajoute des points de renomme à un personnage.
     */
    public function addRenomme(int $renomme): static
    {
        $this->setRenomme($this->getRenomme() + $renomme);

        return $this;
    }

    /**
     * Fourni le score de Renommée.
     *
     * @override BasePersonnage::getRenomme()
     */
    public function getRenomme(): int
    {
        // $renomme = $this->renomme ?? 0;
        $renomme = 0;

        foreach ($this->getRenommeHistories() as $renommeHistory) {
            $renomme += $renommeHistory->getRenomme();
        }

        return $renomme;
    }

    /**
     * Ajoute des points d'experience à un personnage.
     *
     * @param int $xp
     */
    public function addXp($xp): static
    {
        $this->setXp($this->getXp() + $xp);

        return $this;
    }

    /**
     * Gains d'XP comptés (ceux retirés par un admin restent en base mais sont écartés).
     *
     * @return Collection<int, ExperienceGain>
     */
    #[Override]
    public function getExperienceGains(): Collection
    {
        return $this->experienceGains->filter(static fn (ExperienceGain $gain): bool => !$gain->isDeleted());
    }

    /**
     * Triggers non consommés (les triggers supprimés logiquement restent dans l'historique).
     *
     * @return Collection<int, PersonnageTrigger>
     */
    #[Override]
    public function getPersonnageTriggers(): Collection
    {
        return $this->personnageTriggers->filter(static fn (PersonnageTrigger $trigger): bool => !$trigger->isDeleted());
    }

    /**
     * Historique complet : triggers actifs et consommés.
     *
     * @return Collection<int, PersonnageTrigger>
     */
    public function getAllPersonnageTriggers(): Collection
    {
        return $this->personnageTriggers;
    }

    /** @return ArrayCollection<int, PersonnageTrigger> */
    public function getActiveTriggers(): ArrayCollection
    {
        $all = new ArrayCollection();
        /** @var PersonnageTrigger $personnageTrigger */
        foreach ($this->getPersonnageTriggers() as $personnageTrigger) {
            if ($personnageTrigger->isDone()) {
                continue;
            }

            $all->add($personnageTrigger);
        }

        return $all;
    }

    /** @return Collection<int, PersonnageApprentissage> */
    public function getApprentissage(Competence $competence): Collection
    {
        $apprentissages = new ArrayCollection();

        /** @var PersonnageApprentissage $apprentissage */
        foreach ($this->getApprentissages() as $apprentissage) {
            // Get available one for a bonus and prefer to use FamilyType instead of if (null === $apprentissage->getDateUsage() && $apprentissage->getCompetence()?->getId() === $competence->getId()) {
            if (!(null === $apprentissage->getDateUsage() && $apprentissage->getCompetence()?->getCompetenceFamily()?->getId() === $competence->getCompetenceFamily()?->getId())) {
                continue;
            }

            $apprentissages->add($apprentissage);
        }

        return $apprentissages;
    }

    /**
     * Fourni les backgrounds du personnage en fonction de la visibilitée.
     *
     * @return Collection<int, Background>
     */
    public function getBackgrounds(?string $visibility = null): Collection
    {
        $backgrounds = new ArrayCollection();
        foreach ($this->getPersonnageBackgrounds() as $background) {
            if (null != $visibility) {
                if ($background->getVisibility() == $visibility) {
                    $backgrounds->add($background);
                }
            } else {
                $backgrounds->add($background);
            }
        }

        return $backgrounds;
    }

    public function getBaseGroupeGn(): ?BaseGroupeGn
    {
        return $this->baseGroupeGn;
    }

    public function getCompetenceLevel(Competence $competence): ?Level
    {
        return $competence->getLevel();
    }

    public function getCompetenceTypeLevel(string $type): ?Level
    {
        $level = null;

        if (!($famillyType = CompetenceFamilyType::getFromLabel($type))) {
            return $level;
        }

        $niveau = 0;
        foreach ($this->getCompetencesFromFamilyType($famillyType) as $competence) {
            $index = $competence->getLevel()?->getIndex();

            if (null === $level || $niveau < (int) $index) {
                $niveau = (int) $index;
                $level = $competence->getLevel();
            }
        }

        return $level;
    }

    /**
     * Fourni le détail d'héroïsme à afficher.
     *
     * @return mixed[]
     */
    public function getDisplayHeroisme(): array
    {
        $heroismeHistories = [...$this->getHeroismeHistories()];

        $config = [
            [CompetenceFamilyType::AGILITY, LevelType::INITIATED->getIndex(), 1],
            [CompetenceFamilyType::ONE_HANDED_WEAPON, LevelType::EXPERT->getIndex(), 1],
            [CompetenceFamilyType::TWO_HANDED_WEAPON, LevelType::INITIATED->getIndex(), 1],
            [CompetenceFamilyType::FORGE, LevelType::MASTER->getIndex(), 1],
            [CompetenceFamilyType::PROTECTION, LevelType::MASTER->getIndex(), 1],
            [CompetenceFamilyType::SAVAGERY, LevelType::APPRENTICE->getIndex(), 1],
        ];

        foreach ($config as [$family, $level, $value]) {
            $competence = $this->getHightestCompetence($family);
            $competenceLevel = $competence?->getLevel()?->getIndex();

            if ($competenceLevel >= $level) {
                $heroismeHistory = new HeroismeHistory();
                $heroismeHistory->setHeroisme($value);
                // TODO ? get PersonnageComptence Learn Date (not saved yet) $heroismeHistory->setDate($competence->getDate());
                $heroismeHistory->setExplication(\sprintf('Compétence %s niveau %d', strtolower($family->getLabel()), $competenceLevel));
                $heroismeHistories[] = $heroismeHistory;
            }
        }

        return $heroismeHistories;
    }

    public function getHightestCompetence(CompetenceFamilyType $family): ?Competence
    {
        $hightestNiveau = 0;
        $hightestCompetence = null;
        foreach ($this->getCompetencesFromFamilyType($family) as $competence) {
            $niveau = $competence->getLevel()?->getIndex();
            if ($niveau > $hightestNiveau) {
                $hightestNiveau = $niveau;
                $hightestCompetence = $competence;
            }
        }

        return $hightestCompetence;
    }

    /**
     * Fourni le détail de pugilat à afficher.
     *
     * @return array<int, mixed>
     */
    public function getDisplayPugilat(): array
    {
        $pugilatHistories = [...$this->getPugilatHistories()];

        $pugilatHistory = new PugilatHistory();
        $pugilatHistory->setPugilat(1);
        $pugilatHistory->setExplication('Score de base');
        $pugilatHistories[] = $pugilatHistory;

        $config = [
            [CompetenceFamilyType::AGILITY, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::RANGED_WEAPONS, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::ONE_HANDED_WEAPON, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::TWO_HANDED_WEAPON, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::POLEARMS, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::ARMOR, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::FORGE, LevelType::INITIATED->getIndex(), 5],
            [CompetenceFamilyType::SNEAK_ATTACK, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::PROTECTION, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::RESISTANCE, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::STRATEGY, LevelType::APPRENTICE->getIndex(), null],
            [CompetenceFamilyType::SURVIVAL, LevelType::APPRENTICE->getIndex(), null],
            [
                CompetenceFamilyType::SAVAGERY,
                LevelType::APPRENTICE->getIndex(),
                static fn (int $niveau, int $pugilat) => $niveau >= 2 ? $pugilat + 5 : $pugilat,
            ],
        ];

        /**
         * @var CompetenceFamilyType $family
         */
        foreach ($config as [$family, $level, $value]) {
            $competenceLevel = $this->getCompetenceNiveau($family);
            $competencePugilat = $this->getCompetencePugilat($family);

            if ($competenceLevel >= $level) {
                $pugilatHistory = new PugilatHistory();
                if (\is_callable($value)) {
                    $pugilatHistory->setPugilat((int) $value($competenceLevel, (int) $competencePugilat));
                } else {
                    $pugilatHistory->setPugilat((int) ($value ?? $competencePugilat));
                }
                $pugilatHistory->setExplication(\sprintf('Compétence %s niveau %d', strtolower($family->getLabel()), $competenceLevel));
                $pugilatHistories[] = $pugilatHistory;
            }
        }

        return $pugilatHistories;
    }

    /**
     * Retourne le score d'energie vitale.
     */
    public function getEnergieVitale(): int
    {
        $user = $this->getUser();
        if (!$user) {
            return 1;
        }

        if ($user->getAgeJoueur() < 18) {
            return 0;
        }

        $vitale = 1;
        foreach ($this->getEspeces() as $espece) {
            if ($espece->getEnergieVitale() !== null) {
                $vitale = max($vitale, $espece->getEnergieVitale());
            }
        }

        return $vitale;
    }

    public function getFilename(): ?string
    {
        return $this->getTrombineUrl();
    }

    public function handleUpload(
        FileUploader $fileUploader,
        DocumentType $docType = DocumentType::Photos,
        FolderType $folderType = FolderType::Trombine,
    ): void {
        // la propriété « file » peut être vide si le champ n'est pas requis
        if (empty($this->file)) {
            return;
        }

        // Doctrine n'appelle jamais le constructeur lors de l'hydratation d'une entité existante,
        // donc initFile() (appelé dans __construct()) n'a pas forcément tourné pour ce Personnage.
        $this->initFile();

        $fileUploader->upload($this->file, $folderType, $docType, null, $this->getFilenameMaxLength());

        // Try Rezise

        $this->setTrombineUrl($fileUploader->getStoredFileName());

        // « nettoie » la propriété « file » comme vous n'en aurez plus besoin
        $this->file = null;
    }

    public function getFirstParticipantGnGroupe(): ?Groupe
    {
        $participant = $this->getFirstParticipant();
        if ($participant?->getGn()?->getLabel() === $participant?->getGroupeGn()?->getGn()?->getLabel()) {
            return $participant?->getGroupeGn()?->getGroupe();
        }

        return null;
    }

    /**
     * Participation la plus ancienne (date de début du GN, puis id), indépendamment de l'ordre de la collection.
     */
    public function getFirstParticipant(): ?Participant
    {
        $first = null;
        foreach ($this->getParticipants() as $participant) {
            if (null !== $first && !$this->isParticipantOlder($participant, $first)) {
                continue;
            }

            $first = $participant;
        }

        return $first;
    }

    /**
     * Décision enregistrée du bonus d'origine : une ligne personnage_bonus (source ORIGINE) par bonus NATIVE,
     * ACTIVE si acquis, DELETED si refusé. Vide tant qu'aucune décision n'a été prise.
     *
     * @return list<PersonnageBonus>
     */
    public function getOrigineBonusDecisions(): array
    {
        return array_values(array_filter($this->getPersonnageBonus()->toArray(), static fn (PersonnageBonus $row): bool => PersonnageBonusSource::ORIGINE === $row->getSource()));
    }

    /**
     * Le bonus d'origine (ou le bonus $bonus) est-il acquis ?
     *
     * Une décision enregistrée à la première participation fait foi, quelle que soit l'évolution ultérieure des fiefs.
     * Un bonus NATIVE n'est acquis que s'il figure parmi les lignes acquises ; les autres suivent la décision globale.
     * Sans décision enregistrée, on retombe sur l'ancien calcul (transitoire, jusqu'à la reprise des anciens PJ).
     */
    public function isOrigineBonusActive(?Bonus $bonus = null): bool
    {
        $decisions = $this->getOrigineBonusDecisions();
        if ([] === $decisions) {
            return $this->isOrigineBonusActiveLegacy();
        }

        $specific = null !== $bonus && BonusPeriode::NATIVE === $bonus->getPeriode();

        return array_any($decisions, static fn (PersonnageBonus $row): bool => $row->isValid() && (!$specific || $row->getBonus()?->getId() === $bonus->getId()));
    }

    /**
     * Ancien calcul : le bonus d'origine compense l'absence de langue gratuite du groupe, il n'est acquis que si
     * le personnage a au moins une participation et que son premier groupe de jeu a la même origine que lui.
     * Sans groupe lors de la première participation, il n'y a rien à compenser : le bonus est conservé.
     *
     * Transitoire : public uniquement pour la commande de reprise (comparaison ancien / nouveau calcul).
     */
    public function isOrigineBonusActiveLegacy(): bool
    {
        $firstParticipant = $this->getFirstParticipant();
        if (null === $firstParticipant) {
            return false;
        }

        $firstGroupOrigin = $this->getFirstParticipantGnGroupe()?->getTerritoire()?->getId();

        return null === $firstGroupOrigin || $firstGroupOrigin === $this->getOrigine()?->getId();
    }

    /**
     * La participation candidate est plus ancienne (date de début du GN, puis id ; sans date ou sans id : après).
     */
    public function isParticipantOlder(Participant $candidate, Participant $current): bool
    {
        $candidateDate = $candidate->getGn()->getDateDebut();
        $currentDate = $current->getGn()->getDateDebut();

        if ($candidateDate != $currentDate) {
            if (null === $candidateDate || null === $currentDate) {
                return null !== $candidateDate; // les GN sans date passent après les autres
            }

            return $candidateDate < $currentDate;
        }

        // Une participation pas encore enregistrée (sans id) passe après les autres.
        return ($candidate->hasId() ? $candidate->getId() : \PHP_INT_MAX) < ($current->hasId() ? $current->getId() : \PHP_INT_MAX);
    }

    public function getFullLabel(): string
    {
        return $this->getLabel();
    }

    /**
     * Fourni tous les gns auquel participe un personnage.
     *
     * @return Collection<int, Gn>
     */
    public function getGns(): Collection
    {
        $gns = new ArrayCollection();

        if ($this->getUser()) {
            foreach ($this->getUser()->getParticipants() as $participant) {
                if (!$participant->getBillet()) {
                    continue;
                }

                $gns->add($participant->getGn());
            }
        }

        return $gns;
    }

    public function getGroupeByLabel(string $gnLabel): ?Groupe
    {
        if ($this->getUser()) {
            foreach ($this->getUser()->getParticipants() as $participant) {
                if ($participant->getBillet() && $participant->getGn()->getLabel() == $gnLabel && $participant->getPersonnage() == $this) {
                    return $participant->getGroupeGn()->getGroupe();
                }
            }
        }

        return null;
    }

    public function getIdentityByLabel(string $gnLabel): string
    {
        $groupeLabel = null;
        $nomGn = $gnLabel;
        if ($this->getUser()) {
            foreach ($this->getUser()->getParticipants() as $participant) {
                if (!($participant->getBillet() && $participant->getGn()->getLabel() == $gnLabel && $participant->getPersonnage() == $this)) {
                    continue;
                }

                $groupeGn = $participant->getGroupeGn();
                if (null != $groupeGn) {
                    $groupeLabel = $groupeGn->getGroupe()->getNom();
                }
            }
        }

        $identity = $this->getPublicName() . ' (';
        if ($groupeLabel) {
            $identity .= $nomGn . ' - ' . $groupeLabel;
        } else {
            $identity .= $nomGn . ' - *** GROUPE NON IDENTIFIABLE ***';
        }

        return $identity . ')';
    }

    /**
     * Fourni la liste des langues connues.
     *
     * @return Collection<int, Langue>
     */
    public function getLanguages(): Collection
    {
        $languages = new ArrayCollection();
        foreach ($this->getPersonnageLangues() as $personnageLangue) {
            $languages->add($personnageLangue->getLangue());
        }

        return $languages;
    }

    /**
     * Retourne le nom du groupe du gn du dernier participant du personnage, s'il est bien présent
     * Si pas defini, renvoie 'N\'est pas lié à un groupe''.
     */
    public function getLastParticipantGnGroupeNom(): string
    {
        $lastParticipantGnGroupe = $this->getLastParticipantGnGroupe();

        return $lastParticipantGnGroupe instanceof Groupe
            ? $lastParticipantGnGroupe->getNom()
            : 'N\'est pas lié à un groupe';
    }

    /**
     * Les achats et choix du personnage sont-ils bloqués ? Oui si le groupe de sa dernière participation est
     * verrouillé ; sans groupe, dès que la date de verrouillage de ce GN est passée.
     */
    public function isModificationVerrouillee(?DateTimeInterface $maintenant = null): bool
    {
        $groupe = $this->getLastParticipantGnGroupe();
        if (null !== $groupe) {
            return true === $groupe->getLock();
        }

        $dateVerrouillage = $this->getLastParticipant()?->getGn()?->getDateVerrouillage();

        return null !== $dateVerrouillage && $dateVerrouillage <= ($maintenant ?? new DateTimeImmutable());
    }

    /**
     * Retourne le groupe du gn du dernier participant du personnage, s'il est bien présent.
     */
    public function getLastParticipantGnGroupe(): ?Groupe
    {
        $lastParticipant = $this->getLastParticipant();
        if ($lastParticipant instanceof Participant) {
            $lastParticipantGn = $lastParticipant->getGn();
            $lastParticipantGroupeGn = $lastParticipant->getGroupeGn();
            if (!empty($lastParticipantGroupeGn) && $lastParticipantGn->getId() === $lastParticipantGroupeGn->getGn()->getId()) {
                return $lastParticipantGroupeGn->getGroupe();
            }
        }

        return null;
    }

    /**
     * Retourne le dernier participant du personnage.
     */
    public function getLastParticipant(): ?Participant
    {
        if (!$this->getParticipants()->isEmpty()) {
            return $this->getParticipants()->last() ?: null;
        }

        return null;
    }

    public function getPreviousParticipant(): ?Participant
    {
        $participants = $this->getParticipants()->toArray();
        $count = \count($participants);
        if ($count >= 2) {
            return $participants[$count - 2] instanceof Participant ? $participants[$count - 2] : null;
        }

        return null;
    }

    public function getLigneeIdentity(bool $withId = true, bool $full = false): string
    {
        return $this->getIdentity($withId, $full) . ' (' . $this->getAge()->getLabel() . ')';
    }

    /**
     * Fourni l'identité complete d'un personnage.
     */
    public function getIdentity(bool $withId = true, bool $full = false): string
    {
        if ($full && ($participant = $this->getParticipants()->last())) {
            $groupeLabel = $participant->getGroupeGn()?->getGroupe()?->getNom();

            return \sprintf('%s (%s)', $withId ? $this->getIdName() : $this->getPublicName(), $participant->getGn()?->getLabel() . ($groupeLabel ? ' - ' : '') . $groupeLabel);
        }

        return $withId ? $this->getIdName() : $this->getNameSurname();
    }

    /**
     * Fourni la religion principale du personnage.
     */
    public function getMainReligion(): ?Religion
    {
        $religion = null;
        $index = 0;
        $personnagesReligions = $this->getPersonnagesReligions();
        foreach ($personnagesReligions as $personnageReligion) {
            if (!$religion) {
                $religion = $personnageReligion->getReligion();
                $index = $personnageReligion->getReligionLevel()->getIndex();
            } elseif ($index < $personnageReligion->getReligionLevel()->getIndex()) {
                $religion = $personnageReligion->getReligion();
                $index = $personnageReligion->getReligionLevel()->getIndex();
            }
        }

        return $religion;
    }

    /**
     * Fourni la description du membre correspondant au groupe passé en paramètre.
     */
    public function getMembre(SecondaryGroup $groupe): Membre|false
    {
        foreach ($this->getMembres() as $membre) {
            if ($membre->getSecondaryGroup() == $groupe) {
                return $membre;
            }
        }

        return false;
    }

    /**
     * Fourni l'origine du personnage.
     */
    public function getOrigine(): ?Territoire
    {
        return $this->getTerritoire();
    }

    /**
     * Fourni le language.
     */
    public function getPersonnageLangue(Langue $langue): ?PersonnageLangues
    {
        foreach ($this->getPersonnageLangues() as $personnageLangue) {
            if ($personnageLangue->getLangue() == $langue) {
                return $personnageLangue;
            }
        }

        return null;
    }

    /** @return array<int, Potion> */
    public function getPotionsNiveau(int $niveau): array
    {
        $potions = [];
        foreach ($this->getPotions() as $potion) {
            if ($potion->getNiveau() !== $niveau) {
                continue;
            }

            $potions[] = $potion;
        }

        return $potions;
    }

    public function getPrintLabel(): ?string
    {
        return (new AsciiSlugger())
            ->slug($this->getLabel())
            ->toString();
    }

    /**
     * Fourni l'identité publique d'un personnage.
     */
    public function getPublicIdentity(): string
    {
        $groupeLabel = null;
        $nomGn = '???';
        if ($this->getUser()) {
            foreach ($this->getUser()->getParticipants() as $participant) {
                if ($participant->getPersonnage() != $this) {
                    continue;
                }

                $nomGn = $participant->getGn()->getLabel();
                $groupeGn = $participant->getGroupeGn();
                if (null != $groupeGn) {
                    $groupeLabel = $groupeGn->getGroupe()->getNom();
                }
            }
        }

        $identity = $this->getPublicName() . ' (';
        if ($groupeLabel) {
            $identity .= $nomGn . ' - ' . $groupeLabel;
        } else {
            $identity .= $nomGn . ' - *** GROUPE NON IDENTIFIABLE ***';
        }

        return $identity . ')';
    }

    public function getResumeParticipations(): string
    {
        $s = '';
        if (!$this->getVivant()) {
            $s = '💀 ';
        }

        $s .= $this->getFullName();

        if ($this->getUser()) {
            $first = true;
            foreach ($this->getUser()->getParticipants() as $participant) {
                if (!(null != $participant->getPersonnage() && $participant->getPersonnage()->getId() == $this->getId())) {
                    continue;
                }

                if ($first) {
                    $s .= ' [';
                    $first = false;
                }

                $s = $s . ' ' . $participant->getGn()->getLabel();
            }

            if (!$first) {
                $s .= ' ]';
            }
        }

        return $s . ' - ' . $this->getClasseName();
    }

    /**
     * Retourne le nom complet du personnage.
     */
    public function getFullName(): string
    {
        return $this->getNom() . (empty($this->getSurnom()) ? '' : ' (' . $this->getSurnom() . ')');
    }

    /**
     * Recupère le nom de classe genrifié du personnage.
     */
    public function getClasseName(): string
    {
        return $this->getClasseOrNull()?->getLabelPourGenre($this->getGenreOrNull()) ?? '';
    }

    /**
     * Genre du personnage, ou null s'il n'est pas encore renseigné.
     *
     * BasePersonnage::$genre et $classe sont des propriétés typées non-nullables
     * sans valeur par défaut : y accéder sur un personnage non hydraté par Doctrine
     * (en cours de création, ou construit hors ORM) lève une Error. Ces getters
     * permettent aux appelants qui tolèrent leur absence de ne pas s'en soucier.
     */
    public function getGenreOrNull(): ?Genre
    {
        return $this->genre ?? null;
    }

    /**
     * Classe du personnage, ou null si elle n'est pas encore renseignée.
     */
    public function getClasseOrNull(): ?Classe
    {
        return $this->classe ?? null;
    }

    /**
     * Fourni la liste des groupes secondaires pour lesquel ce personnage est chef.
     *
     * @return Collection<int, SecondaryGroup>
     */
    public function getSecondaryGroupsAsChief(): Collection
    {
        return $this->getSecondaryGroups();
    }

    /**
     * Retourne le statut suivant d'un joueur sous forme entier :
     * 0 = Mort
     * 1 = PJ vivant
     * 2 = PNJ vivant.
     */
    public function getStatusCode(): int
    {
        return $this->getVivant() ? ($this->isPnj() ? 2 : 1) : 0;
    }

    /**
     * Indique si le dernier participant était un PNJ ou non.
     */
    public function isPnj(): bool
    {
        $lastParticipant = $this->getLastParticipant();
        if ($lastParticipant instanceof Participant) {
            return $lastParticipant->isPnj();
        }

        return false;
    }

    /**
     * Retourne le statut d'un joueur sous forme entier prenant en compte le numéro du dernier GN participé :
     * -1 = PNJ
     * 0 = mort
     * 1 .. N = numéro du dernier GN auquel.
     */
    public function getStatusGnCode(): int
    {
        if (!$this->getVivant()) {
            return 0;
        }

        if ($this->isPnj()) {
            return -1;
        }

        return $this->getLastParticipantGnNumber();
    }

    /**
     * Retourne le numéro du gn du dernier participant du personnage.
     */
    public function getLastParticipantGnNumber(): int
    {
        $lastParticipantGn = $this->getLastParticipantGn();
        if ($lastParticipantGn instanceof Gn) {
            return $lastParticipantGn->getNumber();
        }

        return 0;
    }

    /**
     * Retourne le gn du dernier participant du personnage.
     */
    public function getLastParticipantGn(): ?Gn
    {
        $lastParticipant = $this->getLastParticipant();
        if ($lastParticipant instanceof Participant) {
            return $lastParticipant->getGn();
        }

        return null;
    }

    /**
     * Retourne le statut lié au gn actif d'un joueur sous forme entier :
     * 0 = Mort
     * 1 = PJ vivant ne participant pas au gn actif
     * 2 = PNJ vivant
     * 3 = PJ vivant participant au gn actif.
     */
    public function getStatusOnActiveGnCode(): int
    {
        return $this->getVivant() ? ($this->isPnj() ? 2 : ($this->isLastParticipantOnActiveGn() ? 3 : 1)) : 0;
    }

    /**
     * Retourne true si le dernier participant du personnage est sur un gn actif et a un billet.
     */
    public function isLastParticipantOnActiveGn(): bool
    {
        $lastParticipant = $this->getLastParticipant();

        return $lastParticipant && $lastParticipant->getGn()->getActif() && $lastParticipant->getBillet();
    }

    /**
     * Fourni le trigger correspondant au tag.
     */
    public function getTrigger(TriggerType|string $tag): ?PersonnageTrigger
    {
        /** @var PersonnageTrigger $personnageTrigger */
        foreach ($this->getPersonnageTriggers() as $personnageTrigger) {
            $triggerTag = $personnageTrigger->getTag();
            if (\is_string($tag)) {
                if ($triggerTag instanceof TriggerType && $triggerTag->value === $tag) {
                    return $personnageTrigger;
                }
                continue;
            }
            if ($triggerTag instanceof TriggerType && $triggerTag->value === $tag->value) {
                return $personnageTrigger;
            }
        }

        return null;
    }

    public function getTrombine(string $projectDir): string
    {
        if (!isset($this->documentType)) {
            $this->initFile();
        }

        return $this->getDocumentFilePath($projectDir) . $this->getTrombineUrl();
    }

    /**
     * Retourne le nom complet de l'utilisateur (nom prénom).
     */
    public function getUserFullName(): ?string
    {
        if ($this->getUser()) {
            return $this->getUser()->getFullName();
        }

        return null;
    }

    public function getXpTotal(): int|float
    {
        $total = 0;
        foreach ($this->getExperienceGains() as $gain) {
            if (!str_contains((string) $gain->getExplanation(), XpReportCalculateur::LIBELLE_SUPPRESSION_COMPETENCE)) {
                $total += $gain->getXpGain();
            }
        }

        return $total;
    }

    /** XP rendue par les retraits de compétence (gains « Suppression de la compétence ... »). */
    public function getXpRembourse(): int
    {
        $total = 0;
        foreach ($this->getExperienceGains() as $gain) {
            if (str_contains((string) $gain->getExplanation(), XpReportCalculateur::LIBELLE_SUPPRESSION_COMPETENCE)) {
                $total += $gain->getXpGain();
            }
        }

        return $total;
    }

    /**
     * Usage qu'un retrait de la compétence rembourserait : le plus récent qui ne soit ni rayé, ni déjà remboursé
     * par un ancien retrait (gain « Suppression de la compétence ... », sans marque sur l'usage).
     */
    public function getUsageARembourser(Competence $competence): ?ExperienceUsage
    {
        $usages = $this->getAchatsActifs($competence);

        return [] === $usages ? null : $usages[count($usages) - 1];
    }

    /**
     * Achats de la compétence ni rayés ni déjà remboursés, du plus ancien au plus récent.
     *
     * @return list<ExperienceUsage>
     */
    public function getAchatsActifs(Competence $competence): array
    {
        $rembourses = array_column($this->getAnciensRetraits($competence), 0);

        return array_values(array_filter($this->getUsagesNonRayes($competence), static fn (ExperienceUsage $usage): bool => !in_array($usage, $rembourses, true)));
    }

    /**
     * Anciens retraits : chaque gain « Suppression de la compétence ... » est apparié à l'usage non rayé le plus
     * récent qui le précède. Les deux paramètres facultatifs permettent de simuler une purge.
     *
     * @return list<array{ExperienceUsage, ExperienceGain}>
     */
    public function getAnciensRetraits(Competence $competence, ?ExperienceUsage $sansUsage = null, ?ExperienceGain $sansGain = null): array
    {
        $usages = array_values(array_filter($this->getUsagesNonRayes($competence), static fn (ExperienceUsage $usage): bool => $usage !== $sansUsage));

        $retraits = [];
        foreach ($this->getGainsDeRetrait($competence) as $gain) {
            if ($gain === $sansGain) {
                continue;
            }

            for ($i = count($usages) - 1; $i >= 0; --$i) {
                if ($usages[$i]->getOperationDate() <= $gain->getOperationDate()) {
                    $retraits[] = [$usages[$i], $gain];
                    array_splice($usages, $i, 1);
                    break;
                }
            }
        }

        return $retraits;
    }

    /**
     * @return list<ExperienceGain> par date
     */
    public function getGainsDeRetrait(Competence $competence): array
    {
        // Même troncature que BaseExperienceGain::setExplanation().
        $motif = substr(XpReportCalculateur::LIBELLE_SUPPRESSION_COMPETENCE . ' ' . $competence->getLabel(), 0, 100);
        $gains = [];
        foreach ($this->getExperienceGains() as $gain) {
            if ($gain->getExplanation() === $motif) {
                $gains[] = $gain;
            }
        }

        usort($gains, static fn (ExperienceGain $a, ExperienceGain $b): int => $a->getOperationDate() <=> $b->getOperationDate());

        return $gains;
    }

    /**
     * @return list<ExperienceUsage> par ordre d'acquisition
     */
    private function getUsagesNonRayes(Competence $competence): array
    {
        $usages = [];
        foreach ($this->getExperienceUsages() as $usage) {
            $autre = $usage->getCompetence();
            $meme = $autre === $competence || null !== $autre?->getId() && $autre->getId() === $competence->getId();
            if ($meme && null === $usage->getDeletedAt()) {
                $usages[] = $usage;
            }
        }

        usort($usages, self::comparerUsages(...));

        return $usages;
    }

    /** Usage de la dernière compétence acquise parmi celles détenues : la seule qu'un retrait peut viser. */
    public function getDernierUsageActif(): ?ExperienceUsage
    {
        $dernier = null;
        foreach ($this->getCompetences() as $competence) {
            $usage = $this->getUsageARembourser($competence);
            if (null !== $usage && (null === $dernier || self::comparerUsages($dernier, $usage) < 0)) {
                $dernier = $usage;
            }
        }

        return $dernier;
    }

    /** Ordre d'acquisition : la date, puis l'id (un usage pas encore enregistré est le plus récent). */
    private static function comparerUsages(ExperienceUsage $a, ExperienceUsage $b): int
    {
        return [$a->getOperationDate(), $a->getId() ?? PHP_INT_MAX] <=> [$b->getOperationDate(), $b->getId() ?? PHP_INT_MAX];
    }

    /** XP réellement dépensée : les usages non rayés, moins ce que les anciens retraits ont remboursé. */
    public function getXpDepense(): int
    {
        $total = 0;
        foreach ($this->getExperienceUsages() as $usage) {
            if (null === $usage->getDeletedAt()) {
                $total += $usage->getXpUse();
            }
        }

        return $total - $this->getXpRembourse();
    }

    /**
     * Compétences détenues sans XP dépensée (don d'un administrateur, bonus), hors compétences de création : aucun usage payant
     * n'existe pour elles, un retrait ne rembourse donc rien.
     *
     * @return list<Competence>
     */
    public function getCompetencesSansDepense(): array
    {
        $creations = $this->getClasse()->getCompetenceFamilyCreations();
        $offertes = [];
        foreach ($this->getCompetences() as $competence) {
            // Les compétences de création (niveau 1 d'une famille de création de la classe) sont gratuites par règle.
            $estCreation = Level::NIVEAU_1 === $competence->getLevel()?->getIndex() && $creations->contains($competence->getCompetenceFamily());
            if (!$estCreation && ($this->getUsageARembourser($competence)?->getXpUse() ?? 0) <= 0) {
                $offertes[] = $competence;
            }
        }

        return $offertes;
    }

    /**
     * Retourne true si le personnage a au moins une anomalie.
     */
    public function hasAnomalie(): bool
    {
        return !empty($this->getLanguesAnomaliesMessage()) || !empty($this->getPotionAnomalieMessage()) || !empty($this->getSortAnomalieMessage()) || !empty($this->getPrieresAnomalieMessage());
    }

    /**
     * Retourne les anomalies entre le nombre de langues autorisées et le nombre de langues affectées.
     *
     * Une langue offerte par un admin (source ADMIN) n'est jamais « en trop » et ne crée pas de manque.
     * Une langue donnée par un bonus non plus : passer les ids de ces langues, ou utiliser
     * PersonnageService::languesAnomaliesMessage qui les calcule.
     *
     * @param list<int> $languesDeBonus
     */
    public function getLanguesAnomaliesMessage(array $languesDeBonus = []): string
    {
        // On compte les langues connues
        $compteLangue = 0;
        $compteLangueAncienne = 0;
        $maxLangueConnue = 0;
        $maxLangueAncienneConnue = 0;
        $bonus = 0;
        $bonusAncienne = 0;
        // Langues dues sans compétence : origine (principale et secondaires, celles du territoire d'origine), groupe,
        // parents. Elles ne sont jamais « en trop ».
        $baseSources = [
            LangueSourceType::ORIGINE->value,
            LangueSourceType::ORIGINE_SECONDAIRE->value,
            LangueSourceType::GROUPE->value,
            LangueSourceType::ORIGINE_ET_GROUPE->value,
            LangueSourceType::PARENTS->value,
        ];
        foreach ($this->getPersonnageLangues() as $personnageLangue) {
            $ancienne = str_starts_with((string) $personnageLangue->getLangue(), 'Ancien');
            if ($ancienne) {
                ++$compteLangueAncienne;
            } else {
                ++$compteLangue;
            }

            if (\in_array($personnageLangue->getSource(), $baseSources, strict: true)) {
                if ($ancienne) {
                    ++$maxLangueAncienneConnue;
                } else {
                    ++$maxLangueConnue;
                }
            } elseif (LangueSourceType::ADMIN->value === $personnageLangue->getSource() || \in_array($personnageLangue->getLangue()?->getId(), $languesDeBonus, strict: true)) {
                if ($ancienne) {
                    ++$bonusAncienne;
                } else {
                    ++$bonus;
                }
            }
        }

        // On parcourt les compétences pour compter le nombre de langues & langues anciennes qui devraient être connues.
        foreach ($this->getCompetences() as $competence) {
            $lc = $competence->getAttributeValue(AttributeType::$LANGUE);
            if (null != $lc) {
                $maxLangueConnue += $lc;
            }

            $lc = $competence->getAttributeValue(AttributeType::$LANGUE_ANCIENNE);
            if (null != $lc) {
                $maxLangueAncienneConnue += $lc;
            }
        }

        // Les langues de bonus ou offertes par un admin excusent un excédent, mais ne créent pas de manque.
        $enTrop = $compteLangue - $maxLangueConnue - $bonus;
        $ancienneEnTrop = $compteLangueAncienne - $maxLangueAncienneConnue - $bonusAncienne;

        // On génère le message de restitution de l'anomalie.
        $return = '';
        if ($enTrop > 0) {
            $return .= $enTrop . ' langue(s) en trop à vérifier';
        } elseif ($compteLangue < $maxLangueConnue) {
            $return .= ($maxLangueConnue - $compteLangue) . ' langue(s) manquante(s)';
        }

        if ('' != $return) {
            $return .= ', ';
        }

        if ($ancienneEnTrop > 0) {
            $return .= $ancienneEnTrop . ' langue(s) ancienne(s) en trop à vérifier';
        } elseif ($maxLangueAncienneConnue > $compteLangueAncienne) {
            $return .= ($maxLangueAncienneConnue - $compteLangueAncienne) . ' langue(s) ancienne(s) en manquante(s)';
        }

        return $return;
    }

    /**
     * Contrôle si le personnage connait le bon nombre de potion.
     */
    public function getPotionAnomalieMessage(): string
    {
        $countByLevel = [0, 0, 0, 0];
        foreach ($this->getPotions() as $potion) {
            ++$countByLevel[$potion->getNiveau() - 1];
        }

        $litteratureApprenti = null;
        $expectedByLevel = [0, 0, 0, 0];
        foreach ($this->getCompetences() as $competence) {
            for ($i = 0; $i < 4; ++$i) {
                $v = $competence->getAttributeValue(AttributeType::$POTIONS[$i]);
                if (null !== $v) {
                    $expectedByLevel[$i] += $v;
                }
            }

            if ($competence->getCompetenceFamily()?->getLabel() === CompetenceFamily::$LITTERATURE && 1 === $competence->getLevel()?->getIndex()) {
                $litteratureApprenti = $competence;
            }
        }

        for ($i = 0; $i < 4; ++$i) {
            // error_log($this->nom . " PA " . $expectedByLevel[$i] . " " . $countByLevel[$i]);
            if (null === $litteratureApprenti && $expectedByLevel[$i] < $countByLevel[$i]) {
                return ($countByLevel[$i] - $expectedByLevel[$i]) . ' potion(s) de niveau ' . ($i + 1) . ' en trop à vérifier ';
            }

            if ($expectedByLevel[$i] > $countByLevel[$i]) {
                return ($expectedByLevel[$i] - $countByLevel[$i]) . ' potion(s) de niveau ' . ($i + 1) . ' manquante(s)';
            }
        }

        return '';
    }

    public function getSortAnomalieMessage(): string
    {
        $countByLevel = [0, 0, 0, 0];
        foreach ($this->getSorts() as $sort) {
            ++$countByLevel[$sort->getNiveau() - 1];
        }

        $litteratureApprenti = null;

        // On cumule dans $expectedByLevel , le nombre de sorts attendu
        $expectedByLevel = [0, 0, 0, 0];
        foreach ($this->getCompetences() as $competence) {
            for ($i = 0; $i < 4; ++$i) {
                $v = $competence->getAttributeValue(AttributeType::$SORTS[$i]);
                if (null != $v) {
                    $expectedByLevel[$i] += $v;
                }

                if ($competence->getCompetenceFamily()->getLabel() == CompetenceFamily::$LITTERATURE && 1 == $competence->getLevel()->getIndex()) {
                    $litteratureApprenti = $competence;
                }
            }
        }

        for ($i = 0; $i < 4; ++$i) {
            if (null == $litteratureApprenti && $expectedByLevel[$i] < $countByLevel[$i]) {
                return ($countByLevel[$i] - $expectedByLevel[$i]) . ' sort(s) de niveau ' . ($i + 1) . ' en trop à vérifier ';
            }

            if ($expectedByLevel[$i] > $countByLevel[$i]) {
                return ($expectedByLevel[$i] - $countByLevel[$i]) . ' sort(s) de niveau ' . ($i + 1) . ' manquant';
            }
        }

        return '';
    }

    /**
     * Contrôle si il y a une anomalie dans le nombre de prière.
     */
    public function getPrieresAnomalieMessage(): string
    {
        $countByLevel = [0, 0, 0, 0];
        foreach ($this->getPrieres() as $sort) {
            ++$countByLevel[$sort->getNiveau() - 1];
        }

        // On cumule dans $expectedByLevel , le nombre de sorts attendu
        $expectedByLevel = [0, 0, 0, 0];
        foreach ($this->getCompetences() as $competence) {
            for ($i = 0; $i < 4; ++$i) {
                $v = $competence->getAttributeValue(AttributeType::$PRIERES[$i]);
                if (null != $v) {
                    $expectedByLevel[$i] += $v;
                }
            }
        }

        for ($i = 0; $i < 4; ++$i) {
            if ($expectedByLevel[$i] < $countByLevel[$i]) {
                return ($countByLevel[$i] - $expectedByLevel[$i]) . ' prière(s) de niveau ' . ($i + 1) . ' en trop à vérifier ';
            }

            if ($expectedByLevel[$i] > $countByLevel[$i]) {
                return ($expectedByLevel[$i] - $countByLevel[$i]) . ' prière(s) de niveau ' . ($i + 1) . ' manquant';
            }
        }

        return '';
    }

    public function hasCompetenceFamiliyId(?int $type): bool
    {
        if (!$type) {
            return false;
        }

        foreach ($this->getCompetences() as $competence) {
            if ($competence->getCompetenceFamily()?->getId() === $type) {
                return true;
            }
        }

        return false;
    }

    public function getLastAnneeGn(): int
    {
        return $this->getLastParticipantGn()?->getDateJeu() ?? 1000;
    }

    public function getNbFruitEtLegumesUsed(): int
    {
        $nb = 0;

        /** @var PersonnageChronologie $personnageChronologie */
        foreach ($this->personnageChronologie as $personnageChronologie) {
            if (!$personnageChronologie->isFruitsEtLegumes()) {
                continue;
            }

            ++$nb;
        }

        return $nb;
    }

    public function hasCompetenceId(int $id): bool
    {
        try {
            foreach ($this->getCompetences() as $competence) {
                if ($competence->getId() === $id) {
                    return true;
                }
            }
        } catch (Exception $e) {
        }

        return false;
    }

    public function hasCompetenceLevel(?CompetenceFamilyType $type, Level|LevelType|null $level): bool
    {
        if (null === $type) {
            return false;
        }

        if (null === $level) {
            return false;
        }

        $index = $level->getIndex();
        foreach ($this->getCompetencesFromFamilyType($type) as $competence) {
            if ($competence->getLevel()?->getIndex() === $index) {
                return true;
            }
        }

        return false;
    }

    /**
     * Détermine si du matériel est necessaire pour ce personnage.
     */
    public function hasMateriel(): bool
    {
        if ($this->getRenomme() > 0) {
            return true;
        }

        foreach ($this->getCompetences() as $competence) {
            if ($competence->getMateriel()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si un personnage connait une priere.
     */
    public function hasPriere(Priere $priere): bool
    {
        foreach ($this->getPrieres() as $p) {
            if ($p == $priere) {
                return true;
            }
        }

        return false;
    }

    public function hasReligionId(int $religionId, ?int $levelId = null): bool
    {
        /** @var PersonnagesReligions $religion */
        foreach ($this->getPersonnagesReligions() as $religion) {
            if ($religion->getReligion()?->getId() !== $religionId) {
                continue;
            }

            if (null === $levelId) {
                return true;
            }

            if ((int) $religion->getReligionLevel()?->getIndex() >= $levelId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage dispose d'un trigger.
     */
    public function hasTrigger(string|TriggerType $tag): bool
    {
        /** @var PersonnageTrigger $personnageTrigger */
        foreach ($this->getPersonnageTriggers() as $personnageTrigger) {
            $triggerTag = $personnageTrigger->getTag();
            if ($tag instanceof TriggerType) {
                if ($triggerTag instanceof TriggerType && $triggerTag->value === $tag->value) {
                    return true;
                }
                continue;
            }

            if ($triggerTag instanceof TriggerType && $triggerTag->value === $tag) {
                return true;
            }
        }

        return false;
    }

    public function isCreation(): bool
    {
        return $this->isCreation;
    }

    public function setIsCreation(bool $isCreation): void
    {
        $this->isCreation = $isCreation;
    }

    /**
     * Indique si le personnage est un Fanatique.
     */
    public function isFanatique(): bool
    {
        $personnagesReligions = $this->getPersonnagesReligions();
        foreach ($personnagesReligions as $personnageReligion) {
            if (3 == $personnageReligion->getReligionLevel()->getIndex()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indique si le personnage est un Fervent.
     */
    public function isFervent(): bool
    {
        $personnagesReligions = $this->getPersonnagesReligions();
        foreach ($personnagesReligions as $personnageReligion) {
            if (2 == $personnageReligion->getReligionLevel()->getIndex()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prêtre sans religion au niveau Fervent ni Fanatique : il ne reçoit aucune prière tant qu'il n'en a pas choisi une.
     */
    public function isPretreSansReligionFervente(): bool
    {
        if ($this->isFervent() || $this->isFanatique()) {
            return false;
        }

        // par le type de famille (libellé) et non l'id, comme l'attribution des prières
        foreach ($this->getCompetences() as $competence) {
            if (CompetenceFamilyType::PRIESTHOOD === $competence->getCompetenceFamily()?->getCompetenceFamilyType()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait cette competence.
     *
     * @param Competence $competence
     */
    public function isKnownCompetence($competence): bool
    {
        foreach ($this->getCompetences() as $c) {
            if ($competence == $c) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait cette connaissance.
     */
    public function isKnownConnaissance(Connaissance $c): bool
    {
        foreach ($this->getConnaissances() as $connaissance) {
            if ($connaissance == $c) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait ce document.
     */
    public function isKnownDocument(Document $d): bool
    {
        foreach ($this->getDocuments() as $document) {
            if ($document == $d) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait ce domaine de magie.
     */
    public function isKnownDomaine(Domaine $d): bool
    {
        foreach ($this->getDomaines() as $domaine) {
            if ($domaine == $d) {
                return true;
            }
        }

        return false;
    }

    public function isKnownItem(Item $item): bool
    {
        /** @var Item $items */
        foreach ($this->getItems() as $items) {
            if ($items->getId() === $item->getId()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait cette langue.
     */
    public function isKnownLanguage(?Langue $langue): bool
    {
        if (null === $langue) {
            return false;
        }

        foreach ($this->getPersonnageLangues() as $personnageLangue) {
            $known = $personnageLangue->getLangue();
            if ($known === $langue || null !== $langue->getId() && $known?->getId() === $langue->getId()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ajoute une langue sans créer de doublon.
     * Si la langue est déjà connue par une source de rang égal ou supérieur, rien n'est fait (null).
     * Si elle l'est par une source de rang inférieur, la source de la ligne existante est relevée.
     *
     * @return PersonnageLangues|null la ligne créée ou modifiée (à persister), null si rien n'a changé
     */
    public function addLangueSource(Langue $langue, LangueSourceType|string $source, ?string $triggerTag = null): ?PersonnageLangues
    {
        $source = $source instanceof LangueSourceType ? $source->value : $source;
        $newRank = LangueSourceType::priorityOf($source);

        foreach ($this->getPersonnageLangues() as $existing) {
            $known = $existing->getLangue();
            $same = $known === $langue || null !== $langue->getId() && $known?->getId() === $langue->getId();
            if (!$same) {
                continue;
            }

            if ($newRank >= LangueSourceType::priorityOf($existing->getSource())) {
                return null;
            }

            $existing->setSource($source);
            $existing->setTriggerTag($triggerTag);

            return $existing;
        }

        $personnageLangue = new PersonnageLangues();
        $personnageLangue->setPersonnage($this);
        $personnageLangue->setLangue($langue);
        $personnageLangue->setSource($source);
        $personnageLangue->setTriggerTag($triggerTag);
        $this->addPersonnageLangues($personnageLangue);

        return $personnageLangue;
    }

    /**
     * Ajoute la langue du pays du groupe (Groupe::territoire), si le personnage ne la connait pas déjà.
     *
     * @return PersonnageLangues|null la ligne créée (à persister), null si rien n'a changé
     */
    public function addLangueGroupe(?Groupe $groupe): ?PersonnageLangues
    {
        $langue = $groupe?->getTerritoire()?->getLangue();
        if (null === $langue || $this->isKnownLanguage($langue)) {
            return null;
        }

        return $this->addLangueSource($langue, LangueSourceType::GROUPE);
    }

    /**
     * Vérifie si le personnage connait cette potion.
     */
    public function isKnownPotion(Potion $p): bool
    {
        /** @var Potion $potion */
        foreach ($this->getPotions() as $potion) {
            if ($potion->getNumero() === $p->getNumero()) {
                return true;
            }
        }

        return false;
    }

    public function isKnownPotionDepart(Potion $p): bool
    {
        /** @var Potion $potion */
        foreach ($this->getPotions() as $potion) {
            if ($potion->getNumero() === $p->getNumero()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait cette priere.
     */
    public function isKnownPriere(Priere $p): bool
    {
        foreach ($this->getPrieres() as $priere) {
            if ($priere == $p) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indique si le personnage est Croyant dans une religion.
     */
    public function isKnownReligion(Religion $religion): bool
    {
        $personnagesReligions = $this->getPersonnagesReligions();
        foreach ($personnagesReligions as $personnageReligion) {
            if ($personnageReligion->getReligion()->getId() === $religion->getId()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait ce sort.
     */
    public function isKnownSort(Sort $s): bool
    {
        foreach ($this->getSorts() as $sort) {
            if ($sort == $s) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le personnage connait cette technologie.
     */
    public function isKnownTechnologie(Technologie $t): bool
    {
        foreach ($this->getTechnologies() as $technologie) {
            if ($technologie == $t) {
                return true;
            }
        }

        return false;
    }

    public function isPriest(): bool
    {
        return $this->hasCompetence(CompetenceFamilyType::PRIESTHOOD);
    }

    /**
     * Vérifie si le personnage dispose d'une compétence (quelque soit son niveau).
     */
    public function hasCompetence(string|CompetenceFamilyType $type): bool
    {
        if (!$type instanceof CompetenceFamilyType) {
            $type = CompetenceFamilyType::getFromLabel($type);
        }

        if (!$type) {
            return false;
        }

        return !empty($this->getCompetencesFromFamilyType($type));
    }

    public function isProfond(): bool
    {
        foreach ($this->getEspeces() as $espece) {
            if ($espece->isProfond()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indique si le personnage est sensible.
     */
    public function isSensible(): bool
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->getSensible() ?? false;
        }

        if ($user->getAgeJoueur() < 18) {
            return true;
        }

        return $this->getSensible() ?? false;
    }

    /**
     * Détermine si le personnage participe à un GN.
     */
    public function participeTo(Gn $gn): bool
    {
        if ($this->getUser() && ($participant = $this->getUser()->getParticipant($gn))) {
            if ($participant->getBillet() && $participant->getPersonnage() == $this) {
                return true;
            }
        }

        return false;
    }

    /**
     * Détermine si le personnage participe à un GN.
     */
    public function participeToByLabel(string $gnLabel): bool
    {
        if ($this->getUser()) {
            foreach ($this->getUser()->getParticipants() as $participant) {
                if ($participant->getBillet() && $participant->getGn()->getLabel() == $gnLabel && $participant->getPersonnage() == $this) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Retire un personnage d'un groupe.
     */
    public function removeGroupe(Groupe $groupe): void
    {
        $groupe->removePersonnage($this);
        $this->setGroupe(null);
    }

    /**
     * Retire des points de renomme à un personnage.
     */
    public function removeRenomme(int $renomme): static
    {
        $this->setRenomme($this->getRenomme() - $renomme);

        return $this;
    }

    /**
     * Retire des points d'expérience à un personnage.
     *
     * @param int $xp
     */
    public function removeXp($xp): static
    {
        $this->setXp($this->getXp() - $xp);

        return $this;
    }

    public function setBaseGroupeGn(?BaseGroupeGn $baseGroupeGn): static
    {
        // unset the owning side of the relation if necessary
        if (null === $baseGroupeGn && null !== $this->baseGroupeGn) {
            $this->baseGroupeGn->setDiplomate(null);
        }

        // set the owning side of the relation if necessary
        if (null !== $baseGroupeGn && $baseGroupeGn->getDiplomate() !== $this) {
            $baseGroupeGn->setDiplomate($this);
        }

        $this->baseGroupeGn = $baseGroupeGn;

        return $this;
    }

    /**
     * Retire le personnage de son groupe.
     */
    public function setGroupeNull(): static
    {
        $this->groupe = null;

        return $this;
    }
}
