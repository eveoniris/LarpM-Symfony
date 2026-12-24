<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Tests\Support\NonNull;
use App\Entity\Restriction;
use App\Entity\User;
use App\Repository\RestrictionRepository;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Ordre d'affichage des restrictions alimentaires : sections selon leur ordre, ordre alphabétique dans chacune.
 */
#[Group('integration')]
class RestrictionRepositoryTest extends KernelTestCase
{
    use NonNull;

    private const array ATTENDU = ['Aucune restriction', 'Arachide', 'Œufs', 'Soja', 'Ananas', 'Épices', 'Kiwi', 'Sans section', 'Autre'];

    private EntityManagerInterface $em;
    private RestrictionRepository $repository;
    private User $utilisateur;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->em->getRepository(Restriction::class);
        $this->em->getConnection()->executeStatement('DELETE FROM user_has_restriction');
        $this->em->getConnection()->executeStatement('DELETE FROM restriction');

        $this->utilisateur = UserFactory::createOne();
        $valeurs = [
            ['Autre',              Restriction::CODE_AUTRE,  'Spécial',   5],
            ['Soja',               null,                     'Allergène', 10],
            ['Œufs',               null,                     'Allergène', 900],
            ['Arachide',           null,                     'Allergène', 30],
            ['Kiwi',               null,                     'Aliment',   40],
            ['Épices',             null,                     'Aliment',   60],
            ['Ananas',             null,                     'Aliment',   50],
            ['Sans section',       null,                     null,        0],
            ['Aucune restriction', Restriction::CODE_AUCUNE, 'Spécial',   20],
        ];
        foreach ($valeurs as [$label, $code, $categorie, $ordre]) {
            $restriction = (new Restriction())
                ->setLabel($label)
                ->setCode($code)
                ->setCategorie($categorie)
                ->setOrdre($ordre);
            $restriction->setAuteur($this->utilisateur);
            $this->em->persist($restriction);
            $this->utilisateur->addRestriction($restriction);
        }
        $this->em->flush();
    }

    public function testLesValeursProposeesSontTrieesParOrdreAlphabetiqueDansChaqueSection(): void
    {
        $restrictions = $this->repository->createProposeesQueryBuilder([$this->utilisateur->getRestrictions()->first()])->getQuery()->getResult();

        static::assertSame(self::ATTENDU, array_map(static fn (Restriction $r): string => $r->getLabel(), $restrictions));
    }

    public function testLaListeDeGestionSuitLeMemeOrdreAvecLeNombreDUtilisateurs(): void
    {
        $lignes = $this->repository->findAllAvecNombre();

        static::assertSame(self::ATTENDU, array_map(static fn (array $ligne): string => $ligne[0]->getLabel(), $lignes));
        static::assertSame(1, (int) $lignes[0]['nombre']);
    }

    public function testLesRestrictionsDUnUtilisateurSontTrieesParOrdreAlphabetique(): void
    {
        $id = $this->utilisateur->getId();
        $this->em->clear();
        $labels = self::nonNull(
            $this->em
                ->find(User::class, $id),
        )
            ->getRestrictions()
            ->map(static fn (Restriction $r): string => $r->getLabel())
            ->getValues();

        static::assertSame(['Ananas', 'Arachide', 'Aucune restriction', 'Autre', 'Épices', 'Kiwi', 'Œufs', 'Sans section', 'Soja'], $labels);
    }
}
