<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Exception\ApiStockException;
use App\Security\Voter\StockVoter;
use App\Service\Api\StockApiPresentation;
use App\Service\StockRechercheService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Base des contrôleurs /api/stock. Les droits sont ceux des pages du site (StockVoter) et les règles métier restent dans
 * les services du stock ; l'API ne fait que lire la requête et mettre la réponse en forme.
 */
abstract class AbstractApiStockController extends AbstractController
{
    public function __construct(
        protected readonly EntityManagerInterface $entityManager,
        protected readonly StockRechercheService $recherche,
        protected readonly StockApiPresentation $presentation,
    ) {
    }

    /**
     * Exécute l'action et traduit les refus des services en réponse {"error": "…"}.
     *
     * @param callable(): JsonResponse $action
     */
    protected function repondre(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (ApiStockException $e) {
            return $this->json(['error' => $e->getMessage()], $e->statut);
        } catch (\InvalidArgumentException|\LogicException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Cette valeur est déjà utilisée.'], 422);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    protected function charger(string $classe, ?int $id, string $message, int $statut = 404): object
    {
        $entite = null === $id ? null : $this->entityManager->find($classe, $id);

        return $entite ?? throw new ApiStockException($message, $statut);
    }

    protected function exigerModification(object $sujet): void
    {
        if (!$this->isGranted(StockVoter::MODIFIER, $sujet)) {
            throw new ApiStockException('Accès refusé : cette localisation n’est pas sous votre responsabilité.', 403);
        }
    }

    protected function utilisateur(): User
    {
        $utilisateur = $this->getUser();

        return $utilisateur instanceof User ? $utilisateur : throw $this->createAccessDeniedException();
    }

    protected function page(Request $request): int
    {
        return max(1, $request->query->getInt('page', 1));
    }

    /**
     * @param array{total: int, page: int, pages: int, ...} $resultat
     * @param list<array<string, mixed>>                    $items
     */
    protected function pagine(array $resultat, array $items): JsonResponse
    {
        return $this->json([
            'page' => $resultat['page'],
            'limit' => StockRechercheService::PAR_PAGE,
            'total' => $resultat['total'],
            'items' => $items,
        ]);
    }
}
