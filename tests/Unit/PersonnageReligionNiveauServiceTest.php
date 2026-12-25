<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Tests\Support\NonNull;
use App\Entity\Billet;
use App\Entity\Gn;
use App\Entity\LogAction;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnagesReligions;
use App\Entity\Religion;
use App\Entity\ReligionLevel;
use App\Repository\LogActionRepository;
use App\Repository\ReligionLevelRepository;
use App\Service\PersonnageReligionNiveauService;
use App\Service\PersonnageService;
use DateTime;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/** REL-03 : règle de refus, sans base (la fenêtre « depuis le début du dernier GN joué » est vérifiée ici). */
#[Group('REL-03')]
final class PersonnageReligionNiveauServiceTest extends TestCase
{
    use NonNull;

    /** @var array<int, ReligionLevel> */
    private array $niveaux = [];

    /** @var list<array{0: int, 1: ?\DateTimeInterface}> appels reçus par le dépôt de logs */
    private array $appels = [];

    private int $logsExistants = 0;

    protected function setUp(): void
    {
        $this->appels = [];
        $this->logsExistants = 0;
        foreach ([1, 2, 3] as $index) {
            $this->niveaux[$index] = (new ReligionLevel())->setIndex($index);
            $this->setId($this->niveaux[$index], $index);
        }
    }

    public function testLaFenetreCommenceAuDebutDuDernierGnJoue(): void
    {
        $personnage = $this->personnage();
        $this->jouer($personnage, new DateTime('-90 days'), true);
        $this->jouer($personnage, new DateTime('-10 days'), true);
        $this->jouer($personnage, new DateTime('-5 days'), false); // sans billet : pas joué
        $this->jouer($personnage, new DateTime('+20 days'), true); // pas encore commencé
        $lien = $this->lier($personnage, 1);

        self::assertNull($this->service()->refus($personnage, $lien, 1));

        self::assertSame(1, \count($this->appels));
        self::assertEqualsWithDelta((new DateTime('-10 days'))->getTimestamp(), self::nonNull($this->appels[0][1])->getTimestamp(), 5);
    }

    public function testSansGnJoueLaFenetreCourtDepuisToujours(): void
    {
        $personnage = $this->personnage();
        $lien = $this->lier($personnage, 1);

        self::assertNull($this->service()->refus($personnage, $lien, 1));
        self::assertNull($this->appels[0][1]);
    }

    public function testUneModificationDejaFaiteRefuse(): void
    {
        $personnage = $this->personnage();
        $lien = $this->lier($personnage, 1);
        $this->logsExistants = 1;

        self::assertStringContainsString('déjà modifié', (string) $this->service()->refus($personnage, $lien, 1));
    }

    public function testUnSautDeDeuxPaliersEtLesLimitesSontRefuses(): void
    {
        $personnage = $this->personnage();
        $lien = $this->lier($personnage, 1);
        $service = $this->service();

        self::assertNotNull($service->refus($personnage, $lien, 2));
        self::assertNotNull($service->refus($personnage, $lien, -1), 'pas de niveau sous Pratiquant');
        self::assertNull($service->refus($personnage, $lien, 1));
    }

    public function testUnPersonnageMortEstRefuse(): void
    {
        $personnage = $this->personnage();
        $personnage->setVivant(false);

        self::assertNotNull($this->service()->refus($personnage, $this->lier($personnage, 1), 1));
    }

    public function testUneReligionVerrouilleeOuSansEstRefusee(): void
    {
        $personnage = $this->personnage();
        $lien = $this->lier($personnage, 1);
        $lien->setVerrouille(true);
        self::assertNotNull($this->service()->refus($personnage, $lien, 1));

        $sans = $this->lier($this->personnage(), 1, 'Sans');
        self::assertNotNull($this->service()->refus(self::nonNull($sans->getPersonnage()), $sans, 1));
    }

    public function testDevenirFanatiqueAvecUneAutreReligionEstRefuse(): void
    {
        $personnage = $this->personnage();
        $lien = $this->lier($personnage, 2);
        $this->lier($personnage, 1);

        self::assertNotNull($this->service()->refus($personnage, $lien, 1));
    }

    public function testUnSecondFerventEstRefuse(): void
    {
        $personnage = $this->personnage();
        $this->lier($personnage, 2);
        $lien = $this->lier($personnage, 1);

        self::assertNotNull($this->service()->refus($personnage, $lien, 1));
    }

    public function testAppliquerVerrouilleLePersonnageEtReverifieDansLaTransaction(): void
    {
        $personnage = $this->personnage();
        $lien = $this->lier($personnage, 1);
        $this->logsExistants = 1; // une autre requête vient de prendre la modification

        $manager = $this->createMock(EntityManagerInterface::class);
        $manager
            ->expects(self::once())
            ->method('wrapInTransaction')
            ->willReturnCallback(static fn (callable $f): mixed => $f());
        $manager->expects(self::once())->method('lock')->with($personnage, LockMode::PESSIMISTIC_WRITE);
        $manager->expects(self::never())->method('persist');

        $this->expectException(InvalidArgumentException::class);
        try {
            $this->service($manager)->appliquer($personnage, $lien, 1, null);
        } finally {
            self::assertSame(1, self::nonNull($lien->getReligionLevel())->getIndex());
            self::assertCount(1, $this->appels, 'refus() rejoué dans la transaction');
        }
    }

    public function testAppliquerJournaliseAvecLaDateDonnee(): void
    {
        $personnage = $this->personnage();
        $lien = $this->lier($personnage, 1);
        $maintenant = new DateTime('2026-06-01 12:00:00');

        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('wrapInTransaction')->willReturnCallback(static fn (callable $f): mixed => $f());
        $manager->expects(self::once())->method('lock');
        $manager
            ->expects(self::once())
            ->method('persist')
            ->with(self::callback(
                static fn (object $log): bool => (
                    $log instanceof LogAction
                    && self::nonNull($log->getDate())->format('c') === $maintenant->format('c')
                    && 2 === self::nonNull($log->getData())['data']['nouveau_niveau']
                    && 1 === self::nonNull($log->getData())['data']['ancien_niveau']
                    && 7 === self::nonNull($log->getData())['data']['personnage_id']
                ),
            ));

        $this->service($manager)->appliquer($personnage, $lien, 1, null, $maintenant);

        self::assertSame(2, self::nonNull($lien->getReligionLevel())->getIndex());
    }

    private function service(?EntityManagerInterface $entityManager = null): PersonnageReligionNiveauService
    {
        $logs = $this->createStub(LogActionRepository::class);
        $logs->method('hasModificationNiveauReligion')->willReturnCallback(function (int $id, $depuis): bool {
            $this->appels[] = [$id, $depuis];

            return $this->logsExistants > 0;
        });
        $niveaux = $this->createStub(ReligionLevelRepository::class);
        $niveaux->method('findOneBy')->willReturnCallback(fn (array $criteres): ?ReligionLevel => $this->niveaux[$criteres['index']] ?? null);

        return new PersonnageReligionNiveauService($entityManager ?? $this->createStub(EntityManagerInterface::class), $logs, $niveaux, $this->createStub(PersonnageService::class));
    }

    private function personnage(): Personnage
    {
        $personnage = new Personnage();
        $personnage->setVivant(true);
        $this->setId($personnage, 7);

        return $personnage;
    }

    private function lier(Personnage $personnage, int $niveau, string $religion = 'Mitra'): PersonnagesReligions
    {
        static $sequence = 100;
        $lien = (new PersonnagesReligions())
            ->setPersonnage($personnage)
            ->setReligion((new Religion())->setLabel($religion))
            ->setReligionLevel($this->niveaux[$niveau]);
        $this->setId(self::nonNull($lien->getReligion()), $sequence + 1000);
        $this->setId($lien, ++$sequence);
        $personnage->addPersonnagesReligions($lien);

        return $lien;
    }

    private function jouer(Personnage $personnage, DateTime $debut, bool $billet): void
    {
        $gn = (new Gn())->setDateDebut($debut);
        $participant = (new Participant())
            ->setGn($gn)
            ->setPersonnage($personnage);
        if ($billet) {
            $participant->setBillet(new Billet());
        }
        $personnage->addParticipant($participant);
    }

    private function setId(object $objet, int $id): void
    {
        $propriete = new ReflectionProperty($objet, 'id');
        $propriete->setValue($objet, $id);
    }
}
