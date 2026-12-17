<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bonus;
use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\PersonnageBonus;
use App\Enum\PersonnageBonusSource;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Rattrapage de la règle des bonus d'espèce sur l'existant (commande app:espece-bonus:synchroniser).
 */
class EspeceBonusSynchronisation
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EspeceBonusPropagation $propagation,
    ) {
    }

    /**
     * Compte ce que ferait la synchronisation, sans rien écrire.
     *
     * @return array{ajouts: int, retraits: int}
     */
    public function simuler(): array
    {
        $bilan = ['ajouts' => 0, 'retraits' => 0];
        foreach ($this->tousLesBonusDEspece() as $especeBonus) {
            $bilan['ajouts'] += $this->propagation->compterAjout($especeBonus);
        }
        foreach ($this->couplesOrphelins() as [$espece, $bonus]) {
            $bilan['retraits'] += $this->propagation->compterRetrait($espece, $bonus);
        }

        return $bilan;
    }

    /**
     * Ajoute les bonus d'espèce manquants aux membres vivants et retire ceux que l'espèce n'a plus.
     *
     * @return array{ajouts: int, retraits: int}
     */
    public function appliquer(): array
    {
        $bilan = ['ajouts' => 0, 'retraits' => 0];
        foreach ($this->tousLesBonusDEspece() as $especeBonus) {
            $bilan['ajouts'] += $this->propagation->propagerAjout($especeBonus);
        }
        foreach ($this->couplesOrphelins() as [$espece, $bonus]) {
            $bilan['retraits'] += $this->propagation->propagerRetrait($espece, $bonus);
        }

        return $bilan;
    }

    /**
     * @return list<EspeceBonus>
     */
    private function tousLesBonusDEspece(): array
    {
        return array_values($this->entityManager->getRepository(EspeceBonus::class)->findBy([], ['id' => 'ASC']));
    }

    /**
     * Couples (espèce, bonus) présents en personnage_bonus alors que l'espèce n'a plus ce bonus (retiré avant cette règle).
     *
     * @return list<array{0: Espece, 1: Bonus}>
     */
    private function couplesOrphelins(): array
    {
        /** @var list<array{espece: int|string, bonus: int|string}> $couples */
        $couples = $this->entityManager
            ->createQuery(
                'SELECT DISTINCT IDENTITY(pb.espece) AS espece, IDENTITY(pb.bonus) AS bonus FROM '
                . PersonnageBonus::class
                . ' pb
                 WHERE pb.espece IS NOT NULL AND (pb.source = :source OR pb.source IS NULL)
                 AND NOT EXISTS (
                     SELECT eb.id FROM '
                . EspeceBonus::class
                . ' eb
                     WHERE eb.espece = pb.espece AND eb.bonus = pb.bonus
                 )',
            )
            ->setParameter('source', PersonnageBonusSource::ESPECE->value)
            ->getArrayResult();

        $orphelins = [];
        foreach ($couples as $couple) {
            $espece = $this->entityManager->getReference(Espece::class, (int) $couple['espece']);
            $bonus = $this->entityManager->getReference(Bonus::class, (int) $couple['bonus']);
            if ($espece instanceof Espece && $bonus instanceof Bonus) {
                $orphelins[] = [$espece, $bonus];
            }
        }

        return $orphelins;
    }
}
