<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Refus de création d'un personnage : soit une page d'alerte (le joueur doit agir : groupe, billet, limite),
 * soit un simple message avant de revenir à la page précédente.
 */
final readonly class RefusCreationPersonnage
{
    private function __construct(
        public string $motif,
        public bool $alerte,
    ) {
    }

    public static function alerte(string $motif): self
    {
        return new self($motif, true);
    }

    public static function redirection(string $motif): self
    {
        return new self($motif, false);
    }
}
