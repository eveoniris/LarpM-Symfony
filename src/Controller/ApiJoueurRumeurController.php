<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Rumeur;
use App\Entity\User;
use App\Repository\GnRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Rumeurs lues par un joueur dans l'app mobile : disponibles, du GN, et de son territoire d'origine (ou sans territoire).
 */
#[Route('/api/joueur', name: 'api.joueur.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ApiJoueurRumeurController extends AbstractController
{
    #[OA\Get(
        summary: 'Rumeurs du GN pour mon personnage',
        description: 'Rumeurs disponibles aux joueurs pour ce GN, sans territoire ou portant sur le territoire d\'origine du personnage (ou un territoire dont il dépend). Les plus récentes d\'abord, texte en Markdown, jamais d\'auteur. Bêta-testeurs.',
        tags: ['Joueur'],
        responses: [
            new OA\Response(response: 200, description: 'Rumeurs', content: new OA\JsonContent(example: [
                'rumeurs' => [
                    ['id' => 12, 'texte' => 'Une caravane a disparu...', 'date' => '2026-11-02', 'territoire' => ['id' => 4, 'nom' => 'Zamora']],
                    ['id' => 9, 'texte' => 'Le roi est souffrant.', 'date' => '2026-10-20', 'territoire' => null],
                ],
            ])),
            new OA\Response(response: 401, description: 'Jeton absent ou invalide'),
            new OA\Response(response: 403, description: 'Réservé aux bêta-testeurs'),
            new OA\Response(response: 404, description: 'GN inconnu ou aucun personnage inscrit'),
        ],
    )]
    #[Route('/gn/{gnId}/rumeurs', name: 'gn.rumeurs', requirements: ['gnId' => '\d+'], methods: ['GET'])]
    public function liste(int $gnId, GnRepository $gns, EntityManagerInterface $entityManager): JsonResponse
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

        $personnage = $user->getParticipant($gn)?->getPersonnage();
        if (null === $personnage) {
            return $this->json(['error' => 'Aucun personnage inscrit à ce GN'], 404);
        }

        /** @var list<Rumeur> $rumeurs */
        $rumeurs = $entityManager
            ->getRepository(Rumeur::class)
            ->findBy(['gn' => $gn, 'visibility' => 'disponible'], ['creation_date' => 'DESC', 'id' => 'DESC']);

        $origine = $personnage->getTerritoire();
        $visibles = array_filter($rumeurs, static function (Rumeur $rumeur) use ($origine): bool {
            $zone = $rumeur->getTerritoire();

            return null === $zone || true === $origine?->isWithin($zone);
        });

        return $this->json([
            'rumeurs' => array_values(array_map(static function (Rumeur $rumeur): array {
                $zone = $rumeur->getTerritoire();

                return [
                    'id' => $rumeur->getId(),
                    'texte' => $rumeur->getText(),
                    'date' => $rumeur->getCreationDate()?->format('Y-m-d'),
                    'territoire' => null === $zone ? null : ['id' => $zone->getId(), 'nom' => $zone->getNom()],
                ];
            }, $visibles)),
        ]);
    }
}
