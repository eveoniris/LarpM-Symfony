<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Construction;
use App\Entity\Groupe;
use App\Entity\Personnage;
use App\Entity\PersonnagesReligions;
use App\Entity\Religion;
use App\Entity\ReligionLevel;
use App\Entity\Territoire;
use App\Service\PersonnageVerrouillageGnService;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\ReligionLevelFactory;
use App\Tests\Factory\TerritoireFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Effet des sanctuaires au verrouillage du GN : les personnages des groupes qui tiennent le territoire du sanctuaire,
 * ou un territoire culturellement frontalier, reçoivent le premier niveau de sa religion. Sont exclus les morts, ceux
 * qui connaissent déjà la religion et les fanatiques (d'une autre religion).
 */
#[Group('integration')]
#[Group('GN-02')]
#[Group('REL-02')]
final class SanctuaireVerrouillageTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private PersonnageVerrouillageGnService $verrouillageGnService;
    private Religion $mitra;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->verrouillageGnService = static::getContainer()->get(PersonnageVerrouillageGnService::class);
        $this->mitra = ReligionFactory::createOne(['label' => 'Mitra']);
        // Niveau donné par le sanctuaire
        ReligionLevelFactory::findOrCreate(['index' => 1]);
    }

    public function testLesGroupesDuSanctuaireEtDesFrontaliersCulturelsRecoiventLaReligion(): void
    {
        $tenant = GroupeFactory::createOne();
        $voisin = GroupeFactory::createOne();
        $lointain = GroupeFactory::createOne();
        $sanctuaire = $this->sanctuaire($tenant);
        $frontalier = TerritoireFactory::createOne(['groupe' => $voisin]);
        $sanctuaire->addFrontalierCulturel($frontalier);
        TerritoireFactory::createOne(['groupe' => $lointain]);
        $fidele = PersonnageFactory::createOne(['groupe' => $tenant]);
        $voyageur = PersonnageFactory::createOne(['groupe' => $voisin]);
        $etranger = PersonnageFactory::createOne(['groupe' => $lointain]);

        $this->verrouiller();

        static::assertSame([1], $this->niveaux($fidele));
        static::assertSame([1], $this->niveaux($voyageur));
        static::assertSame([], $this->niveaux($etranger));
    }

    public function testLesMortsLesFidelesEtLesFanatiquesSontExclus(): void
    {
        $tenant = GroupeFactory::createOne();
        $this->sanctuaire($tenant);
        $mort = PersonnageFactory::createOne(['groupe' => $tenant, 'vivant' => false]);
        $fidele = PersonnageFactory::createOne(['groupe' => $tenant]);
        $this->croyance($fidele, $this->mitra, ReligionLevelFactory::findOrCreate(['index' => 2]));
        $fanatique = PersonnageFactory::createOne(['groupe' => $tenant]);
        $this->croyance($fanatique, ReligionFactory::createOne(['label' => 'Set']), ReligionLevelFactory::findOrCreate(['index' => 3]));

        $this->verrouiller();

        static::assertSame([], $this->niveaux($mort));
        static::assertSame([2], $this->niveaux($fidele), 'Pas de second lien vers la même religion');
        static::assertSame([], $this->niveaux($fanatique));
    }

    /** Une religion marquée « insensible aux sanctuaires » (déistes) protège ses fidèles, quel que soit son id. */
    public function testLesFidelesDUneReligionInsensibleSontExclus(): void
    {
        $tenant = GroupeFactory::createOne();
        $this->sanctuaire($tenant);
        $niveau = ReligionLevelFactory::findOrCreate(['index' => 1]);
        $deiste = PersonnageFactory::createOne(['groupe' => $tenant]);
        $this->croyance($deiste, ReligionFactory::createOne(['label' => 'Déiste', 'insensibleSanctuaire' => true]), $niveau);
        $autre = PersonnageFactory::createOne(['groupe' => $tenant]);
        $this->croyance($autre, ReligionFactory::createOne(['label' => 'Asura']), $niveau);

        $this->verrouiller();

        static::assertSame([], $this->niveaux($deiste));
        static::assertSame([1], $this->niveaux($autre));
    }

    /** Relancer le verrouillage ne double pas la religion donnée. */
    public function testRelancerNeDonnePasDeuxFoisLaReligion(): void
    {
        $tenant = GroupeFactory::createOne();
        $this->sanctuaire($tenant);
        $fidele = PersonnageFactory::createOne(['groupe' => $tenant]);

        $this->verrouiller();
        $this->verrouiller();

        static::assertSame([1], $this->niveaux($fidele));
    }

    /** Le même groupe peut être atteint deux fois : par le territoire du sanctuaire et par un frontalier. */
    public function testUnGroupeAtteintDeuxFoisNeRecoitLaReligionQuUneFois(): void
    {
        $tenant = GroupeFactory::createOne();
        $sanctuaire = $this->sanctuaire($tenant);
        $sanctuaire->addFrontalierCulturel(TerritoireFactory::createOne(['groupe' => $tenant]));
        $fidele = PersonnageFactory::createOne(['groupe' => $tenant]);

        $this->verrouiller();

        static::assertSame([1], $this->niveaux($fidele));
    }

    public function testDeuxSanctuairesDeLaMemeReligionNeLaDonnentQuUneFois(): void
    {
        $tenant = GroupeFactory::createOne();
        $this->sanctuaire($tenant);
        $this->sanctuaire($tenant);
        $fidele = PersonnageFactory::createOne(['groupe' => $tenant]);

        $this->verrouiller();

        static::assertSame([1], $this->niveaux($fidele));
    }

    /** Une religion de sanctuaire sans la construction « Sanctuaire » ne se propage pas. */
    public function testSansConstructionSanctuaireRienNEstDonne(): void
    {
        $tenant = GroupeFactory::createOne();
        TerritoireFactory::createOne(['groupe' => $tenant, 'sanctuaireReligion' => $this->mitra]);
        $habitant = PersonnageFactory::createOne(['groupe' => $tenant]);

        $this->verrouiller();

        static::assertSame([], $this->niveaux($habitant));
    }

    private function sanctuaire(Groupe $groupe): Territoire
    {
        $construction = (new Construction())
            ->setLabel('Sanctuaire')
            ->setDefense(0);
        $this->em->persist($construction);
        $territoire = TerritoireFactory::createOne(['groupe' => $groupe, 'sanctuaireReligion' => $this->mitra]);
        $territoire->addConstruction($construction);
        $this->em->flush();

        return $territoire;
    }

    private function croyance(Personnage $personnage, Religion $religion, ReligionLevel $niveau): void
    {
        $lien = (new PersonnagesReligions())
            ->setPersonnage($personnage)
            ->setReligion($religion)
            ->setReligionLevel($niveau);
        $this->em->persist($lien);
        $this->em->flush();
    }

    private function verrouiller(): void
    {
        $this->em->flush();
        $this->em->clear();
        // Le générateur applique l'effet au fil de l'itération
        iterator_count($this->verrouillageGnService->lockGnGiveSanctuaireGnEffect());
        $this->em->clear();
    }

    /**
     * Niveaux de Mitra connus par le personnage.
     *
     * @return list<int>
     */
    private function niveaux(Personnage $personnage): array
    {
        $liens = $this->em
            ->getRepository(PersonnagesReligions::class)
            ->findBy([
                'personnage' => $personnage->getId(),
                'religion' => $this->mitra->getId(),
            ]);

        return array_map(static fn (PersonnagesReligions $lien): int => (int) $lien->getReligionLevel()?->getIndex(), $liens);
    }
}
