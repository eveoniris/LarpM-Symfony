<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Genre;
use App\Entity\Lignee;
use App\Entity\Personnage;
use App\Entity\PersonnageLignee;
use App\Enum\FiliationVisibilite;
use App\Service\DescendanceService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** La place du parent (1 ou 2) suit son genre. */
#[Group('unit')]
class DescendanceServiceTest extends TestCase
{
    public function testLeGenreChoisitLaPlace(): void
    {
        $heritier = new Personnage();

        $lien = $this->service([])->rattacher($this->parent(2), $heritier, null, FiliationVisibilite::SECRET);

        self::assertNull($lien->getParent1());
        self::assertNotNull($lien->getParent2());
        self::assertSame(FiliationVisibilite::SECRET, $lien->visibiliteDuParent(2));
    }

    public function testGenreAmbiguPrendLaPlaceLibre(): void
    {
        $heritier = new Personnage();
        $existant = (new PersonnageLignee())
            ->setPersonnage($heritier)
            ->setParent1($this->parent(1));

        $lien = $this->service([$existant])->rattacher($this->parent(3), $heritier, null, FiliationVisibilite::PUBLIC);

        self::assertSame($existant, $lien);
        self::assertNotNull($lien->getParent2());
    }

    public function testPlaceDejaOccupeeRefusee(): void
    {
        $heritier = new Personnage();
        $existant = (new PersonnageLignee())
            ->setPersonnage($heritier)
            ->setParent1($this->parent(1));

        $this->expectException(\DomainException::class);
        $this->service([$existant])->rattacher($this->parent(1), $heritier, null, FiliationVisibilite::PUBLIC);
    }

    public function testDeuxPlacesOccupeesRefusees(): void
    {
        $heritier = new Personnage();
        $existant = (new PersonnageLignee())
            ->setPersonnage($heritier)
            ->setParent1($this->parent(1))
            ->setParent2($this->parent(2));

        $this->expectException(\DomainException::class);
        $this->service([$existant])->rattacher($this->parent(3), $heritier, null, FiliationVisibilite::PUBLIC);
    }

    public function testAutreLigneeRefusee(): void
    {
        $heritier = new Personnage();
        $existant = (new PersonnageLignee())
            ->setPersonnage($heritier)
            ->setParent1($this->parent(1))
            ->setLignee(new Lignee());

        $this->expectException(\DomainException::class);
        $this->service([$existant])->rattacher($this->parent(2), $heritier, new Lignee(), FiliationVisibilite::PUBLIC);
    }

    private function parent(int $genreId): Personnage
    {
        $genre = new Genre();
        (new \ReflectionProperty($genre, 'id'))->setValue($genre, $genreId);
        $personnage = new Personnage();
        $personnage->setGenre($genre);

        return $personnage;
    }

    /** @param list<PersonnageLignee> $filiation lignes de l'héritier */
    private function service(array $filiation): DescendanceService
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository
            ->method('findBy')
            ->willReturnCallback(static fn (array $criteres): array => array_values(array_filter(
                $filiation,
                static fn (PersonnageLignee $lien): bool => $lien->getPersonnage() === $criteres['personnage'],
            )));
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return new DescendanceService($entityManager);
    }
}
