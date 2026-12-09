<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Entity\PersonnageBonus;
use App\Enum\PersonnageRoleType;
use App\Enum\Status;
use App\Service\ChangementPrincipalService;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * La relève et la substitution d'une participation suivent la même règle que le principal : décision prise sur leur
 * première participation (tous rôles confondus), avec leur propre origine et le groupe de cette participation.
 */
#[Group('integration')]
class OrigineBonusReleveSubstitutionTest extends OrigineBonusIntegrationTestCase
{
    public function testLaReleveEstDecideeAvecSaPropreOrigine(): void
    {
        $originePrincipal = $this->origineAvecBonus();
        $origineReleve = $this->origineAvecBonus();
        $principal = PersonnageFactory::createOne(['territoire' => $originePrincipal]);
        $releve = PersonnageFactory::createOne(['territoire' => $origineReleve]);

        $participant = $this->participant($principal, $this->groupeGn([$origineReleve]));
        $participant->setPersonnageReleve($releve);
        $this->em->flush();

        static::assertSame([Status::DELETED], $this->statuts($this->rows($principal)));
        static::assertSame([Status::ACTIVE], $this->statuts($this->rows($releve)));
    }

    public function testLaSubstitutionAjouteeApresCoupEstDecidee(): void
    {
        $origine = $this->origineAvecBonus();
        $principal = PersonnageFactory::createOne(['territoire' => $origine]);
        $substitution = PersonnageFactory::createOne(['territoire' => $origine]);
        $participant = $this->participant($principal, $this->groupeGn([TerritoireFactory::createOne()]));

        static::assertSame([], $this->rows($substitution));

        $participant->setPersonnageSubstitution($substitution);
        $this->em->flush();

        static::assertSame([Status::DELETED], $this->statuts($this->rows($substitution)));
    }

    public function testUneReleveAnterieureFondeLaDecisionDuFuturPrincipal(): void
    {
        $origine = $this->origineAvecBonus();
        $autre = PersonnageFactory::createOne(['territoire' => $origine]);
        $personnage = PersonnageFactory::createOne(['territoire' => $origine]);

        $ancienne = $this->participant($autre, $this->groupeGn([$origine], new DateTime('2019-01-01')));
        $ancienne->setPersonnageReleve($personnage);
        $this->em->flush();

        $this->participant($personnage, $this->groupeGn([TerritoireFactory::createOne()], new DateTime('2021-01-01')));

        static::assertSame([Status::ACTIVE], $this->statuts($this->rows($personnage)));
    }

    public function testLEchangeDeRolesNeChangePasLesDecisions(): void
    {
        $origineAncien = $this->origineAvecBonus();
        $origineReleve = $this->origineAvecBonus();
        $user = UserFactory::createOne();
        $ancien = PersonnageFactory::createOne(['user' => $user, 'territoire' => $origineAncien]);
        $releve = PersonnageFactory::createOne(['user' => $user, 'territoire' => $origineReleve]);
        $participant = $this->participant($ancien, $this->groupeGn([$origineAncien]));
        $participant->setPersonnageReleve($releve);
        $this->em->flush();

        $service = static::getContainer()->get(ChangementPrincipalService::class);
        static::assertSame(PersonnageRoleType::RELEVE, $service->changer($participant, $releve));
        $this->em->flush();

        static::assertSame([Status::ACTIVE], $this->statuts($this->rows($ancien)));
        static::assertSame([Status::DELETED], $this->statuts($this->rows($releve)));
    }

    public function testLaRepriseTraiteLesPersonnagesSeulementReleve(): void
    {
        $origine = $this->origineAvecBonus();
        $principal = PersonnageFactory::createOne(['territoire' => TerritoireFactory::createOne()]);
        $releve = PersonnageFactory::createOne(['territoire' => $origine]);
        $participant = $this->participant($principal, $this->groupeGn([$origine]));
        $participant->setPersonnageReleve($releve);
        $this->em->flush();
        // Personnages antérieurs à la fonctionnalité : aucune décision enregistrée.
        $this->em->createQuery('DELETE FROM ' . PersonnageBonus::class . ' pb')->execute();
        $this->em->clear();

        $application = new Application(self::$kernel ?? throw new LogicException('Kernel non démarré.'));
        $tester = new CommandTester($application->find('app:origine-bonus:reprise'));
        $tester->execute(['--apply' => true]);
        $tester->assertCommandIsSuccessful();
        $this->em->clear();

        static::assertSame([Status::ACTIVE], $this->statuts($this->rows($releve)));
    }

    /**
     * @param list<PersonnageBonus> $rows
     *
     * @return list<Status|null>
     */
    private function statuts(array $rows): array
    {
        return array_map(static fn (PersonnageBonus $row): ?Status => $row->getStatus(), $rows);
    }
}
