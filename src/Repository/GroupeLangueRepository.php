<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GroupeLangue;

/**
 * LarpManager\Repository\GroupeLangueRepository.
 *
 * @author kevin
 *
 * @extends BaseRepository<GroupeLangue>
 */
class GroupeLangueRepository extends BaseRepository
{
    /**
     * Find all groupelangues ordered by label.
     */
    /** @return array<int, \App\Entity\GroupeLangue> */
    public function findAllOrderedByLabel(): array
    {
        return $this->getEntityManager()->createQuery('SELECT l FROM App\Entity\GroupeLangue l ORDER BY l.label ASC')->getResult();
    }
}
