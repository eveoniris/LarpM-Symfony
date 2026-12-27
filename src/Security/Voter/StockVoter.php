<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Repository\StockLocalisationRepository;
use App\Service\StockAcces;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Droits du module « Gestion du stock » (voir StockAcces pour la description des rôles).
 *
 * Un rôle ROLE_STOCK_<CODE> dont la localisation n'existe pas (ou plus) ne donne aucun droit.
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
        private readonly StockLocalisationRepository $localisations,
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
        if (!$token->getUser() instanceof UserInterface) {
            return false;
        }

        $admin = $this->security->isGranted(StockAcces::ROLE_ADMIN);
        $codes = StockAcces::codesGeres($token->getRoleNames());

        return match ($attribute) {
            self::ADMIN => $admin,
            self::LOGISTIQUE => $admin || $this->localisations->existeParmi($codes),
            self::LIRE, self::EMPRUNTER => $admin || $this->security->isGranted('ROLE_SCENARISTE') || $this->localisations->existeParmi($codes),
            self::MODIFIER => $admin || $this->gereLaLocalisation($codes, $subject),
            default => false,
        };
    }

    /**
     * @param list<string> $codes
     */
    private function gereLaLocalisation(array $codes, mixed $sujet): bool
    {
        $localisation = match (true) {
            $sujet instanceof StockLocalisation => $sujet,
            $sujet instanceof StockRangement, $sujet instanceof StockObjet => $sujet->getLocalisation(),
            default => null,
        };

        return null !== $localisation && \in_array(strtoupper((string) $localisation->getCode()), $codes, true);
    }
}
