<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\StockPanier;
use App\Entity\User;
use App\Repository\StockPanierRepository;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Outils Twig du module « Gestion du stock » :
 * - {{ user|gs_utilisateur }} : affichage lisible d'un utilisateur ;
 * - gs_panier_nombre() : nombre d'objets dans le panier de l'utilisateur connecté ;
 * - gs_demandes_en_attente() : nombre de demandes d'emprunt à traiter.
 */
final class StockExtension extends AbstractExtension
{
    public function __construct(
        private readonly StockPanierRepository $paniers,
        private readonly TokenStorageInterface $jetons,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('gs_utilisateur', [self::class, 'libelleUtilisateur']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('gs_panier_nombre', $this->panierNombre(...)),
            new TwigFunction('gs_demandes_en_attente', $this->demandesEnAttente(...)),
        ];
    }

    public function panierNombre(): int
    {
        $utilisateur = $this->jetons->getToken()?->getUser();
        if (!$utilisateur instanceof User) {
            return 0;
        }

        try {
            return $this->paniers->compterLignes($utilisateur);
        } catch (\Throwable) {
            return 0;
        }
    }

    public function demandesEnAttente(): int
    {
        try {
            return $this->paniers->compterParStatut(StockPanier::STATUT_DEMANDE);
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function libelleUtilisateur(?object $utilisateur): string
    {
        if (null === $utilisateur) {
            return '—';
        }

        foreach (['getName', 'getNom', 'getUserIdentifier', 'getUsername', 'getEmail'] as $methode) {
            if (method_exists($utilisateur, $methode)) {
                $valeur = $utilisateur->$methode();
                if (is_string($valeur) && '' !== trim($valeur)) {
                    return $valeur;
                }
            }
        }

        return method_exists($utilisateur, 'getId') ? '#' . $utilisateur->getId() : '—';
    }
}
