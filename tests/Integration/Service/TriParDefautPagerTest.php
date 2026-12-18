<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Age;
use App\Entity\Connaissance;
use App\Entity\Technologie;
use App\Repository\BaseRepository;
use App\Service\OrderBy;
use App\Service\PagerService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Group('integration')]
final class TriParDefautPagerTest extends KernelTestCase
{
    /** @param array<string, string> $query */
    private function dql(array $query): string
    {
        self::bootKernel();
        $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $repository = $em->getRepository(Technologie::class);
        static::assertInstanceOf(BaseRepository::class, $repository);

        $pile = new RequestStack();
        $pile->push(Request::create('/technologie', 'GET', $query));
        $pager = new PagerService($pile, new OrderBy($pile), $container->get(FormFactoryInterface::class), $em, $container->get(UrlGeneratorInterface::class));
        $pager->setDefaultOrdersBy([$repository::getEntityAlias() . '.label' => OrderBy::ASC]);

        return $repository->search(null, null, $pager->getOrderBy(), $repository->getAlias())->getDQL();
    }

    public function testTriParSecretEstDeclareEtUtilise(): void
    {
        static::assertStringContainsString('ORDER BY technologie.secret ASC', $this->dql(['order_by' => 'secret']));
    }

    public function testTriNonExploitableRetombeSurLeTriParDefaut(): void
    {
        $dql = $this->dql(['order_by' => 'bidule']);
        static::assertStringContainsString('ORDER BY technologie.label ASC', $dql);
        static::assertStringNotContainsString('bidule', $dql);
    }

    public function testTriForgeNApparaitPasDansLeDqlMemeAvecUnDefaut(): void
    {
        $dql = $this->dql(['order_by' => 'id, (SELECT 1)']);
        static::assertStringNotContainsString('SELECT 1', $dql);
        static::assertStringEndsWith('ORDER BY technologie.id ASC', $dql);
    }

    /** @return iterable<string, array{class-string<object>, string}> */
    public static function listesSansDefaut(): iterable
    {
        yield 'Connaissance' => [Connaissance::class, 'ORDER BY connaissance.label ASC'];
        yield 'Age' => [Age::class, 'ORDER BY age.minimumValue ASC'];
    }

    /** @param class-string<object> $entite */
    #[DataProvider('listesSansDefaut')]
    public function testListeSansDefautNEstPasTrieeParId(string $entite, string $attendu): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $repository = $container->get(EntityManagerInterface::class)->getRepository($entite);
        static::assertInstanceOf(BaseRepository::class, $repository);
        $pile = new RequestStack();
        $pile->push(Request::create('/', 'GET'));

        $dql = $repository->search(null, null, new OrderBy($pile), $repository->getAlias())->getDQL();

        static::assertStringContainsString($attendu, $dql);
        static::assertStringEndsWith('.id ASC', $dql, 'id reste en dernier comme départage');
    }
}
