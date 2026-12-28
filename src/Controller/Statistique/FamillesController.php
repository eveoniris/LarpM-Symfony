<?php

declare(strict_types=1);

namespace App\Controller\Statistique;

use App\Enum\ZoneStatistique;
use App\Service\Statistique\Familles;
use App\Service\Statistique\SelectionGn;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(ZoneStatistique::JEU->value)]
class FamillesController extends AbstractStatistiqueController
{
    #[Route('/statistique/familles', name: 'statistique.familles', methods: ['GET'])]
    public function indexAction(Request $request, SelectionGn $selection, Familles $statistiques): Response
    {
        return $this->page('statistique/familles/index.twig', $request, $selection, $statistiques);
    }

    #[Route('/statistique/familles/export/{cle}.csv', name: 'statistique.familles.export', requirements: ['cle' => '[a-zA-Z]+'], methods: ['GET'])]
    public function exportAction(string $cle, Request $request, SelectionGn $selection, Familles $statistiques): StreamedResponse
    {
        return $this->export($cle, $request, $selection, $statistiques);
    }
}
