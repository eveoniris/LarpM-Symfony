<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use App\Entity\User;

/**
 * Rôles du module « Gestion du stock » :
 * - ROLE_STOCK_ADMIN : tous les droits sur la gestion du stock ;
 * - ROLE_STOCK_LOCALISATION : responsable d'une ou plusieurs localisations, choisies compte par compte (« sous-droits »,
 *   table stock_localisation_responsable). Son droit de modifier le catalogue est limité à ces localisations ; il traite en
 *   revanche les demandes, dossiers et retours de tout le stock (choix de l'équipe). Sans localisation, le rôle ne donne rien,
 *   et une localisation sans le rôle non plus ;
 * - ROLE_SCENARISTE : lecture des objets et emprunt (panier), rien d'autre.
 */
final class StockAcces
{
    public const string ROLE_ADMIN = 'ROLE_STOCK_ADMIN';
    public const string ROLE_LOCALISATION = 'ROLE_STOCK_LOCALISATION';

    /**
     * Localisations confiées à ce compte. Le rôle est à vérifier à part.
     *
     * @return list<StockLocalisation>
     */
    public static function localisationsConfiees(User $utilisateur): array
    {
        $localisations = [];
        foreach ($utilisateur->getStockLocalisationResponsables() as $association) {
            $localisation = $association->getLocalisation();
            if ($association->isActif() && null !== $localisation) {
                $localisations[] = $localisation;
            }
        }

        return $localisations;
    }
}
