<?php

declare(strict_types=1);

namespace App\Controller\Statistique;

use App\Enum\ZoneStatistique;
use App\Service\Statistique\Inscriptions;
use App\Service\Statistique\SelectionGn;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(ZoneStatistique::GESTION->value)]
class InscriptionsController extends AbstractStatistiqueController
{
    #[Route('/statistique/inscriptions', name: 'statistique.inscriptions', methods: ['GET'])]
    public function indexAction(Request $request, SelectionGn $selection, Inscriptions $statistiques): Response
    {
        return $this->page('statistique/inscriptions/index.twig', $request, $selection, $statistiques);
    }

    #[Route('/statistique/inscriptions/export/{cle}.csv', name: 'statistique.inscriptions.export', requirements: ['cle' => '[a-zA-Z]+'], methods: ['GET'])]
    public function exportAction(string $cle, Request $request, SelectionGn $selection, Inscriptions $statistiques): StreamedResponse
    {
        return $this->export($cle, $request, $selection, $statistiques);
    }
}
