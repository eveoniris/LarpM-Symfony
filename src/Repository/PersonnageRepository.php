<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Competence;
use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\InterJeuPersonnage;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageHasToken;
use App\Entity\PersonnageLignee;
use App\Entity\Titre;
use App\Entity\User;
use App\Service\OrderBy;
use Doctrine\DBAL\Result;
use Doctrine\ORM\QueryBuilder;

/**
 * @extends BaseRepository<Personnage>
 */
class PersonnageRepository extends BaseRepository
{
    /**
     * @return array<int, Personnage>
     */
    public function findAll(): array
    {
        /** @var array<int, Personnage> */
        return $this->findBy([], ['nom' => 'ASC']);
    }

    /**
     * @return array<int, Personnage>
     */
    public function findAllWithoutLangue(Gn $gn): array
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT p FROM App\Entity\Personnage p
                INNER JOIN p.participants as pr
                LEFT JOIN p.personnageLangues pl
                WHERE pl.id IS NULL and pr.gn = :gnid
            DQL);
        $query->setParameter('gnid', $gn->getId());

        return $query->getResult();
    }

    /**
     * @return array<int, Personnage>
     */
    public function findAllVivant(): array
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT p FROM App\Entity\Personnage p
                WHERE p.vivant = 1
            DQL);

        return $query->getResult();
    }

    /**
     * Trouve tous les backgrounds liés aux personnages.
     */
    /**
     * @return array<int, object>
     */
    public function findBackgrounds(int $gnId): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $qb->select('pb');
        $qb->from(Participant::class, 'pa');
        $qb->join('pa.personnage', 'p');
        $qb->join('pa.groupeGn', 'gg');
        $qb->join('p.personnageBackground', 'pb');
        $qb->join('gg.gn', 'gn');
        $qb->andWhere('gn.id = :gnId')->setParameter('gnId', $gnId);

        return $qb->getQuery()->getResult();
    }

    /**
     * Find multiple personnage.
     *
     * @param array<int, int> $ids
     *
     * @return array<int, Personnage>
     */
    public function findByIds(array $ids): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select('p');
        $qb->from(Personnage::class, 'p');
        $qb->andWhere('p.id IN (:ids)')->setParameter('ids', $ids);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, Competence>
     */
    public function findCompetencesOrdered(Personnage $personnage): array
    {
        /** @var CompetenceRepository $competenceRepository */
        $competenceRepository = $this->getEntityManager()->getRepository(Competence::class);
        $queryBuilder = $competenceRepository->getQueryBuilderFindAllOrderedByLabel()->select('c')->join('c.personnages', 'p')->andWhere('p.id = :pid');

        $queryBuilder->setParameter('pid', $personnage->getId());

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Personnages reliés à un élément de jeu (classe, compétence, sort...), éventuellement limités aux inscrits d'un GN.
     *
     * @param string $association nom de l'association de Personnage : « classe », « competences », « sorts »...
     */
    public function findByElement(string $association, object $element, ?Gn $gn = null): QueryBuilder
    {
        $query = $this
            ->createQueryBuilder('p')
            ->innerJoin('p.' . $association, 'element')
            ->where('element = :element')
            ->setParameter('element', $element);

        return $gn instanceof Gn ? $this->inscritsAuGn($query, $gn) : $query;
    }

    /** Personnages inscrits à un GN. */
    public function findByGn(Gn $gn): QueryBuilder
    {
        return $this->inscritsAuGn($this->createQueryBuilder('p'), $gn);
    }

    private function inscritsAuGn(QueryBuilder $query, Gn $gn): QueryBuilder
    {
        // EXISTS plutôt qu'une jointure : deux inscriptions au même GN ne doublent pas le personnage
        return $query
            ->andWhere('EXISTS (SELECT 1 FROM ' . Participant::class . ' inscription WHERE inscription.personnage = p AND inscription.gn = :gn)')
            ->setParameter('gn', $gn);
    }

    /**
     * Trouve le nombre de personnages correspondant aux critères de recherche.
     *
     * @param array<string, mixed> $criteria
     */
    public function findCount(array $criteria = []): int
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select($qb->expr()->count('distinct p'));
        $this->buildSearchFromJoinWhereQuery($qb, $criteria);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /** @param array<string, mixed> $criteria */
    private function buildSearchFromJoinWhereQuery(QueryBuilder $qb, array $criteria, ?string $orderBy = null): void
    {
        $qb->from(Personnage::class, 'p');
        // jointure sur le dernier participant créé (on se base sur le max id des personnage participants)
        $qb->leftjoin('p.participants', 'pa', 'WITH', 'pa.id =
 (SELECT MAX(pa2.id)
FROM App\Entity\Personnage p2
LEFT JOIN p2.participants pa2
 WHERE p2 = p
)');
        if (\array_key_exists('religion', $criteria)) {
            $qb->join('p.personnagesReligions', 'ppr');
            $qb->join('ppr.religion', 'pr');
        }

        if (\array_key_exists('classe', $criteria) || null !== $orderBy && '' !== $orderBy && 'classe' == $orderBy) {
            $qb->leftJoin('p.classe', 'cl');
        }

        if (\array_key_exists('competence', $criteria)) {
            $qb->join('p.competences', 'cmp');
        }

        if (\array_key_exists('groupe', $criteria) || \array_key_exists('scenariste', $criteria) || null !== $orderBy && '' !== $orderBy && 'groupe' == $orderBy) {
            // on rajoute la jointure sur le groupeGn -> groupe à partir du dernier participant
            // Jointures externes : trier par groupe ne doit pas écarter les personnages sans groupe
            $qb->leftJoin('pa.groupeGn', 'grgn');
            $qb->leftJoin('grgn.groupe', 'gr');
        }

        if (\array_key_exists('pseudo', $criteria) || \array_key_exists('all', $criteria)) {
            $qb->leftJoin('p.user', 'u');
        }

        // ajoute les conditions
        if (\array_key_exists('classe', $criteria)) {
            $qb->andWhere('cl.id = :classeId')->setParameter('classeId', $criteria['classe']);
        }

        if (\array_key_exists('competence', $criteria)) {
            $qb->andWhere('cmp.id = :competenceId')->setParameter('competenceId', $criteria['competence']);
        }

        if (\array_key_exists('groupe', $criteria)) {
            $qb->andWhere('gr.id = :groupeId')->setParameter('groupeId', $criteria['groupe']);
        }

        if (\array_key_exists('gn', $criteria)) {
            // participation du personnage (billet) à ce GN, quel que soit son dernier participant
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Participant pgn WHERE pgn.personnage = p AND pgn.gn = :gnId AND pgn.billet IS NOT NULL)')
                ->setParameter('gnId', $criteria['gn']);
        }

        if (\array_key_exists('scenariste', $criteria)) {
            $qb->andWhere('gr.userRelatedByScenaristeId = :scenaristeId')->setParameter('scenaristeId', $criteria['scenariste']);
        }

        if (\array_key_exists('religion', $criteria)) {
            $qb->andWhere('pr.id = :religionId')->setParameter('religionId', $criteria['religion']);
        }

        if (\array_key_exists('id', $criteria)) {
            $qb->andWhere('p.id = :personnageId')->setParameter('personnageId', $criteria['id']);
        }

        if (\array_key_exists('nom', $criteria)) {
            $qb->andWhere('p.nom LIKE :nom OR p.surnom LIKE :nom')->setParameter('nom', '%' . $criteria['nom'] . '%');
        }

        if (\array_key_exists('pseudo', $criteria)) {
            $qb->andWhere('u.username LIKE :pseudo')->setParameter('pseudo', '%' . $criteria['pseudo'] . '%');
        }

        if (\array_key_exists('all', $criteria)) {
            $allVal = '%' . $criteria['all'] . '%';
            $orConditions = $qb->expr()->orX($qb->expr()->like('p.nom', ':allVal'), $qb->expr()->like('p.surnom', ':allVal'), $qb->expr()->like('u.username', ':allVal'));
            if (is_numeric($criteria['all'])) {
                $orConditions->add($qb->expr()->eq('p.id', ':allId'));
                $qb->setParameter('allId', (int) $criteria['all']);
            }
            $qb->andWhere($orConditions)->setParameter('allVal', $allVal);
        }

        if (\array_key_exists('scenariste_direct', $criteria)) {
            $qb->andWhere('p.scenariste = :scenaristeDirectId')->setParameter('scenaristeDirectId', $criteria['scenariste_direct']);
        }

        if (\array_key_exists('sans_joueur', $criteria) && $criteria['sans_joueur']) {
            $qb->andWhere('p.user IS NULL');
        }

        if (\array_key_exists('vivant', $criteria)) {
            $qb->andWhere('p.vivant = :vivant')->setParameter('vivant', $criteria['vivant'], 'boolean');
        }

        if (\array_key_exists('bracelet', $criteria)) {
            // bracelet est nullable : « non » regroupe aussi les personnages dont le bracelet n'a jamais été renseigné
            $qb->andWhere($criteria['bracelet'] ? 'p.bracelet = true' : '(p.bracelet = false OR p.bracelet IS NULL)');
        }

        if (\array_key_exists('langue', $criteria)) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\PersonnageLangues pl WHERE pl.personnage = p AND pl.langue = :langueId)')
                ->setParameter('langueId', $criteria['langue']);
        }

        if (\array_key_exists('origine', $criteria)) {
            $qb->andWhere('p.territoire = :origineId')->setParameter('origineId', $criteria['origine']);
        }

        if (\array_key_exists('espece', $criteria)) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Espece esp JOIN esp.personnages pe WHERE esp.id = :especeId AND pe = p)')
                ->setParameter('especeId', $criteria['espece']);
        }
    }

    /**
     * Fourni la liste des descendants directs.
     */
    /**
     * @return array<int, PersonnageLignee>
     */
    public function findDescendants(Personnage $personnage): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select('d');
        $qb->from(PersonnageLignee::class, 'd');
        $qb->join('d.personnage', 'p');
        $qb->where('(d.parent1 = :parent OR d.parent2 = :parent)');
        $qb->orderBy('d.personnage', 'DESC');
        $qb->setParameter('parent', $personnage->getId());

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<string, mixed>       $criteria
     * @param array<string, string>|null $order
     */
    public function findList(
        array $criteria = [],
        ?array $order = [],
        ?int $limit = null,
        ?int $offset = null,
    ): \Doctrine\ORM\Query {
        $orderBy = '';
        $orderDir = 'ASC';
        if ($order && \array_key_exists('by', $order)) {
            $orderBy = $order['by'];
            if (\array_key_exists('dir', $order)) {
                $orderDir = $order['dir'];
            }
        }

        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select('distinct p');
        $this->buildSearchFromJoinWhereQuery($qb, $criteria, $orderBy);

        if ($offset) {
            $qb->setFirstResult($offset);
        }

        if ($limit) {
            $qb->setMaxResults($limit);
        }

        if (!empty($orderBy)) {
            switch ($orderBy) {
                case 'groupe':
                    // Colonne de tri ajoutée au SELECT : MySQL refuse un ORDER BY hors SELECT avec DISTINCT
                    $qb->addSelect('gr.nom AS HIDDEN triGroupe')->addOrderBy('triGroupe', $orderDir);
                    break;
                case 'classe':
                    $qb->addSelect('cl.label_feminin AS HIDDEN triClasseF', 'cl.label_masculin AS HIDDEN triClasseM');
                    $qb->addOrderBy('triClasseF', $orderDir)->addOrderBy('triClasseM', $orderDir);
                    break;
                default:
                    $qb->orderBy('p.' . $orderBy, $orderDir);
            }
        }

        return $qb->getQuery();
    }

    /**
     * Fourni la liste des descendants directs.
     */
    /**
     * @return array<int, Titre>
     */
    public function findTitre(int $renommee): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select('t');
        $qb->from(Titre::class, 't');
        $qb->where('t.renomme >= :renommee');
        $qb->orderBy('t.renomme', 'ASC');
        $qb->setParameter('renommee', $renommee);
        $qb->setMaxResults(1);

        return $qb->getQuery()->getResult();
    }

    public function getFindGenderQueryBuilder(int $genderId, ?int $ambigus = null): QueryBuilder
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select($this->alias);
        $qb->from(Personnage::class, $this->alias);
        $qb = $this->gender($qb, $genderId, $ambigus);

        return $qb->orderBy($this->alias . '.nom', 'ASC');
    }

    public function gender(QueryBuilder $qb, int $gender, ?int $ambigus = null): QueryBuilder
    {
        if (!$ambigus) {
            $qb->andWhere($this->alias . '.genre = :value');
        } else {
            $qb->andWhere($this->alias . '.genre = :value OR ' . $this->alias . '.genre = :ambigus');
            $qb->setParameter('ambigus', $ambigus);
        }

        return $qb->setParameter('value', $gender);
    }

    /**
     * Vivants à vérifier pour la mort de vieillesse : l'âge donné est atteint, ou un jeton réduit leur espérance de vie.
     *
     * @return array<int, Personnage>
     */
    public function findAllElder(int $age = 60): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $qb->select($this->alias);
        $qb->from(Personnage::class, $this->alias);
        $qb->andWhere(\sprintf(
            '%1$s.age_reel >= :age OR EXISTS (SELECT jeton.id FROM %2$s jeton WHERE jeton.personnage = %1$s AND jeton.anneesEsperance < 0)',
            $this->alias,
            PersonnageHasToken::class,
        ));
        $qb->andWhere($this->alias . '.vivant = 1');
        $qb->setParameter('age', $age);

        return $qb->getQuery()->getResult();
    }

    public function vieillirAll(int $year = 5): Result
    {
        $connection = $this->getEntityManager()->getConnection();

        // On ajoute le nombre de nouvelles années et maj la tranche d'age (une tranche immortelle est conservée)
        $sql = <<<SQL
                UPDATE personnage p
                JOIN (
                    SELECT p.id,
                           p.age_reel + :addyear AS new_age,
                           a.id AS new_id_age
                    FROM personnage p
                    JOIN age a
                      ON a.minimumValue <= p.age_reel + :addyear
                    WHERE p.vivant = 1
                    AND NOT EXISTS (
                        SELECT 1
                          FROM age a2
                          WHERE a2.minimumValue <= p.age_reel + :addyear
                    AND a2.minimumValue > a.minimumValue
                      )
                ) sub ON p.id = sub.id
                LEFT JOIN age actuel ON actuel.id = p.age_id
                SET p.age_reel = sub.new_age,
                    p.age_id   = IF(actuel.immortel = 1, p.age_id, sub.new_id_age);
            SQL;

        $statement = $connection->prepare($sql);
        $statement->bindValue('addyear', $year);

        return $statement->executeQuery();
    }

    /** @param string|array<int|string, string|array<string, mixed>|null>|null $attributes */
    public function search(
        mixed $search = null,
        string|array|null $attributes = self::SEARCH_NOONE,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
        ?QueryBuilder $query = null,
    ): QueryBuilder {
        $alias ??= static::getEntityAlias();
        $query ??= $this->createQueryBuilder($alias);
        $query->join($alias . '.user', 'user');
        // $query->leftJoin('user.etatCivil', 'etatCivil');

        return parent::search($search, $attributes, $orderBy, $alias, $query);
    }

    /**
     * @return array<int, string|null>
     */
    /**
     * @return array<int, string|null>
     */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.nom',
            $alias . '.surnom',
            //     'user.username as username',
            //   'etatCivil.nom as user_nom',
            //   'etatCivil.prenom as user_prenom',
            //   'user.email as email',
            //  "CONCAT(etatCivil.nom, ' ', etatCivil.prenom) AS HIDDEN nomPrenom",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::sortAttributes($alias),
            $alias . '.nom' => [
                OrderBy::ASC => [$alias . '.nom' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.nom' => OrderBy::DESC],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function translateAttributes(): array
    {
        return [
            'email' => $this->translator->trans('Email', domain: 'repository'),
            'etatCivil.nom' => $this->translator->trans('Nom joueur', domain: 'repository'),
            'etatCivil.prenom' => $this->translator->trans('Prenom', domain: 'repository'),
            'username' => $this->translator->trans('Pseudo', domain: 'repository'),
            'pseudo' => $this->translator->trans('Surnom', domain: 'repository'),
            'nom' => $this->translator->trans('Nom', domain: 'repository'),
            'prenom' => $this->translator->trans('Prenom', domain: 'repository'),
            'nomPrenom',
            'HIDDEN nomPrenom' => $this->translator->trans('Nom prénom', domain: 'repository'),
        ];
    }

    public function alive(QueryBuilder $query, bool $vivant = true): QueryBuilder
    {
        return $query->andWhere($this->alias . '.vivant = :vivant')->setParameter('vivant', $vivant);
    }

    /**
     * Personnages vivants des utilisateurs participants du groupe_gn donné (tous leurs personnages).
     */
    public function findVivantsParticipantsAuGroupeGn(GroupeGn $groupeGn): QueryBuilder
    {
        return $this
            ->createQueryBuilder('p')
            ->andWhere('p.vivant = :vivant')
            ->andWhere('EXISTS (SELECT 1 FROM App\Entity\Participant parti WHERE parti.user = p.user AND parti.groupeGn = :groupe_gn_id)')
            ->setParameter('vivant', true)
            ->setParameter('groupe_gn_id', $groupeGn->getId())
            ->orderBy('p.nom', 'ASC');
    }

    public function user(QueryBuilder $query, User $user): QueryBuilder
    {
        $query->andWhere($this->alias . '.user = :value');

        return $query->setParameter('value', $user->getId());
    }

    /**
     * Count alive personnage per user.
     */
    public function countUser(User $user): int
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT COUNT(p) FROM App\Entity\Personnage p
                INNER JOIN p.user u
                WHERE u.id = :uid AND p.vivant = 1
            DQL);
        $query->setParameter('uid', $user->getId());

        return (int) $query->getSingleScalarResult();
    }

    /**
     * Personnages vivants liés à aucune participation, ni comme principal, ni comme relève ou substitution.
     *
     * @return list<array{id: int, nom: string, joueur: ?int, interJeux: int}>
     */
    public function findVivantsSansParticipation(): array
    {
        /** @var list<array{id: int, nom: string, joueur: ?int, interJeux: int|string}> $lignes */
        $lignes = $this
            ->getEntityManager()
            ->createQuery(
                'SELECT p.id AS id, p.nom AS nom, IDENTITY(p.user) AS joueur,'
                . ' (SELECT COUNT(ij.statut) FROM '
                . InterJeuPersonnage::class
                . ' ij WHERE ij.personnage = p) AS interJeux'
                . ' FROM '
                . Personnage::class
                . ' p WHERE p.vivant = true'
                . ' AND NOT EXISTS (SELECT pa.id FROM '
                . Participant::class
                . ' pa'
                . ' WHERE pa.personnage = p OR pa.personnageReleve = p OR pa.personnageSubstitution = p)'
                . ' ORDER BY p.id ASC',
            )
            ->getArrayResult();

        return array_map(static fn (array $ligne): array => ['interJeux' => (int) $ligne['interJeux']] + $ligne, $lignes);
    }
}
