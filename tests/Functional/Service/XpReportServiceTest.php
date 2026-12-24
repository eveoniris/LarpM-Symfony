<?php

declare(strict_types=1);

namespace App\Tests\Functional\Service;

use App\Tests\Support\NonNull;
use App\Entity\User;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\XpReport;
use App\Enum\LogActionType;
use App\Service\DeletionLogContext;
use App\Service\PersonnageParticipation;
use App\Service\RetraitXpService;
use App\Service\XpReportCalculateur;
use App\Service\XpReportException;
use App\Service\XpReportService;
use App\Tests\Factory\ExperienceGainFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

// @mago-expect lint:too-many-methods
#[Group('functional')]
#[Group('rulebook')]
#[Group('XP-06')]
#[Group('XP-05')]
final class XpReportServiceTest extends KernelTestCase
{
    use NonNull;

    private function service(): XpReportService
    {
        self::bootKernel();

        // Service pas encore injecté ailleurs (donc supprimé du conteneur de test) : on l'assemble avec les services partagés.
        $conteneur = static::getContainer();
        $em = $conteneur->get(EntityManagerInterface::class);

        return new XpReportService(
            $em,
            new XpReportCalculateur(),
            $em->getRepository(XpReport::class),
            new PersonnageParticipation($em),
            $conteneur->get(RetraitXpService::class),
            $conteneur->get(DeletionLogContext::class),
        );
    }

    /** Vérifie que l'action est refusée par une XpReportException. */
    private function refuse(callable $action): void
    {
        try {
            $action();
        } catch (XpReportException) {
            $this->addToAssertionCount(1);

            return;
        }

        static::fail('Un refus (XpReportException) était attendu.');
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Mort avec 8 XP acquis en jeu (création exclue) : tiers 3, moitié 4.
     *
     * @param User $joueur
     */
    private function mort(object $joueur): Personnage
    {
        $mort = PersonnageFactory::createOne(['user' => $joueur, 'vivant' => false, 'xp' => 25]);
        ExperienceGainFactory::createOne(['personnage' => $mort, 'explanation' => XpReportCalculateur::LIBELLE_CREATION, 'xp_gain' => 17]);
        ExperienceGainFactory::createOne(['personnage' => $mort, 'explanation' => 'Participation', 'xp_gain' => 8]);

        return $mort;
    }

    public function testTiersVersUnPersonnageDuMemeJoueur(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $nouveau = PersonnageFactory::createOne(['user' => $joueur, 'xp' => 10]);

        $report = $service->reporter($mort, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur);

        static::assertSame(3, $report->getXpReporte());
        static::assertSame(8, $report->getXpBase());
        $this->em()->clear();
        $apres = $this->em()->find(Personnage::class, $nouveau->getId());
        static::assertNotNull($apres);
        static::assertSame(13, $apres->getXp());
        $libelle = self::nonNull($apres->getExperienceGains()->first())->getExplanation();
        static::assertStringStartsWith(XpReportCalculateur::PREFIXE_REPORT, $libelle);
        static::assertStringEndsWith(\sprintf('(perso %d, tiers)', $mort->getId()), $libelle);
        static::assertNotEmpty($this->em()->getRepository(LogAction::class)->findBy(['type' => LogActionType::XP_REPORT->value]));
    }

    public function testMoitiePourUnHeritierSansJoueur(): void
    {
        $service = $this->service();
        $mort = $this->mort(UserFactory::createOne());
        $heritier = PersonnageFactory::createOne(['user' => null, 'xp' => 20]);

        $report = $service->reporter($mort, $heritier, XpReportCalculateur::MODE_MOITIE, UserFactory::createOne());

        static::assertSame(4, $report->getXpReporte());
    }

    public function testRefuseUnMortVivant(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $vivant = PersonnageFactory::createOne(['user' => $joueur, 'vivant' => true]);
        $nouveau = PersonnageFactory::createOne(['user' => $joueur]);

        $this->expectException(XpReportException::class);
        $service->reporter($vivant, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur);
    }

    public function testUnSeulReportParMortEtParBeneficiaire(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $premier = PersonnageFactory::createOne(['user' => $joueur]);
        $second = PersonnageFactory::createOne(['user' => $joueur]);
        $service->reporter($mort, $premier, XpReportCalculateur::MODE_TIERS, $joueur);

        $this->refuse(static fn () => $service->reporter($mort, $second, XpReportCalculateur::MODE_TIERS, $joueur));

        $autreMort = $this->mort($joueur);
        $this->expectException(XpReportException::class);
        $service->reporter($autreMort, $premier, XpReportCalculateur::MODE_TIERS, $joueur);
    }

    public function testTiersRefuseVersUnAutreJoueur(): void
    {
        $service = $this->service();
        $mort = $this->mort(UserFactory::createOne());
        $autre = PersonnageFactory::createOne(['user' => UserFactory::createOne()]);

        $this->expectException(XpReportException::class);
        $service->reporter($mort, $autre, XpReportCalculateur::MODE_TIERS, null);
    }

    public function testParticipationPasseeRefuseeSaufForcageAvecMotif(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $nouveau = PersonnageFactory::createOne(['user' => $joueur]);
        $gnPasse = GnFactory::createOne(['date_debut' => new DateTime('-1 year')]);
        ParticipantFactory::createOne(['gn' => $gnPasse, 'personnage' => $nouveau, 'user' => $joueur]);

        $this->refuse(static fn () => $service->reporter($mort, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur));
        $this->refuse(static fn () => $service->reporter($mort, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur, forcer: true, motif: '  '));

        $report = $service->reporter($mort, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur, forcer: true, motif: 'Erreur de saisie');
        static::assertTrue($report->isForce());
    }

    public function testGnFuturAutorise(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $nouveau = PersonnageFactory::createOne(['user' => $joueur]);
        $gnFutur = GnFactory::createOne(['date_debut' => new DateTime('+6 months')]);
        ParticipantFactory::createOne(['gn' => $gnFutur, 'personnage' => $nouveau, 'user' => $joueur]);

        $report = $service->reporter($mort, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur);

        static::assertFalse($report->isForce());
    }

    public function testAnnulationRetireLeBonusEtLibereLeMortEtLeBeneficiaire(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $nouveau = PersonnageFactory::createOne(['user' => $joueur, 'xp' => 10]);
        $report = $service->reporter($mort, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur);
        $gainId = self::nonNull($report->getExperienceGain())->getId();

        $this->refuse(static fn () => $service->annuler($report, $joueur, ''));

        $service->annuler($report, $joueur, 'Report erroné');

        $this->em()->clear();
        static::assertSame(10, self::nonNull($this->em()->find(Personnage::class, $nouveau->getId()))->getXp());
        static::assertSame(25, self::nonNull($this->em()->find(Personnage::class, $mort->getId()))->getXp());
        static::assertCount(0, $this->usagesDuMort($mort));
        static::assertTrue(self::nonNull($this->em()->find(ExperienceGain::class, $gainId))->isDeleted());
        static::assertCount(0, $this->em()->getRepository(XpReport::class)->findAll());
        static::assertNotEmpty($this->em()->getRepository(LogAction::class)->findBy(['type' => LogActionType::XP_REPORT_ANNULE->value]));

        // Le mort peut de nouveau transmettre.
        $mortRecharge = $this->em()->find(Personnage::class, $mort->getId());
        $nouveauRecharge = $this->em()->find(Personnage::class, $nouveau->getId());
        static::assertNotNull($mortRecharge);
        $nouveauReport = $service->reporter(self::nonNull($mortRecharge), self::nonNull($nouveauRecharge), XpReportCalculateur::MODE_TIERS, $mortRecharge->getUser());
        static::assertCount(1, $this->em()->getRepository(XpReport::class)->findAll());
        static::assertSame(0, $mortRecharge->getXp());
        static::assertSame(25, $nouveauReport->getXpVide());
        static::assertCount(1, $this->usagesDuMort($mort));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modesDeRetrait')]
    public function testRetirerLeGainDuBonusSupprimeAussiLeReport(string $mode): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $nouveau = PersonnageFactory::createOne(['user' => $joueur, 'xp' => 10]);
        $report = $service->reporter($mort, $nouveau, XpReportCalculateur::MODE_TIERS, $joueur);
        $gain = $report->getExperienceGain();

        // Retrait direct du gain (historique admin) : le report ne doit pas survivre.
        static::getContainer()->get(RetraitXpService::class)->retirer(self::nonNull($gain), $mode, 'Retrait manuel');

        $this->em()->clear();
        static::assertSame(10, self::nonNull($this->em()->find(Personnage::class, $nouveau->getId()))->getXp());
        static::assertCount(0, $this->em()->getRepository(XpReport::class)->findAll());
        // Le mort retrouve son XP une seule fois.
        static::assertSame(25, self::nonNull($this->em()->find(Personnage::class, $mort->getId()))->getXp());
        static::assertCount(0, $this->usagesDuMort($mort));
    }

    /** @return iterable<string, array{string}> */
    public static function modesDeRetrait(): iterable
    {
        yield 'suppression logique' => [RetraitXpService::MODE_SOFT];
        yield 'suppression définitive' => [RetraitXpService::MODE_HARD];
    }

    /** @return list<ExperienceUsage> */
    private function usagesDuMort(Personnage $mort): array
    {
        return $this->em()->getRepository(ExperienceUsage::class)->findBy(['personnage' => $mort->getId()]);
    }

    /** @return iterable<string, array{string}> */
    public static function modesDeReport(): iterable
    {
        yield 'tiers' => [XpReportCalculateur::MODE_TIERS];
        yield 'moitié' => [XpReportCalculateur::MODE_MOITIE];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modesDeReport')]
    public function testLeReportVideLXpDuMortParUnUsageQuiNommeLeBeneficiaire(string $mode): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $beneficiaire = PersonnageFactory::createOne(['user' => $joueur, 'xp' => 10]);

        $report = $service->reporter($mort, $beneficiaire, $mode, $joueur);

        $this->em()->clear();
        $mortApres = $this->em()->find(Personnage::class, $mort->getId());
        static::assertNotNull($mortApres);
        static::assertSame(0, $mortApres->getXp());
        // Le total acquis ne bouge pas : le débit est un usage, pas un gain retiré.
        static::assertSame(25, $mortApres->getXpTotal());
        $usages = $this->usagesDuMort($mort);
        static::assertCount(1, $usages);
        $debit = $usages[0];
        static::assertSame(25, $debit->getXpUse());
        static::assertNull($debit->getCompetence());
        static::assertSame($beneficiaire->getId(), $debit->getPersonnageDonataire()?->getId());
        static::assertStringEndsWith(\sprintf('(perso %d)', $beneficiaire->getId()), (string) $debit->getExplanation());
        static::assertSame($debit->getLibelle(), $debit->getExplanation());

        $reportApres = $this->em()->find(XpReport::class, $report->getId());
        static::assertNotNull($reportApres);
        static::assertSame($debit->getId(), $reportApres->getExperienceUsage()?->getId());
        static::assertSame(25, $reportApres->getXpVide());
        // Le montant transmis est calculé sur les gains, avant le débit.
        static::assertSame(XpReportCalculateur::MODE_TIERS === $mode ? 3 : 4, $reportApres->getXpReporte());
        static::assertSame(8, (new XpReportCalculateur())->base(self::nonNull($mortApres)));
    }

    public function testUnMortSansXpNEstPasDebite(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $mort->setXp(0);
        $this->em()->flush();
        $beneficiaire = PersonnageFactory::createOne(['user' => $joueur, 'xp' => 10]);

        $report = $service->reporter($mort, $beneficiaire, XpReportCalculateur::MODE_TIERS, $joueur);

        static::assertNull($report->getExperienceUsage());
        static::assertNull($report->getXpVide());
        static::assertSame(13, $beneficiaire->getXp());
        $this->em()->clear();
        static::assertSame(0, self::nonNull($this->em()->find(Personnage::class, $mort->getId()))->getXp());
        static::assertCount(0, $this->usagesDuMort($mort));

        // L'annulation ne rend rien au mort.
        $service->annuler(self::nonNull($this->em()->find(XpReport::class, $report->getId())), $joueur, 'Erreur');
        $this->em()->clear();
        static::assertSame(0, self::nonNull($this->em()->find(Personnage::class, $mort->getId()))->getXp());
    }

    public function testLAnnulationAjouteLXpVideAuSoldeActuelDuMort(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $beneficiaire = PersonnageFactory::createOne(['user' => $joueur, 'xp' => 10]);
        $report = $service->reporter($mort, $beneficiaire, XpReportCalculateur::MODE_TIERS, $joueur);

        // Un gain arrivé entre-temps reste acquis.
        $mort->setXp(2);
        $this->em()->flush();
        $service->annuler($report, $joueur, 'Erreur');

        $this->em()->clear();
        static::assertSame(27, self::nonNull($this->em()->find(Personnage::class, $mort->getId()))->getXp());
    }

    public function testUneDeclarationNeDebitePasLeMort(): void
    {
        $service = $this->service();
        $joueur = UserFactory::createOne();
        $mort = $this->mort($joueur);
        $beneficiaire = PersonnageFactory::createOne(['user' => $joueur, 'xp' => 10]);

        $report = $service->declarer($mort, $beneficiaire, XpReportCalculateur::MODE_TIERS, 3, 'Versé à la main', $joueur);

        static::assertNull($report->getExperienceUsage());
        $this->em()->clear();
        static::assertSame(25, self::nonNull($this->em()->find(Personnage::class, $mort->getId()))->getXp());
        static::assertCount(0, $this->usagesDuMort($mort));
    }
}
