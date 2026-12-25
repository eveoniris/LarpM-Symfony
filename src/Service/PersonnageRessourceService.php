<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bonus;
use App\Entity\HeroismeHistory;
use App\Entity\Ingredient;
use App\Entity\Item;
use App\Entity\OrigineBonus;
use App\Entity\Personnage;
use App\Entity\PersonnageIngredient;
use App\Entity\PersonnageRessource;
use App\Entity\PugilatHistory;
use App\Entity\Quality;
use App\Entity\Rarete;
use App\Entity\RenommeHistory;
use App\Entity\Ressource;
use App\Enum\BonusApplication;
use App\Enum\BonusPeriode;
use App\Enum\BonusType;
use App\Enum\PersonnageBonusSource;
use App\Repository\IngredientRepository;
use App\Repository\ItemRepository;
use App\Repository\RessourceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Bonus effectifs d'un personnage (origine, groupe, merveilles, bonus personnels) et ressources qui en découlent : héroïsme, pugilat, renommée, richesse, ingrédients, objets, matériel et ressources.
 */
final class PersonnageRessourceService
{
    public function __construct(
        private readonly ConditionsService $conditionsService,
        private readonly GroupeService $groupeService,
        private readonly IngredientRepository $ingredientRepository,
        private readonly ItemRepository $itemRepository,
        private readonly RessourceRepository $ressourceRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return Collection<int, Bonus>
     */
    public function getAllBonus(
        Personnage $personnage,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
    ): Collection {
        $all = new ArrayCollection();

        // Todo voir les appel pour mieux gérer les "periodes" selon les type "once/unique" et constant

        // Origine/territoire
        $this->getOrigineBonus($personnage, $type, $withDisabled, $periode, $all);

        $this->getGroupeBonus($personnage, $type, $withDisabled, $periode, $all);

        $this->getMerveilleBonus($personnage, $type, $withDisabled, $periode, $all);

        // Ajout des bonus liés au personnage
        $this->getPersonnageBonus($personnage, $type, $withDisabled, $periode, $all);

        return $all;
    }

    /**
     * @param ArrayCollection<int, Bonus>|null $all
     * @param-out ArrayCollection<int, Bonus> $all
     *
     * @return ArrayCollection<int, Bonus>
     */
    public function getOrigineBonus(
        Personnage $personnage,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
        ?ArrayCollection &$all = null,
    ): ArrayCollection {
        $all ??= new ArrayCollection();

        // Ajout des bonus lié à l'origine / territoire
        $originesBonus = $withDisabled
            ? $personnage->getOrigine()?->getOriginesBonus()
            : $personnage->getOrigine()?->getValideOrigineBonus();
        $originesBonus ??= []; // avoid null on foreach
        /** @var OrigineBonus $origineBonus */
        foreach ($originesBonus as $origineBonus) {
            if (!$withDisabled && !$origineBonus->isValid()) {
                continue;
            }

            /** @var Bonus|null $bonus */
            $bonus = $origineBonus->getBonus();

            // On évite les non désirés
            if (!$bonus || !$bonus->isTypeAndPeriode($type, $periode)) {
                continue;
            }

            // TODO ? tant que on a pas fait de reprise pour les placer en création dans personnage_bonus
            // Seulement les bonus "NATIVE"
            if (BonusPeriode::NATIVE->value !== $bonus->getPeriode()?->value) {
                continue;
            }

            // Le bonus n'est actif que s'il a été acquis à la première participation (décision enregistrée).
            if (!$personnage->isOrigineBonusActive($bonus)) {
                continue;
            }
            unset($origineBonus);

            $bonus->setSourceTmp('ORIGINE');

            if (!$all->containsKey((int) $bonus->getId())) {
                $all->offsetSet($bonus->getId(), $bonus);
            }
        }

        return $all;
    }

    /**
     * @param Collection<int, Bonus>|null $all
     * @param-out Collection<int, Bonus> $all
     *
     * @return Collection<int, Bonus>
     */
    public function getGroupeBonus(
        Personnage $personnage,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
        ?Collection &$all = null,
    ): Collection {
        if (!($groupe = $personnage->getLastParticipantGnGroupe())) {
            return new ArrayCollection();
        }

        return $this->groupeService->getGroupeBonus($groupe, $type, $withDisabled, $periode, $all);
    }

    /**
     * @param Collection<int, Bonus>|null $all
     * @param array<int, mixed>           $application
     * @param-out Collection<int, Bonus> $all
     *
     * @return Collection<int, Bonus>
     */
    public function getMerveilleBonus(
        Personnage $personnage,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
        ?Collection &$all = null,
        array $application = [],
    ): Collection {
        $all ??= new ArrayCollection();

        if (!($groupe = $personnage->getLastParticipantGnGroupe())) {
            return $all;
        }

        return $this->groupeService->getMerveilleBonus($groupe, $type, $withDisabled, $periode, $all, [BonusApplication::FICHE_PJ, BonusApplication::ENVELOPPE_PJ, BonusApplication::LARPMANAGER]);
    }

    /**
     * @param Collection<int, Bonus>|null $all
     * @param-out Collection<int, Bonus> $all
     *
     * @return Collection<int, Bonus>
     */
    public function getPersonnageBonus(
        Personnage $personnage,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
        ?Collection &$all = null,
    ): Collection {
        $all ??= new ArrayCollection();

        foreach ($personnage->getPersonnageBonus() as $personnageBonus) {
            // Les bonus d'origine acquis sont déjà fournis par getOrigineBonus (un refus ne doit pas apparaître comme bonus personnel)
            if (PersonnageBonusSource::ORIGINE === $personnageBonus->getSource()) {
                continue;
            }

            // On évite les types non désirés
            if (!$withDisabled && !$personnageBonus->isValid()) {
                continue;
            }

            $bonus = $personnageBonus->getBonus();
            if (!$bonus || !$bonus->isTypeAndPeriode($type, $periode)) {
                continue;
            }

            if (empty($bonus->getSourceTmp())) {
                $bonus->setSourceTmp('PERSONNEL');
            }

            if (!$all->containsKey((int) $bonus->getId())) {
                $all->offsetSet($bonus->getId(), $bonus);
            }
        }

        return $all;
    }

    public function isBonusEffective(Personnage $personnage, Bonus $bonus): bool
    {
        // Root-level conditions are a prerequisite for the whole bonus
        $rootConditions = $bonus->getConditions();
        if (!empty($rootConditions) && !$this->conditionsService->isValidConditions($personnage, $rootConditions, $this)) {
            return false;
        }

        $bonusType = $bonus->getType();
        $typeKey = $bonusType ? strtolower($bonusType->value) : '';
        $items = $typeKey ? $bonus->getDataAsList($typeKey) : [];

        if (empty($items)) {
            return true;
        }

        // At least one item must satisfy its own embedded condition
        foreach ($items as $item) {
            if ($this->conditionsService->isValidConditions($personnage, $item, $this, isDataSet: true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, Personnage> */
    public function getEffectivePersonnagesForBonus(Bonus $bonus): array
    {
        $seen = [];
        $candidates = [];

        foreach ($bonus->getGroupeBonus() as $groupeBonus) {
            $groupe = $groupeBonus->getGroupe();
            if (!$groupe) {
                continue;
            }
            foreach ($groupe->getPersonnages() as $personnage) {
                $id = $personnage->getId();
                if ($id && !isset($seen[$id])) {
                    $seen[$id] = true;
                    $candidates[] = $personnage;
                }
            }
        }

        foreach ($bonus->getOrigineBonus() as $origineBonus) {
            $territoire = $origineBonus->getTerritoire();
            if (!$territoire) {
                continue;
            }
            foreach ($territoire->getPersonnages() as $personnage) {
                $id = $personnage->getId();
                if ($id && !isset($seen[$id])) {
                    $seen[$id] = true;
                    $candidates[] = $personnage;
                }
            }
        }

        foreach ($bonus->getPersonnageBonus() as $personnageBonus) {
            $personnage = $personnageBonus->getPersonnage();
            if (!$personnage) {
                continue;
            }
            $id = $personnage->getId();
            if ($id && !isset($seen[$id])) {
                $seen[$id] = true;
                $candidates[] = $personnage;
            }
        }

        return array_values(array_filter($candidates, fn (Personnage $p) => $this->isBonusEffective($p, $bonus)));
    }

    public function getAllHeroisme(Personnage $personnage): int
    {
        $all = $personnage->getHeroisme();

        foreach ($this->getAllBonus($personnage, BonusType::HEROISME) as $bonus) {
            if (!$bonus->isHeroisme()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe à l'item suivant
                continue;
            }

            $all += (int) $bonus->getValeur();
        }

        return $all;
    }

    /**
     * @return array<int, mixed>
     */
    public function getAllHeroismeDisplay(Personnage $personnage): array
    {
        $history = new ArrayCollection($personnage->getDisplayHeroisme());

        foreach ($this->getAllBonus($personnage, BonusType::HEROISME) as $bonus) {
            if (!$bonus->isHeroisme()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe au bonus suivant
                continue;
            }

            $heroismeHistory = new HeroismeHistory();
            $heroismeHistory->setHeroisme((int) $bonus->getValeur());
            $heroismeHistory->setExplication($bonus->getTitre());

            // test if this contains work well
            if (!$history->contains($heroismeHistory)) {
                $history->add($heroismeHistory);
            }
        }

        return $history->toArray();
    }

    /**
     * @return Collection<int, PersonnageIngredient>
     */
    public function getAllIngredient(Personnage $personnage): Collection
    {
        $all = $personnage->getPersonnageIngredients();

        foreach ($this->getAllBonus($personnage, BonusType::INGREDIENT) as $bonus) {
            if (!$bonus->isIngredient()) {
                continue;
            }

            if (BonusApplication::ENVELOPPE_GROUPE === $bonus->getApplication() || BonusApplication::FICHE_GROUPE === $bonus->getApplication()) {
                continue;
            }

            // this condition is tested before JSON value if we use bonus value only
            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe au bonus suivant
                continue;
            }

            $data = $bonus->getDataAsList('ingredients');

            foreach ($data as $ingredientData) {
                if (!isset($ingredientData['id']) || !is_numeric($ingredientData['id'])) {
                    continue;
                }

                if (!$this->conditionsService->isValidConditions($personnage, $bonus->getConditions($ingredientData['condition'] ?? []))) {
                    // on passe à l'item suivant
                    continue;
                }

                // Attribution
                $ingredient = $this->ingredientRepository->find($ingredientData['id'] ?? 0);

                if (!$ingredient) {
                    // Generate one
                    $ingredient = new Ingredient();
                    /* @phpstan-ignore nullCoalesce.offset */
                    $ingredient->setLabel($data['label'] ?? $bonus->getTitre() ?: 'BONUS');
                    /* @phpstan-ignore nullCoalesce.offset */
                    $ingredient->setNiveau((int) ($data['niveau'] ?? 1));
                    /* @phpstan-ignore nullCoalesce.offset */
                    $ingredient->setDose($data['dose'] ?? 'unité');
                }

                $personnageIngredient = new PersonnageIngredient();
                $personnageIngredient->setPersonnage($personnage);
                $personnageIngredient->setIngredient($ingredient);
                /* @phpstan-ignore nullCoalesce.offset */
                $personnageIngredient->setNombre($data['nombre'] ?? $bonus->getValeur());

                $this->addIngredientToAll($personnageIngredient, $all);

                continue 2;
            }

            $ingredient = new Ingredient();

            $label = $bonus->getData('label', $bonus->getTitre()) ?: 'BONUS';
            $ingredient->setLabel($label);
            $ingredient->setNiveau((int) $bonus->getData('niveau', 1));
            $ingredient->setDose($bonus->getData('dose', 'unité'));

            $personnageIngredient = new PersonnageIngredient();
            $personnageIngredient->setPersonnage($personnage);
            $personnageIngredient->setIngredient($ingredient);
            $personnageIngredient->setNombre($bonus->getData('nombre', $bonus->getValeur()));

            $this->addIngredientToAll($personnageIngredient, $all);
        }

        return $all;
    }

    /** @param Collection<int, PersonnageIngredient> $all */
    private function addIngredientToAll(PersonnageIngredient $personnageIngredient, Collection $all): void
    {
        /** @var PersonnageIngredient $existing */
        foreach ($all as $existing) {
            if (
                $existing->getIngredient()?->getId() === $personnageIngredient->getIngredient()?->getId()
                && $existing->getIngredient()?->getLabel() === $personnageIngredient->getIngredient()?->getLabel()
            ) {
                return;
            }
        }

        $all->add($personnageIngredient);
    }

    /**
     * @return Collection<int, Item>
     */
    public function getAllItems(Personnage $personnage): Collection
    {
        $all = $personnage->getItems();

        foreach ($this->getAllBonus($personnage, BonusType::ITEM) as $bonus) {
            if (!$bonus->isItem()) {
                continue;
            }

            $data = $bonus->getDataAsList('items');

            foreach ($data as $itemData) {
                if (!isset($itemData['id']) || !is_numeric($itemData['id'])) {
                    continue;
                }

                if (!$this->conditionsService->isValidConditions($personnage, $itemData['condition'] ?? [])) {
                    // on passe à l'item suivant
                    continue;
                }

                // Attribution
                $item = $this->itemRepository->find($itemData['id'] ?? 0);

                if (!$item) {
                    // Generate one
                    $item = new Item();
                    $item->setLabel($itemData['label'] ?? $bonus->getTitre());
                    $item->setNumero((int) ($itemData['numero'] ?? $bonus->getValeur()));
                    $item->setIdentification((string) ($itemData['identification'] ?? 0));
                    $item->setCouleur($itemData['couleur'] ?? 'aucune');
                    $item->setDescription($itemData['description'] ?? $bonus->getDescription());
                    $item->setSpecial($itemData['special'] ?? null);
                    // Pas de qualité par défaut : l'objet n'en porte une que si le bonus en désigne une existante.
                    $quality = is_numeric($itemData['quality'] ?? null)
                        ? $this->entityManager->find(Quality::class, (int) $itemData['quality'])
                        : null;
                    if ($quality) {
                        $item->setQuality($quality);
                    }
                }

                $this->addItemToAll($personnage, $item, $all);
            }
        }

        return $all;
    }

    /** @param Collection<int, Item> $items */
    private function addItemToAll(Personnage $personnage, Item $item, Collection $items): void
    {
        /** @var Item $row */
        foreach ($items as $row) {
            if ($row->getId() === $item->getId() && $row->getLabel() === $item->getLabel()) {
                return;
            }
        }

        $items->add($item);
    }

    /**
     * @return array<int, string>
     */
    public function getAllMateriel(Personnage $personnage): array
    {
        $all = $personnage->getMateriel() ? [$personnage->getMateriel()] : [];

        foreach ($this->getAllBonus($personnage, BonusType::MATERIEL) as $bonus) {
            if (!$bonus->isMateriel()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe à l'item suivant
                continue;
            }

            $description = $bonus->getData('materiel', $bonus->getDescription());
            $all[] = $bonus->getTitre() . ' - ' . $description;
        }

        return $all;
    }

    public function getAllPugilat(Personnage $personnage): int
    {
        $pugilat = (int) $personnage->getPugilat();

        foreach ($this->getAllBonus($personnage, BonusType::PUGILAT) as $bonus) {
            if (!$bonus->isPugilat()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe à l'item suivant
                continue;
            }

            $pugilat += (int) $bonus->getValeur();
        }

        return $pugilat;
    }

    /**
     * @return array<int, mixed>
     */
    public function getAllPugilatDisplay(Personnage $personnage): array
    {
        $histories = $personnage->getDisplayPugilat();

        foreach ($this->getAllBonus($personnage, BonusType::PUGILAT) as $bonus) {
            if (!$bonus->isPugilat()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe au bonus suivant
                continue;
            }

            $pugilatHistory = new PugilatHistory();
            $pugilatHistory->setPugilat((int) $bonus->getValeur());
            $pugilatHistory->setExplication($bonus->getTitre());

            $histories[] = $pugilatHistory;
        }

        return $histories;
    }

    public function getAllRenomme(Personnage $personnage): int
    {
        $allRenomme = $personnage->getRenomme();

        foreach ($this->getAllBonus($personnage, BonusType::RENOMME) as $bonus) {
            if (!$bonus->isRenomme()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe à l'item suivant
                continue;
            }

            $allRenomme += (int) $bonus->getValeur();
        }

        return $allRenomme;
    }

    /**
     * @return Collection<int, mixed>
     */
    public function getAllRenommeDisplay(Personnage $personnage): Collection
    {
        $history = $personnage->getRenommeHistories();

        foreach ($this->getAllBonus($personnage, BonusType::RENOMME) as $bonus) {
            if (!$bonus->isRenomme()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe au bonus suivant
                continue;
            }

            $renommeHistory = new RenommeHistory();
            $renommeHistory->setRenomme((int) $bonus->getValeur());
            $renommeHistory->setExplication($bonus->getTitre());

            // test if this contains work well
            if (!$history->contains($renommeHistory)) {
                $history->add($renommeHistory);
            }
        }

        return $history;
    }

    /**
     * @return Collection<int, PersonnageRessource>
     */
    public function getAllRessource(Personnage $personnage): Collection
    {
        $all = $personnage->getPersonnageRessources();

        foreach ($this->getAllBonus($personnage, BonusType::RESSOURCE) as $bonus) {
            if (!$bonus->isRessource()) {
                continue;
            }

            // this condition is tested before JSON value if we use bonus value only
            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe au bonus suivant
                continue;
            }

            $data = $bonus->getDataAsList('ressources');

            // If we prefer Json instead of Bonus value
            foreach ($data as $row) {
                if (!isset($row['id']) || !is_numeric($row['id'])) {
                    continue;
                }

                if (!$this->conditionsService->isValidConditions($personnage, $row['condition'] ?? [])) {
                    // on passe à l'item suivant
                    continue;
                }

                // Attribution
                $ressource = $this->ressourceRepository->find($row['id'] ?? 0);

                if (!$ressource) {
                    // Generate one
                    $ressource = new Ressource();
                    /* @phpstan-ignore nullCoalesce.offset */
                    $ressource->setLabel($data['titre'] ?? $bonus->getTitre());
                    $rarete = new Rarete();
                    /* @phpstan-ignore nullCoalesce.offset */
                    $rarete->setLabel($data['rarete'] ?? 'Commun');
                    $ressource->setRarete($rarete);
                }

                $ressourcePersonnage = new PersonnageRessource();
                /* @phpstan-ignore offsetAccess.notFound */
                $ressourcePersonnage->setNombre((int) $data['nombre'] ?: 1);
                $ressourcePersonnage->setRessource($ressource);

                $this->addRessourceToAll($ressourcePersonnage, $all);
                continue 2; // next bonus
            }

            // If we use bonus values instead (condition tested before)
            $ressourcePersonnage = new PersonnageRessource();
            $ressourcePersonnage->setNombre((int) $bonus->getValeur());
            $ressource = new Ressource();
            $titre = $bonus->getData('titre', $bonus->getTitre());
            $description = $bonus->getData('description');
            if (null !== $description) {
                $description = $bonus->getDescription() . ' - ';
            }
            $ressource->setLabel($titre . $description);
            $rarete = new Rarete();
            /* @phpstan-ignore nullCoalesce.offset */
            $rarete->setLabel($data['rarete'] ?? 'Commun');
            $ressource->setRarete($rarete);
            $ressourcePersonnage->setRessource($ressource);

            $this->addRessourceToAll($ressourcePersonnage, $all);
        }

        return $all;
    }

    /** @param Collection<int, PersonnageRessource> $all */
    private function addRessourceToAll(PersonnageRessource $personnageRessource, Collection $all): void
    {
        /** @var PersonnageRessource $existing */
        foreach ($all as $existing) {
            if (
                $existing->getRessource()?->getId() === $personnageRessource->getRessource()?->getId()
                && $existing->getRessource()?->getLabel() === $personnageRessource->getRessource()?->getLabel()
            ) {
                return;
            }
        }

        $all->add($personnageRessource);
    }

    public function getAllRichesse(Personnage $personnage): int
    {
        $all = $personnage->getRichesse();

        foreach ($this->getAllBonus($personnage, BonusType::RICHESSE) as $bonus) {
            if (!$bonus->isRichesse()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($personnage, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe à l'item suivant
                continue;
            }

            $all += (int) $bonus->getValeur();
        }

        return $all ?? 0;
    }
}
