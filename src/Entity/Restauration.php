<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RestaurationRepository;
use Doctrine\ORM\Mapping\Entity;

#[Entity(repositoryClass: RestaurationRepository::class)]
class Restauration extends BaseRestauration
{
}
