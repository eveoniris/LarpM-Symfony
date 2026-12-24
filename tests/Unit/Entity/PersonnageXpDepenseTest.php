<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Tests\Support\NonNull;
use App\Entity\Classe;
use App\Entity\Competence;
use App\Entity\CompetenceFamily;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\Level;
use App\Entity\Personnage;
use App\Service\PersonnageService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** Total d'XP dépensée après retrait d'une compétence, et compétences offertes (issue #251). */
#[Group('unit')]
final class PersonnageXpDepenseTest extends TestCase
{
    use NonNull;

    public function testLeRemboursementDUnRetraitSeDeduitDuTotalDepense(): void
    {
        $personnage = new Personnage();
        $personnage->addExperienceUsage($this->usage(5, $this->competence(1)));
        $personnage->addExperienceUsage($this->usage(3, $this->competence(2)));
        $personnage->addExperienceGain($this->gain(5, 'Suppression de la compétence Forge - Apprenti'));
        $personnage->addExperienceGain($this->gain(10, 'Création de votre personnage'));

        static::assertSame(3, $personnage->getXpDepense());
        static::assertSame(5, $personnage->getXpRembourse());
        static::assertSame(10, $personnage->getXpTotal());
    }

    public function testUneCompetenceSansUsagePayantEstSignalee(): void
    {
        $payee = $this->competence(1);
        $offerte = $this->competence(2);
        $offerteAZero = $this->competence(3);

        $personnage = new Personnage();
        $personnage->setClasse(new Classe());
        $personnage->addCompetence($payee);
        $personnage->addCompetence($offerte);
        $personnage->addCompetence($offerteAZero);
        $personnage->addExperienceUsage($this->usage(5, $payee));
        $personnage->addExperienceUsage($this->usage(0, $offerteAZero));

        $ids = array_map(static fn (Competence $c): ?int => $c->getId(), $personnage->getCompetencesSansDepense());

        static::assertSame([2, 3], $ids);
    }

    public function testLesCompetencesDeCreationNeSontPasSignalees(): void
    {
        $creation = $this->competence(1);
        $classe = new Classe();
        $classe->addCompetenceFamilyCreation(self::nonNull($creation->getCompetenceFamily()));

        $personnage = new Personnage();
        $personnage->setClasse($classe);
        $personnage->addCompetence($creation);
        $personnage->addExperienceUsage($this->usage(0, $creation));

        static::assertSame([], $personnage->getCompetencesSansDepense());
    }

    public function testXpPayeeEstCelleDuDernierUsage(): void
    {
        $competence = $this->competence(1);
        $personnage = new Personnage();
        $personnage->addExperienceUsage($this->usage(5, $competence, '2026-01-01'));
        $personnage->addExperienceUsage($this->usage(0, $competence, '2026-03-01'));

        $service = (new \ReflectionClass(PersonnageService::class))->newInstanceWithoutConstructor();

        static::assertSame(0, $service->getXpPayee($personnage, $competence));
    }

    private function competence(int $id): Competence
    {
        $famille = (new CompetenceFamily())->setLabel('Famille ' . $id);
        $niveau = (new Level())->setIndex($id);

        return (new Competence())
            ->setId($id)
            ->setCompetenceFamily($famille)
            ->setLevel($niveau);
    }

    private function usage(int $xp, Competence $competence, string $date = 'now'): ExperienceUsage
    {
        return (new ExperienceUsage())
            ->setXpUse($xp)
            ->setCompetence($competence)
            ->setOperationDate(new \DateTime($date));
    }

    private function gain(int $xp, string $explication): ExperienceGain
    {
        return (new ExperienceGain())
            ->setXpGain($xp)
            ->setExplanation($explication)
            ->setOperationDate(new \DateTime());
    }
}
