<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Age;
use App\Entity\Classe;
use App\Entity\Competence;
use App\Entity\CompetenceFamily;
use App\Entity\Genre;
use App\Entity\Personnage;
use App\Entity\PersonnageSecondaireCompetence;
use App\Entity\Gn;
use App\Entity\Level;
use App\Entity\Participant;
use App\Entity\PersonnageSecondaire;
use App\Repository\AgeRepository;
use App\Repository\ClasseRepository;
use App\Repository\GnRepository;
use App\Repository\ParticipantRepository;
use App\Repository\PersonnageRepository;
use App\Repository\ReligionLevelRepository;
use App\Repository\RenommeHistoryRepository;
use App\Repository\TerritoireRepository;
use App\Service\CompetenceService;
use App\Service\PersonnageService;
use App\Service\PersonnageVerrouillageGnService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Les données de référence des personnages par défaut sont retrouvées par libellé ou constante nommée,
 * avec une erreur explicite si elles manquent (sauf l'archétype par défaut du second personnage, facultatif), et seulement s'il y a un participant à servir.
 */
#[Group('unit')]
final class PersonnageVerrouillageGnServiceReferencesTest extends TestCase
{
    public function testSansParticipantAucuneReferenceNEstCherchee(): void
    {
        $classes = $this->createMock(ClasseRepository::class);
        $classes->expects($this->never())->method('findOneByLabel');

        $this->service($classes, [])->lockGnSetDefaultCharacter(new Gn());
    }

    public function testLaClasseParDefautEstCherchéeParLibelleEtSonAbsenceEstSignalee(): void
    {
        $classes = $this->createMock(ClasseRepository::class);
        $classes->expects($this->once())->method('findOneByLabel')->with('soldat')->willReturn(null);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Donnée de référence introuvable : classe « soldat »');

        $this->service($classes, [new Participant()], new PersonnageSecondaire())->lockGnSetDefaultCharacter(new Gn());
    }

    public function testLArchetypeParDefautAbsentEstSignaleParSonNumeroDeReference(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('archétype (PersonnageSecondaire) n°%d', PersonnageVerrouillageGnService::PERSONNAGE_SECONDAIRE_COMPETENCES_ID));

        $this->service($this->createStub(ClasseRepository::class), [new Participant()], null)->lockGnSetDefaultCharacter(new Gn());
    }

    public function testLeSecondPersonnageSansArchetypeParDefautNEstPasAttribueSansErreur(): void
    {
        $participant = new Participant();

        $this->service($this->createStub(ClasseRepository::class), [$participant], null)->lockGnSetDefaultSecondCharacter(new Gn());

        static::assertNull($participant->getPersonnageSecondaire());
    }

    public function testLeSecondPersonnageRecoitLArchetypeParDefautQuandIlExiste(): void
    {
        $participant = new Participant();
        $archetype = new PersonnageSecondaire();

        $this->service($this->createStub(ClasseRepository::class), [$participant], $archetype)->lockGnSetDefaultSecondCharacter(new Gn());

        static::assertSame($archetype, $participant->getPersonnageSecondaire());
    }

    /** Une compétence déjà connue n'est pas rajoutée ; les autres compétences de l'archétype le sont. */
    public function testLesCompetencesDeLArchetypeSontAjouteesSaufCellesDejaConnues(): void
    {
        $famille = (new CompetenceFamily())->setLabel('Armes');
        $connue = (new Competence())
            ->setCompetenceFamily($famille)
            ->setDescription('connue')
            ->setLevel((new Level())->setIndex(1));
        $nouvelle = (new Competence())
            ->setCompetenceFamily($famille)
            ->setDescription('nouvelle')
            ->setLevel((new Level())->setIndex(2));
        $archetype = new PersonnageSecondaire();
        foreach ([$connue, $nouvelle] as $competence) {
            $archetype->addPersonnageSecondaireCompetence(
                (new PersonnageSecondaireCompetence())
                    ->setCompetence($competence)
                    ->setPersonnageSecondaire($archetype),
            );
        }
        $personnage = new Personnage();
        $personnage->addCompetence($connue);
        $participant = (new Participant())->setPersonnage($personnage);

        $classes = $this->createStub(ClasseRepository::class);
        $classes->method('findOneByLabel')->willReturn(new Classe());
        $ages = $this->createStub(AgeRepository::class);
        $ages->method('findOneBy')->willReturn(new Age());
        $personnages = $this->createMock(PersonnageService::class);
        $personnages->expects($this->once())->method('addCompetence')->with($personnage, static::identicalTo($nouvelle));

        $this->service($classes, [$participant], $archetype, $personnages, $ages)->lockGnSetDefaultCharacter(new Gn());
    }

    /** @param list<Participant> $participants */
    private function service(
        ClasseRepository|Stub $classes,
        array $participants,
        ?PersonnageSecondaire $secondaire = null,
        ?PersonnageService $personnageService = null,
        ?AgeRepository $ages = null,
    ): PersonnageVerrouillageGnService {
        $participantRepository = $this->createStub(ParticipantRepository::class);
        $participantRepository->method('findAllWithoutPersonnage')->willReturn($participants);
        $participantRepository->method('findAllWithoutPersonnageSecondaire')->willReturn($participants);

        $secondaires = $this->createStub(EntityRepository::class);
        $secondaires->method('find')->willReturn($secondaire);
        $secondaires->method('findOneBy')->willReturn(new Genre());
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($secondaires);

        return new PersonnageVerrouillageGnService(
            $entityManager,
            new NullLogger(),
            $this->createStub(CompetenceService::class),
            $personnageService ?? $this->createStub(PersonnageService::class),
            $this->createStub(GnRepository::class),
            $participantRepository,
            $this->createStub(RenommeHistoryRepository::class),
            $this->createStub(ReligionLevelRepository::class),
            $this->createStub(TerritoireRepository::class),
            $classes,
            $ages ?? $this->createStub(AgeRepository::class),
            $this->createStub(PersonnageRepository::class),
        );
    }
}
