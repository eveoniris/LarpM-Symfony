<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Bonus;
use App\Entity\Groupe;
use App\Entity\GroupeBonus;
use App\Entity\Item;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Entity\Quality;
use App\Enum\BonusType;
use App\Enum\Status;
use App\Service\GroupeService;
use App\Service\PersonnageRessourceService;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\PersonnageFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Objets générés à la volée par un bonus : ils ne sont pas en base.
 */
#[Group('integration')]
class BonusObjetGenereTest extends KernelTestCase
{
    private const int OBJET_INEXISTANT = 999_999;

    /** @return iterable<string, array{string}> */
    public static function qualites(): iterable
    {
        yield 'sans qualité' => ['absente'];
        yield 'qualité inconnue' => ['inconnue'];
        yield 'qualité connue' => ['connue'];
    }

    #[DataProvider('qualites')]
    public function testObjetGenereParUnBonusDeGroupe(string $cas): void
    {
        $qualite = $this->qualite();
        $groupeId = (int) GroupeFactory::createOne()->getId();
        $bonusId = $this->bonusObjet($cas, $qualite);
        $em = $this->em();
        $em->persist(
            (new GroupeBonus())
                ->setGroupe($em->find(Groupe::class, $groupeId))
                ->setBonus($em->find(Bonus::class, $bonusId))
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime()),
        );
        $em->flush();
        $em->clear();

        $objets = static::getContainer()->get(GroupeService::class)->getAllItems($this->trouver(Groupe::class, $groupeId));

        $this->verifier($objets->first(), $cas);
    }

    #[DataProvider('qualites')]
    public function testObjetGenereParUnBonusDePersonnage(string $cas): void
    {
        $qualite = $this->qualite();
        $personnageId = (int) PersonnageFactory::createOne()->getId();
        $bonusId = $this->bonusObjet($cas, $qualite);
        $em = $this->em();
        $em->persist(
            (new PersonnageBonus())
                ->setPersonnage($em->find(Personnage::class, $personnageId))
                ->setBonus($em->find(Bonus::class, $bonusId))
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime()),
        );
        $em->flush();
        $em->clear();

        $objets = static::getContainer()
            ->get(PersonnageRessourceService::class)
            ->getAllItems($this->trouver(Personnage::class, $personnageId));

        $this->verifier($objets->first(), $cas);
    }

    private function verifier(mixed $objet, string $cas): void
    {
        static::assertInstanceOf(Item::class, $objet);
        static::assertNull($objet->getId());
        static::assertSame(42, $objet->getNumero());
        static::assertSame('0', $objet->getIdentification());

        if ('connue' === $cas) {
            static::assertSame('Qualité de test', $objet->getQuality()->getLabel());
        }
    }

    private function qualite(): int
    {
        $qualite = (new Quality())
            ->setLabel('Qualité de test')
            ->setNumero(5);
        // Le constructeur ajoute une QualityValeur vide, qui ne peut pas être enregistrée.
        $qualite->getQualityValeurs()->clear();
        $this->em()->persist($qualite);
        $this->em()->flush();

        return (int) $qualite->getId();
    }

    private function bonusObjet(string $cas, int $qualite): int
    {
        $objet = ['id' => self::OBJET_INEXISTANT, 'label' => 'Dague', 'numero' => '42'];
        if ('absente' !== $cas) {
            $objet['quality'] = 'connue' === $cas ? $qualite : self::OBJET_INEXISTANT;
        }

        return (int) BonusFactory::createOne([
            'type' => BonusType::ITEM->value,
            // Un seul objet, sans liste autour : getDataAsList() ne sait pas lire une liste d'objets.
            'json_data' => ['items' => $objet],
        ])->getId();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function trouver(string $classe, int $id): object
    {
        $entite = $this->em()->find($classe, $id);
        static::assertNotNull($entite);

        return $entite;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
