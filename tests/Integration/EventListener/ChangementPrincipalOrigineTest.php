<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Tests\Support\NonNull;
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
    use NonNull;

    public function testLaDecisionDOrigineEtLaChronologieSuiventLeNouveauPrincipal(): void
    {
        $origine = $this->origineAvecBonus();
        $user = UserFactory::createOne();
        $ancien = PersonnageFactory::createOne(['territoire' => $origine, 'user' => $user]);
        $nouveau = PersonnageFactory::createOne(['territoire' => $origine, 'user' => $user]);
        $groupeGn = $this->groupeGn([$origine]);
        self::nonNull($groupeGn->getGn())->setDateJeu(1000);
        $participant = $this->participant($ancien, $groupeGn);
        $this->chronologie($ancien, $participant, 1000);
        $this->chronologie($ancien, $participant, 990); // même libellé, autre année : conservé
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
        static::assertSame([$evenement], $this->evenements($ancien), "Seul l'événement d'une autre année reste.");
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

    public function testLaDecisionDeLAncienEstRepriseSurSaParticipationSuivante(): void
    {
        $origine = $this->origineAvecBonus();
        $user = UserFactory::createOne();
        $ancien = PersonnageFactory::createOne(['territoire' => $origine, 'user' => $user]);
        $premiere = $this->participant($ancien, $this->groupeGn([$origine]));
        $this->participant($ancien, $this->groupeGn([], new DateTime('2021-01-01')), new DateTime('2021-01-01'));
        static::assertSame(Status::ACTIVE, $this->rows($ancien)[0]->getStatus());

        $this->service()->changer($premiere, PersonnageFactory::createOne(['user' => $user]));
        $this->em->flush();
        $this->em->clear();

        // Décision reprise sur la participation de 2021, dont le groupe ne possède aucun fief : bonus refusé.
        $rows = $this->rows($this->recharger(Personnage::class, $ancien->getId()));
        static::assertCount(1, $rows);
        static::assertSame(Status::DELETED, $rows[0]->getStatus());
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
        // Le personnage actif du joueur et le groupe suivent le nouveau principal.
        static::assertSame($releve->getId(), $participant->getUser()?->getPersonnage(onlyActive: true)?->getId());
        static::assertSame($participant->getGroupeGn()?->getGroupe()?->getId(), $participant->getPersonnage()?->getGroupe()?->getId());
    }

    private function service(): ChangementPrincipalService
    {
        return static::getContainer()->get(ChangementPrincipalService::class);
    }

    private function chronologie(Personnage $personnage, Participant $participant, int $annee): void
    {
        $this->em->persist(
            (new PersonnageChronologie())
                ->setPersonnage($personnage)
                ->setAnnee($annee)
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
        return array_map(static fn (PersonnageChronologie $c): string => (string) $c->getEvenement(), $this->em
            ->getRepository(PersonnageChronologie::class)
            ->findBy(['personnage' => $personnage]));
    }
}
