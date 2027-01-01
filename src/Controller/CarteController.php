<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarteSymbole;
use App\Entity\Fleuve;
use App\Entity\Gn;
use App\Entity\Territoire;
use App\Entity\ZoneMaritime;
use App\Enum\CarteSymboleType;
use App\Enum\IconeConstruction;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Repository\CarteSymboleRepository;
use App\Repository\FleuveRepository;
use App\Repository\TerritoireRepository;
use App\Repository\ZoneMaritimeRepository;
use App\Security\MultiRolesExpression;
use App\Service\CarteGeometrieService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Données de la Magna Carta dynamique (page /magna-carta).
 *
 * Lecture réservée aux admins, aux cartographes et aux scénaristes, écriture au cartographe et au super admin (ROLE_ADMIN n'hérite pas
 * de ROLE_CARTOGRAPHE). Les navires ont leur propre contrôleur : NavireController.
 */
#[Route('/world/magna-carta', name: 'world.magna.')]
class CarteController extends AbstractController
{
    /** Identifiant du jeton CSRF commun à toutes les écritures de la carte. */
    public const string JETON = 'carte_edition';

    /**
     * Ressource d'export et constructions de chaque territoire.
     */
    #[Route('/territoires', name: 'territoires', methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function territoiresAction(TerritoireRepository $territoireRepository): JsonResponse
    {
        $slugger = new AsciiSlugger('fr');
        $territoires = [];

        foreach ($territoireRepository->findRessourcesCarte() as $ligne) {
            $territoires[$ligne['id']]['ressources'][] = [
                'label' => $ligne['label'],
                'image' => $this->getImage('ressources/' . $slugger->slug((string) $ligne['label'])->lower()->toString() . '.png'),
            ];
        }

        foreach ($territoireRepository->findConstructionsCarte() as $ligne) {
            $territoires[$ligne['id']]['constructions'][] = $this->decrireConstruction($ligne['label'], $ligne['icone']);
        }

        foreach ($territoireRepository->findMerveillesCarte() as $ligne) {
            $territoires[$ligne['id']]['constructions'][] = $this->decrireConstruction($ligne['nom'], IconeConstruction::MERVEILLE, true);
        }

        foreach ($territoireRepository->findPositionsCarte() as $ligne) {
            $territoires[$ligne['id']]['position'] = $ligne['carte_position'];
        }

        // Objet JSON indexé par id de territoire, même vide
        return new JsonResponse((object) $territoires);
    }

    /**
     * Place à la main les icônes d'un fief.
     */
    #[Route('/territoires/{territoire}/position', name: 'territoires.position', requirements: ['territoire' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_CARTOGRAPHE')]
    public function positionTerritoireAction(Request $request, CarteGeometrieService $carteGeometrieService, #[MapEntity] Territoire $territoire): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $position = $carteGeometrieService->lirePoint($request->request->getString('geojson'));
        if (null === $position) {
            return $this->refuser('Position invalide');
        }

        return $this->enregistrerPosition($territoire, $position);
    }

    /**
     * Rend les icônes d'un fief au placement automatique.
     */
    #[Route('/territoires/{territoire}/position/delete', name: 'territoires.position.delete', requirements: ['territoire' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_CARTOGRAPHE')]
    public function deletePositionTerritoireAction(Request $request, #[MapEntity] Territoire $territoire): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        return $this->enregistrerPosition($territoire, null);
    }

    /** @param array{float, float}|null $position */
    private function enregistrerPosition(Territoire $territoire, ?array $position): JsonResponse
    {
        $this->log([
            'territoire' => $territoire->getId(),
            'nom' => $territoire->getNom(),
            'ancienne_position' => $territoire->getCartePosition(),
            'nouvelle_position' => $position,
        ], LogActionType::CARTE_POSITION);
        $territoire->setCartePosition($position);
        $this->entityManager->flush();

        return new JsonResponse(['position' => $position]);
    }

    #[Route('/symboles', name: 'symboles', methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function symbolesAction(Request $request, CarteSymboleRepository $carteSymboleRepository): JsonResponse
    {
        return new JsonResponse(array_map($this->decrireSymbole(...), $carteSymboleRepository->findPourOpus($this->getOpus($request->query->getInt('gn')))));
    }

    #[Route('/symboles', name: 'symboles.add', methods: ['POST'])]
    #[IsGranted('ROLE_CARTOGRAPHE')]
    public function addSymboleAction(Request $request, CarteGeometrieService $carteGeometrieService): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $type = CarteSymboleType::tryFrom($request->request->getString('type'));
        if (null === $type || !$type->estPosable()) {
            return $this->refuser('Symbole inconnu');
        }

        $geojson = $request->request->getString('geojson');
        if (!$carteGeometrieService->estValide($geojson, [$type->getGeometrie()], $type->getNombrePoints())) {
            return $this->refuser('Position invalide');
        }

        $gn = $type->estParOpus() ? $this->getOpus($request->request->getInt('gn')) : null;
        if (null === $gn && $type->estParOpus()) {
            return $this->refuser('Choisissez un opus');
        }

        $symbole = (new CarteSymbole($type, $geojson, $gn))->setLibelle($request->request->getString('libelle'));
        $this->entityManager->persist($symbole);
        $this->entityManager->flush();
        $this->journaliser('ajout', $symbole);

        return new JsonResponse($this->decrireSymbole($symbole), Response::HTTP_CREATED);
    }

    /**
     * Déplace ou renomme un symbole.
     */
    #[Route('/symboles/{symbole}', name: 'symboles.update', requirements: ['symbole' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_CARTOGRAPHE')]
    public function updateSymboleAction(Request $request, CarteGeometrieService $carteGeometrieService, #[MapEntity] CarteSymbole $symbole): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $type = $symbole->getType();
        $geojson = $request->request->getString('geojson', $symbole->getGeojson());
        if (!$carteGeometrieService->estValide($geojson, [$type->getGeometrie()], $type->getNombrePoints())) {
            return $this->refuser('Position invalide');
        }

        $this->journaliser('modification', $symbole);
        $symbole->setGeojson($geojson)->setLibelle($request->request->getString('libelle', (string) $symbole->getLibelle()));
        $this->entityManager->flush();

        return new JsonResponse($this->decrireSymbole($symbole));
    }

    #[Route('/symboles/{symbole}/delete', name: 'symboles.delete', requirements: ['symbole' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_CARTOGRAPHE')]
    public function deleteSymboleAction(Request $request, #[MapEntity] CarteSymbole $symbole): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $this->journaliser('suppression', $symbole);
        $this->entityManager->remove($symbole);
        $this->entityManager->flush();

        return new JsonResponse(['id' => null]);
    }

    #[Route('/zones', name: 'zones', methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function zonesAction(ZoneMaritimeRepository $zoneMaritimeRepository): JsonResponse
    {
        return new JsonResponse(array_map($this->decrireZone(...), $zoneMaritimeRepository->findBy([], ['nom' => 'ASC'])));
    }

    /**
     * Renomme ou retrace une zone maritime.
     */
    #[Route('/zones/{zone}', name: 'zones.update', requirements: ['zone' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_CARTOGRAPHE')]
    public function updateZoneAction(
        Request $request,
        CarteGeometrieService $carteGeometrieService,
        ZoneMaritimeRepository $zoneMaritimeRepository,
        #[MapEntity]
        ZoneMaritime $zone,
    ): JsonResponse {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $nom = trim($request->request->getString('nom', $zone->getNom()));
        if ('' === $nom || mb_strlen($nom) > ZoneMaritime::NOM_LONGUEUR_MAX) {
            return $this->refuser('Nom invalide');
        }

        $homonyme = $zoneMaritimeRepository->findOneBy(['nom' => $nom]);
        if (null !== $homonyme && $homonyme !== $zone) {
            return $this->refuser('Une autre zone porte déjà ce nom');
        }

        $geojson = $request->request->getString('geojson', $zone->getGeojson());
        if (!$carteGeometrieService->estValide($geojson, ['Polygon'])) {
            return $this->refuser('Tracé invalide');
        }

        $this->log($this->decrireZone($zone), LogActionType::ZONE_MARITIME);
        $zone->setNom($nom)->setGeojson($geojson);
        $this->entityManager->flush();

        return new JsonResponse($this->decrireZone($zone));
    }

    #[Route('/fleuves', name: 'fleuves', methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function fleuvesAction(FleuveRepository $fleuveRepository): JsonResponse
    {
        return new JsonResponse(array_map($this->decrireZone(...), $fleuveRepository->findBy([], ['nom' => 'ASC'])));
    }

    /**
     * Renomme ou retrace un fleuve.
     */
    #[Route('/fleuves/{fleuve}', name: 'fleuves.update', requirements: ['fleuve' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_CARTOGRAPHE')]
    public function updateFleuveAction(Request $request, CarteGeometrieService $carteGeometrieService, FleuveRepository $fleuveRepository, #[MapEntity] Fleuve $fleuve): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $nom = trim($request->request->getString('nom', $fleuve->getNom()));
        if ('' === $nom || mb_strlen($nom) > Fleuve::NOM_LONGUEUR_MAX) {
            return $this->refuser('Nom invalide');
        }

        $homonyme = $fleuveRepository->findOneBy(['nom' => $nom]);
        if (null !== $homonyme && $homonyme !== $fleuve) {
            return $this->refuser('Un autre fleuve porte déjà ce nom');
        }

        $geojson = $request->request->getString('geojson', $fleuve->getGeojson());
        if (!$carteGeometrieService->estValide($geojson, ['LineString'])) {
            return $this->refuser('Tracé invalide');
        }

        $this->log($this->decrireZone($fleuve), LogActionType::FLEUVE);
        $fleuve->setNom($nom)->setGeojson($geojson);
        $this->entityManager->flush();

        return new JsonResponse($this->decrireZone($fleuve));
    }

    /** @return array{id: ?int, nom: string, geojson: string} */
    private function decrireZone(Fleuve|ZoneMaritime $zone): array
    {
        return ['id' => $zone->getId(), 'nom' => $zone->getNom(), 'geojson' => $zone->getGeojson()];
    }

    private function estJetonValide(Request $request): bool
    {
        return $this->isCsrfTokenValid(self::JETON, $request->request->getString('_token'));
    }

    private function refuser(string $erreur, int $statut = Response::HTTP_BAD_REQUEST): JsonResponse
    {
        return new JsonResponse(['error' => $erreur], $statut);
    }

    private function getOpus(int $id): ?Gn
    {
        return $id > 0 ? $this->entityManager->find(Gn::class, $id) : null;
    }

    private function getImage(string $chemin): ?string
    {
        return is_file($this->getParameter('kernel.project_dir') . '/public/img/magna-carta/' . $chemin) ? $chemin : null;
    }

    /** @return array{label: string, icone: ?string, image: ?string, roue: bool, nommee: bool} */
    private function decrireConstruction(?string $label, ?IconeConstruction $icone, bool $nommee = false): array
    {
        return [
            'label' => (string) $label,
            'icone' => $icone?->value,
            'image' => $icone?->getImage(),
            'roue' => $icone?->estDansLaRoue() ?? false,
            'nommee' => $nommee,
        ];
    }

    /** @return array{id: ?int, type: string, geojson: string, libelle: ?string, gn: ?int} */
    private function decrireSymbole(CarteSymbole $symbole): array
    {
        return [
            'id' => $symbole->getId(),
            'type' => $symbole->getType()->value,
            'geojson' => $symbole->getGeojson(),
            'libelle' => $symbole->getLibelle(),
            'gn' => $symbole->getGn()?->getId(),
        ];
    }

    private function journaliser(string $action, CarteSymbole $symbole): void
    {
        $this->log(['action' => $action, ...$this->decrireSymbole($symbole)], LogActionType::CARTE_SYMBOLE, flush: true);
    }
}
