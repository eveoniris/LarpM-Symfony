<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Gn;
use App\Entity\Territoire;
use App\Enum\CarteSymboleType;
use App\Enum\IconeConstruction;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Repository\GnRepository;
use App\Repository\TerritoireRepository;
use App\Security\MultiRolesExpression;
use App\Service\CarteGeometrieService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\ResultSetMapping;
use Exception;
use OpenApi\Attributes as OA;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class HomepageController extends AbstractController
{
    /**
     * Fourni la liste des pays, leur geographie et leur description.
     */
    #[Route('/world/countries.json', name: 'world.countries.json')]
    public function countriesAction(): JsonResponse
    {
        return $this->getWorldTerritoireGeoData('countries');
    }

    private function getWorldTerritoireGeoData(string $type): JsonResponse
    {
        /** @var TerritoireRepository $repoTerritoire */
        $repoTerritoire = $this->entityManager->getRepository(Territoire::class);

        $territoires = match ($type) {
            'fiefs' => $repoTerritoire->findFiefs(),
            'countries' => $repoTerritoire->findRoot(),
            'regions' => $repoTerritoire->findRegions(),
            default => throw new Exception('Unknown territoire type : ' . $type),
        };

        $data = [];
        foreach ($territoires as $territoire) {
            $data[] = $this->addGeoData($territoire);
        }

        return new JsonResponse($data);
    }

    /** @return array<string, mixed> */
    private function addGeoData(Territoire $data): array
    {
        return [
            'id' => $data->getId(),
            'geom' => $data->getGeojson(),
            'name' => $data->getNom(),
            'color' => $data->getColor(),
            'description' => strip_tags((string) $data->getDescription()),
            'groupes' => array_values($data->getGroupesPj()),
            'desordre' => $data->getStatutIndex(),
            'langue' => $data->getLanguePrincipale(),
        ];
    }

    /**
     * Affiche les informations de dev.
     */
    #[Route('/dev', name: 'dev')]
    #[When(env: 'dev')]
    public function devAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        return $this->render('homepage/dev.twig');
    }

    /**
     * Fourni la liste des fiefs.
     */
    #[Route('/world/fiefs.json', name: 'world.fiefs.json')]
    public function fiefsAction(): JsonResponse
    {
        return $this->getWorldTerritoireGeoData('fiefs');
    }

    #[OA\Get(summary: 'Donnees globales du GN', description: 'Heritage. Role requis : SCENARISTE.', tags: ['Anciennes routes'])]
    #[Route('/api/{gn}/gdata', methods: ['GET'], name: 'api.gdata', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted('ROLE_SCENARISTE')]
    public function gdataAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Gn $gn,
    ): JsonResponse {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('IdGroup', 'IdGroup', 'integer');
        $rsm->addScalarResult('IdPj', 'IdPj', 'integer');
        $rsm->addScalarResult('NomGroupe', 'NomGroupe', 'string');
        $rsm->addScalarResult('Personnage', 'Personnage', 'string');
        $rsm->addScalarResult('ChefEmail', 'ChefEmail', 'string');
        $rsm->addScalarResult('ScenaristeEmail', 'ScenaristeEmail', 'string');

        /** @noinspection SqlNoDataSourceInspection */
        $query = $entityManager->createNativeQuery(<<<SQL
            SELECT g.numero         as IdGroup,
                   g.nom            as NomGroupe,
                   pr.id            as IdPj,
                   pr.nom           as Personnage,
                   chef.email       as ChefEmail,
                   scenariste.email as ScenaristeEmail
            FROM groupe_gn grgn
                     INNER JOIN participant p ON grgn.responsable_id = p.id
                     INNER JOIN personnage pr ON p.personnage_id = pr.id
                     INNER JOIN groupe g ON grgn.groupe_id = g.id
                     INNER JOIN `user` chef ON p.user_id = chef.id
                     INNER JOIN `user` scenariste ON g.scenariste_id = scenariste.id

            WHERE p.gn_id = :gnid
            ORDER BY g.numero;
            SQL, $rsm)->setParameter('gnid', $gn->getId());

        $results = $query->getResult();

        return new JsonResponse($results, empty($results) ? 204 : 200);
    }

    /**
     * Affiche les mentions légales.
     */
    #[Route('/legal', name: 'legal')]
    public function legalAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        return $this->render('homepage/legal.twig');
    }

    /**
     * Statistiques du projet.
     */
    #[Route('/metrics', name: 'dev.metrics')]
    #[IsGranted('ROLE_ADMIN')]
    public function metricsAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        return $this->render('homepage/metrics/report.html');
    }

    /**
     * Fourni la liste des régions.
     */
    #[Route('/world/regions.json', name: 'world.regions.json')]
    public function regionsAction(): JsonResponse
    {
        return $this->getWorldTerritoireGeoData('regions');
    }

    /**
     * Met à jour la geographie d'un pays.
     */
    #[Route('/world/countries/{territoire}/update', name: 'world.countries.update', requirements: ['territoire' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_TERRITOIRE')]
    public function updateCountryGeomAction(
        Request $request,
        EntityManagerInterface $entityManager,
        CarteGeometrieService $carteGeometrieService,
        #[MapEntity]
        Territoire $territoire,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid(CarteController::JETON, $request->request->getString('_token'))) {
            return new JsonResponse(['error' => 'Session expirée, rechargez la page'], Response::HTTP_FORBIDDEN);
        }

        $geom = (string) $request->request->get('geom');
        $color = (string) $request->request->get('color');

        if (!$carteGeometrieService->estValide($geom, ['Polygon', 'MultiPolygon'])) {
            return new JsonResponse(['error' => 'Zonage invalide'], Response::HTTP_BAD_REQUEST);
        }

        if (null !== $territoire->getGeojson()) {
            $this->log([
                'territoire' => $territoire->getId(),
                'nom' => $territoire->getNom(),
                'ancien_geojson' => $territoire->getGeojson(),
                'ancienne_couleur' => $territoire->getColor(),
            ], LogActionType::CARTE_TRACE);
        }

        $territoire->setGeojson($geom);
        if (1 === preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
            $territoire->setColor($color);
        }

        $entityManager->persist($territoire);
        $entityManager->flush();

        return new JsonResponse($this->addGeoData($territoire));
    }

    /**
     * Affiche une carte du monde. Ouverte à tous, calcul d'itinéraire compris.
     */
    #[Route('/world', name: 'world')]
    public function worldAction(): Response
    {
        return $this->render('world.twig', ['magnaCarta' => false]);
    }

    /**
     * Magna Carta : une carte distincte de celle du monde, réservée aux admins, aux cartographes et aux scénaristes.
     */
    #[Route('/magna-carta', name: 'magna_carta')]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function magnaCartaAction(GnRepository $gnRepository): Response
    {
        return $this->render('world.twig', [
            'magnaCarta' => true,
            'gns' => $gnRepository->findBy([], ['date_debut' => 'DESC']),
            'gnCourant' => $gnRepository->findNext(),
            'symboleTypes' => array_filter(CarteSymboleType::cases(), static fn (CarteSymboleType $type): bool => $type->estPosable()),
        ]);
    }

    /**
     * Magna Carta en une seule page, à imprimer ou à enregistrer en PDF (A0 et plus petit).
     */
    #[Route('/magna-carta/export', name: 'magna_carta.export', methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function magnaCartaExportAction(Request $request, GnRepository $gnRepository): Response
    {
        $id = $request->query->getInt('gn');

        return $this->render('magna_carta_export.twig', [
            'gns' => $gnRepository->findBy([], ['date_debut' => 'DESC']),
            'gn' => $id > 0 ? $gnRepository->find($id) : $gnRepository->findNext(),
            'symboleTypes' => array_values(array_filter(CarteSymboleType::cases(), static fn (CarteSymboleType $type): bool => $type->estPosable())),
            'quartiers' => array_values(array_filter(IconeConstruction::cases(), static fn (IconeConstruction $icone): bool => $icone->estDansLaRoue())),
        ]);
    }
}
