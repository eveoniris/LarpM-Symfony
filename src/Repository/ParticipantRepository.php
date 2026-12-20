<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\PersonnagesReligions;
use App\Enum\CompetenceFamilyType;
use App\Enum\LevelType;
use App\Service\OrderBy;
use App\Service\PagerService;
use Doctrine\ORM\NativeQuery;
use Doctrine\ORM\Query\ResultSetMapping;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\ORM\UnitOfWork;

/**
 * @extends BaseRepository<Participant>
 */
class ParticipantRepository extends BaseRepository
{
    /**
     * Participants d'un GN, ou d'une seule de ses sessions de groupe, avec leur personnage et leurs restaurations, en une
     * requête.
     *
     * @return list<Participant>
     */
    public function findAvecRestaurations(Gn $gn, ?GroupeGn $session = null): array
    {
        $qb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('pt', 'u', 'ec', 'p', 'phr', 'r')
            ->from(Participant::class, 'pt')
            ->leftJoin('pt.user', 'u')
            ->leftJoin('u.etatCivil', 'ec')
            ->leftJoin('pt.personnage', 'p')
            ->leftJoin('pt.participantHasRestaurations', 'phr')
            ->leftJoin('phr.restauration', 'r')
            ->andWhere('pt.gn = :gn')
            ->setParameter('gn', $gn)
            ->orderBy('ec.nom', 'ASC')
            ->addOrderBy('ec.prenom', 'ASC')
            ->addOrderBy('pt.id', 'ASC');
        if ($session instanceof GroupeGn) {
            $qb->andWhere('pt.groupeGn = :session')->setParameter('session', $session);
        }

        /** @var list<Participant> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Membres d'une session de groupe avec tout ce que l'export CSV lit (compte, état civil, personnage, classe,
     * croyances et niveaux de ferveur), en une seule requête : aucune lecture paresseuse pendant l'export.
     *
     * @return list<Participant>
     */
    public function findPourExportMembres(GroupeGn $session): array
    {
        /** @var list<Participant> */
        return $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('pt', 'u', 'ec', 'p', 'pu', 'puec', 'pup', 'pupgn', 'ppt', 'pptgn', 'c', 'pr', 'r', 'rl')
            ->from(Participant::class, 'pt')
            ->innerJoin('pt.user', 'u')
            ->leftJoin('u.etatCivil', 'ec')
            ->leftJoin('pt.personnage', 'p')
            // « sensible » se lit sur le compte du personnage (âge du joueur) : on le charge ici pour éviter une requête par membre
            ->leftJoin('p.user', 'pu')
            ->leftJoin('pu.etatCivil', 'puec')
            ->leftJoin('pu.participants', 'pup')
            ->leftJoin('pup.gn', 'pupgn')
            // Participations du personnage : la date du premier GN se calcule sans requête supplémentaire
            ->leftJoin('p.participants', 'ppt')
            ->leftJoin('ppt.gn', 'pptgn')
            ->leftJoin('p.classe', 'c')
            ->leftJoin('p.personnagesReligions', 'pr')
            ->leftJoin('pr.religion', 'r')
            ->leftJoin('pr.religionLevel', 'rl')
            ->andWhere('pt.groupeGn = :session')
            ->setParameter('session', $session)
            ->orderBy('ec.nom', 'ASC')
            ->addOrderBy('ec.prenom', 'ASC')
            ->addOrderBy('pt.id', 'ASC')
            ->addOrderBy('r.label', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, Participant>
     */
    public function findAll(): array
    {
        /** @var array<int, Participant> */
        return $this->findBy([], ['id' => 'ASC']);
    }

    /**
     * @return array<int, Participant>
     */
    public function findAllWithoutPersonnage(Gn $gn): array
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT p FROM App\Entity\Participant p
                WHERE p.personnage IS NULL and p.gn = :gnid
            DQL);
        $query->setParameter('gnid', $gn->getId());

        return $query->getResult();
    }

    /**
     * Retourne la participation qui engage déjà ce personnage sur ce GN, quel que
     * soit le rôle tenu (principal, relève ou substitution).
     *
     * Un personnage ne peut tenir qu'un seul rôle sur un GN donné, toutes
     * participations confondues : c'est le garde-fou qui empêche qu'il soit le
     * principal d'un joueur et la relève d'un autre sur le même opus.
     *
     * @param Participant|null $exclure participation en cours d'édition, à ignorer
     */
    public function findParticipationEngageantPersonnage(
        Gn $gn,
        Personnage $personnage,
        ?Participant $exclure = null,
    ): ?Participant {
        $queryBuilder = $this
            ->createQueryBuilder('p')
            ->andWhere('p.gn = :gn')
            ->andWhere('p.personnage = :personnage OR p.personnageReleve = :personnage OR p.personnageSubstitution = :personnage')
            ->setParameter('gn', $gn)
            ->setParameter('personnage', $personnage)
            ->setMaxResults(1);

        if (null !== ($exclureId = $this->identifiantPersiste($exclure))) {
            $queryBuilder->andWhere('p.id <> :exclure')->setParameter('exclure', $exclureId);
        }

        /** @var Participant|null */
        return $queryBuilder->getQuery()->getOneOrNullResult();
    }

    /**
     * Identifiants des personnages déjà engagés sur ce GN, tous rôles et toutes
     * participations confondus. Sert à filtrer les listes de choix.
     *
     * @param Participant|null $exclure participation en cours d'édition, à ignorer
     *
     * @return array<int, int>
     */
    public function findPersonnageIdsEngagesSurGn(Gn $gn, ?Participant $exclure = null): array
    {
        $queryBuilder = $this
            ->createQueryBuilder('p')
            ->select('IDENTITY(p.personnage) AS principal', 'IDENTITY(p.personnageReleve) AS releve', 'IDENTITY(p.personnageSubstitution) AS substitution')
            ->andWhere('p.gn = :gn')
            ->setParameter('gn', $gn);

        if (null !== ($exclureId = $this->identifiantPersiste($exclure))) {
            $queryBuilder->andWhere('p.id <> :exclure')->setParameter('exclure', $exclureId);
        }

        $ids = [];
        foreach ($queryBuilder->getQuery()->getScalarResult() as $row) {
            foreach ($row as $id) {
                if (null === $id) {
                    continue;
                }

                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Identifiant d'une participation, uniquement si elle est déjà persistée.
     *
     * Une participation en cours de création n'a pas encore d'identifiant : accéder
     * à getId() lèverait une erreur sur une propriété typée non initialisée.
     */
    private function identifiantPersiste(?Participant $participant): ?int
    {
        if (null === $participant) {
            return null;
        }

        if (UnitOfWork::STATE_MANAGED !== $this->entityManager->getUnitOfWork()->getEntityState($participant, UnitOfWork::STATE_NEW)) {
            return null;
        }

        return $participant->getId();
    }

    /**
     * @return array<int, Participant>
     */
    public function findAllWithoutPersonnageSecondaire(Gn $gn): array
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT p FROM App\Entity\Participant p
                WHERE p.personnageSecondaire IS NULL and p.gn = :gnid
            DQL);
        $query->setParameter('gnid', $gn->getId());

        return $query->getResult();
    }

    /**
     * @return array<int, Participant>
     */
    public function findAllByCompentenceFamilyLevel(Gn $gn, CompetenceFamilyType $cft, ?LevelType $level): array
    {
        $levelQuery = null;
        if ($level) {
            $levelQuery = ' and l.index = :lindex ';
        }

        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT p FROM App\Entity\Participant p
                INNER JOIN p.personnage pe
                 INNER JOIN pe.competences c
                 INNER JOIN c.competenceFamily cf
                 INNER JOIN c.level l
                WHERE cf.id = :cfid {$levelQuery} and p.gn = :gnid
            DQL);
        $query->setParameter('gnid', $gn->getId())->setParameter('cfid', $cft->getId());

        if ($level) {
            $query->setParameter('lindex', $level->getIndex());
        }

        return $query->getResult();
    }

    public function countAllByCompentenceFamilyLevel(Gn $gn, CompetenceFamilyType $cft, LevelType $level): int
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT COUNT(p) FROM App\Entity\Participant p
                INNER JOIN p.personnage pe
                 INNER JOIN pe.competences c
                 INNER JOIN c.competenceFamily cf
                 INNER JOIN c.level l
                WHERE cf.id = :cfid and l.index = :lindex and p.gn = :gnid
            DQL);
        $query->setParameter('gnid', $gn->getId())->setParameter('cfid', $cft->getId())->setParameter('lindex', $level->getIndex());

        return (int) $query->getSingleScalarResult();
    }

    /**
     * Nombre total de participants inscrits sur un GN.
     */
    public function countByGn(Gn $gn): int
    {
        return $this->countByGnWhere($gn);
    }

    /**
     * Nombre de participants ayant un billet (= billets vendus).
     */
    public function countWithBilletByGn(Gn $gn): int
    {
        return $this->countByGnWhere($gn, 'p.billet IS NOT NULL');
    }

    /**
     * Nombre de participants inscrits en tant que PNJ (billet dont le label contient « PNJ »).
     *
     * Reproduit App\Entity\Participant::isPnj() (stripos('PNJ') > 0) via LOCATE (1-indexé).
     */
    public function countPnjByGn(Gn $gn): int
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT COUNT(p) FROM App\Entity\Participant p
                INNER JOIN p.billet b
                WHERE p.gn = :gnid AND LOCATE('PNJ', b.label) > 1
            DQL);
        $query->setParameter('gnid', $gn->getId());

        return (int) $query->getSingleScalarResult();
    }

    /**
     * Nombre de participants sans billet.
     */
    public function countWithoutBilletByGn(Gn $gn): int
    {
        return $this->countByGnWhere($gn, 'p.billet IS NULL');
    }

    /**
     * Nombre de participants avec billet mais sans groupe.
     */
    public function countWithoutGroupByGn(Gn $gn): int
    {
        return $this->countByGnWhere($gn, 'p.billet IS NOT NULL AND p.groupeGn IS NULL');
    }

    /**
     * Nombre de participants avec billet mais sans personnage.
     */
    public function countWithoutPersoByGn(Gn $gn): int
    {
        return $this->countByGnWhere($gn, 'p.billet IS NOT NULL AND p.personnage IS NULL');
    }

    /**
     * Compte des participants d'un GN, avec une condition WHERE additionnelle optionnelle.
     */
    private function countByGnWhere(Gn $gn, string $extraWhere = '1 = 1'): int
    {
        $query = $this->getEntityManager()->createQuery(<<<DQL
                SELECT COUNT(p) FROM App\Entity\Participant p
                WHERE p.gn = :gnid AND {$extraWhere}
            DQL);
        $query->setParameter('gnid', $gn->getId());

        return (int) $query->getSingleScalarResult();
    }

    /**
     * Nombre de billets vendus (participants avec billet) pour une liste de GN.
     *
     * @param array<int, int> $gnIds
     *
     * @return array<int, int> map gnId => nombre de participants avec billet
     */
    public function countWithBilletByGnIds(array $gnIds): array
    {
        if ([] === $gnIds) {
            return [];
        }

        $rows = $this
            ->getEntityManager()
            ->createQuery(<<<DQL
                    SELECT IDENTITY(p.gn) AS gnId, COUNT(p) AS cnt FROM App\Entity\Participant p
                    WHERE p.gn IN (:ids) AND p.billet IS NOT NULL
                    GROUP BY p.gn
                DQL)
            ->setParameter('ids', $gnIds)
            ->getResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['gnId']] = (int) $row['cnt'];
        }

        return $map;
    }

    /**
     * Trouve le nombre d'utilisateurs correspondant aux critères de recherche.
     *
     * @param array<string, mixed> $criteria
     */
    public function findCount(array $criteria = []): int
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select($qb->expr()->count('p'));
        $qb->from(Participant::class, 'p');
        $qb->join('p.gn', 'gn');

        foreach ($criteria as $criter) {
            $qb->andWhere('?1');
            $qb->setParameter(1, $criter);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function gn(QueryBuilder $query, Gn $gn): QueryBuilder
    {
        $query->andWhere($this->alias . '.gn = :gnId');

        return $query->setParameter('gnId', $gn->getId());
    }

    public function withoutEtatCivil(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->join($this->alias . '.user', 'u')
            ->leftJoin('u.etatCivil', 'ec')
            ->andWhere('ec.id IS NULL OR ec.nom IS NULL OR ec.nom = :wecEmpty OR ec.prenom IS NULL OR ec.prenom = :wecEmpty')
            ->setParameter('wecEmpty', '');
    }

    public function getEmailsAll(Gn $gn): NativeQuery
    {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('prenom', 'prenom', 'string');
        $rsm->addScalarResult('nom', 'nom', 'string');
        $rsm->addScalarResult('email', 'email', 'string');
        $rsm->addScalarResult('groupe_nom', 'groupe_nom', 'string');

        return $this->entityManager->createNativeQuery(<<<SQL
            SELECT ec.prenom, ec.nom, u.email, g.nom AS groupe_nom
            FROM participant p
            JOIN `user` u ON u.id = p.user_id
            LEFT JOIN etat_civil ec ON ec.id = u.etat_civil_id
            LEFT JOIN groupe_gn gg ON gg.id = p.groupe_gn_id
            LEFT JOIN groupe g ON g.id = gg.groupe_id
            WHERE p.gn_id = :gnId
            ORDER BY ec.nom, ec.prenom
            SQL, $rsm)->setParameter('gnId', $gn->getId());
    }

    public function getEmailsValides(Gn $gn): NativeQuery
    {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('prenom', 'prenom', 'string');
        $rsm->addScalarResult('nom', 'nom', 'string');
        $rsm->addScalarResult('email', 'email', 'string');
        $rsm->addScalarResult('groupe_nom', 'groupe_nom', 'string');

        return $this->entityManager->createNativeQuery(<<<SQL
            SELECT ec.prenom, ec.nom, u.email, g.nom AS groupe_nom
            FROM participant p
            JOIN `user` u ON u.id = p.user_id
            LEFT JOIN etat_civil ec ON ec.id = u.etat_civil_id
            JOIN groupe_gn gg ON gg.id = p.groupe_gn_id
            JOIN groupe g ON g.id = gg.groupe_id
            WHERE p.gn_id = :gnId
              AND p.billet_id IS NOT NULL
              AND p.personnage_id IS NOT NULL
            ORDER BY ec.nom, ec.prenom
            SQL, $rsm)->setParameter('gnId', $gn->getId());
    }

    /**
     * Tous les participants d'un jeu pour l'export CSV, une ligne par participant, dans l'ordre des colonnes
     * de la page /gn/{gn}/participants (participant, email, billet, restauration, personnage, groupe).
     *
     * @return list<list<int|string>>
     */
    public function getParticipantsGn(Gn $gn): array
    {
        // Même repli que la page : sans état civil, on affiche le nom d'utilisateur.
        /* @noinspection SqlNoDataSourceInspection */
        $lignes = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllNumeric(
                <<<SQL
                    SELECT pt.id,
                           COALESCE(NULLIF(TRIM(CONCAT_WS(' ', ec.nom, ec.prenom)), ''), u.username, '') AS participant,
                           COALESCE(u.email, '') AS email,
                           COALESCE(u.discord_pseudo, '') AS discord,
                           COALESCE(b.label, '') AS billet,
                           COALESCE((SELECT GROUP_CONCAT(r.label ORDER BY r.label SEPARATOR ', ')
                              FROM participant_has_restauration pr
                              INNER JOIN restauration r ON r.id = pr.restauration_id
                             WHERE pr.participant_id = pt.id), '') AS restauration,
                           COALESCE(p.id, '') AS personnage_id,
                           COALESCE(p.nom, '') AS personnage,
                           COALESCE(g.numero, '') AS groupe_numero,
                           COALESCE(g.nom, '') AS groupe
                    FROM participant pt
                             LEFT JOIN `user` u ON u.id = pt.user_id
                             LEFT JOIN etat_civil ec ON ec.id = u.etat_civil_id
                             LEFT JOIN billet b ON b.id = pt.billet_id
                             LEFT JOIN personnage p ON p.id = pt.personnage_id
                             LEFT JOIN groupe_gn ggn ON ggn.id = pt.groupe_gn_id
                             LEFT JOIN groupe g ON g.id = ggn.groupe_id
                    WHERE pt.gn_id = :gnId
                    ORDER BY ec.nom, ec.prenom, u.username, pt.id
                    SQL,
                ['gnId' => $gn->getId()],
            );

        /** @var list<list<int|string>> $lignes */
        return $lignes;
    }

    /** @return Paginator<Participant> */
    public function searchPaginatedByGn(PagerService $pageRequest, int $gnid): Paginator
    {
        $query = $this->searchByGn($gnid, $pageRequest->getSearchValue(), $pageRequest->getSearchType(), $pageRequest->getOrderBy(), $this->getAlias())->getQuery();

        /** @var Paginator<Participant> $paginator */
        $paginator = $this->findPaginatedQuery($query, $pageRequest->getLimit(), $pageRequest->getPage());

        return $paginator;
    }

    /** @param string|array<int|string, string|array<string, mixed>|null>|null $attributes */
    public function searchByGn(
        int $gnid,
        mixed $search = null,
        string|array|null $attributes = self::SEARCH_NOONE,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
        ?QueryBuilder $query = null,
    ): QueryBuilder {
        $alias ??= static::getEntityAlias();
        $query ??= $this->createQueryBuilder($alias);

        $query->andWhere($alias . '.personnage is not null');
        $query->andWhere($alias . '.gn = :value');
        $query->setParameter('value', $gnid);

        $query->join($alias . '.groupeGn', 'groupeGn');
        $query->join('groupeGn.groupe', 'groupe');
        $query->join($alias . '.personnage', 'personnage');
        $query->join($alias . '.user', 'user');
        $query->join($alias . '.billet', 'billet');
        $query->join('user.etatCivil', 'etatCivil');
        $query->join('personnage.classe', 'classe');

        // $query->leftJoin($alias.'.player', 'player');
        // $query->join($alias.'.user', 'user');

        switch ($attributes) {
            case 'religion.label':
                $religion = $search;
                $sub = new QueryBuilder($this->getEntityManager());
                $sub->select('pr');
                $sub->from(PersonnagesReligions::class, 'pr');
                $sub->join('pr.religion', 'religion');
                $sub->andWhere('pr.personnage = ' . $alias . '.personnage');
                $sub->andWhere('religion.label like :religion');

                $query->andWhere($query->expr()->exists($sub->getDQL()));
                $query->setParameter('religion', '%' . $religion . '%');
                $search = '';
                break;

            case 'competence.description':
                $competence = $search;
                $sub = new QueryBuilder($this->getEntityManager());
                $sub->select('pe');
                $sub->from(Personnage::class, 'pe');
                $sub->join('pe.competences', 'competence');
                $sub->join('competence.competenceFamily', 'competenceFamily');
                $sub->andWhere('pe.id = ' . $alias . '.personnage');
                $sub->andWhere('competenceFamily.label like :competence');

                $query->andWhere($query->expr()->exists($sub->getDQL()));
                $query->setParameter('competence', '%' . $competence . '%');
                $search = '';
                break;

            case 'langue.label':
                $langue = $search;
                $sub = new QueryBuilder($this->getEntityManager());
                $sub->select('pl');
                $sub->from(PersonnageLangues::class, 'pl');
                $sub->join('pl.langue', 'langue');
                $sub->andWhere('pl.personnage = ' . $alias . '.personnage');
                $sub->andWhere('langue.label like :langue');

                $query->andWhere($query->expr()->exists($sub->getDQL()));
                $query->setParameter('langue', '%' . $langue . '%');
                $search = '';
                break;

            case 'territoire.nom':
                $territoire = $search;
                $query->join('personnage.territoire', 'territoire');
                $query->andWhere('territoire.nom like :territoire');
                $query->setParameter('territoire', '%' . $territoire . '%');
                $search = '';
                break;

            case 'participant.renommee':
                $renommee = $search;
                $query->andWhere('personnage.renomme >= :renommee');
                $query->setParameter('renommee', (int) $renommee);
                $search = '';
                break;
        }

        $attributes = $this->avecEmailDeContact($attributes, $alias);

        return parent::search($search, $attributes, $orderBy, $alias, $query);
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
        $query->join($alias . '.gn', 'gn');
        // LEFT JOIN : un joueur qui n'a pas encore rempli ses informations
        // administratives doit rester visible dans la liste, c'est justement lui
        // que l'organisation doit relancer.
        $query->leftJoin('user.etatCivil', 'etatCivil');
        $query->leftJoin($alias . '.billet', 'billet');
        // Next may be a LEFT join because it's can be null
        // $query->join($alias.'.territoire', 'territoire');

        $attributes = $this->avecEmailDeContact($attributes, $alias);

        return parent::search($search, $attributes, $orderBy, $alias, $query);
    }

    /**
     * Une recherche par e-mail porte aussi sur l'e-mail de contact du compte.
     *
     * @param string|array<int|string, string|array<string, mixed>|null>|null $attributes
     *
     * @return string|array<int|string, string|array<string, mixed>|null>|null
     */
    private function avecEmailDeContact(string|array|null $attributes, string $alias): string|array|null
    {
        if (\is_string($attributes) && 'user.email as email' === $this->resolveSearchAttribute($attributes, $alias)) {
            return ['user.email as email', 'user.email_contact as email_contact'];
        }

        return $attributes;
    }

    /**
     * @return array<int|string, string|array<string, mixed>|null>
     */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::searchAttributes($alias, $withAlias),
            'user.username as username',
            'etatCivil.nom as lastname',
            'etatCivil.prenom as firstname',
            'user.email as email',
            'user.email_contact as email_contact',
            'billet.label as billet',
            "CONCAT(etatCivil.nom, ' ', etatCivil.prenom) AS HIDDEN nomPrenom",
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
            'user.username' => [
                OrderBy::ASC => ['user.username' => OrderBy::ASC],
                OrderBy::DESC => ['user.username' => OrderBy::DESC],
            ],
            'user.email' => [
                OrderBy::ASC => ['user.email' => OrderBy::ASC],
                OrderBy::DESC => ['user.email' => OrderBy::DESC],
            ],
            'etatCivil.nom' => [
                OrderBy::ASC => ['etatCivil.nom' => OrderBy::ASC],
                OrderBy::DESC => ['etatCivil.nom' => OrderBy::DESC],
            ],
            'etatCivil.prenom' => [
                OrderBy::ASC => ['etatCivil.prenom' => OrderBy::ASC],
                OrderBy::DESC => ['etatCivil.prenom' => OrderBy::DESC],
            ],
            'nomPrenom' => [
                OrderBy::ASC => ['nomPrenom' => OrderBy::ASC],
                OrderBy::DESC => ['nomPrenom' => OrderBy::DESC],
            ],
            'billet.label' => [
                OrderBy::ASC => ['billet.label' => OrderBy::ASC],
                OrderBy::DESC => ['billet.label' => OrderBy::DESC],
            ],
        ];
    }

    public function translateAttribute(string $attribute): string
    {
        $attribute = match ($this->getAttributeAsName($attribute)) {
            'user_id', 'username' => 'username',
            'email' => 'email',
            'email_contact' => 'email_contact',
            'billet_id', 'billet' => 'billet',
            default => $attribute,
        };

        return parent::translateAttribute($attribute);
    }

    /**
     * @return array<int|string, string>
     */
    public function translateAttributes(): array
    {
        return [
            ...parent::translateAttributes(),
            'username' => $this->translator->trans('Utilisateur', domain: 'repository'),
            'lastname' => $this->translator->trans('Nom', domain: 'repository'),
            'firstname' => $this->translator->trans('Prénom', domain: 'repository'),
            'email' => $this->translator->trans('Email', domain: 'repository'),
            'email_contact' => $this->translator->trans('Email de contact', domain: 'repository'),
            'billet' => $this->translator->trans('Billet', domain: 'repository'),
            'nomPrenom',
            'HIDDEN nomPrenom' => $this->translator->trans('Participant', domain: 'repository'),
        ];
    }
}
