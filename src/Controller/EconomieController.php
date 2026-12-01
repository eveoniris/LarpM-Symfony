<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Gn;
use App\Repository\GnRepository;
use App\Repository\GroupeGnRepository;
use ArrayIterator;
use Doctrine\Common\Collections\ArrayCollection;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SCENARISTE')]
class EconomieController extends AbstractController
{
    /**
     * Présentation des constructions.
     */
    #[Route('/economie', name: 'economie.index')]
    public function indexAction(GnRepository $gnRepository, GroupeGnRepository $groupeGnRepository): RedirectResponse|Response
    {
        /* calcul de la masse monétaire :
         * correspond à somme des revenus des groupes en jeu
         * les revenus d'un groupe provient des territoire qu'il contrôle
         *
         * calcul des ressources :
         * Les ressources en jeu correspond à la totalité des ressources
         * fourni par les territoires contrôlé par les groupes
         *
         **/

        /** @var ArrayCollection<int, mixed> $territoires */
        $territoires = new ArrayCollection();
        /** @var ArrayCollection<int, array{label: string, nombre: int, territoires: array<mixed>}> $ressources */
        $ressources = new ArrayCollection();
        /** @var ArrayCollection<int, array{label: string, nombre: int, territoires: array<mixed>}> $ingredients */
        $ingredients = new ArrayCollection();
        /** @var ArrayCollection<int, array{label: string, nombre: int, territoires: array<mixed>}> $constructions */
        $constructions = new ArrayCollection();

        // Groupes participants au prochain GN
        $gn = $this->prochainGn($gnRepository);
        if (!$gn instanceof Gn) {
            return $this->redirectToRoute('homepage');
        }

        $groupesGn = $groupeGnRepository->findByGn((int) $gn->getId());

        $masseMonetaire = 0;

        foreach ($groupesGn as $groupeGn) {
            $groupe = $groupeGn->getGroupe();

            foreach ($groupe->getTerritoires() as $territoire) {
                $territoires[] = $territoire;
            }

            if ($groupe->getRichesse()) {
                $masseMonetaire += (int) $groupe->getRichesse();
            }

            // Cumul par ressource et par ingrédient sur l'ensemble des groupes (la valeur lue est une copie : on la réenregistre)
            foreach ($groupe->getGroupeHasRessources() as $groupeHasRessource) {
                $ressource = $groupeHasRessource->getRessource();
                $id = (int) $ressource?->getId();
                $value = $ressources->get($id) ?? ['label' => $ressource?->getLabel(), 'nombre' => 0, 'territoires' => []];
                $value['nombre'] += (int) $groupeHasRessource->getQuantite();
                $ressources->set($id, $value);
            }

            foreach ($groupe->getGroupeHasIngredients() as $groupeHasIngredient) {
                $ingredient = $groupeHasIngredient->getIngredient();
                $id = (int) $ingredient?->getId();
                $value = $ingredients->get($id) ?? ['label' => (string) $ingredient?->getLabel(), 'nombre' => 0, 'territoires' => []];
                $value['nombre'] += (int) $groupeHasIngredient->getQuantite();
                $ingredients->set($id, $value);
            }
        }

        foreach ($territoires as $territoire) {
            $masseMonetaire += $territoire->getTresor();

            // récupération des ressources
            foreach ($territoire->getExportations() as $ressource) {
                if ($ressources->containsKey($ressource->getId())) {
                    $value = $ressources->get($ressource->getId());
                    ++$value['nombre'];
                    $value['territoires'][] = $territoire;

                    $ressources->set($ressource->getId(), $value);
                } else {
                    $ressources->set($ressource->getId(), [
                        'label' => $ressource->getLabel(),
                        'nombre' => 1,
                        'territoires' => [$territoire],
                    ]);
                }
            }

            // classement des résultats par ordre décroissant
            /** @var ArrayIterator<int, mixed> $iterator */
            $iterator = $ressources->getIterator();
            $iterator->uasort(static fn (array $first, array $second): int => (int) $first['nombre'] < (int) $second['nombre'] ? 1 : -1);
            $ressources = new ArrayCollection(iterator_to_array($iterator));

            // récupération des ingrédients
            foreach ($territoire->getIngredients() as $ingredient) {
                if ($ingredients->containsKey($ingredient->getId())) {
                    $value = $ingredients->get($ingredient->getId());
                    ++$value['nombre'];
                    $value['territoires'][] = $territoire;

                    $ingredients->set($ingredient->getId(), $value);
                } else {
                    $ingredients->set($ingredient->getId(), [
                        'label' => $ingredient->getLabel(),
                        'nombre' => 1,
                        'territoires' => [$territoire],
                    ]);
                }
            }

            // classement des résultats par ordre décroissant
            /** @var ArrayIterator<int, mixed> $iterator */
            $iterator = $ingredients->getIterator();
            $iterator->uasort(static fn (array $first, array $second): int => (int) $first['nombre'] < (int) $second['nombre'] ? 1 : -1);
            $ingredients = new ArrayCollection(iterator_to_array($iterator));

            // récupération des constructions
            foreach ($territoire->getConstructions() as $construction) {
                if ($constructions->containsKey($construction->getId())) {
                    $value = $constructions->get($construction->getId());
                    ++$value['nombre'];
                    $value['territoires'][] = $territoire;

                    $constructions->set($construction->getId(), $value);
                } else {
                    $constructions->set($construction->getId(), [
                        'label' => $construction->getLabel(),
                        'nombre' => 1,
                        'territoires' => [$territoire],
                    ]);
                }
            }

            // classement des résultats par ordre décroissant
            /** @var ArrayIterator<int, mixed> $iterator */
            $iterator = $constructions->getIterator();
            $iterator->uasort(static fn (array $first, array $second): int => (int) $first['nombre'] < (int) $second['nombre'] ? 1 : -1);
            $constructions = new ArrayCollection(iterator_to_array($iterator));
        }

        return $this->render('economie/index.twig', [
            'gn' => $gn,
            'masseMonetaire' => $masseMonetaire,
            'ressources' => $ressources,
            'ingredients' => $ingredients,
            'constructions' => $constructions,
        ]);
    }

    /**
     * Sortie du fichier pour le jeu économique.
     */
    #[Route('/economie/csv', name: 'economie.csv')]
    public function csvAction(GnRepository $gnRepository, GroupeGnRepository $groupeGnRepository): RedirectResponse|StreamedResponse
    {
        // Groupes participants au prochain GN
        $gn = $this->prochainGn($gnRepository);
        if (!$gn instanceof Gn) {
            return $this->redirectToRoute('homepage');
        }

        $groupesGn = $groupeGnRepository->findByGn((int) $gn->getId());
        $entete = [
            'fief',
            'groupe',
            'Statut',
            'Constructions',
            'Constructions ajoutées',
            'Ressources',
            'Ingrédients',
            'Or',
            'Distribution',
        ];

        return $this->csvIso('eveoniris_economie', $entete, static function () use ($groupesGn): iterable {
            foreach ($groupesGn as $groupeGn) {
                foreach ($groupeGn->getGroupe()->getTerritoires() as $territoire) {
                    $groupe = $territoire->getGroupe();

                    yield [
                        $territoire->getNom(),
                        $groupe ? '#' . $groupe->getNumero() . ' ' . $groupe->getNom() : 'Aucun',
                        $territoire->getStatut()->value ?? '',
                        implode(' - ', $territoire->getConstructions()->toArray()),
                        '',
                        implode(' - ', $territoire->getExportations()->toArray()),
                        implode(' - ', $territoire->getIngredients()->toArray()),
                        (string) $territoire->getRichesse() . ' (' . (string) $territoire->getTresor() . ')',
                        '',
                    ];
                }
            }
        });
    }
}
