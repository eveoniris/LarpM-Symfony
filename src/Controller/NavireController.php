<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Navire;
use App\Entity\NavireOpus;
use App\Enum\LogActionType;
use App\Enum\NavireEtat;
use App\Enum\Role;
use App\Repository\NavireOpusRepository;
use App\Security\MultiRolesExpression;
use App\Security\Voter\NavireVoter;
use App\Service\CarteGeometrieService;
use App\Service\NavireService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Navires des groupes sur la Magna Carta.
 *
 * Lecture comme le reste de la carte. Un scénariste ajoute et place les navires, le navigateur du groupe leur donne un alias.
 */
#[Route('/world/magna-carta/navires', name: 'world.magna.navires')]
class NavireController extends AbstractController
{
    /** Identifiant du jeton CSRF des écritures de cette page, distinct de celui du cartographe. */
    public const string JETON = 'navire_edition';

    #[Route('', name: '', methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function listeAction(Request $request, NavireOpusRepository $navireOpusRepository): JsonResponse
    {
        $gn = $this->getOpus($request->query->getInt('gn'));
        if (null === $gn) {
            return new JsonResponse([]);
        }

        $figes = $navireOpusRepository->findIdsFiges($gn);

        return new JsonResponse(array_map(fn (NavireOpus $opus): array => $this->decrire($opus, \in_array($opus->getId(), $figes, strict: true)), $navireOpusRepository->findPourOpus($gn)));
    }

    /**
     * Histoire d'un navire, de l'opus le plus récent au plus ancien.
     */
    #[Route('/{navire}/historique', name: '.historique', requirements: ['navire' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function historiqueAction(#[MapEntity] Navire $navire): JsonResponse
    {
        $lignes = $navire->getOpus()->getValues();
        usort($lignes, static fn (NavireOpus $a, NavireOpus $b): int => $b->getGn()->getDateDebut() <=> $a->getGn()->getDateDebut());

        return new JsonResponse(array_map(static fn (NavireOpus $opus): array => [
            'opus' => $opus->getGn()->getLabel(),
            'numero' => $opus->getNumeroCarte(),
            'etat' => $opus->getEtat()->getLabel(),
            'lieu' => $opus->getLieu(),
        ], $lignes));
    }

    #[Route('', name: '.add', methods: ['POST'])]
    #[IsGranted('ROLE_SCENARISTE')]
    public function addAction(Request $request, NavireService $navireService): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $gn = $this->getOpus($request->request->getInt('gn'));
        if (null === $gn) {
            return $this->refuser('Choisissez un opus');
        }

        $numero = $request->request->getInt('groupe');
        $session = $gn->getGroupeGns()->findFirst(static fn (int $cle, GroupeGn $groupeGn): bool => $groupeGn->getGroupe()->getNumero() === $numero);
        if (null === $session) {
            return $this->refuser('Aucun groupe ne porte ce numéro pour cet opus');
        }

        $opus = $navireService->creer($session->getGroupe(), $gn);
        $this->journaliser('ajout', $opus);

        return new JsonResponse($this->decrire($opus, fige: false), Response::HTTP_CREATED);
    }

    /**
     * Reprend les navires à flot de l'opus précédent, renumérotés de 1 à N par groupe.
     */
    #[Route('/preparer', name: '.preparer', methods: ['POST'])]
    #[IsGranted('ROLE_SCENARISTE')]
    public function preparerAction(Request $request, NavireService $navireService): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        $gn = $this->getOpus($request->request->getInt('gn'));
        if (null === $gn || null === $gn->getDateDebut() || !$gn->getActif()) {
            return $this->refuser("La session de cet opus n'est pas encore ouverte");
        }

        $repris = $navireService->preparerOpus($gn);
        if ([] !== $repris) {
            $this->log(
                ['action' => 'reprise', 'gn' => $gn->getId(), 'navires' => array_map(static fn (NavireOpus $opus): ?int => $opus->getNavire()->getId(), $repris)],
                LogActionType::NAVIRE,
                flush: true,
            );
        }

        return new JsonResponse(['repris' => \count($repris)]);
    }

    /**
     * Place un navire (point de la carte, retour au port ou validation de la position proposée) ou change son état.
     */
    #[Route('/{opus}', name: '.update', requirements: ['opus' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_SCENARISTE')]
    public function updateAction(Request $request, CarteGeometrieService $carteGeometrieService, NavireService $navireService, #[MapEntity] NavireOpus $opus): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        if ($navireService->estFige($opus)) {
            return $this->refuser("Ce navire est déjà repris dans l'opus suivant : sa position est figée");
        }

        $etat = NavireEtat::tryFrom($request->request->getString('etat', $opus->getEtat()->value));
        if (null === $etat) {
            return $this->refuser('État inconnu');
        }

        $geojson = $request->request->getString('geojson');
        if ('' !== $geojson && !$carteGeometrieService->estValide($geojson, ['Point'])) {
            return $this->refuser('Position invalide');
        }

        $avant = ['action' => 'modification', ...$this->decrire($opus, fige: false)];
        if ('' !== $geojson) {
            $navireService->placer($opus, $geojson);
        } elseif ($request->request->getBoolean('port') && !$navireService->ramenerAuPort($opus)) {
            return $this->refuser("Ce groupe n'a pas de fief avec un port");
        } elseif ($request->request->getBoolean('confirme') && $opus->estPlace()) {
            $opus->setConfirme(true);
        }

        $opus->setEtat($etat);
        $this->log($avant, LogActionType::NAVIRE);
        $this->entityManager->flush();

        return new JsonResponse($this->decrire($opus, fige: false));
    }

    /**
     * Retire un navire enregistré par erreur. Un navire qui a déjà une histoire se marque coulé ou détruit.
     * La fiche `navire` reste en base, sans opus : son numéro permanent n'est jamais redonné.
     */
    #[Route('/{opus}/delete', name: '.delete', requirements: ['opus' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_SCENARISTE')]
    public function deleteAction(Request $request, #[MapEntity] NavireOpus $opus): JsonResponse
    {
        if (!$this->estJetonValide($request)) {
            return $this->refuser('Session expirée, rechargez la page', Response::HTTP_FORBIDDEN);
        }

        if ($opus->getNavire()->getOpus()->count() > 1) {
            return $this->refuser('Ce navire a déjà navigué dans un autre opus : marquez-le coulé ou détruit');
        }

        $this->journaliser('suppression', $opus);
        $opus->getNavire()->getOpus()->removeElement($opus);
        $this->entityManager->remove($opus);
        $this->entityManager->flush();

        return new JsonResponse(['id' => null]);
    }

    /**
     * Alias donné par le navigateur du groupe, depuis la page de sa session de jeu.
     */
    #[Route('/{navire}/alias/{groupeGn}', name: '.alias', requirements: ['navire' => Requirement::DIGITS, 'groupeGn' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(NavireVoter::NOMMER, subject: 'groupeGn')]
    public function aliasAction(Request $request, #[MapEntity] Navire $navire, #[MapEntity] GroupeGn $groupeGn): RedirectResponse
    {
        if ($navire->getGroupe() !== $groupeGn->getGroupe()) {
            throw $this->createNotFoundException();
        }

        if (!$this->estJetonValide($request)) {
            $this->addFlash('error', 'Session expirée, rechargez la page.');
        } else {
            $ancien = $navire->getAlias();
            $navire->setAlias($request->request->getString('alias'));
            $this->log(['action' => 'alias', 'navire' => $navire->getId(), 'avant' => $ancien, 'apres' => $navire->getAlias()], LogActionType::NAVIRE);
            $this->entityManager->flush();
            $this->addFlash('success', "L'alias du navire est enregistré.");
        }

        if ('liste' === $request->request->getString('retour')) {
            return $this->redirectToRoute('groupeGn.list', ['groupe' => $navire->getGroupe()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute(
            'groupe.detail.groupeGn',
            [
                'groupe' => $navire->getGroupe()->getId(),
                'gn' => $groupeGn->getGn()?->getId(),
                'groupeGn' => $groupeGn->getId(),
                'tab' => 'domaine',
            ],
            Response::HTTP_SEE_OTHER,
        );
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

    /** @return array<string, bool|int|string|null> */
    private function decrire(NavireOpus $opus, bool $fige): array
    {
        $navire = $opus->getNavire();

        return [
            'id' => $opus->getId(),
            'navire' => $navire->getId(),
            'numero' => $opus->getNumeroCarte(),
            'numeroPermanent' => $navire->getNumero(),
            'alias' => $navire->getAlias(),
            'groupe' => $navire->getGroupe()->getNom(),
            'etat' => $opus->getEtat()->value,
            'geojson' => $opus->getGeojson(),
            'zone' => $opus->getZoneMaritime()?->getId(),
            'fleuve' => $opus->getFleuve()?->getId(),
            'territoire' => $opus->getTerritoire()?->getId(),
            'lieu' => $opus->getLieu(),
            'confirme' => $opus->isConfirme(),
            'texte' => $opus->getTexteOrigine(),
            'fige' => $fige,
        ];
    }

    private function journaliser(string $action, NavireOpus $opus): void
    {
        $this->log(['action' => $action, ...$this->decrire($opus, fige: false)], LogActionType::NAVIRE, flush: true);
    }
}
