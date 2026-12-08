<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Competence;
use App\Entity\Connaissance;
use App\Entity\Langue;
use App\Entity\Potion;
use App\Entity\Priere;
use App\Entity\Sort;
use App\Entity\Technologie;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Listes à proposer dans le retour de jeu de l'app mobile. Les éléments secrets ne sont jamais listés (SEC-01).
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ApiJoueurCatalogueController extends AbstractController
{
    #[OA\Get(
        summary: 'Listes du retour de jeu',
        description: 'Sorts, prières, potions, langues, connaissances, technologies et compétences non secrets, en {id, label}. Bêta-testeurs.',
        tags: ['Joueur'],
        responses: [
            new OA\Response(response: 200, description: 'Listes'),
            new OA\Response(response: 401, description: 'Jeton absent ou invalide'),
            new OA\Response(response: 403, description: 'Fonctionnalité réservée aux bêta-testeurs'),
        ],
    )]
    #[Route('/api/joueur/retour-catalogue', name: 'api.joueur.retour.catalogue', methods: ['GET'])]
    public function __invoke(EntityManagerInterface $entityManager): JsonResponse
    {
        if (!$this->isGranted('ROLE_BETA_TEST')) {
            return $this->json(['error' => 'Fonctionnalité en cours de test.'], 403);
        }

        /**
         * @template T of object
         *
         * @param class-string<T> $classe
         * @param \Closure(T): string $libelle
         */
        $liste = static function (string $classe, \Closure $libelle, bool $filtrerSecret = true) use ($entityManager): array {
            $requete = $entityManager->getRepository($classe)->createQueryBuilder('e');
            if ($filtrerSecret) {
                $requete->where('e.secret = false OR e.secret IS NULL');
            }

            $elements = array_map(static fn (object $e): array => ['id' => $e->getId(), 'label' => $libelle($e)], $requete->getQuery()->getResult());
            usort($elements, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

            return $elements;
        };

        $nom = static fn (Langue|Connaissance|Technologie|Competence $e): string => (string) $e->getLabel();

        return $this->json([
            'sorts' => $liste(Sort::class, static fn (Sort $s): string => \sprintf('%s - %s (niveau %d)', $s->getDomaine()->getLabel(), $s->getLabel(), $s->getNiveau())),
            // Les prières n'ont pas d'indicateur secret.
            'prieres' => $liste(Priere::class, static fn (Priere $p): string => \sprintf('%s - %s (niveau %d)', $p->getSphere()->getLabel(), $p->getLabel(), $p->getNiveau()), filtrerSecret: false),
            'potions' => $liste(Potion::class, static fn (Potion $p): string => \sprintf('%s - %s (niveau %d)', $p->getNumero(), $p->getLabel(), $p->getNiveau())),
            'langues' => $liste(Langue::class, $nom),
            'connaissances' => $liste(Connaissance::class, $nom),
            'technologies' => $liste(Technologie::class, $nom),
            'competences' => $liste(Competence::class, $nom),
        ]);
    }
}
