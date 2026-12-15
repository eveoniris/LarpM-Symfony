<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Cycle de vie d'une demande de données personnelles.
 */
enum DemandeDonneesStatut: string
{
    /** Créée, en attente du clic sur le lien de confirmation envoyé par mail. */
    case EN_ATTENTE_CONFIRMATION = 'en_attente_confirmation';

    /** Confirmée par la personne, dans le délai de rétractation (24 h max). */
    case CONFIRMEE = 'confirmee';

    /** Relue par gestion avant exécution (jeu en cours touché). */
    case EN_COURS_VALIDATION = 'en_cours_validation';

    /** Bloquée : participation à venir ou héritier, voir le motif et la date de relance. */
    case SUSPENDUE = 'suspendue';

    case EXECUTEE = 'executee';

    /** Exécutée, mais des blocs restent en attente ou conservés pour raison légale. */
    case EXECUTEE_PARTIELLEMENT = 'executee_partiellement';

    case REFUSEE = 'refusee';

    case ANNULEE = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::EN_ATTENTE_CONFIRMATION => 'En attente de confirmation',
            self::CONFIRMEE => 'Confirmée',
            self::EN_COURS_VALIDATION => 'En cours de validation',
            self::SUSPENDUE => 'Suspendue',
            self::EXECUTEE => 'Exécutée',
            self::EXECUTEE_PARTIELLEMENT => 'Exécutée partiellement',
            self::REFUSEE => 'Refusée',
            self::ANNULEE => 'Annulée',
        };
    }

    /** Une demande terminée ne change plus de statut. */
    public function estTerminee(): bool
    {
        return match ($this) {
            self::EXECUTEE, self::EXECUTEE_PARTIELLEMENT, self::REFUSEE, self::ANNULEE => true,
            default => false,
        };
    }
}
