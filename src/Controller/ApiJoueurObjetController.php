<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Item;
use App\Entity\User;
use App\Repository\PersonnageRepository;
use App\Security\Voter\PersonnageVoter;
use App\Service\ConsultationObjetService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Objet de jeu dont le joueur scanne le QR code avec l'app mobile. Mêmes droits que la page du site.
 */
#[Route('/api/joueur', name: 'api.joueur.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ApiJoueurObjetController extends AbstractController
{
    #[OA\Post(
        summary: 'Scanner un objet de jeu',
        description: 'Corps JSON `{}` (personnage principal) ou `{"personnage": 12}` (à soi). Objet connu du personnage, ou Ritualisme initié pendant les dates du GN. Chaque appel est journalisé, autorisé ou non. Textes en Markdown. Bêta-testeurs.',
        tags: ['Joueur'],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(example: ['personnage' => 12])),
        responses: [
            new OA\Response(response: 200, description: 'Objet', content: new OA\JsonContent(example: [
                'id' => 42,
                'label' => 'Amulette de Set',
                'numero' => '42',
                'identification' => '1A',
                'description' => 'Une amulette...',
                'special' => null,
            ])),
            new OA\Response(response: 401, description: 'Jeton absent ou invalide'),
            new OA\Response(response: 403, description: 'Pas votre personnage, ou objet non consultable'),
            new OA\Response(response: 404, description: 'Objet inconnu ou aucun personnage'),
        ],
    )]
    #[Route('/objet/{itemId}/scan', name: 'objet.scan', requirements: ['itemId' => '\d+'], methods: ['POST'])]
    public function scan(
        int $itemId,
        Request $request,
        EntityManagerInterface $entityManager,
        PersonnageRepository $personnages,
        ConsultationObjetService $consultation,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isGranted('ROLE_BETA_TEST')) {
            return $this->json(['error' => 'Fonctionnalité en cours de test.'], 403);
        }

        $corps = json_decode($request->getContent(), associative: true);
        $demande = \is_array($corps) ? $corps['personnage'] ?? null : null;

        $personnage = null === $demande ? $user->getPersonnage() : null;
        if (null !== $demande) {
            $personnage = \is_int($demande) ? $personnages->find($demande) : null;
            if (null === $personnage || !$this->isGranted(PersonnageVoter::JOUEUR, $personnage)) {
                return $this->json(['error' => 'Ce personnage n\'est pas le vôtre.'], 403);
            }
        }
        if (null === $personnage) {
            return $this->json(['error' => 'Aucun personnage.'], 404);
        }

        $item = $entityManager->find(Item::class, $itemId);
        if (null === $item) {
            return $this->json(['error' => 'Objet non trouvé.'], 404);
        }

        if (!$consultation->consulter($personnage, $item, $user)) {
            return $this->json(['error' => 'Désolé, vous ne pouvez pas consulter cet objet.'], 403);
        }

        return $this->json([
            'id' => $item->getId(),
            'label' => $item->getLabel(),
            'numero' => (string) $item->getNumero(),
            'identification' => $item->getCodeIdentification(),
            'description' => $item->getDescription(),
            'special' => '' === $item->getSpecial() ? null : $item->getSpecial(),
        ]);
    }
}
