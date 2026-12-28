<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use App\Repository\StockLocalisationRepository;
use App\Service\StockResponsableService;
use App\Tests\Factory\UserFactory;

/**
 * Comptes des tests du stock. « RESPONSABLE:LON » = ROLE_STOCK_LOCALISATION avec la localisation LON confiée
 * (si elle n'existe pas, le compte a le rôle seul).
 */
trait CompteStockTrait
{
    /**
     * @param array<string, mixed> $attributs
     */
    private function compteStock(string $role, array $attributs = []): User
    {
        if (!str_starts_with($role, 'RESPONSABLE:')) {
            return UserFactory::createOne(['roles' => [$role]] + $attributs);
        }

        $compte = UserFactory::createOne(['roles' => ['ROLE_STOCK_LOCALISATION']] + $attributs);
        $localisation = static::getContainer()
            ->get(StockLocalisationRepository::class)
            ->findOneByCode(substr($role, strlen('RESPONSABLE:')));
        if (null !== $localisation) {
            static::getContainer()->get(StockResponsableService::class)->affecter($localisation, $compte);
        }

        return $compte;
    }
}
