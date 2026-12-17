<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Bonus;
use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use App\Service\EspeceBonusPropagation;
use App\Service\EspeceBonusSynchronisation;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Règle : un bonus ajouté à une espèce profite à tous ses membres vivants ; un bonus retiré l'est pour tous.
 *
 * DAMA bundle annule chaque test.
 */
#[Group('integration')]
class EspeceBonusPropagationTest extends KernelTestCase
{
    /** @var array{espece: int, bonus: int, vivant: int, mort: int, autre: int} */
    private array $ids;

    protected function setUp(): void
    {
        EspeceFactory::createOne(['nom' => 'Humain']);
        $em = $this->em();
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Propagation']);
        $vivant = PersonnageFactory::createOne(['vivant' => true]);
        $mort = PersonnageFactory::createOne(['vivant' => false]);
        $autre = PersonnageFactory::createOne(['vivant' => true]);
        $espece->addPersonnage($vivant);
        $espece->addPersonnage($mort);
        $bonus = BonusFactory::createOne();
        $em->flush();

        $this->ids = [
            'espece' => (int) $espece->getId(),
            'bonus' => (int) $bonus->getId(),
            'vivant' => (int) $vivant->getId(),
            'mort' => (int) $mort->getId(),
            'autre' => (int) $autre->getId(),
        ];
        $em->clear();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function service(): EspeceBonusPropagation
    {
        return static::getContainer()->get(EspeceBonusPropagation::class);
    }

    private function synchronisation(): EspeceBonusSynchronisation
    {
        return static::getContainer()->get(EspeceBonusSynchronisation::class);
    }

    private function ajouterALEspece(): EspeceBonus
    {
        $em = $this->em();
        $especeBonus = (new EspeceBonus())
            ->setEspece($em->find(Espece::class, $this->ids['espece']))
            ->setBonus($em->find(Bonus::class, $this->ids['bonus']))
            ->setStatus(Status::ACTIVE)
            ->setCreationDate(new DateTime());
        $em->persist($especeBonus);
        $em->flush();

        return $especeBonus;
    }

    private function lignes(string $personnage): int
    {
        $this->em()->clear();

        return \count($this->em()->getRepository(PersonnageBonus::class)->findBy([
            'personnage' => $this->ids[$personnage],
            'bonus' => $this->ids['bonus'],
        ]));
    }

    public function testLAjoutProfiteAuxSeulsMembresVivantsSansDoublon(): void
    {
        $especeBonus = $this->ajouterALEspece();

        static::assertSame(1, $this->service()->propagerAjout($especeBonus));
        $rechargee = $this->em()->find(EspeceBonus::class, $especeBonus->getId());
        static::assertInstanceOf(EspeceBonus::class, $rechargee);
        static::assertSame(0, $this->service()->propagerAjout($rechargee));

        static::assertSame(1, $this->lignes('vivant'));
        static::assertSame(0, $this->lignes('mort'));
        static::assertSame(0, $this->lignes('autre'));
    }

    public function testLeRetraitVautPourTousLesMembresEtEpargneLesAutresSources(): void
    {
        $em = $this->em();
        $espece = $em->find(Espece::class, $this->ids['espece']);
        $bonus = $em->find(Bonus::class, $this->ids['bonus']);
        static::assertInstanceOf(Espece::class, $espece);
        static::assertInstanceOf(Bonus::class, $bonus);
        foreach (['vivant', 'mort'] as $qui) {
            $em->persist(
                (new PersonnageBonus())
                    ->setPersonnage($em->find(Personnage::class, $this->ids[$qui]))
                    ->setBonus($bonus)
                    ->setEspece($espece)
                    ->setSource(PersonnageBonusSource::ESPECE)
                    ->setStatus(Status::ACTIVE)
                    ->setCreationDate(new DateTime()),
            );
        }
        // Même bonus donné à la main par un scénariste, avec l'espèce renseignée par erreur : il doit rester
        $em->persist(
            (new PersonnageBonus())
                ->setPersonnage($em->find(Personnage::class, $this->ids['vivant']))
                ->setBonus($bonus)
                ->setEspece($espece)
                ->setSource(PersonnageBonusSource::MANUEL)
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime()),
        );
        $em->flush();

        static::assertSame(2, $this->service()->compterRetrait($espece, $bonus));
        static::assertSame(2, $this->service()->propagerRetrait($espece, $bonus));

        static::assertSame(1, $this->lignes('vivant'), 'Le bonus donné à la main reste.');
        static::assertSame(0, $this->lignes('mort'));
    }

    public function testLaSynchronisationSimuleSansEcrirePuisAjouteEtRetireLesOrphelins(): void
    {
        $this->ajouterALEspece();
        // Ligne orpheline : un autre bonus d'espèce que l'espèce n'a plus
        $em = $this->em();
        $orphelin = BonusFactory::createOne();
        $em->persist(
            (new PersonnageBonus())
                ->setPersonnage($em->find(Personnage::class, $this->ids['mort']))
                ->setBonus($em->find(Bonus::class, (int) $orphelin->getId()))
                ->setEspece($em->find(Espece::class, $this->ids['espece']))
                ->setSource(PersonnageBonusSource::ESPECE)
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime()),
        );
        $em->flush();

        $simulation = $this->synchronisation()->simuler();
        static::assertGreaterThanOrEqual(1, $simulation['ajouts']);
        static::assertGreaterThanOrEqual(1, $simulation['retraits']);
        static::assertSame(0, $this->lignes('vivant'), 'La simulation ne doit rien écrire.');

        $this->synchronisation()->appliquer();

        static::assertSame(1, $this->lignes('vivant'));
        static::assertSame(0, $this->lignes('mort'));
        static::assertCount(0, $this->em()->getRepository(PersonnageBonus::class)->findBy(['bonus' => (int) $orphelin->getId()]));
    }
}
