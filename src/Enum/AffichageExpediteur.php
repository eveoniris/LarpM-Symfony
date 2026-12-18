<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\Personnage;

/**
 * Identité du personnage actif affichée à côté d'un message envoyé.
 */
enum AffichageExpediteur: string
{
    /** Nom du personnage seul. */
    case NOM = 'nom';

    /** Surnom du personnage (son nom s'il n'a pas de surnom). Comportement historique. */
    case SURNOM = 'surnom';

    /** Nom et surnom : « Nom (Surnom) ». */
    case LES_DEUX = 'les_deux';

    public function libelle(): string
    {
        return match ($this) {
            self::NOM => 'Le nom de mon personnage',
            self::SURNOM => 'Le surnom de mon personnage',
            self::LES_DEUX => 'Le nom et le surnom de mon personnage',
        };
    }

    /** Texte brut : l'échappement reste à la charge du gabarit Twig. */
    public function formater(Personnage $personnage): string
    {
        return match ($this) {
            self::NOM => $personnage->getNom(),
            self::SURNOM => $personnage->getPublicName(),
            self::LES_DEUX => $personnage->getFullName(),
        };
    }
}
