<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageChronologie;
use App\Enum\PersonnageRoleType;
use App\Enum\Status;
use App\Service\ChangementPrincipalService;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use PHPUnit\Framework\Attributes\Group;

/**
 * Changement du personnage principal d'une participation : le bonus d'origine et la chronologie suivent sans
 * intervention d'un scénariste.
 */
#[Group('integration')]
class ChangementPrincipalOrigineTest extends OrigineBonusIntegrationTestCase
{
    public function testLaDecisionDOrigineEtLaChronologieSuiventLeNouveauPrincipal(): void
    {
        $origine = $this->origineAvecBonus();
        $user = UserFactory::createOne();
        $ancien = PersonnageFactory::createOne(['territoire' => $origine, 'user' => $user]);
        $nouveau = PersonnageFactory::createOne(['territoire' => $origine, 'user' => $user]);
        $groupeGn = $this->groupeGn([$origine]);
        $groupeGn->getGn()->setDateJeu(1000);
        $participant = $this->participant($ancien, $groupeGn);
        $this->chronologie($ancien, $participant);
        static::assertCount(1, $this->rows($ancien));

        $this->service()->changer($participant, $nouveau);
        $this->em->flush();
        $this->em->clear();

        $ancien = $this->recharger(Personnage::class, $ancien->getId());
        $nouveau = $this->recharger(Personnage::class, $nouveau->getId());
        static::assertSame([], $this->rows($ancien), 'Décision de l\'ancien principal effacée.');
        $rows = $this->rows($nouveau);
        static::assertCount(1, $rows);
        static::assertSame(Status::ACTIVE, $rows[0]->getStatus());

        $evenement = ChangementPrincipalService::evenementParticipation($participant);
        static::assertNotContains($evenement, $this->evenements($ancien));
        static::assertContains($evenement, $this->evenements($nouveau));
    }

    public function testUneDecisionPriseSurUneParticipationAnterieureEstConservee(): void
    {
        $origine = $this->origineAvecBonus();
        $user = UserFactory::createOne();
        $ancien = PersonnageFactory::createOne(['territoire' => $origine, 'user' => $user]);
        $this->participant($ancien, $this->groupeGn([$origine]));
        $courant = $this->participant($ancien, $this->groupeGn([], new DateTime('2021-01-01')), new DateTime('2021-01-01'));

        $this->service()->changer($courant, PersonnageFactory::createOne(['user' => $user]));
        $this->em->flush();
        $this->em->clear();

        static::assertCount(1, $this->rows($this->recharger(Personnage::class, $ancien->getId())));
    }

    public function testLaReleveDevientPrincipaleEtLAncienPrincipalPrendLaReleve(): void
    {
        $user = UserFactory::createOne();
        $ancien = PersonnageFactory::createOne(['user' => $user]);
        $releve = PersonnageFactory::createOne(['user' => $user]);
        $participant = $this->participant($ancien, $this->groupeGn([]));
        $participant->setPersonnageReleve($releve);
        $this->em->flush();

        static::assertSame(PersonnageRoleType::RELEVE, $this->service()->changer($participant, $releve));
        $this->em->flush();
        $this->em->clear();

        $participant = $this->recharger(Participant::class, $participant->getId());
        static::assertSame($releve->getId(), $participant->getPersonnage()?->getId());
        static::assertSame($ancien->getId(), $participant->getPersonnageReleve()?->getId());
    }

    private function service(): ChangementPrincipalService
    {
        return static::getContainer()->get(ChangementPrincipalService::class);
    }

    private function chronologie(Personnage $personnage, Participant $participant): void
    {
        $this->em->persist(
            (new PersonnageChronologie())
                ->setPersonnage($personnage)
                ->setAnnee(1000)
                ->setEvenement(ChangementPrincipalService::evenementParticipation($participant)),
        );
        $this->em->flush();
        $this->em->refresh($personnage);
    }

    /**
     * @return list<string>
     */
    private function evenements(Personnage $personnage): array
    {
        return array_values(array_map(static fn (PersonnageChronologie $c): string => (string) $c->getEvenement(), $this->em
            ->getRepository(PersonnageChronologie::class)
            ->findBy(['personnage' => $personnage])));
    }
}
