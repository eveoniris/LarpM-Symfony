<?php

declare(strict_types=1);

namespace App\Controller\Statistique;

use App\Entity\Gn;
use App\Enum\ZoneStatistique;
use App\Security\Voter\StatistiqueVoter;
use App\Service\Statistique\SelectionGn;
use App\Service\StatistiqueDashboardService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Tableau de bord GN : chaque bloc n'est calculé que si sa zone est accordée.
 */
#[IsGranted(StatistiqueVoter::ACCES)]
class TableauDeBordController extends AbstractStatistiqueController
{
    #[Route('/statistique', name: 'statistique', methods: ['GET'])]
    #[Route('/statistique/{gn}', name: 'statistique.gn', requirements: ['gn' => Requirement::DIGITS], methods: ['GET'])]
    public function indexAction(
        ?Gn $gn,
        Request $request,
        SelectionGn $selection,
        StatistiqueDashboardService $dashboard,
    ): Response {
        $gns = $selection->depuisRequete($request, $gn);
        $gestion = [] !== $gns && $this->isGranted(ZoneStatistique::GESTION->value);

        return $this->render('statistique/index.twig', [
            'gns' => $gns,
            'choixGns' => $selection->choix(),
            'archives' => $dashboard->getArchives($gns),
            'kpis' => $gestion ? $dashboard->getKpis($gns[0]) : null,
            'chiffres' => $gestion ? $dashboard->tableauChiffres($gns) : null,
            'tableaux' => [] !== $gns && $this->isGranted(ZoneStatistique::JEU->value)
                ? $dashboard->tableauxRepartitions($gns)
                : [],
        ]);
    }

    #[Route('/statistique/{gn}/figer', name: 'statistique.figer', requirements: ['gn' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function figerAction(Gn $gn, Request $request, StatistiqueDashboardService $dashboard): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('statistique_figer_' . $gn->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        $dashboard->figer($gn);
        $this->addFlash('success', \sprintf('Les chiffres de %s sont figés.', $gn->getLabel()));

        return $this->redirectToRoute('statistique.gn', ['gn' => $gn->getId()]);
    }

    #[Route('/statistique/export/{cle}.csv', name: 'statistique.export', requirements: ['cle' => '[a-zA-Z]+'], methods: ['GET'])]
    public function exportAction(
        string $cle,
        Request $request,
        SelectionGn $selection,
        StatistiqueDashboardService $dashboard,
    ): StreamedResponse {
        $zone = 'chiffres' === $cle ? ZoneStatistique::GESTION : ZoneStatistique::JEU;
        $this->denyAccessUnlessGranted($zone->value);

        $gns = $selection->depuisRequete($request);
        $tableau = match (true) {
            [] === $gns => null,
            'chiffres' === $cle => $dashboard->tableauChiffres($gns),
            default => $dashboard->tableauxRepartitions($gns)[$cle] ?? null,
        };

        return $this->csv($tableau ?? throw $this->createNotFoundException());
    }
}
