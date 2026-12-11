<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\AnomalieType;
use App\Repository\PersonnageAnomalieRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Anomalies des personnages vivants, calculées chaque jour par app:anomalies:calculer. Constat seul : chaque type
 * indique la correction à appliquer.
 */
#[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_REGLE") or is_granted("ROLE_SCENARISTE")'))]
final class AnomalieController extends AbstractController
{
    private const int LIMITE = 50;

    #[Route('/anomalies', name: 'anomalies.personnages', methods: ['GET'])]
    public function listAction(Request $request, PersonnageAnomalieRepository $repository): Response
    {
        $query = $request->query;
        $code = AnomalieType::tryFrom($query->getString('code'));
        $gnActif = $query->getBoolean('gn_actif');
        $limite = $query->getInt('limit', self::LIMITE);

        return $this->render('admin/anomalies.twig', [
            'paginator' => $repository->rechercher($code, $gnActif, $query->getInt('page', 1), \in_array($limite, [25, 50, 100], strict: true) ? $limite : self::LIMITE),
            'compteurs' => $repository->compterParCode($gnActif),
            'types' => AnomalieType::cases(),
            'code' => $code,
            'gnActif' => $gnActif,
            'dernierCalcul' => $repository->dateDernierCalcul(),
        ]);
    }
}
