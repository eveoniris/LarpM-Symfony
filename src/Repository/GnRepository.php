<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Gn;
use App\Entity\Personnage;
use Carbon\Carbon;
use Doctrine\DBAL\Result;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * @extends BaseRepository<Gn>
 */
class GnRepository extends BaseRepository
{
    /**
     * Trouve tous les gns actifs.
     */
    /** @return list<Gn> */
    public function findActive(): array
    {
        return $this->getEntityManager()->createQuery('SELECT g FROM App\Entity\Gn g WHERE g.actif = true ORDER BY g.date_debut ASC')->getResult();
    }

    /**
     * Classe les gn par date (du plus proche au plus lointain).
     */
    /** @return array<int, Gn> */
    public function findAll(): array
    {
        /** @var array<int, Gn> */
        return $this->findBy([], ['date_debut' => 'DESC']);
    }

    /** @return Paginator<Gn> */
    public function findPaginated(
        int $page,
        int $limit = 10,
        string $orderby = 'id',
        string $orderdir = 'ASC',
        string $where = '1=1',
    ): Paginator {
        $limit = abs($limit);

        $result = [];

        $query = $this
            ->createQueryBuilder('gn')
            ->orderBy('gn.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult(($page * $limit) - $limit)
            ->getQuery();

        return new Paginator($query);
    }

    /**
     * Recherche le prochain GN (le plus proche de la date du jour).
     */
    public function findNext(): ?Gn
    {
        // AND g.date_debut > CURRENT_DATE()
        $gns = $this->getEntityManager()->createQuery('SELECT g FROM App\Entity\Gn g WHERE g.actif = true ORDER BY g.date_debut DESC')->getResult();

        return $gns[0] ?? null;
    }

    /**
     * Le GN actif qui suit celui-ci : le plus proche dont le début est postérieur à la fin du GN donné (null sans date de fin ou sans suivant).
     */
    public function findSuivant(Gn $gn): ?Gn
    {
        if (null === $gn->getDateFin()) {
            return null;
        }

        return $this
            ->createQueryBuilder('g')
            ->where('g.actif = true')
            ->andWhere('g.date_debut > :fin')
            ->setParameter('fin', $gn->getDateFin())
            ->orderBy('g.date_debut', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Le GN qui précède celui-ci par date de début, actif ou non (null sans date ou sans précédent).
     */
    public function findPrecedent(Gn $gn): ?Gn
    {
        if (null === $gn->getDateDebut()) {
            return null;
        }

        return $this
            ->createQueryBuilder('g')
            ->where('g.date_debut < :debut')
            ->setParameter('debut', $gn->getDateDebut())
            ->orderBy('g.date_debut', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * GN choisi par un filtre ?gn=<id> : 'all' pour aucun filtre, une valeur absente ou invalide donne le
     * prochain GN (à défaut le dernier).
     */
    public function findFromFilter(?string $param): ?Gn
    {
        if ('all' === $param) {
            return null;
        }

        if (null !== $param && ctype_digit($param)) {
            return $this->find((int) $param);
        }

        return $this->findNext() ?? $this->findOneBy([], ['date_debut' => 'DESC']);
    }

    /**
     * Recherche le précédent GN joué encore actif.
     */
    public function findCurrentActive(): ?Gn
    {
        $gns = $this->getEntityManager()->createQuery('SELECT g FROM App\Entity\Gn g WHERE g.actif = true ORDER BY g.date_debut DESC')->getResult();

        return $gns[0] ?? null;
    }

    public function getParticipant(Gn $gn): QueryBuilder
    {
        /** @var ParticipantRepository $participantRepository */
        $participantRepository = $this->entityManager->getRepository(Personnage::class);

        return $participantRepository->createQueryBuilder('participant')->innerJoin('participant.gn', 'gn')->where('gn.id = :gnid')->setParameter('gnid', $gn->getId());
    }

    /**
     * Répartition des verrous des groupes du GN.
     *
     * @return array{total: int, verrouilles: int, stricts: int}
     */
    public function compterVerrous(Gn $gn): array
    {
        $ligne = $this->entityManager->getConnection()->fetchAssociative('SELECT COUNT(g.id) AS total, COALESCE(SUM(g.`lock`), 0) AS verrouilles, COALESCE(SUM(g.`lock` AND g.lock_strict), 0) AS stricts'
        . ' FROM groupe g INNER JOIN groupe_gn ggn ON g.id = ggn.groupe_id WHERE ggn.gn_id = :gnid', ['gnid' => $gn->getId()]);

        return [
            'total' => (int) ($ligne['total'] ?? 0),
            'verrouilles' => (int) ($ligne['verrouilles'] ?? 0),
            'stricts' => (int) ($ligne['stricts'] ?? 0),
        ];
    }

    /** Verrouillage souple : ne touche pas au niveau strict déjà posé par un admin. */
    public function lockAllGroup(Gn $gn): Result
    {
        return $this->toggleLock($gn, 'g.`lock` = 1');
    }

    /** Verrouillage strict : seuls les admins peuvent modifier. */
    public function lockStrictAllGroup(Gn $gn): Result
    {
        return $this->toggleLock($gn, 'g.`lock` = 1, g.lock_strict = 1');
    }

    /** Retour du strict au souple (le verrouillage reste actif). */
    public function relaxStrictAllGroup(Gn $gn): Result
    {
        return $this->toggleLock($gn, 'g.lock_strict = 0');
    }

    /** Déverrouillage complet, quel que soit le niveau. */
    public function unlockAllGroup(Gn $gn): Result
    {
        return $this->toggleLock($gn, 'g.`lock` = 0, g.lock_strict = 0');
    }

    /** @param string $set Clause SET constante (jamais issue d'une saisie) */
    private function toggleLock(Gn $gn, string $set): Result
    {
        $connection = $this->entityManager->getConnection();

        $sql = <<<SQL
             UPDATE groupe g
             INNER JOIN groupe_gn AS ggn ON g.id = ggn.groupe_id
             SET {$set}
             WHERE ggn.gn_id = :gnid
            SQL;

        $statement = $connection->prepare($sql);
        $statement->bindValue('gnid', $gn->getId());

        return $statement->executeQuery();
    }

    public function giveParticipationXp(Gn $gn, int $xp): Result
    {
        $connection = $this->entityManager->getConnection();

        $text = \sprintf('+ %d XP PARTICIPATION %s PAR GESTION', $xp, $gn->getLabel());
        $now = Carbon::now()->format('Y-m-d H:i:s');
        // Une seule fois par GN quel que soit le montant : un gain de participation déjà donné (tout montant) bloque la relance
        $motif = '+ % XP PARTICIPATION ' . addcslashes((string) $gn->getLabel(), characters: '%_\\') . ' PAR GESTION';

        // Update personnage.xp for participants who haven't received this XP yet
        $sqlUpdate = <<<SQL
            UPDATE personnage pn
            INNER JOIN (
                SELECT p.personnage_id
                FROM participant p
                WHERE p.gn_id = :gnid
                  AND p.personnage_id IS NOT NULL
                  AND p.personnage_id NOT IN (
                      SELECT eg.personnage_id FROM experience_gain eg WHERE eg.explanation LIKE :motif
                  )
            ) eligible ON eligible.personnage_id = pn.id
            SET pn.xp = pn.xp + :xpgain
            SQL;

        $stmtUpdate = $connection->prepare($sqlUpdate);
        $stmtUpdate->bindValue('gnid', $gn->getId());
        $stmtUpdate->bindValue('motif', $motif);
        $stmtUpdate->bindValue('xpgain', $xp);
        $stmtUpdate->executeQuery();

        // Insert XP gain log for those same participants
        $sqlInsert = <<<SQL
            INSERT INTO experience_gain (personnage_id, explanation, operation_date, xp_gain, discr)
                SELECT p.personnage_id, :text, :date, :xpgain, 'extended'
                FROM participant p
                WHERE p.gn_id = :gnid
                  AND p.personnage_id IS NOT NULL
                  AND p.personnage_id NOT IN (
                      SELECT eg.personnage_id FROM experience_gain eg WHERE eg.explanation LIKE :motif
                  )
            SQL;

        $stmtInsert = $connection->prepare($sqlInsert);
        $stmtInsert->bindValue('text', $text);
        $stmtInsert->bindValue('motif', $motif);
        $stmtInsert->bindValue('date', $now);
        $stmtInsert->bindValue('xpgain', $xp);
        $stmtInsert->bindValue('gnid', $gn->getId());

        return $stmtInsert->executeQuery();
    }
}
