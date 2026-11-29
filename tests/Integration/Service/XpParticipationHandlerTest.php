<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\ExperienceGain;
use App\Entity\Gn;
use App\Entity\GnTimelineStep;
use App\Entity\Personnage;
use App\Enum\GnTimelineType;
use App\Service\GnTimeline\XpParticipationHandler;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Étape « XP de participation » d'un GN : chaque personnage inscrit au GN reçoit l'XP une seule fois,
 * avec une ligne d'historique experience_gain ; relancer l'étape ne donne rien de plus.
 */
#[Group('integration')]
final class XpParticipationHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testChaqueParticipantRecoitLXpUneSeuleFois(): void
    {
        $gn = GnFactory::createOne(['label' => 'GN XP participation']);
        $inscrit = PersonnageFactory::createOne(['xp' => 10]);
        $autreGn = PersonnageFactory::createOne(['xp' => 10]);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $inscrit, 'user' => UserFactory::new()]);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => null, 'user' => UserFactory::new()]);
        ParticipantFactory::createOne(['gn' => GnFactory::createOne(), 'personnage' => $autreGn, 'user' => UserFactory::new()]);

        $handler = static::getContainer()->get(XpParticipationHandler::class);
        $message = $handler->executer($this->etape($gn, 3));

        static::assertStringContainsString('(1 gains enregistrés)', $message);
        static::assertSame(13, $this->xp($inscrit->getId()));
        static::assertSame(10, $this->xp($autreGn->getId()));
        static::assertSame(1, $this->gains($inscrit->getId()));

        // Deuxième exécution (relance de l'étape) : rien n'est donné en double.
        $message = $handler->executer($this->etape($gn, 3));

        static::assertStringContainsString('(0 gains enregistrés)', $message);
        static::assertSame(13, $this->xp($inscrit->getId()));
        static::assertSame(1, $this->gains($inscrit->getId()));
    }

    public function testLXpEstObligatoireEtPositif(): void
    {
        $handler = static::getContainer()->get(XpParticipationHandler::class);
        $gn = GnFactory::createOne();

        foreach ([null, 0, -2] as $xp) {
            try {
                $handler->executer($this->etape($gn, $xp));
                static::fail('XP ' . var_export($xp, return: true) . ' accepté');
            } catch (\LogicException) {
                static::addToAssertionCount(1);
            }
        }
    }

    public function testUneEtapeSansGnEstRefusee(): void
    {
        $this->expectException(\LogicException::class);

        static::getContainer()
            ->get(XpParticipationHandler::class)
            ->executer(
                (new GnTimelineStep())
                    ->setType(GnTimelineType::XP_PARTICIPATION)
                    ->setXp(3),
            );
    }

    private function etape(Gn $gn, ?int $xp): GnTimelineStep
    {
        return (new GnTimelineStep())
            ->setGn($gn)
            ->setType(GnTimelineType::XP_PARTICIPATION)
            ->setXp($xp);
    }

    private function xp(?int $personnageId): int
    {
        $this->em->clear();

        return (int) $this->em->find(Personnage::class, $personnageId)?->getXp();
    }

    private function gains(?int $personnageId): int
    {
        return $this->em->getRepository(ExperienceGain::class)->count(['personnage' => $personnageId]);
    }
}
