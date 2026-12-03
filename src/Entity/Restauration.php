<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RestaurationRepository;
use Doctrine\ORM\Mapping\Entity;

#[Entity(repositoryClass: RestaurationRepository::class)]
class Restauration extends BaseRestauration
{
    public function isVisibleOnMaterielEnveloppe(): bool
    {
        if (str_ends_with(strtoupper(trim($this->label ?? '')), 'REPAS ENFANTS')) {
            return true;
        }

        if (str_ends_with(strtoupper(trim($this->label ?? '')), 'REPAS CARNE')) {
            return true;
        }

        if (str_ends_with(strtoupper(trim($this->label ?? '')), 'REPAS CARNÉ')) {
            return true;
        }

        if (str_ends_with(strtoupper(trim($this->label ?? '')), 'REPAS CARNé')) {
            return true;
        }

        if (str_ends_with(strtoupper(trim($this->label ?? '')), 'CARTE DE BOISSONS')) {
            return true;
        }

        return false;
    }
}
