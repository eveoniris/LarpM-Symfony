<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\User;
use App\Service\StockAcces;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits du module « Gestion du stock » (voir StockAcces pour la description des rôles).
 *
 * ROLE_STOCK_LOCALISATION sans localisation confiée ne donne aucun droit.
 *
 * STOCK_ADMIN       : ROLE_STOCK_ADMIN (inclus dans ROLE_ADMIN)
 * STOCK_LOGISTIQUE  : administrateur du stock ou responsable d'une localisation
 *                     (dossiers d'emprunt, demandes, localisations en lecture, mouvements)
 * STOCK_LIRE        : lecture des objets : logistique + scénariste
 * STOCK_EMPRUNTER   : panier d'emprunt : logistique + scénariste
 * STOCK_MODIFIER    : (sujet : localisation, rangement ou objet) administrateur, ou responsable de CETTE localisation
 */
final class StockVoter extends Voter
{
    public const ADMIN = 'STOCK_ADMIN';
    public const LOGISTIQUE = 'STOCK_LOGISTIQUE';
    public const LIRE = 'STOCK_LIRE';
    public const EMPRUNTER = 'STOCK_EMPRUNTER';
    public const MODIFIER = 'STOCK_MODIFIER';

    public function __construct(
        private readonly Security $security,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (self::MODIFIER === $attribute) {
            return $subject instanceof StockLocalisation || $subject instanceof StockRangement || $subject instanceof StockObjet;
        }

        return \in_array($attribute, [self::ADMIN, self::LOGISTIQUE, self::LIRE, self::EMPRUNTER], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();
        if (!$utilisateur instanceof User) {
            return false;
        }

        $admin = $this->security->isGranted(StockAcces::ROLE_ADMIN);
        $localisations = $this->security->isGranted(StockAcces::ROLE_LOCALISATION) ? StockAcces::localisationsConfiees($utilisateur) : [];

        return match ($attribute) {
            self::ADMIN => $admin,
            self::LOGISTIQUE => $admin || [] !== $localisations,
            self::LIRE, self::EMPRUNTER => $admin || $this->security->isGranted('ROLE_SCENARISTE') || [] !== $localisations,
            self::MODIFIER => $admin || $this->gereLaLocalisation($localisations, $subject),
            default => false,
        };
    }

    /**
     * @param list<StockLocalisation> $localisations
     */
    private function gereLaLocalisation(array $localisations, mixed $sujet): bool
    {
        $localisation = match (true) {
            $sujet instanceof StockLocalisation => $sujet,
            $sujet instanceof StockRangement, $sujet instanceof StockObjet => $sujet->getLocalisation(),
            default => null,
        };

        return null !== $localisation && array_any($localisations, static fn (StockLocalisation $confiee): bool => $confiee->getId() === $localisation->getId());
    }
}
