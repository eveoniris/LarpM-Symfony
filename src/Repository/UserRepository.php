<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Gn;
use App\Entity\User;
use App\Service\OrderBy;
use Doctrine\ORM\NativeQuery;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\Query\ResultSetMapping;
use Doctrine\ORM\QueryBuilder;
use SensitiveParameter;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method User[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, $limit = null, $offset = null)
 *
 * @extends BaseRepository<User>
 */
class UserRepository extends BaseRepository implements PasswordUpgraderInterface
{
    /** @return list<User> */
    public function findAvecAutorisationInterJeu(): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.autorisationInterJeuAt IS NOT NULL')
            ->orderBy('u.autorisationInterJeuAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function emailExists(User $user): bool
    {
        return $this->propertyExists($user, 'email');
    }

    protected function propertyExists(User $user, string $property): bool
    {
        $qb = $this->createQueryBuilder('u');
        $result = $qb
            ->where($qb->expr()->eq('u.' . $property, ':' . $property))
            ->andWhere($qb->expr()->notIn('u.id', ':id'))
            ->setParameter($property, $user->{'get' . ucfirst($property)}())
            ->setParameter('id', $user->getId())
            ->getQuery();

        return !empty($result->getScalarResult());
    }

    /** @return array<int, User> */
    public function findAll(): array
    {
        /** @var array<int, User> */
        return $this->findBy([], ['username' => 'ASC']);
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

        $existingAliases = array_map(static fn ($join) => $join->getAlias(), array_merge(...array_values($query->getDQLPart('join') ?: [[]])));
        if (!in_array('etatCivil', $existingAliases, true)) {
            $query->leftJoin($alias . '.etatCivil', 'etatCivil');
        }

        // Une recherche par e-mail porte aussi sur l'e-mail de contact (souvent celui que la personne communique).
        if (\is_string($attributes) && $alias . '.email' === $this->resolveSearchAttribute($attributes, $alias)) {
            $attributes = [$alias . '.email', $alias . '.email_contact'];
        }

        return parent::search($search, $attributes, $orderBy, $alias, $query);
    }

    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.email',
            $alias . '.email_contact',
            $alias . '.roles',
            $alias . '.username',
            'etatCivil.nom as nom',
            'etatCivil.prenom as prenom',
            "CONCAT(etatCivil.nom, ' ', etatCivil.prenom) AS HIDDEN nomPrenom",
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::sortAttributes($alias),
            $alias . '.username' => [
                OrderBy::ASC => [$alias . '.username' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.username' => OrderBy::DESC],
            ],
            $alias . '.email' => [
                OrderBy::ASC => [$alias . '.email' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.email' => OrderBy::DESC],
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
        ];
    }

    /** @return array<string, string> */
    public function translateAttributes(): array
    {
        return [
            'email' => $this->translator->trans('Email', domain: 'repository'),
            'email_contact' => $this->translator->trans('Email de contact', domain: 'repository'),
            'roles' => $this->translator->trans('Roles', domain: 'repository'),
            'username' => $this->translator->trans('Pseudo', domain: 'repository'),
            'etatCivil.nom',
            'nom' => $this->translator->trans('Nom', domain: 'repository'),
            'etatCivil.prenom',
            'prenom' => $this->translator->trans('Prenom', domain: 'repository'),
            'nomPrenom',
            'HIDDEN nomPrenom' => $this->translator->trans('Nom prénom', domain: 'repository'),
        ];
    }

    /**
     * @throws NonUniqueResultException
     */
    public function findOneByConfirmationToken(#[SensitiveParameter] string $token): ?User
    {
        return $this->createQueryBuilder('u')->andWhere('u.confirmationToken = :val')->setParameter('val', $token)->getQuery()->getOneOrNullResult();
    }

    /**
     * @return list<User>
     */
    public function findParticipantsForGnButIncompleteEtatCivil(Gn $gn): array
    {
        $qb = $this->createQueryBuilder('u');
        $qb
            ->select('u')
            ->innerJoin('u.participants', 'p')
            ->leftJoin('u.etatCivil', 'ec')
            ->where('p.gn = :gn')
            ->andWhere($qb->expr()->orX('ec IS NULL', $qb->expr()->isNull('ec.nom'), $qb->expr()->eq('ec.nom', "''"), $qb->expr()->isNull('ec.prenom'), $qb->expr()->eq('ec.prenom', "''")))
            ->setParameter('gn', $gn)
            ->distinct();

        return $qb->getQuery()->getResult();
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(
        PasswordAuthenticatedUserInterface $user,
        #[SensitiveParameter]
        string $newHashedPassword,
    ): void {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function usernameExists(User $user): bool
    {
        return $this->propertyExists($user, 'username');
    }

    public function getEmailsByUserRole(Gn $gn, string $role): NativeQuery
    {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('prenom', 'prenom', 'string');
        $rsm->addScalarResult('nom', 'nom', 'string');
        $rsm->addScalarResult('email', 'email', 'string');

        return $this
            ->getEntityManager()
            ->createNativeQuery(<<<SQL
                SELECT DISTINCT ec.prenom, ec.nom, u.email
                FROM participant p
                JOIN `user` u ON u.id = p.user_id
                LEFT JOIN etat_civil ec ON ec.id = u.etat_civil_id
                WHERE p.gn_id = :gnId
                  AND JSON_CONTAINS(u.roles, :role)
                ORDER BY ec.nom, ec.prenom
                SQL, $rsm)
            ->setParameter('gnId', $gn->getId())
            ->setParameter('role', '"' . $role . '"');
    }

    public function getEmailsByRole(string $role): NativeQuery
    {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('prenom', 'prenom', 'string');
        $rsm->addScalarResult('nom', 'nom', 'string');
        $rsm->addScalarResult('email', 'email', 'string');

        return $this
            ->getEntityManager()
            ->createNativeQuery(<<<SQL
                SELECT ec.prenom, ec.nom, u.email
                FROM `user` u
                LEFT JOIN etat_civil ec ON ec.id = u.etat_civil_id
                WHERE JSON_CONTAINS(u.roles, :role)
                ORDER BY ec.nom, ec.prenom
                SQL, $rsm)
            ->setParameter('role', '"' . $role . '"');
    }

    /**
     * Comptes super admin (le rôle est stocké en JSON : la hiérarchie des rôles n'est pas appliquée en base).
     *
     * @return list<User>
     */
    public function findSuperAdmins(): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.roles LIKE :superAdmin')
            ->setParameter('superAdmin', '%"ROLE_SUPER_ADMIN"%')
            ->getQuery()
            ->getResult();
    }

    /**
     * Comptes admin ou super admin (le rôle est stocké en JSON : la hiérarchie des rôles n'est pas appliquée en base).
     *
     * @return list<User>
     */
    public function findAdmins(): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.roles LIKE :admin OR u.roles LIKE :superAdmin')
            ->setParameter('admin', '%"ROLE_ADMIN"%')
            ->setParameter('superAdmin', '%"ROLE_SUPER_ADMIN"%')
            ->getQuery()
            ->getResult();
    }

    /**
     * Comptes scénaristes qui suivent ce joueur : celui de ses personnages et celui des groupes où il a été inscrit.
     *
     * @return list<int>
     */
    public function idsScenaristesDe(User $joueur): array
    {
        $requetes = [
            'SELECT DISTINCT IDENTITY(p.scenariste) FROM App\Entity\Personnage p
                WHERE p.user = :joueur AND p.scenariste IS NOT NULL',
            'SELECT DISTINCT IDENTITY(g.userRelatedByScenaristeId) FROM App\Entity\Participant pa
                JOIN pa.groupeGn gg JOIN gg.groupe g
                WHERE pa.user = :joueur AND g.userRelatedByScenaristeId IS NOT NULL',
        ];

        $ids = [];
        foreach ($requetes as $dql) {
            $lignes = $this
                ->getEntityManager()
                ->createQuery($dql)
                ->setParameter('joueur', $joueur)
                ->getSingleColumnResult();
            $ids = [...$ids, ...array_map(intval(...), $lignes)];
        }

        return array_values(array_unique($ids));
    }
}
