<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Gn;
use App\Entity\Territoire;
use App\Repository\GnRepository;
use App\Repository\GroupeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SCENARISTE')]
class StrategieController extends AbstractController
{
    /**
     * Présentation des constructions.
     */
    #[Route('/strategie', name: 'strategie.index')]
    public function indexAction(GnRepository $gnRepository, GroupeRepository $groupeRepository): RedirectResponse|Response
    {
        $gn = $this->prochainGn($gnRepository);
        if (!$gn instanceof Gn) {
            return $this->redirectToRoute('homepage');
        }

        // Territoires des groupes inscrits au GN
        $territoires = $groupeRepository->findByGn((int) $gn->getId(), '', '', ['by' => 'nom', 'dir' => 'ASC']);

        $paginator = $groupeRepository->findPaginatedQuery($territoires, 25, $this->getRequestPage());

        return $this->render('strategie/index.twig', [
            'gn' => $gn,
            'paginator' => $paginator,
        ]);
    }

    /**
     * Sortie CSV pour le jeu strategique.
     *
     *  Liste des fiefs /
     *  Nom du groupe qui le contrôle (vide si personne) /
     *  Niveau d'ordre social
     *  Liste des constructions sur le fief
     *  case vide (pour pouvoir le modifier)
     *  valeur de défense max
     *  valeur de défense actuelle (identique pour l'instant mais ce serait bien de prévoir que ça change)
     *  case vide (pour gérer les changements)
     *  case vide (pour mettre les horaires d'attaque ou de défense)
     */
    #[Route('/strategie/csv', name: 'strategie.csv')]
    public function csvAction(EntityManagerInterface $entityManager): StreamedResponse
    {
        /** @var list<Territoire> $territoires */
        $territoires = $entityManager->getRepository(Territoire::class)->findFiefs();
        $entete = [
            'fief',
            'groupe',
            'Statut',
            'Constructions',
            'Constructions ajoutées',
            'Résistance',
            'Défense max',
            'Défense actuelle',
            'Changements',
            'Horaires',
        ];

        return $this->csvIso('eveoniris_strategie', $entete, static function () use ($territoires): iterable {
            foreach ($territoires as $territoire) {
                $groupe = $territoire->getGroupe();

                yield [
                    $territoire->getNom(),
                    $groupe ? '#' . $groupe->getNumero() . ' ' . $groupe->getNom() : 'Aucun',
                    $territoire->getStatut()->value ?? '',
                    implode(' - ', $territoire->getConstructions()->toArray()),
                    '',
                    (string) $territoire->getResistance(),
                    (string) $territoire->getDefense(),
                    (string) $territoire->getDefense(),
                    '',
                    '',
                ];
            }
        });
    }
}
