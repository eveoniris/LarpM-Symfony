<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Age;
use App\Entity\Competence;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\GroupeGn;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\RenommeHistory;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Commandes de reprise de données : sans --apply elles ne font que simuler (rien n'est écrit), avec --apply elles
 * écrivent ce que la simulation annonçait. Les règles de calcul sont testées par ailleurs (GroupePlacesTest,
 * PersonnageLangueDedoublonnageTest, VieillissementTest).
 */
// @mago-expect lint:too-many-methods
#[Group('integration')]
final class ReprisesDonneesCommandesTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testPlacesRepriseFixeLaLimiteDesGroupesQuiDebordentSeulementAvecApply(): void
    {
        $gn = GnFactory::createOne(['placesParGroupe' => 1]);
        $groupeGn = GroupeGnFactory::createOne(['gn' => $gn]);
        foreach ([1, 2] as $_) {
            ParticipantFactory::createOne(['gn' => $gn, 'groupeGn' => $groupeGn, 'user' => UserFactory::new()]);
        }
        $this->em->clear();

        $simulation = $this->executer('app:groupes:places-reprise', ['--gn' => (string) $gn->getId()]);
        static::assertStringContainsString('fixer la limite à 2', $simulation);
        static::assertNull($this->relire(GroupeGn::class, $groupeGn->getId())->getPlacesMax());

        $this->executer('app:groupes:places-reprise', ['--gn' => (string) $gn->getId(), '--apply' => true]);
        static::assertSame(2, $this->relire(GroupeGn::class, $groupeGn->getId())->getPlacesMax());
    }

    public function testPlacesRepriseRefuseUnGnInconnu(): void
    {
        $tester = $this->commande('app:groupes:places-reprise');
        $tester->execute(['--gn' => '999999999']);

        static::assertSame(1, $tester->getStatusCode());
    }

    public function testLeDedoublonnageDesLanguesGardeLaSourceQuiPrimeSeulementAvecApply(): void
    {
        $personnage = PersonnageFactory::createOne();
        $langue = LangueFactory::createOne();
        $garde = $this->langue($personnage, $langue, 'ORIGINE');
        $doublon = $this->langue($personnage, $langue, 'ACHAT');
        $this->em->clear();

        static::assertStringContainsString('1 doublon(s) seraient supprimés', $this->executer('app:langues:dedoublonner', []));
        static::assertSame(2, $this->em->getRepository(PersonnageLangues::class)->count(['personnage' => $personnage->getId()]));

        $this->em->clear();
        static::assertStringContainsString('1 doublon(s) supprimé(s)', $this->executer('app:langues:dedoublonner', ['--apply' => true]));
        $this->em->clear();
        static::assertNotNull($this->em->find(PersonnageLangues::class, $garde->getId()));
        static::assertNull($this->em->find(PersonnageLangues::class, $doublon->getId()));
    }

    public function testLeRecalculDeRenommeeAligneLaColonneSurLHistoriqueSeulementAvecApply(): void
    {
        $personnage = PersonnageFactory::createOne();
        foreach ([[3, 'LH12 - Soie'], [2, 'Bonus']] as [$points, $explication]) {
            $this->em->persist(
                (new RenommeHistory())
                    ->setPersonnage($personnage)
                    ->setRenomme($points)
                    ->setExplication($explication)
                    ->setDate(new \DateTime()),
            );
        }
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE personnage SET renomme = 1 WHERE id = :id', ['id' => $personnage->getId()]);

        static::assertStringContainsString('Simulation : 1 personnage(s) à corriger', $this->executer('app:renomme:recalculer', []));
        static::assertSame(1, $this->colonneRenomme($personnage->getId()));

        static::assertStringContainsString('1 personnage(s) corrigé(s)', $this->executer('app:renomme:recalculer', ['--apply' => true]));
        static::assertSame(5, $this->colonneRenomme($personnage->getId()));
    }

    public function testLeVieillissementEnLigneDeCommandeAccepteSesArgumentsEtSignaleUneRelance(): void
    {
        $this->em->getConnection()->insert('age', ['id' => 5, 'label' => 'Vieux', 'enableCreation' => 0, 'minimumValue' => 0, 'discr' => 'extended']);
        GnFactory::createOne(['date_jeu' => 900, 'date_fin' => new \DateTime('-1 month')]);
        $doyen = PersonnageFactory::createOne(['ageReel' => 50, 'age' => $this->em->find(Age::class, 5)]);
        $this->em->clear();

        $sortie = $this->executer('app:vieillir-personnages', ['year' => '4', 'dieage' => '54']);
        static::assertStringContainsString('vieilli(s) de 4 ans', $sortie);
        static::assertStringContainsString(\sprintf('Le personnage %d est mort de vieillesse', $doyen->getId()), $sortie);
        static::assertStringContainsString('1 mort(s) de vieillesse', $sortie);

        $relance = $this->executer('app:vieillir-personnages', ['year' => '4', 'dieage' => '54']);
        static::assertStringContainsString('Vieillissement déjà fait pour ce GN', $relance);

        $force = $this->executer('app:vieillir-personnages', ['year' => '4', 'dieage' => '54', 'force' => 'oui']);
        static::assertStringNotContainsString('Vieillissement déjà fait pour ce GN', $force);
    }

    public function testLeRetraitDeCompetenceSimuleParDefautPuisRendLXpDepense(): void
    {
        // 20 gagnés, 6 dépensés pour la compétence retirée, 4 pour une autre : 10 restants.
        $personnage = PersonnageFactory::createOne();
        $competence = $this->competenceDe($personnage);
        $this->gain($personnage, 20, 'XP de création');
        $this->usage($personnage, $competence, 6);
        $this->usage($personnage, CompetenceFactory::createOne(), 4);
        $this->fixerXp($personnage, 10);
        $arguments = ['personnage_id' => (string) $personnage->getId(), 'competence_id' => (string) $competence->getId()];

        $simulation = $this->executer('app:gn-remove-learning', $arguments);
        static::assertStringContainsString('Nouveau XP simulé : 16', $simulation);
        static::assertSame(10, $this->xp($personnage->getId()));
        static::assertSame(1, $this->competences($personnage->getId(), $competence->getId()));

        $application = $this->executer('app:gn-remove-learning', $arguments + ['--apply' => true]);
        static::assertStringContainsString(\sprintf('Nouveau XP du personnage %d : 16', $personnage->getId()), $application);
        static::assertSame(16, $this->xp($personnage->getId()));
        static::assertSame(0, $this->competences($personnage->getId(), $competence->getId()));
    }

    public function testLeRetraitApresUnRetraitParLInterfaceGardeLesAutresRemboursements(): void
    {
        // La compétence a déjà été retirée par l'interface : son usage (6) est resté et un remboursement de 6 a été donné
        // (libellé « Suppression de la compétence Famille - Niveau »). Le personnage a aussi un remboursement d'une autre
        // famille (3), un d'un autre niveau de la même famille (4) et un gain retiré (5, hors XP). XP : 20.
        $personnage = PersonnageFactory::createOne();
        $competence = $this->competenceDe($personnage);
        $autre = CompetenceFactory::createOne();
        $autreNiveau = CompetenceFactory::createOne(['competenceFamily' => $competence->getCompetenceFamily()]);
        $this->gain($personnage, 20, 'XP de création');
        foreach ([[$competence, 6], [$autre, 3], [$autreNiveau, 4]] as [$retiree, $xp]) {
            $this->gain($personnage, $xp, 'Suppression de la compétence ' . $retiree->getLabel());
            $this->usage($personnage, $retiree, $xp);
        }
        $this->gain($personnage, 5, 'Bonus retiré', retire: true);
        $this->fixerXp($personnage, 20);

        // Usage et remboursement de la compétence s'annulent : l'XP reste à 20. L'ancien recalcul complet donnait 18
        // (remboursements perdus, gain retiré réintégré) et un motif par famille aurait aussi repris le remboursement de 4.
        $application = $this->executer('app:gn-remove-learning', [
            'personnage_id' => (string) $personnage->getId(),
            'competence_id' => (string) $competence->getId(),
            '--apply' => true,
        ]);

        static::assertStringContainsString(\sprintf('Nouveau XP du personnage %d : 20', $personnage->getId()), $application);
        static::assertSame(20, $this->xp($personnage->getId()));
    }

    private function competenceDe(Personnage $personnage): Competence
    {
        $competence = CompetenceFactory::createOne();
        $competence->addPersonnage($personnage);
        $personnage->addCompetence($competence);
        $this->em->flush();

        return $competence;
    }

    private function fixerXp(Personnage $personnage, int $xp): void
    {
        $this->em->getConnection()->executeStatement('UPDATE personnage SET xp = :xp WHERE id = :id', ['xp' => $xp, 'id' => $personnage->getId()]);
    }

    /** @param array<string, string|bool> $arguments */
    private function executer(string $nom, array $arguments): string
    {
        $tester = $this->commande($nom);
        $tester->execute($arguments);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }

    private function commande(string $nom): CommandTester
    {
        static::assertNotNull(self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find($nom));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function relire(string $classe, ?int $id): object
    {
        $this->em->clear();
        $entite = $this->em->find($classe, $id);
        static::assertNotNull($entite);

        return $entite;
    }

    private function langue(Personnage $personnage, \App\Entity\Langue $langue, string $source): PersonnageLangues
    {
        $personnageLangue = (new PersonnageLangues())
            ->setPersonnage($personnage)
            ->setLangue($langue)
            ->setSource($source);
        $this->em->persist($personnageLangue);
        $this->em->flush();

        return $personnageLangue;
    }

    private function gain(Personnage $personnage, int $xp, string $explication, bool $retire = false): void
    {
        $this->em->persist(
            (new ExperienceGain())
                ->setPersonnage($personnage)
                ->setXpGain($xp)
                ->setExplanation($explication)
                ->setOperationDate(new \DateTime())
                ->setDeletedAt($retire ? new \DateTime() : null),
        );
        $this->em->flush();
    }

    private function usage(Personnage $personnage, Competence $competence, int $xp): void
    {
        $this->em->persist(
            (new ExperienceUsage())
                ->setPersonnage($personnage)
                ->setCompetence($competence)
                ->setXpUse($xp)
                ->setOperationDate(new \DateTime()),
        );
        $this->em->flush();
    }

    private function xp(?int $id): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT xp FROM personnage WHERE id = :id', ['id' => $id]);
    }

    private function colonneRenomme(?int $id): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT renomme FROM personnage WHERE id = :id', ['id' => $id]);
    }

    private function competences(?int $personnageId, ?int $competenceId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM personnages_competences WHERE personnage_id = :p AND competence_id = :c', ['p' => $personnageId, 'c' => $competenceId]);
    }
}
