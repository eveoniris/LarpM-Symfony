<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Langue;

/**
 * LarpManager\Repository\LangueRepository.
 *
 * @author kevin
 *
 * @extends BaseRepository<Langue>
 */
class LangueRepository extends BaseRepository
{
    /**
     * Find all langues ordered by label.
     */
    /** @return array<int, \App\Entity\Langue> */
    public function findAllOrderedByLabel(): array
    {
        return $this->getEntityManager()->createQuery('SELECT l FROM App\Entity\Langue l ORDER BY l.secret ASC, l.label ASC')->getResult();
    }
}
