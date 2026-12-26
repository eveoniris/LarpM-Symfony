<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Transaction qui ne ferme PAS le gestionnaire Doctrine quand une règle métier est refusée :
 * la page peut alors être réaffichée avec le message d'erreur et les données saisies.
 * La classe qui l'utilise doit posséder une propriété $entityManager.
 */
trait StockTransactionTrait
{
    private function transaction(callable $action): mixed
    {
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();

        try {
            $resultat = $action($this->entityManager);
            $this->entityManager->flush();
            $connexion->commit();

            return $resultat;
        } catch (\Throwable $e) {
            try {
                $connexion->rollBack();
            } catch (\Throwable) {
                // Rien à annuler.
            }

            throw $e;
        }
    }
}
