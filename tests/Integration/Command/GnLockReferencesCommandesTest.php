<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Support\NonNull;
use App\Entity\Competence;
use App\Entity\Construction;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageSecondaire;
use App\Entity\PersonnageSecondaireCompetence;
use App\Entity\PersonnagesReligions;
use App\Service\PersonnageVerrouillageGnService;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\GenresDeReference;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\ReligionLevelFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Commandes de verrouillage qui s'appuient sur des données de référence : elles les retrouvent par libellé ou rang
 * (jamais par un identifiant écrit en dur) et échouent avec un message clair quand elles manquent.
 */
#[Group('integration')]
#[Group('GN-02')]
final class GnLockReferencesCommandesTest extends KernelTestCase
{
    use NonNull;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLesSanctuairesDonnentLeNiveauDeRangUnQuelqueSoitSonIdentifiant(): void
    {
        // Un niveau d'identifiant quelconque : seul son rang compte
        ReligionLevelFactory::createOne(['index' => 3]);
        $pratiquant = ReligionLevelFactory::createOne(['index' => PersonnageVerrouillageGnService::RELIGION_NIVEAU_SANCTUAIRE_INDEX]);
        $mitra = ReligionFactory::createOne(['label' => 'Mitra']);
        $groupe = GroupeFactory::createOne();
        $construction = (new Construction())
            ->setLabel('Sanctuaire')
            ->setDefense(0);
        $this->em->persist($construction);
        TerritoireFactory::createOne(['groupe' => $groupe, 'sanctuaireReligion' => $mitra])->addConstruction($construction);
        $personnage = PersonnageFactory::createOne(['groupe' => $groupe]);
        $this->em->flush();
        $this->em->clear();

        $tester = $this->commande('app:gn-lock-give-sanctuaire-effect');
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->em->clear();
        $liens = $this->em->getRepository(PersonnagesReligions::class)->findBy(['personnage' => $personnage->getId()]);
        static::assertCount(1, $liens);
        static::assertSame($pratiquant->getId(), $liens[0]->getReligionLevel()?->getId());
    }

    public function testLesSanctuairesSansNiveauDeReferenceEchouentClairement(): void
    {
        $mitra = ReligionFactory::createOne(['label' => 'Mitra']);
        $groupe = GroupeFactory::createOne();
        $construction = (new Construction())
            ->setLabel('Sanctuaire')
            ->setDefense(0);
        $this->em->persist($construction);
        TerritoireFactory::createOne(['groupe' => $groupe, 'sanctuaireReligion' => $mitra])->addConstruction($construction);
        PersonnageFactory::createOne(['groupe' => $groupe]);
        $this->em->flush();
        $this->em->clear();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Niveau de religion de rang 1 introuvable');
        $this->commande('app:gn-lock-give-sanctuaire-effect')->execute([]);
    }

    public function testLePersonnageParDefautEstCreeAvecLesReferencesRetrouveesParLibelle(): void
    {
        $secondaire = $this->referencesParDefaut();
        $gn = GnFactory::createOne(['actif' => true, 'xp_creation' => 20]);
        $user = UserFactory::createOne(['username' => 'Joueur sans fiche']);
        $participant = ParticipantFactory::createOne(['gn' => $gn, 'user' => $user, 'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn])]);
        $this->em->flush();
        $this->em->clear();

        $tester = $this->commande('app:gn-lock-set-default-character');
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->em->clear();
        $participant = $this->em->find(Participant::class, $participant->getId());
        $personnage = $participant?->getPersonnage();
        static::assertNotNull($personnage);
        static::assertSame('soldat', mb_strtolower($personnage->getClasse()->getLabelMasculin()));
        static::assertSame('Jeune', $personnage->getAge()->getLabel());
        static::assertContains($personnage->getGenre()->getLabel(), ['Masculin', 'Feminin']);
        static::assertSame('Joueur sans fiche', $personnage->getNom());
        static::assertNotNull($participant);
        static::assertSame($secondaire->getId(), $participant->getPersonnageSecondaire()?->getId());
    }

    /** Le coût de la compétence de l'archétype est débité du personnage créé, et relancer ne la redonne pas. */
    public function testLePersonnageParDefautRecoitLesCompetencesDeLArchetype(): void
    {
        $this->referencesParDefaut();
        $competence = CompetenceFactory::createOne();
        $archetype = self::nonNull($this->em->find(PersonnageSecondaire::class, PersonnageVerrouillageGnService::PERSONNAGE_SECONDAIRE_COMPETENCES_ID));
        $this->em->persist(
            (new PersonnageSecondaireCompetence())
                ->setPersonnageSecondaire($archetype)
                ->setCompetence($competence),
        );
        $gn = GnFactory::createOne(['actif' => true, 'xp_creation' => 20]);
        $participant = ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::new(), 'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn])]);
        $this->em->flush();
        $this->em->clear();

        $tester = $this->commande('app:gn-lock-set-default-character');
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->em->clear();
        $personnage = self::nonNull($this->em->find(Participant::class, $participant->getId())?->getPersonnage());
        static::assertSame(
            [$competence->getId()],
            array_values(
                $personnage
                    ->getCompetences()
                    ->map(static fn (Competence $c): ?int => $c->getId())
                    ->toArray(),
            ),
        );
        static::assertLessThan(20, $personnage->getXp());
    }

    public function testLePersonnageParDefautSansClasseDeReferenceEchoueClairement(): void
    {
        $this->referencesParDefaut(avecClasse: false);
        $gn = GnFactory::createOne(['actif' => true]);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::new(), 'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn])]);
        $this->em->flush();
        $this->em->clear();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('classe « soldat »');
        $this->commande('app:gn-lock-set-default-character')->execute([]);
    }

    public function testSansArchetypeParDefautLePersonnageEstCreeSansErreurEtSansArchetype(): void
    {
        $this->referencesParDefaut(avecArchetypeParDefaut: false);
        $gn = GnFactory::createOne(['actif' => true, 'xp_creation' => 20]);
        $participant = ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::new(), 'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn])]);
        $this->em->flush();
        $this->em->clear();

        $tester = $this->commande('app:gn-lock-set-default-character');
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->em->clear();
        $participant = $this->em->find(Participant::class, $participant->getId());
        static::assertNotNull($participant?->getPersonnage());
        static::assertNull($participant->getPersonnageSecondaire());
    }

    public function testSansParticipantAServirLesReferencesNeSontPasExigees(): void
    {
        GnFactory::createOne(['actif' => true]);

        $tester = $this->commande('app:gn-lock-set-default-character');
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
    }

    public function testLaLangueParDefautEstRetrouveeParSonLibelle(): void
    {
        $aquilonien = LangueFactory::createOne(['label' => 'Aquilonien']);
        $gn = GnFactory::createOne(['actif' => true]);
        $personnage = PersonnageFactory::createOne(['groupe' => GroupeFactory::createOne()]);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $personnage, 'user' => UserFactory::new()]);
        $this->em->flush();
        $this->em->clear();

        $tester = $this->commande('app:gn-lock-set-default-langue');
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->em->clear();
        $langues = array_map(static fn ($lien): ?int => $lien->getLangue()?->getId(), $this->em->find(Personnage::class, $personnage->getId())?->getPersonnageLangues()->toArray() ?? []);
        static::assertContains($aquilonien->getId(), $langues);
    }

    private function referencesParDefaut(bool $avecClasse = true, bool $avecArchetypeParDefaut = true): PersonnageSecondaire
    {
        // Des enregistrements d'identifiants quelconques occupent les premiers rangs : rien ne doit en dépendre
        ClasseFactory::createOne(['label_masculin' => 'Autre']);
        AgeFactory::createOne(['label' => 'Vieux']);
        $soldat = $avecClasse ? ClasseFactory::createOne(['label_masculin' => 'Soldat', 'label_feminin' => 'Soldate']) : ClasseFactory::createOne();
        AgeFactory::createOne(['label' => 'Jeune']);
        // Genres insérés avec leurs libellés de référence
        GenresDeReference::genre($this->em, 1);
        GenresDeReference::genre($this->em, 2);
        // Archétypes de référence aux identifiants fixés par les constantes du service
        $this->em->flush();
        $secondaire = null;
        $ids = $avecArchetypeParDefaut ? [PersonnageVerrouillageGnService::PERSONNAGE_SECONDAIRE_PAR_DEFAUT_ID] : [];
        foreach ([...$ids, PersonnageVerrouillageGnService::PERSONNAGE_SECONDAIRE_COMPETENCES_ID] as $id) {
            $this->em->getConnection()->insert('personnage_secondaire', ['id' => $id, 'classe_id' => $soldat->getId(), 'discr' => 'extended']);
            $secondaire ??= $this->em->find(PersonnageSecondaire::class, $id);
        }
        TerritoireFactory::createOne();

        return self::nonNull($secondaire);
    }

    private function commande(string $nom): CommandTester
    {
        static::assertNotNull(self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find($nom));
    }
}
