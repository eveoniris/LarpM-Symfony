<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Rôles du module « Gestion du stock » :
 * - ROLE_STOCK_ADMIN : tous les droits sur la gestion du stock ;
 * - ROLE_STOCK_<CODE> : responsable de la localisation dont le code est <CODE> (ex. ROLE_STOCK_CONT1) ;
 * - ROLE_SCENARISTE : lecture des objets et emprunt (panier), rien d'autre.
 */
final class StockAcces
{
    public const ROLE_ADMIN = 'ROLE_STOCK_ADMIN';
    public const PREFIXE = 'ROLE_STOCK_';

    public static function roleDeLocalisation(string $code): string
    {
        return self::PREFIXE . strtoupper(trim($code));
    }

    /**
     * Codes des localisations dont l'utilisateur est responsable, d'après ses rôles.
     *
     * @param iterable<string> $roles
     *
     * @return list<string>
     */
    public static function codesGeres(iterable $roles): array
    {
        $codes = [];
        foreach ($roles as $role) {
            $role = strtoupper((string) $role);
            if (self::ROLE_ADMIN !== $role && str_starts_with($role, self::PREFIXE) && strlen($role) > strlen(self::PREFIXE)) {
                $codes[] = substr($role, strlen(self::PREFIXE));
            }
        }

        return $codes;
    }

    /**
     * Un rôle par localisation, proposé dans la fiche de chaque utilisateur (lecture seule dans la base).
     *
     * @return array<string, string> [rôle => description]
     */
    public static function rolesLocalisations(EntityManagerInterface $em): array
    {
        $roles = [];
        try {
            /** @var list<StockLocalisation> $localisations */
            $localisations = $em->getRepository(StockLocalisation::class)->findBy([], ['code' => 'ASC']);
            foreach ($localisations as $l) {
                $code = strtoupper((string) $l->getCode());
                if ('' === $code || 'ADMIN' === $code) {
                    continue;
                }
                $roles[self::roleDeLocalisation($code)] = sprintf(
                    'Stock — responsable de la localisation %s (%s) : modification des objets et rangements de cette localisation, dossiers d\'emprunt, demandes et emprunts',
                    $code,
                    (string) $l->getNom(),
                );
            }
        } catch (\Throwable) {
            // Table absente ou base indisponible : aucune ligne supplémentaire dans la liste des rôles.
        }

        return $roles;
    }
}
