<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Espece;
use App\Entity\Item;
use App\Entity\LogAction;
use App\Entity\Participant;
use App\Entity\Restriction;
use App\Repository\BaseRepository;
use App\Service\OrderBy;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Socle des listes paginées : le type de recherche (t) et le tri (order_by) ne sont acceptés que s'ils correspondent
 * exactement à une entrée déclarée par le repository, et la requête n'utilise jamais la chaîne reçue.
 */
#[Group('integration')]
final class ListeParametresWhitelistTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @param class-string $entite
     *
     * @return BaseRepository<object>
     */
    private function repository(string $entite): BaseRepository
    {
        $repository = $this->em->getRepository($entite);
        static::assertInstanceOf(BaseRepository::class, $repository);

        return $repository;
    }

    /** @param array<string, string> $parametres */
    private function orderBy(array $parametres): OrderBy
    {
        $pile = new RequestStack();
        $pile->push(Request::create('/', 'GET', $parametres));

        return new OrderBy($pile);
    }

    public function testUnTypeDeRechercheForgeEstIgnore(): void
    {
        $repository = $this->repository(Restriction::class);
        $charge = '(restriction.label) OR (restriction.id=1) OR restriction.label';

        $qb = $repository->search('kiwi', $charge, $this->orderBy([]));
        $dql = $qb->getDQL();

        static::assertStringNotContainsString('restriction.id=1', $dql);
        static::assertStringNotContainsString('OR (', $dql);
        static::assertStringNotContainsString('LIKE', $dql);
        $qb->getQuery()->getResult();
    }

    public function testUneRechercheParTypeDeclareFonctionne(): void
    {
        $repository = $this->repository(Restriction::class);

        foreach (['restriction.label', 'label', 'RESTRICTION.LABEL'] as $type) {
            $dql = $repository->search('kiwi', $type, $this->orderBy([]))->getDQL();
            static::assertStringContainsString('WHERE restriction.label LIKE :value', $dql, $type);
        }

        $dql = $repository->search('kiwi', BaseRepository::SEARCH_ALL, $this->orderBy([]))->getDQL();
        static::assertStringContainsString('restriction.label LIKE :value OR restriction.categorie LIKE :value', $dql);
    }

    public function testLesTypesAliasesEtCalculesRestentAcceptes(): void
    {
        $item = $this->repository(Item::class);
        // Valeur envoyée par le formulaire : l'expression sans « AS alias »
        $dql = $item->search('a1', 'CONCAT(quality.numero, item.identification)', $this->orderBy([]))->getDQL();
        static::assertStringContainsString('CONCAT(quality.numero, item.identification) LIKE :value', $dql);
        $dql = $item->search('a1', 'quality', $this->orderBy([]))->getDQL();
        static::assertStringContainsString('quality.numero LIKE :value', $dql);

        $participant = $this->repository(Participant::class);
        $dql = $participant->search('x', 'user.username', $this->orderBy([]))->getDQL();
        static::assertStringContainsString('user.username LIKE :value', $dql);
        $participant->search('x', 'user.username', $this->orderBy([]))->getQuery()->getResult();
    }

    public function testUnTriForgeEstIgnore(): void
    {
        $repository = $this->repository(Restriction::class);
        $orderBy = $this->orderBy(['order_by' => 'restriction.id) DESC OR (1=1).label']);

        $qb = $repository->search(null, BaseRepository::SEARCH_NOONE, $orderBy);
        $dql = $qb->getDQL();

        static::assertStringNotContainsString('1=1', $dql);
        static::assertStringNotContainsString('ORDER BY', $dql);
        $qb->getQuery()->getResult();
        static::assertNull($repository->resolveSortKey('restriction.id) DESC OR (1=1).label'));
    }

    public function testUnTriDeclareUtiliseLExpressionDeclaree(): void
    {
        $restriction = $this->repository(Restriction::class);
        $dql = $restriction->search(null, BaseRepository::SEARCH_NOONE, $this->orderBy(['order_by' => 'label']))->getDQL();
        static::assertStringEndsWith('ORDER BY restriction.label ASC', $dql);
        $dql = $restriction->search(null, BaseRepository::SEARCH_NOONE, $this->orderBy(['order_by' => '-label,id']))->getDQL();
        static::assertStringEndsWith('ORDER BY restriction.label DESC, restriction.id ASC', $dql);

        // Clés déclarées avec ou sans alias de l'entité
        $espece = $this->repository(Espece::class);
        foreach (['nom' => 'espece.nom', 'espece.nom' => 'espece.nom', 'type' => 'espece.type', 'espece.type' => 'espece.type'] as $demande => $attendu) {
            $qb = $espece->search(null, BaseRepository::SEARCH_NOONE, $this->orderBy(['order_by' => $demande]));
            static::assertStringEndsWith('ORDER BY ' . $attendu . ' ASC', $qb->getDQL(), $demande);
            $qb->getQuery()->getResult();
        }

        // Expression déclarée sous une autre clé
        $log = $this->repository(LogAction::class);
        static::assertSame('username', $log->resolveSortKey('user.username'));
        static::assertSame('username', $log->resolveSortKey('username'));
    }

    public function testUnTriSurChampCalculeAjouteSaSelection(): void
    {
        $item = $this->repository(Item::class);
        $qb = $item->search(null, BaseRepository::SEARCH_NOONE, $this->orderBy(['order_by' => '-qualident']));
        $dql = $qb->getDQL();

        static::assertStringContainsString('CONCAT(quality.numero, item.identification) AS HIDDEN qualident', $dql);
        static::assertStringEndsWith('ORDER BY qualident DESC', $dql);
        $qb->getQuery()->getResult();
    }
}
