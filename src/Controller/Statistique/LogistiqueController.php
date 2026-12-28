<?php

declare(strict_types=1);

namespace App\Controller\Statistique;

use App\Enum\ZoneStatistique;
use App\Service\Statistique\Logistique;
use App\Service\Statistique\SelectionGn;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(ZoneStatistique::LOGISTIQUE->value)]
class LogistiqueController extends AbstractStatistiqueController
{
    #[Route('/statistique/logistique', name: 'statistique.logistique', methods: ['GET'])]
    public function indexAction(Request $request, SelectionGn $selection, Logistique $statistiques): Response
    {
        return $this->page('statistique/logistique/index.twig', $request, $selection, $statistiques);
    }

    #[Route('/statistique/logistique/export/{cle}.csv', name: 'statistique.logistique.export', requirements: ['cle' => '[a-zA-Z]+'], methods: ['GET'])]
    public function exportAction(string $cle, Request $request, SelectionGn $selection, Logistique $statistiques): StreamedResponse
    {
        return $this->export($cle, $request, $selection, $statistiques);
    }
}
