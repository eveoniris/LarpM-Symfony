<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Competence;
use App\Entity\ExperienceGain;
use App\Entity\Personnage;
use App\Entity\Priere;
use App\Entity\Sphere;
use App\Enum\CompetenceFamilyType;
use App\Service\PretriseManquanteService;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Prières détenues sans la Prêtrise du niveau (ajouts manuels) : achat en XP des niveaux manquants,
 * gain spécial pour un PNJ sans assez d'XP, simple anomalie pour un joueur sans assez d'XP.
 */
#[Group('integration')]
// @mago-expect lint:too-many-methods
final class PretriseManquanteServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private PretriseManquanteService $service;
    private Sphere $sphere;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->service = static::getContainer()->get(PretriseManquanteService::class);

        // Prêtrise Apprenti à Maître, 5 XP par niveau quelle que soit la classe
        $famille = CompetenceFamilyFactory::createOne(['label' => 'Prêtrise']);
        foreach ([1, 2, 3, 4] as $index) {
            CompetenceFactory::createOne([
                'competenceFamily' => $famille,
                'level' => LevelFactory::createOne(['index' => $index, 'cout' => 5, 'cout_favori' => 5, 'cout_meconu' => 5]),
            ]);
        }
        $this->sphere = (new Sphere())->setLabel('Sphère test');
        $this->em->persist($this->sphere);
        $this->em->flush();
    }

    public function testUnJoueurAvecAssezDXpAchèteLesNiveauxJusquaSaPlusHautePriere(): void
    {
        $personnage = $this->avecPrieres(PersonnageFactory::createOne(['xp' => 20]), [1, 2]);

        $analyse = $this->service->analyser($personnage);
        static::assertSame(['achat', [1, 2], 10, 0], [$analyse['statut'], $analyse['niveaux'], $analyse['cout'], $analyse['gain']]);

        static::assertSame([], $this->service->appliquer($personnage, $analyse));
        $personnage = $this->recharger($personnage);
        static::assertSame([1, 2], $this->niveauxPretrise($personnage));
        static::assertSame(10, $personnage->getXp());
    }

    public function testUnApprentiAvecUnePriereDeNiveauTroisAchèteInitieEtExpert(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 20]);
        $this->pretrise(1)->addPersonnage($personnage);
        $this->avecPrieres($personnage, [1, 3]);

        static::assertSame([2, 3], $this->service->analyser($personnage)['niveaux']);
    }

    public function testUnPnjSansAssezDXpRecoitUnGainSpecialPuisAchete(): void
    {
        $personnage = $this->avecPrieres(PersonnageFactory::createOne(['xp' => 2]), [1]);
        ParticipantFactory::createOne([
            'personnage' => $personnage,
            'user' => $personnage->getUser(),
            'billet' => BilletFactory::createOne(['label' => 'Billet PNJ']),
        ]);
        $this->em->refresh($personnage);

        $analyse = $this->service->analyser($personnage);
        static::assertSame(['gain', [1], 5, 3], [$analyse['statut'], $analyse['niveaux'], $analyse['cout'], $analyse['gain']]);

        $this->service->appliquer($personnage, $analyse);
        $personnage = $this->recharger($personnage);
        static::assertSame([1], $this->niveauxPretrise($personnage));
        static::assertSame(0, $personnage->getXp());
        $gain = $this->em->getRepository(ExperienceGain::class)->findOneBy(['personnage' => $personnage->getId()]);
        static::assertNotNull($gain);
        static::assertSame(PretriseManquanteService::MOTIF_GAIN, $gain->getExplanation());
    }

    public function testUnJoueurSansAssezDXpEstSignaleSansRienModifier(): void
    {
        $personnage = $this->avecPrieres(PersonnageFactory::createOne(['xp' => 2]), [1]);

        $analyse = $this->service->analyser($personnage);
        static::assertSame('anomalie', $analyse['statut']);

        $this->service->appliquer($personnage, $analyse);
        $personnage = $this->recharger($personnage);
        static::assertSame([], $this->niveauxPretrise($personnage));
        static::assertSame(2, $personnage->getXp());
    }

    public function testUnePretriseAbsenteDeLaBaseEstUneAnomalie(): void
    {
        $personnage = $this->avecPrieres(PersonnageFactory::createOne(['xp' => 100]), [5]);

        $analyse = $this->service->analyser($personnage);

        static::assertSame('anomalie', $analyse['statut']);
        static::assertStringContainsString('niveau 5 absente', $analyse['motif']);
    }

    public function testRienAFaireQuandLaPretriseCouvreLesPrieres(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 20]);
        $this->pretrise(1)->addPersonnage($personnage);
        $this->avecPrieres($personnage, [1]);

        static::assertSame('aucun', $this->service->analyser($personnage)['statut']);
    }

    /** @param list<int> $niveaux */
    private function avecPrieres(Personnage $personnage, array $niveaux): Personnage
    {
        foreach ($niveaux as $i => $niveau) {
            $priere = (new Priere())
                ->setLabel('Prière ' . $i)
                ->setNiveau($niveau)
                ->setSphere($this->sphere);
            $this->em->persist($priere);
            $priere->addPersonnage($personnage);
        }
        $this->em->flush();

        return $personnage;
    }

    private function pretrise(int $niveau): Competence
    {
        /** @var list<Competence> $competences */
        $competences = $this->em->getRepository(Competence::class)->createQueryBuilder('c')->getQuery()->getResult();
        foreach ($competences as $competence) {
            if (CompetenceFamilyType::PRIESTHOOD === $competence->getCompetenceFamily()?->getCompetenceFamilyType() && $niveau === $competence->getLevel()?->getIndex()) {
                return $competence;
            }
        }

        static::fail('Prêtrise de niveau ' . $niveau . ' introuvable');
    }

    private function recharger(Personnage $personnage): Personnage
    {
        $id = $personnage->getId();
        $this->em->clear();
        $this->service->reinitialiser();
        $relu = $this->em->find(Personnage::class, $id);
        static::assertNotNull($relu);

        return $relu;
    }

    /** @return list<int> */
    private function niveauxPretrise(Personnage $personnage): array
    {
        $niveaux = [];
        foreach ($personnage->getCompetences() as $competence) {
            if (CompetenceFamilyType::PRIESTHOOD === $competence->getCompetenceFamily()?->getCompetenceFamilyType()) {
                $niveaux[] = (int) $competence->getLevel()?->getIndex();
            }
        }
        sort($niveaux);

        return $niveaux;
    }
}
