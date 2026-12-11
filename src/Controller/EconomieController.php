<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Gn;
use App\Repository\GnRepository;
use App\Repository\GroupeGnRepository;
use App\Service\EconomieService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SCENARISTE')]
class EconomieController extends AbstractController
{
    /**
     * Bilan économique des groupes inscrits au prochain GN.
     */
    #[Route('/economie', name: 'economie.index')]
    public function indexAction(
        GnRepository $gnRepository,
        GroupeGnRepository $groupeGnRepository,
        EconomieService $economieService,
    ): RedirectResponse|Response {
        $gn = $this->prochainGn($gnRepository);
        if (!$gn instanceof Gn) {
            return $this->redirectToRoute('homepage');
        }

        return $this->render('economie/index.twig', [
            'gn' => $gn,
            ...$economieService->bilan($groupeGnRepository->findByGn((int) $gn->getId())),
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
