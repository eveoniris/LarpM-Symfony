<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Participant;
use App\Entity\User;
use App\Repository\GnRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\String\u;

/**
 * Annuaire des personnages d'un GN pour l'app mobile : nom en jeu, numéro et groupe, aucune donnée sur le joueur.
 */
#[Route('/api/joueur', name: 'api.joueur.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ApiJoueurAnnuaireController extends AbstractController
{
    private const int MAXIMUM = 50;

    #[OA\Get(
        summary: 'Annuaire des personnages du GN',
        description: 'Personnages vivants inscrits à ce GN, pour retrouver un numéro à partir d\'un nom. `nom` est le nom public (surnom s\'il existe). `q` filtre sur ce nom, sans tenir compte des accents ni de la casse. 50 résultats au plus, `complet` vaut false s\'il y en a davantage. Aucune donnée sur le joueur. Bêta-testeurs inscrits à ce GN.',
        tags: ['Joueur'],
        parameters: [new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'Personnages', content: new OA\JsonContent(example: [
                'personnages' => [['numero' => 14, 'nom' => 'Conan', 'groupe' => ['numero' => 3, 'nom' => 'Les Corsaires']]],
                'complet' => true,
            ])),
            new OA\Response(response: 401, description: 'Jeton absent ou invalide'),
            new OA\Response(response: 403, description: 'Réservé aux bêta-testeurs'),
            new OA\Response(response: 404, description: 'GN inconnu ou aucun personnage inscrit'),
        ],
    )]
    #[Route('/gn/{gnId}/annuaire', name: 'gn.annuaire', requirements: ['gnId' => '\d+'], methods: ['GET'])]
    public function liste(int $gnId, Request $request, GnRepository $gns, EntityManagerInterface $entityManager): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isGranted('ROLE_BETA_TEST')) {
            return $this->json(['error' => 'Fonctionnalité en cours de test.'], 403);
        }

        $gn = $gns->find($gnId);
        if (null === $gn) {
            return $this->json(['error' => 'GN non trouvé'], 404);
        }

        if (null === $user->getParticipant($gn)?->getPersonnage()) {
            return $this->json(['error' => 'Aucun personnage inscrit à ce GN'], 404);
        }

        /** @var list<Participant> $participants */
        $participants = $entityManager
            ->createQuery(
                'SELECT p, perso, gg, g FROM ' . Participant::class . ' p' . ' JOIN p.personnage perso LEFT JOIN p.groupeGn gg LEFT JOIN gg.groupe g' . ' WHERE p.gn = :gn AND perso.vivant = true',
            )
            ->setParameter('gn', $gn)
            ->getResult();

        $recherche = u($request->query->getString('q'))->trim()->ascii()->lower()->toString();
        $personnages = [];
        foreach ($participants as $participant) {
            $personnage = $participant->getPersonnage();
            if (null === $personnage) {
                continue;
            }

            $nom = $personnage->getPublicName();
            if ('' !== $recherche && !str_contains(u($nom)->ascii()->lower()->toString(), $recherche)) {
                continue;
            }

            $groupe = $participant->getGroupe();
            $personnages[] = [
                'numero' => $personnage->getId(),
                'nom' => $nom,
                'groupe' => null === $groupe ? null : ['numero' => $groupe->getNumero(), 'nom' => $groupe->getNom()],
            ];
        }

        usort($personnages, static fn (array $a, array $b): int => strcasecmp($a['nom'], $b['nom']));

        return $this->json([
            'personnages' => \array_slice($personnages, 0, self::MAXIMUM),
            'complet' => \count($personnages) <= self::MAXIMUM,
        ]);
    }
}
