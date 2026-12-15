<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Blocs de données proposés à l'effacement (voir docs/rgpd/registre-traitements.md).
 */
enum DonneesBloc: string
{
    /** A : état civil (nom, prénom, téléphone, naissance, photo, personne à prévenir). */
    case IDENTITE = 'identite';

    /** B : problèmes médicaux, restrictions alimentaires, couchage et besoins spéciaux. */
    case SANTE = 'sante';

    /** C : email de contact, Discord, trombine, thème. */
    case COORDONNEES = 'coordonnees';

    /** E : personnages (choix par personnage). */
    case PERSONNAGES = 'personnages';

    /** G : messages et notifications. */
    case MESSAGES = 'messages';

    /** Billetterie : email, nom et données brutes HelloAsso des billets synchronisés. */
    case BILLETTERIE = 'billetterie';

    /** F : clôture du compte (anonymisation, jetons révoqués). Toujours traité en dernier. */
    case COMPTE = 'compte';

    public function libelle(): string
    {
        return match ($this) {
            self::IDENTITE => 'Identité',
            self::SANTE => 'Santé et restrictions',
            self::COORDONNEES => 'Coordonnées de compte',
            self::PERSONNAGES => 'Personnages',
            self::MESSAGES => 'Messages et notifications',
            self::BILLETTERIE => 'Données de billetterie',
            self::COMPTE => 'Clôture du compte',
        };
    }
}
