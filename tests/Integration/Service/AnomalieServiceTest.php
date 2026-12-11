<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\Priere;
use App\Entity\Sphere;
use App\Enum\AnomalieType;
use App\Service\AnomalieService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Anomalies de personnages (page /anomalies) : chaque type est détecté sur un personnage construit pour lui.
 * Brouillons de règles : docs/rulebook-brouillons/anomalies-personnages.md.
 */
#[Group('integration')]
// @mago-expect lint:too-many-methods
final class AnomalieServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private AnomalieService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->service = static::getContainer()->get(AnomalieService::class);
    }

    #[Group('ANO-05')]
    public function testUneXpSansHistoriqueEstUnEcart(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 10]);

        $ligne = $this->ligne($personnage, AnomalieType::XP_ECART);
        static::assertSame([0, 10], [$ligne['attendu'], $ligne['reel']]);
    }

    #[Group('ANO-05')]
    public function testUneXpNulleSansHistoriqueNEstPasUnEcart(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $this->em->getConnection()->executeStatement('UPDATE personnage SET xp = NULL WHERE id = ?', [$personnage->getId()]);

        static::assertNotContains(AnomalieType::XP_ECART, $this->codes($personnage));
    }

    #[Group('ANO-06')]
    public function testUneXpNegativeEstSignalee(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => -3]);

        static::assertContains(AnomalieType::XP_NEGATIVE, $this->codes($personnage));
    }

    #[Group('ANO-07')]
    public function testUneRenommeeSansHistoriqueEstUnEcart(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0, 'renomme' => 5]);

        $ligne = $this->ligne($personnage, AnomalieType::RENOMMEE_ECART);
        static::assertSame([0, 5], [$ligne['attendu'], $ligne['reel']]);
    }

    #[Group('ANO-13')]
    public function testLaMemeLangueDeDeuxSourcesEstEnDouble(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $langue = LangueFactory::createOne(['label' => 'Aquilonien']);
        foreach (['ORIGINE', 'COMPETENCE'] as $source) {
            $this->em->persist(
                (new PersonnageLangues())
                    ->setPersonnage($personnage)
                    ->setLangue($langue)
                    ->setSource($source),
            );
        }
        $this->em->flush();

        static::assertSame('Aquilonien en double', $this->ligne($personnage, AnomalieType::LANGUE_EN_DOUBLE)['detail']);
    }

    #[Group('ANO-14')]
    public function testDeuxInscriptionsAuMemeGnSontSignalees(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $gn = GnFactory::createOne();
        ParticipantFactory::createMany(2, ['personnage' => $personnage, 'user' => $personnage->getUser(), 'gn' => $gn]);

        static::assertSame(2, $this->ligne($personnage, AnomalieType::DOUBLE_INSCRIPTION)['reel']);
    }

    #[Group('ANO-15')]
    public function testUnMortInscritAuGnActifEstSignale(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0, 'vivant' => false]);
        ParticipantFactory::createOne(['personnage' => $personnage, 'user' => $personnage->getUser(), 'gn' => GnFactory::createOne(['actif' => true])]);

        static::assertContains(AnomalieType::MORT_INSCRIT, $this->codes($personnage));
    }

    #[Group('ANO-04b')]
    public function testUnPretreSansReligionFerventeEstSignale(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        CompetenceFactory::createOne([
            'competenceFamily' => CompetenceFamilyFactory::createOne(['label' => 'Prêtrise']),
            'level' => LevelFactory::createOne(['index' => 1]),
        ])->addPersonnage($personnage);
        $this->em->flush();

        static::assertContains(AnomalieType::PRETRE_SANS_RELIGION, $this->codes($personnage));
    }

    #[Group('ANO-04a')]
    public function testDesPrieresSansPretriseSontSignalees(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $sphere = (new Sphere())->setLabel('Sphère test');
        $priere = (new Priere())
            ->setLabel('Prière test')
            ->setNiveau(1)
            ->setSphere($sphere);
        $this->em->persist($sphere);
        $this->em->persist($priere);
        $priere->addPersonnage($personnage);
        $this->em->flush();

        static::assertContains(AnomalieType::PRIERES_SANS_PRETRISE, $this->codes($personnage));
    }

    public function testEnregistrerNeRemplaceQueLesPersonnagesDonnes(): void
    {
        $autre = PersonnageFactory::createOne(['xp' => -1]);
        $personnage = PersonnageFactory::createOne(['xp' => -2]);
        $this->service->enregistrer($this->service->calculer([(int) $autre->getId(), (int) $personnage->getId()]));

        $this->service->enregistrer([], [(int) $personnage->getId()]);

        $restants = $this->em->getConnection()->fetchFirstColumn('SELECT DISTINCT personnage_id FROM personnage_anomalie WHERE personnage_id IN (?, ?)', [$autre->getId(), $personnage->getId()]);
        static::assertSame([(int) $autre->getId()], array_map(intval(...), $restants));
    }

    /** @return list<AnomalieType> */
    private function codes(Personnage $personnage): array
    {
        return array_map(static fn (array $ligne): AnomalieType => $ligne['code'], $this->service->calculer([(int) $personnage->getId()]));
    }

    /** @return array{personnage: int, code: AnomalieType, detail: string, attendu: ?int, reel: ?int} */
    private function ligne(Personnage $personnage, AnomalieType $code): array
    {
        foreach ($this->service->calculer([(int) $personnage->getId()]) as $ligne) {
            if ($code === $ligne['code']) {
                return $ligne;
            }
        }

        static::fail($code->value . ' non détectée');
    }
}
