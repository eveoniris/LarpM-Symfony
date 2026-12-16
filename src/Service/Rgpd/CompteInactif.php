<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use DateTimeImmutable;

/**
 * Un compte examiné par la purge des comptes inactifs et ce qu'il faut en faire.
 * Aucune donnée personnelle : l'adresse n'est lue qu'au moment d'envoyer l'alerte.
 */
final readonly class CompteInactif
{
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public int $id,
        public string $decision,
        public string $profil,
        public ?DateTimeImmutable $derniereManifestation,
        public ?DateTimeImmutable $alerte,
        public ?DateTimeImmutable $echeance,
        public bool $desactive = false,
    ) {
    }
}
