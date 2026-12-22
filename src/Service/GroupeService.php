<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Background;
use App\Entity\Bonus;
use App\Entity\Debriefing;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\GroupeBonus;
use App\Entity\GroupeGn;
use App\Entity\GroupeHasIngredient;
use App\Entity\GroupeHasRessource;
use App\Entity\Ingredient;
use App\Entity\Item;
use App\Entity\Loi;
use App\Entity\Merveille;
use App\Entity\Personnage;
use App\Entity\PersonnageIngredient;
use App\Entity\PersonnageLangues;
use App\Entity\PersonnageRessource;
use App\Entity\Rarete;
use App\Entity\Ressource;
use App\Entity\SecondaryGroup;
use App\Entity\Territoire;
use App\Entity\User;
use App\Enum\BonusPeriode;
use App\Enum\BonusType;
use App\Enum\Role;
use App\Enum\TerritoireStatut;
use App\Repository\GnRepository;
use App\Repository\IngredientRepository;
use App\Repository\ItemRepository;
use App\Repository\RessourceRepository;
use Carbon\Carbon;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

readonly class GroupeService
{
    public function __construct(
        protected ValidatorInterface $validator,
        protected FormFactoryInterface $formFactory,
        protected UrlGeneratorInterface $urlGenerator,
        protected ConditionsService $conditionsService,
        protected Security $security,
        private IngredientRepository $ingredientRepository,
        private RessourceRepository $ressourceRepository,
        private ItemRepository $itemRepository,
        private GnRepository $gnRepository,
        private StabiliteDomaine $stabiliteDomaine = new StabiliteDomaine(),
    ) {
    }

    /**
     * @return array<int, mixed>
     */
    public function sumAll(Gn $gn, PersonnageService $personnageService, PersonnageRessourceService $personnageRessourceService): array
    {
        $all = [];

        /** @var GroupeGn $groupeGn */
        foreach ($gn->getGroupeGns() as $groupeGn) {
            $groupe = $groupeGn->getGroupe();
            $id = $groupe->getId();

            $all[$id] = [
                'nom' => $groupe->getNom(),
                'id' => $id,
                'richesse' => $this->getAllRichesse($groupe),
                'renomme' => 0,
                'ingredient' => [],
                'langues' => [],
                'ressources' => [],
            ];

            /** @var GroupeHasIngredient $groupeIngredient */
            foreach ($this->getAllIngredient($groupe) as $groupeIngredient) {
                $ingredient = $groupeIngredient->getIngredient();
                if (!$ingredient) {
                    continue;
                }
                if (!isset($all[$id]['ingredient'][$ingredient->getId()])) {
                    $all[$id]['ingredient'][$ingredient->getId()] = [
                        'nb' => 0,
                        'label' => strip_tags($ingredient->getLabel()),
                    ];
                }

                $all[$id]['ingredient'][$ingredient->getId()]['nb'] += $groupeIngredient->getQuantite();
            }

            /** @var GroupeHasRessource $groupeRessource */
            foreach ($this->getAllRessource($groupe) as $groupeRessource) {
                $ressource = $groupeRessource->getRessource();
                if (!isset($all[$id]['ressources'][$ressource->getId()])) {
                    $all[$id]['ressources'][$ressource->getId()] = [
                        'nb' => 0,
                        'label' => strip_tags($ressource->getLabel()),
                    ];
                }
                $all[$id]['ressources'][$ressource->getId()]['nb'] += $ressource->getQuantite();
            }

            /** @var Personnage $personnage */
            foreach ($groupeGn->getPersonnages() as $personnage) {
                if (!$personnage->getVivant()) {
                    continue;
                }

                $all[$id]['richesse'] += $personnageRessourceService->getAllRichesse($personnage);
                $all[$id]['renomme'] += $personnageRessourceService->getAllRenomme($personnage);

                /** @var PersonnageIngredient $personnageIngredient */
                foreach ($personnageRessourceService->getAllIngredient($personnage) as $personnageIngredient) {
                    $ingredient = $personnageIngredient->getIngredient();
                    if (!$ingredient) {
                        continue;
                    }
                    if (!isset($all[$id]['ingredient'][$ingredient->getId()])) {
                        $all[$id]['ingredient'][$ingredient->getId()] = ['nb' => 0, 'label' => $ingredient->getLabel()];
                    }
                    $all[$id]['ingredient'][$ingredient->getId()]['nb'] += $personnageIngredient->getNombre();
                }

                /** @var PersonnageLangues $personnageLangues */
                foreach ($personnageService->getAllLangues($personnage) as $personnageLangues) {
                    $langue = $personnageLangues->getLangue();
                    if (!$langue) {
                        continue;
                    }
                    if (!isset($all[$id]['langues'][$langue->getId()])) {
                        $all[$id]['langues'][$langue->getId()] = ['nb' => 0, 'label' => $langue->getLabel()];
                    }
                    ++$all[$id]['langues'][$langue->getId()]['nb'];
                }

                /** @var PersonnageRessource $personnageRessource */
                foreach ($personnageRessourceService->getAllRessource($personnage) as $personnageRessource) {
                    $ressource = $personnageRessource->getRessource();
                    if (!$ressource) {
                        continue;
                    }
                    if (!isset($all[$id]['ressources'][$ressource->getId()])) {
                        $all[$id]['ressources'][$ressource->getId()] = ['nb' => 0, 'label' => $ressource->getLabel()];
                    }
                    $all[$id]['ressources'][$ressource->getId()]['nb'] += $personnageRessource->getNombre();
                }
            }
        }

        return $all;
    }

    public function getAllRichesse(Groupe $groupe): int
    {
        $all = 0;
        foreach ($this->getAllRichesseDisplay($groupe) as $richesse) {
            $all += $richesse['value'] ?? 0;
        }

        return (int) $all;
    }

    /**
     * @return array<int, mixed>
     */
    public function getAllRichesseDisplay(Groupe $groupe): array
    {
        // (base + bonus) x3 [x0.5 si instable]

        $histories = [];

        /** @var Territoire $territoire */
        foreach ($groupe->getTerritoires() as $territoire) {
            $tresor = $territoire->getTresor();
            $base = $tresor;
            $constructions = [];

            foreach ($territoire->getConstructions() as $construction) {
                $revenu = $construction->getRevenu();
                if ($revenu > 0) {
                    $tresor += $revenu;
                    $constructions[] = '+ ' . $revenu . ' ' . $construction->getLabel();
                }
            }

            $value = $tresor * 3;

            if (!$territoire->isStable()) {
                $value *= 0.5;
            }

            // arrondi au sup
            $value = (int) ceil($value);

            $label = \sprintf(
                "<strong>%s pièces d'argent</strong> fournies par <strong>%s</strong>. Etat %s 3 x (%d %s)",
                $value,
                $territoire->getNom(),
                $territoire->isStable() ? 'stable' : 'instable 0.5 x',
                $base,
                $constructions ? ' ' . implode(', ', $constructions) : '',
            );

            $histories[] = [
                'label' => $label,
                'value' => $value,
            ];
        }

        foreach ($this->getAllBonus($groupe, BonusType::RICHESSE) as $bonus) {
            if (!$bonus->isRichesse()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($groupe, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe à l'item suivant
                continue;
            }

            $source = '';
            if ($bonus->getSourceTmp()) {
                $source .= $bonus->getSourceTmp() . ' - ';
            }
            if ($bonus->getMerveille()) {
                $source .= $bonus->getMerveille()->getLabel();
            }
            if ($bonus->getOrigine()) {
                $source .= $bonus->getOrigine()->getNom();
            }

            $histories[] = [
                'label' => '<strong>' . $bonus->getTitre() . '</strong> fourni(e)s par <strong>' . $source . '</strong></strong> fourni(e)s par <strong>' . $source . '</strong>',
                'value' => (int) $bonus->getValeur(),
            ];
        }

        if ($groupe->getRichesse() > 0) {
            $histories[] = ['label' => $groupe->getRichesse() . " pièces d'argent de richesse supplémentaire"];
        }

        return $histories;
    }

    /**
     * @return Collection<int, Bonus>
     */
    public function getAllBonus(
        Groupe $groupe,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
    ): Collection {
        $all = new ArrayCollection();

        $this->getGroupeBonus($groupe, $type, $withDisabled, $periode, $all);

        $this->getMerveilleBonus($groupe, $type, $withDisabled, $periode, $all);

        return $all;
    }

    /**
     * @param Collection<int, Bonus>|null $all
     *
     * @return Collection<int, Bonus>
     */
    public function getGroupeBonus(
        Groupe $groupe,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
        ?Collection &$all = null,
    ): Collection {
        $all ??= new ArrayCollection();

        /** @var GroupeBonus $groupeBonus */
        foreach ($groupe->getGroupeBonus() as $groupeBonus) {
            // On évite les types non désirés
            if (!$withDisabled && !$groupeBonus->isValid()) {
                continue;
            }

            $bonus = $groupeBonus->getBonus();
            if (!$bonus || !$bonus->isTypeAndPeriode($type, $periode)) {
                continue;
            }

            $bonus->setSourceTmp('GROUPE');

            if (!$all->containsKey($bonus->getId())) {
                $all->offsetSet($bonus->getId(), $bonus);
            }
        }

        return $all;
    }

    /**
     * @param Collection<int, Bonus>|null $all
     * @param array<int, mixed>           $applications
     *
     * @return Collection<int, Bonus>
     */
    public function getMerveilleBonus(
        Groupe $groupe,
        ?BonusType $type = null,
        bool $withDisabled = false,
        ?BonusPeriode $periode = null,
        ?Collection &$all = null,
        array $applications = [],
    ): Collection {
        $all ??= new ArrayCollection();
        // On ne prend que celui du dernier groupe actif
        /** @var Territoire $territoire */
        foreach ($groupe->getTerritoires() as $territoire) {
            /** @var Merveille $merveille */
            foreach ($territoire->getMerveilles() as $merveille) {
                if (!$merveille->isActive()) {
                    continue;
                }

                // Todo merveille can had N bonus
                $bonus = $merveille->getBonus();

                if (null === $bonus) {
                    continue;
                }

                // To display on the bonus, Entity can have a lot of merveille
                $bonus->setMerveille($merveille);

                // On évite les types non désirés
                if (!$withDisabled && !$bonus->isValid()) {
                    continue;
                }

                if ($type && $bonus->getType() !== $type) {
                    continue;
                }

                if ($periode && $bonus->getPeriode() !== $periode) {
                    continue;
                }

                if ($bonus->getApplication() && !empty($applications) && !\in_array($bonus->getApplication(), $applications, true)) {
                    continue;
                }

                if (!$all->containsKey($bonus->getId())) {
                    $all->offsetSet($bonus->getId(), $bonus);
                }
            }
        }

        return $all;
    }

    /**
     * @return Collection<int, GroupeHasIngredient>
     */
    public function getAllIngredient(Groupe $groupe): Collection
    {
        $all = clone $groupe->getGroupeHasIngredients();

        /** @var Territoire $territoire */
        foreach ($groupe->getTerritoires() as $territoire) {
            /** @var Ingredient $ingredientProvided */
            foreach ($territoire->getIngredients() as $ingredientProvided) {
                // Clone to avoid unwanted overwriting
                $ingredient = clone $ingredientProvided;
                $nb = $ingredient->getQuantite();
                if (!$territoire->isStable()) {
                    $nb = (int) ceil($nb * 0.5);
                }

                $ingredient->setLabel('<strong>' . $ingredient->getLabel() . '</strong> fourni(e)s par <strong>' . $territoire->getNom() . '</strong>');

                $groupeHasIngredident = new GroupeHasIngredient();
                $groupeHasIngredident->setQuantite($nb);
                $groupeHasIngredident->setIngredient($ingredient);
                $groupeHasIngredident->setGroupe($groupe);

                $this->addIngredientToAll($groupeHasIngredident, $all);
            }
        }

        foreach ($this->getAllBonus($groupe, BonusType::INGREDIENT) as $bonus) {
            if (!$bonus->isIngredient()) {
                continue;
            }

            $data = $bonus->getDataAsList('ingredient');
            foreach ($data as $ingredientData) {
                if (!isset($ingredientData['id']) || !is_numeric($ingredientData['id'])) {
                    continue;
                }

                if (!$this->conditionsService->isValidConditions($groupe, $bonus->getConditions($ingredientData['condition'] ?? []))) {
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

                $source = '';
                if ($bonus->getSourceTmp()) {
                    $source .= $bonus->getSourceTmp() . ' - ';
                }
                if ($bonus->getMerveille()) {
                    $source .= $bonus->getMerveille()->getLabel();
                }
                if ($bonus->getOrigine()) {
                    $source .= $bonus->getOrigine()->getNom();
                }

                $ingredient->setLabel('<strong>' . $ingredient->getLabel() . '</strong> fourni(e)s par <strong>' . $source . '</strong>');

                $groupeHasIngredident = new GroupeHasIngredient();
                /* @phpstan-ignore nullCoalesce.offset */
                $groupeHasIngredident->setQuantite((int) ($data['nombre'] ?? $bonus->getValeur()) ?: 1);
                $groupeHasIngredident->setIngredient($ingredient);
                $groupeHasIngredident->setGroupe($groupe);

                $this->addIngredientToAll($groupeHasIngredident, $all);
            }
        }

        return $all;
    }

    /** @param Collection<int, GroupeHasIngredient> $all */
    private function addIngredientToAll(GroupeHasIngredient $groupeIngredient, Collection $all): void
    {
        /** @var GroupeHasIngredient $existing */
        foreach ($all as $existing) {
            if ($existing->getIngredient()?->getId() === $groupeIngredient->getIngredient()?->getId() && $existing->getIngredient()?->getLabel() === $groupeIngredient->getIngredient()?->getLabel()) {
                return;
            }
        }

        $all->add($groupeIngredient);
    }

    /**
     * @return Collection<int, GroupeHasRessource>
     */
    public function getAllRessource(Groupe $groupe): Collection
    {
        // Clone to avoid unwanted overwriting
        $all = clone $groupe->getGroupeHasRessources();

        /** @var Territoire $territoire */
        foreach ($groupe->getTerritoires() as $territoire) {
            /** @var Ressource $ressourceExported */
            foreach ($territoire->getExportations() as $ressourceExported) {
                // Clone to avoid unwanted overwriting
                $ressource = clone $ressourceExported;
                $nbRessource = $ressource->getQuantite();

                if (!$territoire->isStable()) {
                    $nbRessource = (int) ceil($nbRessource * 0.5);
                }
                $ressource->setLabel('<strong>' . $ressource->getLabel() . '</strong> fourni(e)s par <strong>' . $territoire->getNom() . '</strong>');

                $ressourceGroupe = new GroupeHasRessource();
                $ressourceGroupe->setQuantite($nbRessource);
                $ressourceGroupe->setRessource($ressource);
                $ressource = null;

                $this->addRessourceToAll($ressourceGroupe, $all);
            }
        }

        foreach ($this->getAllBonus($groupe, BonusType::RESSOURCE) as $bonus) {
            if (!$bonus->isRessource()) {
                continue;
            }

            // this condition is tested before JSON value if we use bonus value only
            /* @phpstan-ignore nullCoalesce.offset */
            if (!$this->conditionsService->isValidConditions($groupe, $bonus->getConditions()['condition'] ?? [])) {
                // on passe au bonus suivant
                continue;
            }

            $data = $bonus->getDataAsList('ressources');

            // If we prefer Json instead of Bonus value
            foreach ($data as $row) {
                if (!isset($row['id']) || !is_numeric($row['id'])) {
                    continue;
                }

                // TODO enhance like we do for other with getConditions and multi bonus
                if (!$this->conditionsService->isValidConditions($groupe, $row['condition'] ?? [])) {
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

                $source = '';
                if ($bonus->getSourceTmp()) {
                    $source .= $bonus->getSourceTmp() . ' - ';
                }
                if ($bonus->getMerveille()) {
                    $source .= $bonus->getMerveille()->getLabel();
                }
                if ($bonus->getOrigine()) {
                    $source .= $bonus->getOrigine()->getNom();
                }
                $ressource->setLabel('<strong>' . $ressource->getLabel() . '</strong> fourni(e)s par <strong>' . $source . '</strong>');

                $ressourceGroupe = new GroupeHasRessource();
                /* @phpstan-ignore offsetAccess.notFound */
                $ressourceGroupe->setQuantite((int) $data['nombre'] ?: 1);
                $ressourceGroupe->setRessource($ressource);

                $this->addRessourceToAll($ressourceGroupe, $all);
                continue 2; // next bonus
            }

            // If we use bonus values instead (condition tested before)
            $ressourceGroupe = new GroupeHasRessource();
            $ressourceGroupe->setQuantite((int) $bonus->getValeur());
            $ressource = new Ressource();
            $ressource->setLabel($bonus->getTitre() . ' - ' . $bonus->getDescription());
            $rarete = new Rarete();
            /* @phpstan-ignore nullCoalesce.offset */
            $rarete->setLabel($data['rarete'] ?? 'Commun');
            $ressource->setRarete($rarete);
            $ressourceGroupe->setRessource($ressource);

            $this->addRessourceToAll($ressourceGroupe, $all);
        }

        return $all;
    }

    /** @param Collection<int, GroupeHasRessource> $all */
    private function addRessourceToAll(GroupeHasRessource $groupeHasRessource, Collection $all): void
    {
        /** @var GroupeHasRessource $existing */
        foreach ($all as $existing) {
            if ($existing->getRessource()->getId() === $groupeHasRessource->getRessource()->getId() && $existing->getRessource()->getLabel() === $groupeHasRessource->getRessource()->getLabel()) {
                return;
            }
        }

        $all->add($groupeHasRessource);
    }

    /**
     * @return Collection<int, Personnage>
     */
    public function getPersonnages(GroupeGn $groupeGn): Collection
    {
        return $groupeGn->getPersonnages();
    }

    /**
     * @return Collection<int, Item>
     */
    public function getAllItems(Groupe $groupe): Collection
    {
        $all = clone $groupe->getItems();

        foreach ($this->getAllBonus($groupe, BonusType::ITEM) as $bonus) {
            if (!$bonus->isItem()) {
                continue;
            }

            $data = $bonus->getDataAsList('items');

            foreach ($data as $itemData) {
                if (!isset($itemData['id']) || !is_numeric($itemData['id'])) {
                    continue;
                }

                if (!$this->conditionsService->isValidConditions($groupe, $itemData['condition'] ?? [])) {
                    // on passe à l'item suivant
                    continue;
                }

                // Attribution
                $item = $this->itemRepository->find($itemData['id'] ?? 0);

                if (!$item) {
                    // Generate one
                    $item = new Item();
                    $item->setLabel($itemData['label'] ?? $bonus->getTitre());
                    $item->setNumero($itemData['numero'] ?? (int) $bonus->getValeur());
                    $item->setIdentification($itemData['identification'] ?? 0);
                    $item->setCouleur($itemData['couleur'] ?? 'aucune');
                    $item->setDescription($itemData['description'] ?? $bonus->getDescription());
                    $item->setSpecial($itemData['special'] ?? null);
                    /* @phpstan-ignore argument.type */
                    $item->setQuality(isset($itemData['quality']) ? (int) $itemData['quality'] : null);
                }

                $source = '';
                if ($bonus->getSourceTmp()) {
                    $source .= $bonus->getSourceTmp() . ' - ';
                }
                if ($bonus->getMerveille()) {
                    $source .= $bonus->getMerveille()->getLabel();
                }
                if ($bonus->getOrigine()) {
                    $source .= $bonus->getOrigine()->getNom();
                }
                $item->setLabel('<strong>' . $item->getLabel() . '</strong> fourni(e)s par <strong>' . $source . '</strong>');

                $this->addItemToAll($groupe, $item, $all);
            }
        }

        return $all;
    }

    /** @param Collection<int, Item> $items */
    private function addItemToAll(Groupe $groupe, Item $item, Collection $items): void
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
    public function getAllMateriel(Groupe $groupe): array
    {
        $all = $groupe->getMateriel() ? [$groupe->getMateriel()] : [];

        foreach ($this->getAllBonus($groupe, BonusType::MATERIEL) as $bonus) {
            if (!$bonus->isMateriel()) {
                continue;
            }

            if (!$this->conditionsService->isValidConditions($groupe, $bonus->getJsonData()['condition'] ?? [])) {
                // on passe à l'item suivant
                continue;
            }

            $source = '';
            if ($bonus->getSourceTmp()) {
                $source .= $bonus->getSourceTmp() . ' - ';
            }
            if ($bonus->getMerveille()) {
                $source .= $bonus->getMerveille()->getLabel();
            }
            if ($bonus->getOrigine()) {
                $source .= $bonus->getOrigine()->getNom();
            }

            $prefix = '';
            if (BonusPeriode::RETOUR_DE_JEU->value === $bonus->getPeriode()->value) {
                $prefix = 'RETOUR DE JEU : ';
            }

            $all[] = \sprintf('%s<strong>%s</strong> : <strong>%s</strong>%s', $prefix, $source, $bonus->getTitre(), ' ' . $bonus->getDescription());
        }

        return $all;
    }

    /**
     * @return ArrayCollection<int, Background>
     */
    public function getGroupeBackgroundsVisibleForCurrentUser(Groupe $groupe): ArrayCollection
    {
        return $this->filterVisibilityForCurrentUser($groupe, $groupe->getBackgrounds());
    }

    /**
     * @param Collection<int, mixed> $datas
     *
     * @return ArrayCollection<int, mixed>
     */
    public function filterVisibilityForCurrentUser(Groupe $groupe, Collection $datas): ArrayCollection
    {
        $filtred = new ArrayCollection();

        // Public require at least a logged user
        /** @var User $user */
        $user = $this->security->getUser();

        if (!$this->security->isGranted(Role::USER->value)) {
            return $filtred;
        }

        $personnagesIds = [];
        foreach ($user->getPersonnages() as $personnage) {
            $personnagesIds[$personnage->getid()] = $personnage;
        }

        $groupeOwnerForGn = [];
        $groupeMemberForGn = [];
        /** @var GroupeGn $groupeGn */
        foreach ($groupe->getGroupeGns() as $groupeGn) {
            $partPersoId = $groupeGn->getParticipant()?->getPersonnage()?->getId();
            if ($partPersoId && isset($personnagesIds[$partPersoId]) && $groupeGn->getGn()->getId()) {
                $groupeOwnerForGn[$groupeGn->getGn()->getId()] = true;
            }

            /** @var Personnage $personnage */
            foreach ($groupeGn->getPersonnages() as $personnage) {
                if (!(isset($personnagesIds[$personnage->getId()]) && $groupeGn->getGn()->getId())) {
                    continue;
                }

                $groupeMemberForGn[$groupeGn->getGn()->getId()] = true;
            }
        }

        foreach ($datas as $data) {
            if ($this->security->isGranted(Role::SCENARISTE->value) || $data->getVisibility()?->isPublic()) {
                $filtred->add($data);
                continue;
            }

            // « Seuls les scénaristes peuvent voir ceci »
            if ($data->getVisibility()?->isPrivate()) {
                continue;
            }

            // Owner For a specific GN
            if (!isset($groupeOwnerForGn[$data->getGn()?->getId()]) && $data->getVisibility()?->isGroupeOwner()) {
                continue;
            }

            // Member for a specific GN
            if (!isset($groupeMemberForGn[$data->getGn()?->getId()]) && $data->getVisibility()?->isGroupeMember()) {
                continue;
            }

            // Author of it
            if ($data->getVisibility()?->isAuthor() && $user->getId() !== $data->getUser()?->getId()) {
                continue;
            }

            $filtred->add($data);
        }

        return $filtred;
    }

    /**
     * @return ArrayCollection<int, Debriefing>
     */
    /**
     * Un élément (background, debriefing) ouvert par son id doit respecter la même visibilité que dans les listes.
     */
    public function isVisibleForCurrentUser(Background|Debriefing $data): bool
    {
        $groupe = $data->getGroupe();

        return null !== $groupe && !$this->filterVisibilityForCurrentUser($groupe, new ArrayCollection([$data]))->isEmpty();
    }

    /**
     * @return ArrayCollection<int, mixed>
     */
    public function getGroupeDebriefingsVisibleForCurrentUser(Groupe $groupe): ArrayCollection
    {
        return $this->filterVisibilityForCurrentUser($groupe, $groupe->getDebriefings());
    }

    /**
     * @return array<int, Loi>|Collection<int, Loi>
     */
    public function getLois(Groupe $groupe): array|Collection
    {
        // Lois du pays du personnage initié
        $lois = new ArrayCollection();
        /** @var Territoire $territoire */
        foreach ($groupe->getTerritoires() as $territoire) {
            /** @var Territoire $fief */
            foreach ($territoire->getAncestors() as $fief) {
                foreach ($fief->getLois() as $loi) {
                    $lois->add($loi);
                }
            }
        }

        return $lois;
    }

    public function getNextSessionGn(): ?Gn
    {
        return $this->gnRepository->findNext();
    }

    public function getLastDoneSessionGn(): ?Gn
    {
        $criteria = new Criteria();
        $criteria->where(Criteria::expr()->lt('date_fin', Carbon::now()))->orderBy(['date_fin' => 'DESC']);

        return $this->gnRepository->matching($criteria)->first() ?: null;
    }

    public function getStatutTerritoire(Territoire $territoire): TerritoireStatut
    {
        $dirigeant = $this->getSuzerain($territoire);
        if (!$dirigeant) {
            return TerritoireStatut::INSTABLE;
        }

        return $this->stabiliteDomaine->statut(
            $dirigeant->getRenomme(),
            $this->getNombreFiefsDomaine($territoire),
            $this->hasPalaisDomaine($territoire),
        );
    }

    /**
     * Nombre de fiefs dirigés par le Suzerain, c'est-à-dire les fiefs du groupe qui tient ce territoire.
     * Sans groupe, on se rabat sur les fiefs du territoire lui-même (au moins 1).
     */
    public function getNombreFiefsDomaine(Territoire $territoire): int
    {
        $groupe = $territoire->getGroupe();
        if (null === $groupe) {
            return max($territoire->getTerritoires()->count(), 1);
        }

        return max($groupe->getFiefs()->count(), 1);
    }

    /**
     * Un Palais sur au moins un territoire du domaine (non cumulatif).
     */
    public function hasPalaisDomaine(Territoire $territoire): bool
    {
        $territoires = $territoire->getGroupe()?->getTerritoires() ?? [$territoire];
        foreach ($territoires as $t) {
            foreach ($t->getConstructions() as $construction) {
                if (StabiliteDomaine::CONSTRUCTION_PALAIS_ID === $construction->getId() || 'palais' === mb_strtolower(trim((string) $construction->getLabel()))) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getSuzerain(Territoire $territoire): ?Personnage
    {
        /** @var GroupeGn|false $lastGroupeGn */
        $lastGroupeGn = $territoire->getGroupe()?->getGroupeGns()?->last();
        if (!$lastGroupeGn) {
            return null;
        }
        $dirigeant = $lastGroupeGn->getSuzerain(false);
        if (!$dirigeant) {
            return null;
        }

        return $dirigeant;
    }

    public function getRenommeRequired(Territoire $territoire): int
    {
        return $this->stabiliteDomaine->renommeRequise(
            $this->getNombreFiefsDomaine($territoire),
            $this->hasPalaisDomaine($territoire),
        );
    }

    /**
     * Le suzerain est désigné par le propriétaire du personnage portant le titre,
     * et non par le personnage actuellement actif du joueur : un suzerain peut
     * posséder plusieurs personnages et le sien peut ne pas être celui qui est actif.
     */
    public function isUserSuzerain(GroupeGn $groupeGn, ?User $user = null): bool
    {
        $user ??= $this->security->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $suzerain = $groupeGn->getSuzerain(false);
        if (!$suzerain) {
            return false;
        }

        if ($suzerain->getUser()?->getId() === $user->getId()) {
            return true;
        }

        foreach ($user->getPersonnages() as $personnage) {
            if ($personnage->getId() === $suzerain->getId()) {
                return true;
            }
        }

        return false;
    }

    public function isInSecondaryGroup(
        SecondaryGroup $secondaryGroup,
        ?Personnage $personnage = null,
        ?User $user = null,
    ): bool {
        // On se basera sur le personnage actif
        if ($user && !$personnage) {
            $personnage = $user->getPersonnage();
        }

        if (!$personnage) {
            return false;
        }

        return $secondaryGroup->isMembre($personnage) || $secondaryGroup->isResponsable($personnage);
    }

    public function isUserIsGroupeMember(Groupe $groupe): bool
    {
        /** @var User|null $user */
        $user = $this->security->getUser();
        if (!$user) {
            return false;
        }

        foreach ($user->getParticipants() as $participant) {
            if ($participant->getGroupe()?->getId() === $groupe->getId()) {
                return true;
            }
        }

        return false;
    }

    public function isUserIsGroupeResponsable(Groupe $groupe): bool
    {
        /** @var User|null $user */
        $user = $this->security->getUser();
        if (!$user) {
            return false;
        }
        /** @var GroupeGn|false $groupeGn */
        $groupeGn = $groupe->getGroupeGns()->last();
        if (!$groupeGn) {
            return false;
        }

        return ($groupeGn->getParticipant()?->getUser()?->getId() ?? $groupe->getUserRelatedByResponsableId()?->getId()) === $user->getId();
    }

    public function isUserIsGroupeGnMember(GroupeGn $groupeGn): bool
    {
        /** @var User|null $user */
        $user = $this->security->getUser();
        if (!$user) {
            return false;
        }

        foreach ($user->getParticipants() as $participant) {
            if ($participant->getGroupeGn()?->getId() === $groupeGn->getId()) {
                return true;
            }
        }

        return false;
    }

    public function isUserIsGroupeGnResponsable(GroupeGn $groupeGn): bool
    {
        /** @var User|null $user */
        $user = $this->security->getUser();
        if (!$user) {
            return false;
        }

        return $groupeGn->getParticipant()?->getUser()?->getId() === $user->getId();
    }

    public function getUserLastGroupeGn(Groupe $groupe): ?GroupeGn
    {
        /** @var User|null $user */
        $user = $this->security->getUser();
        if (!$user) {
            return null;
        }

        $lastGroupeGn = null;
        $lastId = 0;

        foreach ($user->getParticipants() as $participant) {
            $ggn = $participant->getGroupeGn();
            if ($ggn && $ggn->getGroupe()->getId() === $groupe->getId() && $ggn->getId() > $lastId) {
                $lastGroupeGn = $ggn;
                $lastId = $ggn->getId();
            }
        }

        return $lastGroupeGn;
    }

    /** @return array<int, GroupeGn> */
    public function getUserGroupeGns(Groupe $groupe): array
    {
        /** @var User|null $user */
        $user = $this->security->getUser();
        if (!$user) {
            return [];
        }

        $result = [];
        foreach ($user->getParticipants() as $participant) {
            $ggn = $participant->getGroupeGn();
            if ($ggn && $ggn->getGroupe()->getId() === $groupe->getId()) {
                $result[$ggn->getId()] = $ggn;
            }
        }

        return array_values($result);
    }

    /**
     * Retourne la liste détaillée des sources de richesse d'un groupe.
     *
     * @return list<array{type: string, source: string, value: int, detail: string}>
     */
    public function getAllRichesseBreakdown(Groupe $groupe): array
    {
        $breakdown = [];

        foreach ($groupe->getTerritoires() as $territoire) {
            $tresor = $territoire->getTresor();
            $constructions = [];

            foreach ($territoire->getConstructions() as $construction) {
                $revenu = $construction->getRevenu();
                if ($revenu > 0) {
                    $tresor += $revenu;
                    $constructions[] = '+' . $revenu . ' ' . $construction->getLabel();
                }
            }

            $value = $tresor * 3;
            $stable = $territoire->isStable();
            if (!$stable) {
                $value *= 0.5;
            }
            $value = (int) ceil($value);

            $detail = '×3' . ($stable ? '' : ' ×0.5 (instable)');
            if ($constructions) {
                $detail .= ', ' . implode(', ', $constructions);
            }

            $breakdown[] = [
                'type' => 'territoire',
                'source' => $territoire->getNom(),
                'value' => $value,
                'detail' => $detail,
            ];
        }

        foreach ($this->getAllBonus($groupe, BonusType::RICHESSE) as $bonus) {
            if (!$bonus->isRichesse()) {
                continue;
            }
            if (!$this->conditionsService->isValidConditions($groupe, $bonus->getJsonData()['condition'] ?? [])) {
                continue;
            }

            $source = $bonus->getSourceTmp() ?? '';
            if ($bonus->getMerveille()) {
                $source = ($source ? $source . ' - ' : '') . $bonus->getMerveille()->getLabel();
            }
            if ($bonus->getOrigine()) {
                $source = ($source ? $source . ' - ' : '') . $bonus->getOrigine()->getNom();
            }

            $breakdown[] = [
                'type' => $bonus->getMerveille() ? 'merveille' : 'bonus',
                'source' => $source ?: $bonus->getTitre(),
                'value' => (int) $bonus->getValeur(),
                'detail' => $bonus->getTitre(),
            ];
        }

        if ($groupe->getRichesse() > 0) {
            $breakdown[] = [
                'type' => 'direct',
                'source' => 'Richesse directe',
                'value' => $groupe->getRichesse(),
                'detail' => '',
            ];
        }

        return $breakdown;
    }

    /** @return array<string, int> label => quantite_totale, triés alphabétiquement */
    public function computeSyntheseRessources(Groupe $groupe, PersonnageRessourceService $personnageRessourceService, ?GroupeGn $groupeGn = null): array
    {
        $totals = [];

        foreach ($this->getAllRessource($groupe) as $gr) {
            $label = strip_tags($gr->getRessource()->getLabel());
            $totals[$label] = ($totals[$label] ?? 0) + $gr->getQuantite();
        }

        $session = $groupeGn ?? $groupe->getNextSession();
        if ($session) {
            foreach ($session->getParticipants() as $participant) {
                if (!$participant->getPersonnage()) {
                    continue;
                }
                foreach ($personnageRessourceService->getAllRessource($participant->getPersonnage()) as $pr) {
                    $label = strip_tags($pr->getRessource()->getLabel());
                    $totals[$label] = ($totals[$label] ?? 0) + $pr->getNombre();
                }
            }
        }

        ksort($totals, \SORT_STRING | \SORT_FLAG_CASE);

        return $totals;
    }

    /** @return array<string, int> label => quantite_totale, triés alphabétiquement */
    public function computeSyntheseIngredients(Groupe $groupe, PersonnageRessourceService $personnageRessourceService, ?GroupeGn $groupeGn = null): array
    {
        $totals = [];

        foreach ($this->getAllIngredient($groupe) as $gi) {
            $label = strip_tags($gi->getIngredient()->getLabel());
            $totals[$label] = ($totals[$label] ?? 0) + $gi->getQuantite();
        }

        $session = $groupeGn ?? $groupe->getNextSession();
        if ($session) {
            foreach ($session->getParticipants() as $participant) {
                if (!$participant->getPersonnage()) {
                    continue;
                }
                foreach ($personnageRessourceService->getAllIngredient($participant->getPersonnage()) as $pi) {
                    $label = strip_tags($pi->getIngredient()->getLabel());
                    $totals[$label] = ($totals[$label] ?? 0) + $pi->getNombre();
                }
            }
        }

        ksort($totals, \SORT_STRING | \SORT_FLAG_CASE);

        return $totals;
    }

    /** @return array{groupe: int, pj: array<string, int>, total: int, breakdown: list<array{type: string, source: string, value: int, detail: string}>} */
    public function computeSyntheseRichesse(Groupe $groupe, PersonnageRessourceService $personnageRessourceService, ?GroupeGn $groupeGn = null): array
    {
        $groupeRichesse = $this->getAllRichesse($groupe);
        $pjRichesse = [];
        $totalPj = 0;

        $session = $groupeGn ?? $groupe->getNextSession();
        if ($session) {
            foreach ($session->getParticipants() as $participant) {
                if (!$participant->getPersonnage()) {
                    continue;
                }
                $r = $personnageRessourceService->getAllRichesse($participant->getPersonnage());
                if ($r > 0) {
                    $pjRichesse[$participant->getPersonnage()->getNom()] = $r;
                    $totalPj += $r;
                }
            }
        }

        return [
            'groupe' => $groupeRichesse,
            'pj' => $pjRichesse,
            'total' => $groupeRichesse + $totalPj,
            'breakdown' => $this->getAllRichesseBreakdown($groupe),
        ];
    }
}
