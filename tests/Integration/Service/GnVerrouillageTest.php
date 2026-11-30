<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\GnTimelineStep;
use App\Entity\Groupe;
use App\Entity\Message;
use App\Entity\Personnage;
use App\Entity\RenommeHistory;
use App\Entity\User;
use App\Enum\CompetenceFamilyType;
use App\Enum\GnTimelineType;
use App\Service\GnTimeline\VerrouillageHandler;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Verrouillage complet d'un GN (bouton « verrouiller » et étape de timeline) : les groupes sont verrouillés, les gains
 * de compétence du GN sont donnés une seule fois et le joueur reçoit un message système pour chaque gain.
 * Le cas testé est la renommée des nobles experts (COMP-01, somme des lignes renomme_history) ; la littérature est
 * couverte par LitteratureTriggersTest.
 */
#[Group('integration')]
#[Group('GN-02')]
#[Group('COMP-01')]
final class GnVerrouillageTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLeVerrouillageDonneLesGainsUneSeuleFoisEtPrevientLeJoueur(): void
    {
        $gn = GnFactory::createOne(['label' => 'GN à verrouiller']);
        $groupe = GroupeFactory::createOne(['lock' => false]);
        $groupeGn = GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
        $joueur = UserFactory::createOne();
        $noble = PersonnageFactory::createOne(['user' => $joueur]);
        $competence = $this->noblesseExpert();
        // Côté propriétaire de la relation : la compétence.
        $competence->addPersonnage($noble);
        $noble->addCompetence($competence);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $noble, 'user' => $joueur, 'groupeGn' => $groupeGn]);
        $this->em->flush();

        $handler = static::getContainer()->get(VerrouillageHandler::class);
        $message = $handler->executer(
            (new GnTimelineStep())
                ->setGn($gn)
                ->setType(GnTimelineType::VERROUILLAGE),
        );

        static::assertStringContainsString('Groupes de GN à verrouiller verrouillés', $message);
        $this->em->clear();
        static::assertTrue((bool) $this->em->find(Groupe::class, $groupe->getId())?->getLock());
        static::assertSame(2, $this->em->find(Personnage::class, $noble->getId())?->getRenomme());
        static::assertSame(1, $this->renommees($noble->getId()));
        $messages = $this->messages($joueur->getId());
        static::assertCount(1, $messages);
        static::assertStringContainsString('Noblesse vous octroie 2 points de renommée', $messages[0]->getText());

        // Second verrouillage du même GN : ni gain ni message en double.
        $handler->executer(
            (new GnTimelineStep())
                ->setGn($this->em->find(Gn::class, $gn->getId()))
                ->setType(GnTimelineType::VERROUILLAGE),
        );

        $this->em->clear();
        static::assertSame(2, $this->em->find(Personnage::class, $noble->getId())?->getRenomme());
        static::assertSame(1, $this->renommees($noble->getId()));
        static::assertCount(1, $this->messages($joueur->getId()));
    }

    public function testUneEtapeSansGnEstRefusee(): void
    {
        $this->expectException(\LogicException::class);

        static::getContainer()
            ->get(VerrouillageHandler::class)
            ->executer((new GnTimelineStep())->setType(GnTimelineType::VERROUILLAGE));
    }

    private function noblesseExpert(): \App\Entity\Competence
    {
        // La famille est reconnue par son id (CompetenceFamilyType::getId()), pas par son libellé.
        $noblesse = CompetenceFamilyType::NOBILITY->getId();
        $this->em->getConnection()->insert('competence_family', ['id' => $noblesse, 'label' => 'Noblesse', 'discr' => 'extended']);

        return CompetenceFactory::createOne([
            'competenceFamily' => $this->em->find(CompetenceFamily::class, $noblesse),
            'level' => LevelFactory::createOne(['index' => 3]),
        ]);
    }

    private function renommees(?int $personnageId): int
    {
        return $this->em->getRepository(RenommeHistory::class)->count(['personnage' => $personnageId]);
    }

    /** @return list<Message> */
    private function messages(?int $userId): array
    {
        return $this->em->getRepository(Message::class)->findBy(['userRelatedByDestinataire' => $this->em->find(User::class, $userId)]);
    }
}
