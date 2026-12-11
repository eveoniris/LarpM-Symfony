<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AttributeType;
use App\Entity\Competence;
use App\Entity\CompetenceAttribute;
use App\Entity\Personnage;
use App\Entity\Priere;
use App\Entity\Sphere;
use App\Service\PersonnageService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * C5 : retirer un niveau de Prêtrise retire les prières que ce niveau permettait (2 prières de son niveau).
 */
#[Group('integration')]
final class PretriseRetraitTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    /** @var array<int, Competence> niveau => compétence Prêtrise */
    private array $pretrise = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $famille = CompetenceFamilyFactory::createOne(['label' => 'Prêtrise']);
        foreach ([1, 2] as $niveau) {
            $competence = CompetenceFactory::createOne([
                'competenceFamily' => $famille,
                'level' => LevelFactory::createOne(['index' => $niveau, 'cout' => 5, 'cout_favori' => 5, 'cout_meconu' => 5]),
            ]);
            $this->quota($competence, $niveau);
            $this->pretrise[$niveau] = $competence;
        }
    }

    public function testRetirerLInitieRetireLesPrieresDeNiveauDeuxSeulement(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        foreach ($this->pretrise as $competence) {
            $personnage->addCompetence($competence);
            $competence->addPersonnage($personnage);
        }
        $this->donnerPrieres($personnage, [1, 1, 2, 2]);

        static::getContainer()->get(PersonnageService::class)->removeCompetence($personnage, $this->pretrise[2], gratuite: true);

        static::assertSame([1, 1], $this->niveauxEnBase($personnage));
    }

    public function testUnePriereDeNiveauDeuxEnTropAvantLeRetraitPartAussi(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $personnage->addCompetence($this->pretrise[1]);
        $this->pretrise[1]->addPersonnage($personnage);
        $this->donnerPrieres($personnage, [1, 1, 2]);

        static::getContainer()->get(PersonnageService::class)->removeCompetence($personnage, $this->pretrise[1], gratuite: true);

        // Apprenti retiré : les prières de niveau 1 n'ont plus de quota ; la prière de niveau 2, déjà orpheline, n'est
        // pas du niveau retiré et reste signalée sur la page des anomalies.
        static::assertSame([2], $this->niveauxEnBase($personnage));
    }

    private function quota(Competence $competence, int $niveau): void
    {
        $label = AttributeType::$PRIERES[$niveau - 1];
        $type = $this->em->getRepository(AttributeType::class)->findOneBy(['label' => $label]);
        if (null === $type) {
            $type = new AttributeType();
            $type->setLabel($label);
            $this->em->persist($type);
            $this->em->flush();
        }

        $attribut = (new CompetenceAttribute())
            ->setCompetenceId((int) $competence->getId())
            ->setAttributeTypeId((int) $type->getId())
            ->setCompetence($competence)
            ->setAttributeType($type)
            ->setValue(2);
        $competence->addCompetenceAttribute($attribut);
        $this->em->persist($attribut);
        $this->em->flush();
    }

    /** @param list<int> $niveaux */
    private function donnerPrieres(Personnage $personnage, array $niveaux): void
    {
        $sphere = (new Sphere())->setLabel('Sphère C5');
        $this->em->persist($sphere);
        foreach ($niveaux as $index => $niveau) {
            $priere = (new Priere())
                ->setLabel('Prière C5 ' . $index)
                ->setNiveau($niveau)
                ->setSphere($sphere);
            $this->em->persist($priere);
            $personnage->addPriere($priere);
        }
        $this->em->flush();
    }

    /** @return list<int> */
    private function niveauxEnBase(Personnage $personnage): array
    {
        $niveaux = array_map(
            intval(...),
            $this->em->getConnection()->fetchFirstColumn('SELECT pr.niveau FROM personnages_prieres pp JOIN priere pr ON pr.id = pp.priere_id WHERE pp.personnage_id = ?', [$personnage->getId()]),
        );
        sort($niveaux);

        return $niveaux;
    }
}
