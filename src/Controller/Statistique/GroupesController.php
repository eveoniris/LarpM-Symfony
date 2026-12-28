<?php

declare(strict_types=1);

namespace App\Controller\Statistique;

use App\Enum\ZoneStatistique;
use App\Service\Statistique\Groupes;
use App\Service\Statistique\SelectionGn;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(ZoneStatistique::GESTION->value)]
class GroupesController extends AbstractStatistiqueController
{
    #[Route('/statistique/groupes', name: 'statistique.groupes', methods: ['GET'])]
    public function indexAction(Request $request, SelectionGn $selection, Groupes $statistiques): Response
    {
        return $this->page('statistique/groupes/index.twig', $request, $selection, $statistiques);
    }

    #[Route('/statistique/groupes/export/{cle}.csv', name: 'statistique.groupes.export', requirements: ['cle' => '[a-zA-Z]+'], methods: ['GET'])]
    public function exportAction(string $cle, Request $request, SelectionGn $selection, Groupes $statistiques): StreamedResponse
    {
        return $this->export($cle, $request, $selection, $statistiques);
    }
}
