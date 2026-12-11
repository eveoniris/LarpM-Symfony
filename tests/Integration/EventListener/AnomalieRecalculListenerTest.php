<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Entity\Langue;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\Priere;
use App\Entity\Sphere;
use App\EventListener\AnomalieRecalculListener;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Lot 2 de la page /anomalies : seuls les personnages touchés par un flush sont recalculés.
 */
#[Group('integration')]
final class AnomalieRecalculListenerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private AnomalieRecalculListener $listener;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->listener = static::getContainer()->get(AnomalieRecalculListener::class);
    }

    public function testModifierLaFicheEnregistreSesAnomalies(): void
    {
        $personnage = $this->personnageSansAttente();

        $personnage->setXp(-5);
        $this->em->flush();

        static::assertSame([(int) $personnage->getId()], $this->listener->recalculer());
        static::assertSame(['ANO-05', 'ANO-06'], $this->codesEnregistres($personnage));
    }

    public function testUneEntiteLieeAuPersonnageLeFaitRecalculer(): void
    {
        $personnage = $this->personnageSansAttente();

        $langue = LangueFactory::createOne();
        $this->em->persist(
            (new PersonnageLangues())
                ->setPersonnage($personnage)
                ->setLangue($langue)
                ->setSource('ORIGINE'),
        );
        $this->em->flush();

        static::assertSame([(int) $personnage->getId()], $this->listener->recalculer());
    }

    public function testUnePriereAjouteeDuCoteDeLaPriereLeFaitRecalculer(): void
    {
        $sphere = (new Sphere())->setLabel('Sphère recalcul');
        $priere = (new Priere())
            ->setLabel('Prière recalcul')
            ->setNiveau(1)
            ->setSphere($sphere);
        $this->em->persist($sphere);
        $this->em->persist($priere);
        $this->em->flush();
        // Le recalcul vide l'EntityManager : relire la prière après.
        $personnage = $this->personnageSansAttente();
        $priere = $this->em->find(Priere::class, $priere->getId()) ?? static::fail('Prière introuvable');

        $priere->addPersonnage($personnage);
        $this->em->flush();

        static::assertSame([(int) $personnage->getId()], $this->listener->recalculer());
        static::assertContains('ANO-04a', $this->codesEnregistres($personnage));
    }

    public function testUneLangueReaffecteeFaitRecalculerLesDeuxPersonnages(): void
    {
        $ancien = PersonnageFactory::createOne(['xp' => 0]);
        $langue = LangueFactory::createOne();
        $nouveau = $this->personnageSansAttente();
        $ancien = $this->em->find(Personnage::class, $ancien->getId()) ?? static::fail('Personnage introuvable');
        $langue = $this->em->find(Langue::class, $langue->getId()) ?? static::fail('Langue introuvable');
        $lien = (new PersonnageLangues())
            ->setPersonnage($ancien)
            ->setLangue($langue)
            ->setSource('ORIGINE');
        $this->em->persist($lien);
        $this->em->flush();
        $this->listener->recalculer();
        $lien = $this->em->find(PersonnageLangues::class, $lien->getId()) ?? static::fail('Langue du personnage introuvable');

        $lien->setPersonnage($this->em->getReference(Personnage::class, $nouveau->getId()));
        $this->em->flush();

        $ids = $this->listener->recalculer();
        sort($ids);
        static::assertSame([(int) $ancien->getId(), (int) $nouveau->getId()], $ids);
    }

    public function testUnFlushSansPersonnageNeRecalculeRien(): void
    {
        $this->personnageSansAttente();

        LangueFactory::createOne();
        $utilisateur = UserFactory::createOne();
        $utilisateur->setUsername('renomme-' . bin2hex(random_bytes(3)));
        $this->em->flush();

        static::assertSame([], $this->listener->recalculer());
    }

    /** Personnage créé puis recalculé : plus rien en attente pour lui. */
    private function personnageSansAttente(): Personnage
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $this->listener->recalculer();

        return $this->em->find(Personnage::class, $personnage->getId()) ?? static::fail('Personnage introuvable');
    }

    /** @return list<string> */
    private function codesEnregistres(Personnage $personnage): array
    {
        return array_map(strval(...), $this->em->getConnection()->fetchFirstColumn('SELECT code FROM personnage_anomalie WHERE personnage_id = ? ORDER BY code', [$personnage->getId()]));
    }
}
