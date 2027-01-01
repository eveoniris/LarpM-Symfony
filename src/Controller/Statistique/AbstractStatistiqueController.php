<?php

declare(strict_types=1);

namespace App\Controller\Statistique;

use App\Controller\AbstractController;
use App\Service\Statistique\SelectionGn;
use App\Service\Statistique\Tableau;
use App\Service\Statistique\TableauxStatistiques;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Base des pages de statistiques : choix des GN et export CSV.
 * Les droits de la zone sont posés par #[IsGranted] sur chaque contrôleur.
 */
abstract class AbstractStatistiqueController extends AbstractController
{
    protected function page(
        string $template,
        Request $request,
        SelectionGn $selection,
        TableauxStatistiques $statistiques,
    ): Response {
        $gns = $selection->depuisRequete($request);

        return $this->render($template, [
            'gns' => $gns,
            'choixGns' => $selection->choix(),
            'tableaux' => [] === $gns ? [] : $statistiques->tableaux($gns),
        ]);
    }

    protected function export(
        string $cle,
        Request $request,
        SelectionGn $selection,
        TableauxStatistiques $statistiques,
    ): StreamedResponse {
        $gns = $selection->depuisRequete($request);
        $tableau = [] === $gns ? null : $statistiques->tableaux($gns)[$cle] ?? null;

        return $this->csv($tableau ?? throw $this->createNotFoundException());
    }

    protected function csv(Tableau $tableau): StreamedResponse
    {
        return $this->sendCsv(title: 'statistiques ' . $tableau->titre, header: $tableau->entetesCsv(), dataProvider: $tableau->lignesCsv());
    }
}
