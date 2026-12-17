<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Bonus;
use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\Groupe;
use App\Entity\GroupeBonus;
use App\Entity\OrigineBonus;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Entity\Territoire;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Retirer un bonus d'un groupe, d'une espèce ou d'une origine ne supprime que la liaison :
 * ni le groupe, ni l'espèce, ni le territoire, ni le bonus du catalogue.
 *
 * DAMA bundle annule chaque test.
 */
#[Group('integration')]
class BonusLiaisonSuppressionTest extends KernelTestCase
{
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function supprimer(object $liaison): void
    {
        $em = $this->em();
        $em->remove($liaison);
        $em->flush();
        $em->clear();
    }

    public function testRetirerUnBonusDeGroupeGardeLeGroupeEtLeBonus(): void
    {
        $groupeId = (int) GroupeFactory::createOne()->getId();
        $bonusId = (int) BonusFactory::createOne()->getId();
        $em = $this->em();
        $liaison = (new GroupeBonus())
            ->setGroupe($em->find(Groupe::class, $groupeId))
            ->setBonus($em->find(Bonus::class, $bonusId))
            ->setStatus(Status::ACTIVE)
            ->setCreationDate(new DateTime());
        $em->persist($liaison);
        $em->flush();

        $this->supprimer($liaison);

        static::assertNotNull($this->em()->find(Groupe::class, $groupeId));
        static::assertNotNull($this->em()->find(Bonus::class, $bonusId));
    }

    public function testRetirerUnBonusDEspeceGardeLEspeceEtLeBonus(): void
    {
        $especeId = (int) EspeceFactory::createOne()->getId();
        $bonusId = (int) BonusFactory::createOne()->getId();
        $em = $this->em();
        $liaison = (new EspeceBonus())
            ->setEspece($em->find(Espece::class, $especeId))
            ->setBonus($em->find(Bonus::class, $bonusId))
            ->setStatus(Status::ACTIVE)
            ->setCreationDate(new DateTime());
        $em->persist($liaison);
        $em->flush();

        $this->supprimer($liaison);

        static::assertNotNull($this->em()->find(Espece::class, $especeId));
        static::assertNotNull($this->em()->find(Bonus::class, $bonusId));
    }

    public function testRetirerUnBonusDOrigineGardeLeTerritoireEtLeBonus(): void
    {
        $territoireId = (int) TerritoireFactory::createOne()->getId();
        $bonusId = (int) BonusFactory::createOne()->getId();
        $em = $this->em();
        $liaison = (new OrigineBonus())
            ->setTerritoire($em->find(Territoire::class, $territoireId))
            ->setBonus($em->find(Bonus::class, $bonusId))
            ->setStatus(Status::ACTIVE)
            ->setCreationDate(new DateTime());
        $em->persist($liaison);
        $em->flush();

        $this->supprimer($liaison);

        static::assertNotNull($this->em()->find(Territoire::class, $territoireId));
        static::assertNotNull($this->em()->find(Bonus::class, $bonusId));
    }

    /**
     * Rejoue TerritoireController::updateBonus : changer le bonus d'origine de T1 (X vers Y) ne doit supprimer
     * ni le bonus X, ni l'origine X d'un autre territoire, ni les bonus figés des personnages.
     */
    public function testChangerLeBonusDOrigineDUnTerritoireGardeLAncienBonusEtSesLiaisons(): void
    {
        EspeceFactory::createOne(['nom' => 'Humain']);
        $em = $this->em();
        $t1 = TerritoireFactory::createOne();
        $t2 = TerritoireFactory::createOne();
        $x = BonusFactory::createOne();
        $y = BonusFactory::createOne();
        foreach ([$t1, $t2] as $territoire) {
            $liaison = (new OrigineBonus())
                ->setBonus($x)
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime());
            $territoire->addOrigineBonus($liaison);
            $em->persist($liaison);
        }
        $personnage = $em->find(Personnage::class, (int) PersonnageFactory::createOne()->getId());
        $em->persist(
            (new PersonnageBonus())
                ->setPersonnage($personnage)
                ->setBonus($x)
                ->setTerritoire($t1)
                ->setSource(PersonnageBonusSource::ORIGINE)
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime()),
        );
        $em->flush();
        $ids = ['t1' => (int) $t1->getId(), 't2' => (int) $t2->getId(), 'x' => (int) $x->getId(), 'y' => (int) $y->getId()];
        $em->clear();

        $territoire = $em->find(Territoire::class, $ids['t1']);
        static::assertInstanceOf(Territoire::class, $territoire);
        foreach ($territoire->getOriginesBonus()->toArray() as $ancienne) {
            $territoire->removeOrigineBonus($ancienne);
            $em->remove($ancienne);
        }
        $nouvelle = (new OrigineBonus())->setBonus($em->find(Bonus::class, $ids['y']));
        $territoire->addOrigineBonus($nouvelle);
        $em->persist($nouvelle);
        $em->flush();
        $em->clear();

        static::assertNotNull($em->find(Bonus::class, $ids['x']));
        static::assertNotNull($em->find(Territoire::class, $ids['t2']));
        static::assertCount(1, $em->getRepository(OrigineBonus::class)->findBy(['territoire' => $ids['t2'], 'bonus' => $ids['x']]));
        static::assertCount(1, $em->getRepository(PersonnageBonus::class)->findBy(['bonus' => $ids['x']]));
        static::assertCount(1, $em->getRepository(OrigineBonus::class)->findBy(['territoire' => $ids['t1'], 'bonus' => $ids['y']]));
    }
}
