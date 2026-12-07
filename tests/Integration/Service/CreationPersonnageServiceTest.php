<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Age;
use App\Entity\Personnage;
use App\Enum\PersonnageRoleType;
use App\Service\CreationPersonnageService;
use App\Service\XpReportCalculateur;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GenreFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Règles communes de création d'un personnage : XP de création + bonus de tranche (sans malus lié à l'âge du joueur),
 * âge réel et année de naissance dans la tranche, chronologies, refus de la voie hors GN.
 */
#[Group('integration')]
final class CreationPersonnageServiceTest extends KernelTestCase
{
    private CreationPersonnageService $creation;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->creation = static::getContainer()->get(CreationPersonnageService::class);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLaTrancheVaJusquALaVeilleDeLaSuivante(): void
    {
        $jeune = AgeFactory::createOne(['minimumValue' => 15]);
        AgeFactory::createOne(['minimumValue' => 25]);
        AgeFactory::createOne(['minimumValue' => 500, 'immortel' => true]);
        $gn = GnFactory::createOne(['date_jeu' => 1000]);

        static::assertSame(['min' => 976, 'max' => 985], $this->creation->bornesAnneeNaissance($jeune, $gn));
        static::assertNull($this->creation->bornesAnneeNaissance($jeune, GnFactory::createOne(['date_jeu' => null])));
    }

    public function testLXpEstCelleDuGnPlusLeBonusDeTrancheSansMalusDuJoueur(): void
    {
        $gn = GnFactory::createOne(['xp_creation' => 20]);
        // Joueur sans date de naissance : autrefois -10 XP
        $joueur = UserFactory::createOne();
        $personnage = $this->personnage(AgeFactory::createOne(['minimumValue' => 25, 'bonus' => 4]));

        static::assertNull($this->creation->initialiser($personnage, $joueur, gn: $gn));
        $this->em->flush();

        static::assertSame(24, $personnage->getXp());
        static::assertSame(
            [
                [XpReportCalculateur::LIBELLE_CREATION,  20],
                [XpReportCalculateur::LIBELLE_BONUS_AGE, 4],
            ],
            array_map(
                static fn ($gain): array => [$gain['explanation'], (int) $gain['xp_gain']],
                $this->em->getConnection()->fetchAllAssociative('SELECT explanation, xp_gain FROM experience_gain WHERE personnage_id = ? ORDER BY id', [$personnage->getId()]),
            ),
        );
        static::assertSame($personnage, $joueur->getPersonnage(), 'premier personnage : il devient le principal du joueur');
    }

    public function testLAnneeChoisieFixeLaNaissance(): void
    {
        $gn = GnFactory::createOne(['date_jeu' => 1000]);
        $personnage = $this->personnage(AgeFactory::createOne(['minimumValue' => 15]));
        AgeFactory::createOne(['minimumValue' => 25]);

        static::assertNull($this->creation->initialiser($personnage, UserFactory::createOne(), anneeNaissance: 980, gn: $gn));
        $this->em->flush();

        static::assertSame(20, $personnage->getAgeReel());
        static::assertSame(['Naissance' => 980], $this->chronologie($personnage));
    }

    #[TestWith([975])]
    #[TestWith([986])]
    public function testUneAnneeHorsTrancheEstRefusee(int $annee): void
    {
        $gn = GnFactory::createOne(['date_jeu' => 1000]);
        $personnage = $this->personnage(AgeFactory::createOne(['minimumValue' => 15]));
        AgeFactory::createOne(['minimumValue' => 25]);

        $erreur = $this->creation->initialiser($personnage, UserFactory::createOne(), anneeNaissance: $annee, gn: $gn);

        static::assertSame('L\'année de naissance doit être comprise entre 976 et 985 pour la tranche « ' . $personnage->getAge()->getLabel() . ' ».', $erreur);
        static::assertFalse($this->em->contains($personnage), 'rien n\'est préparé à l\'enregistrement');
    }

    public function testSansAnneeLAgeResteDansLaTranche(): void
    {
        $gn = GnFactory::createOne(['date_jeu' => 1000]);
        $personnage = $this->personnage(AgeFactory::createOne(['minimumValue' => 15]));
        AgeFactory::createOne(['minimumValue' => 17]);

        $this->creation->initialiser($personnage, UserFactory::createOne(), gn: $gn);
        $this->em->flush();

        static::assertContains($personnage->getAgeReel(), [15, 16]);
        static::assertSame(['Naissance' => 1000 - $personnage->getAgeReel()], $this->chronologie($personnage));
    }

    public function testUnAgeDejaFixeNEstPasEcrase(): void
    {
        $personnage = $this->personnage(AgeFactory::createOne(['minimumValue' => 15]))->setAgeReel(0);

        $this->creation->initialiser($personnage, UserFactory::createOne(), anneeNaissance: 1, gn: GnFactory::createOne());
        $this->em->flush();

        static::assertSame(0, $personnage->getAgeReel());
        static::assertSame([], $this->chronologie($personnage));
    }

    /** Seul le principal créé depuis une participation joue d'emblée le GN ; la langue du groupe est apprise. */
    #[TestWith([PersonnageRoleType::PRINCIPAL, true])]
    #[TestWith([PersonnageRoleType::RELEVE, false])]
    public function testLaParticipationNEstNoteeQuePourLePrincipal(PersonnageRoleType $role, bool $participation): void
    {
        $gn = GnFactory::createOne(['date_jeu' => 1000, 'xp_creation' => 30]);
        $joueur = UserFactory::createOne();
        $participant = ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $joueur,
            'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => GroupeFactory::createOne()]),
        ]);
        $personnage = $this->personnage(AgeFactory::createOne(['minimumValue' => 15]));

        static::assertNull($this->creation->initialiser($personnage, null, $participant, $role));
        $this->em->flush();

        static::assertSame($joueur->getId(), $personnage->getUser()?->getId());
        static::assertSame(30, $personnage->getXp());
        static::assertSame($participation, \array_key_exists('Participation ' . $gn->getLabel(), $this->chronologie($personnage)));
    }

    public function testLeGnDeReferenceEstLeDernierGnActifSansParticipation(): void
    {
        GnFactory::createOne(['actif' => true, 'date_debut' => new \DateTime('2026-01-01')]);
        $dernier = GnFactory::createOne(['actif' => true, 'date_debut' => new \DateTime('2026-06-01')]);
        GnFactory::createOne(['actif' => false, 'date_debut' => new \DateTime('2027-01-01')]);

        static::assertSame($dernier->getId(), $this->creation->gnDeReference()?->getId());
    }

    public function testHorsGnIlFautUnEtatCivilEtUneParticipationDansUnGroupe(): void
    {
        $joueur = UserFactory::createOne();
        static::assertStringContainsString('état civil', (string) $this->creation->refusHorsGn($joueur));

        $joueur->setEtatCivil(EtatCivilFactory::createOne());
        $gn = GnFactory::createOne();
        $joueur->addParticipant(ParticipantFactory::createOne(['gn' => $gn, 'user' => $joueur]));
        static::assertStringContainsString('dans un groupe', (string) $this->creation->refusHorsGn($joueur));

        $joueur->addParticipant(ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $joueur,
            'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => GroupeFactory::createOne()]),
        ]));
        static::assertNull($this->creation->refusHorsGn($joueur));
    }

    private function personnage(Age $age): Personnage
    {
        return (new Personnage())
            ->setNom('Conan')
            ->setVivant(true)
            ->setAge($age)
            ->setClasse(ClasseFactory::createOne())
            ->setGenre(GenreFactory::createOne())
            ->setTerritoire(TerritoireFactory::createOne());
    }

    /** @return array<string, int> événement => année */
    private function chronologie(Personnage $personnage): array
    {
        $lignes = $this->em->getConnection()->fetchAllKeyValue('SELECT evenement, annee FROM personnages_chronologie WHERE personnage_id = ?', [$personnage->getId()]);

        $chronologie = [];
        foreach ($lignes as $evenement => $annee) {
            $chronologie[(string) $evenement] = (int) $annee;
        }

        return $chronologie;
    }
}
