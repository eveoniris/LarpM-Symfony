<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Gn;
use App\Entity\Langue;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Service\LangueJoueursService;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Qui parle quelle langue (page langue et statistiques) : avec un GN, seuls les personnages vivants inscrits comptent ;
 * sans GN, tous les personnages qui ont la langue. La répartition d'un GN est triée par nombre décroissant puis par nom.
 * Les langues de bonus (calculées, absentes de personnage_langues) ne sont pas couvertes ici.
 */
#[Group('integration')]
final class LangueJoueursServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private LangueJoueursService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->service = static::getContainer()->get(LangueJoueursService::class);
    }

    public function testAvecUnGnSeulsLesVivantsInscritsComptent(): void
    {
        $gn = GnFactory::createOne();
        $langue = LangueFactory::createOne(['label' => 'Aquilonien test']);
        $inscrit = $this->parle($this->inscrit($gn), $langue, 'ORIGINE');
        $mort = $this->parle($this->inscrit($gn, vivant: false), $langue, 'ORIGINE');
        $absent = $this->parle(PersonnageFactory::createOne(), $langue, 'COMPETENCE');
        $this->inscrit($gn);
        $this->em->clear();

        static::assertSame([(int) $inscrit->getId() => 'ORIGINE'], $this->service->getSourcesParPersonnage($this->langue($langue), $this->gn($gn)));

        $sansGn = $this->service->getSourcesParPersonnage($this->langue($langue));
        ksort($sansGn);
        $attendu = [(int) $inscrit->getId() => 'ORIGINE', (int) $mort->getId() => 'ORIGINE', (int) $absent->getId() => 'COMPETENCE'];
        ksort($attendu);
        static::assertSame($attendu, $sansGn);

        /** @var list<Personnage> $trouves */
        $trouves = $this->service->getQueryBuilder($this->langue($langue), $this->gn($gn))->getQuery()->getResult();
        $ids = array_map(static fn (Personnage $p): ?int => $p->getId(), $trouves);
        static::assertSame([$inscrit->getId()], $ids);
    }

    public function testUneLangueSansLocuteurDonneUneListeVide(): void
    {
        $langue = LangueFactory::createOne();
        $this->em->clear();

        static::assertSame([], $this->service->getSourcesParPersonnage($this->langue($langue), $this->gn(GnFactory::createOne())));
        static::assertSame([], $this->service->getQueryBuilder($this->langue($langue))->getQuery()->getResult());
    }

    public function testLaRepartitionDuGnEstTrieeParNombrePuisParNom(): void
    {
        $gn = GnFactory::createOne();
        $commune = LangueFactory::createOne(['label' => 'Zingarien test']);
        $rareA = LangueFactory::createOne(['label' => 'Argosséen test', 'secret' => true]);
        $rareB = LangueFactory::createOne(['label' => 'Brythunien test']);
        $this->parle($this->parle($this->inscrit($gn), $commune, 'ORIGINE'), $rareB, 'COMPETENCE');
        $this->parle($this->parle($this->inscrit($gn), $commune, 'ORIGINE'), $rareA, 'COMPETENCE');
        $this->parle($this->inscrit($gn, vivant: false), $rareA, 'ORIGINE');
        $this->em->clear();

        $ids = [$commune->getId(), $rareA->getId(), $rareB->getId()];
        $lignes = array_values(array_filter($this->service->getRepartitionGn($this->gn($gn)), static fn (array $ligne): bool => \in_array($ligne['id'], $ids, strict: true)));

        static::assertSame(
            [
                ['id' => $commune->getId(), 'langue' => 'Zingarien test', 'secret' => false, 'total' => 2],
                ['id' => $rareA->getId(), 'langue' => 'Argosséen test', 'secret' => true, 'total' => 1],
                ['id' => $rareB->getId(), 'langue' => 'Brythunien test', 'secret' => false, 'total' => 1],
            ],
            $lignes,
        );
    }

    private function inscrit(Gn $gn, bool $vivant = true): Personnage
    {
        $personnage = PersonnageFactory::createOne(['vivant' => $vivant]);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $personnage, 'user' => UserFactory::new()]);

        return $personnage;
    }

    private function parle(Personnage $personnage, Langue $langue, string $source): Personnage
    {
        $personnageLangue = (new PersonnageLangues())
            ->setPersonnage($personnage)
            ->setLangue($langue)
            ->setSource($source);
        $this->em->persist($personnageLangue);
        $this->em->flush();

        return $personnage;
    }

    private function langue(Langue $langue): Langue
    {
        $relue = $this->em->find(Langue::class, $langue->getId());
        static::assertNotNull($relue);

        return $relue;
    }

    private function gn(Gn $gn): Gn
    {
        $relu = $this->em->find(Gn::class, $gn->getId());
        static::assertNotNull($relu);

        return $relu;
    }
}
