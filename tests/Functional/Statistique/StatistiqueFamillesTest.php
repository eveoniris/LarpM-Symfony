<?php

declare(strict_types=1);

namespace App\Tests\Functional\Statistique;

use App\Entity\Competence;
use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Level;
use App\Entity\Personnage;
use App\Service\Statistique\Familles;
use App\Service\StatistiqueDashboardService;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\GenreFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Indicateurs F1 à F4 et correction C4 (issue 272, décisions D1, D3, D5 et D6).
 */
#[Group('functional')]
class StatistiqueFamillesTest extends WebTestCase
{
    /** @var array<int, Level> */
    private array $levels = [];

    public function testUnPersonnageCompteUneFoisParFamilleASonNiveauMaximal(): void
    {
        static::createClient();
        $gn = GnFactory::createOne(['label' => 'Opus']);
        $soins = $this->famille('Guérison', [1, 2, 3]);
        $personnage = $this->inscrire($gn, $soins);
        // Deuxième participation du même personnage au même GN
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(), 'personnage' => $personnage]);

        $tableaux = $this->tableaux($gn);

        static::assertSame([['Guérison', 1]], $tableaux['familles']->lignes);
        static::assertSame(
            [
                ['Guérison - Niveau 1', 0],
                ['Guérison - Niveau 2', 0],
                ['Guérison - Niveau 3', 1],
            ],
            $tableaux['niveaux']->lignes,
        );
        static::assertSame([['Guérison', 1]], $tableaux['hautNiveau']->lignes);
        static::assertSame([['label' => 'Guérison', 'value' => 1]], static::getContainer()->get(StatistiqueDashboardService::class)->getRepartitions($gn)['competencesFamily']);
    }

    public function testPlusieursGnSontComparesColonneParColonne(): void
    {
        static::createClient();
        $premier = GnFactory::createOne(['label' => 'Opus 1']);
        $second = GnFactory::createOne(['label' => 'Opus 2']);
        $armes = $this->famille('Armes à distance', [1]);
        $soins = $this->famille('Guérison', [1]);
        $this->inscrire($premier, $soins);
        $this->inscrire($second, $soins);
        $this->inscrire($second, $soins);
        $this->inscrire($second, $armes);

        $tableau = static::getContainer()->get(Familles::class)->tableaux([$premier, $second])['familles'];

        static::assertSame(['Famille', 'Opus 1', 'Opus 2'], $tableau->entetes);
        static::assertSame(
            [
                ['Armes à distance', 0, 1],
                ['Guérison',         1, 2],
            ],
            $tableau->lignes,
        );
    }

    public function testPnjMortsEtAidesDeCampNeSontPasComptes(): void
    {
        static::createClient();
        $gn = GnFactory::createOne();
        $soins = $this->famille('Guérison', [1]);
        $this->inscrire($gn, $soins);
        $this->inscrire($gn, $soins, billet: 'Billet PNJ');
        $this->inscrire($gn, $soins, vivant: false);
        $this->inscrire($gn, $soins, billet: 'Aide de camp', compteDansPlaces: false);

        static::assertSame([['Guérison', 1]], $this->tableaux($gn)['familles']->lignes);
    }

    public function testLesCompetencesSecretesSontIgnorees(): void
    {
        static::createClient();
        $gn = GnFactory::createOne();
        [$visible] = $this->famille('Guérison', [1]);
        [$secrete] = $this->famille('Occulte', [1]);
        $secrete->setSecret(true);
        [$pseudoFamille] = $this->famille('SECRET', [1]);
        $this->inscrire($gn, [$visible, $secrete, $pseudoFamille]);

        static::assertSame([['Guérison', 1]], $this->tableaux($gn)['familles']->lignes);
        static::assertSame([['label' => 'Guérison', 'value' => 1]], static::getContainer()->get(StatistiqueDashboardService::class)->getRepartitions($gn)['competencesFamily']);
    }

    public function testLesFamillesRaresSontClasseesSelonLesDeuxSignaux(): void
    {
        static::createClient();
        $gn = GnFactory::createOne();
        $commune = $this->famille('Commune', [1]);
        $concentree = $this->famille('Concentrée', [1]);
        $this->famille('Délaissée', [3]);
        $premier = $this->groupe($gn, 'Premier');
        $second = $this->groupe($gn, 'Second');

        $this->inscrire($gn, $commune, $premier);
        $this->inscrire($gn, $commune, $second);
        // Trois personnages, mais un seul groupe
        $this->inscrire($gn, $concentree, $premier);
        $this->inscrire($gn, $concentree, $premier);
        $this->inscrire($gn, $concentree, $premier);

        $tableaux = $this->tableaux($gn);

        static::assertSame([['Délaissée', 0], ['Commune', 2], ['Concentrée', 3]], $tableaux['raresPersonnages']->lignes);
        static::assertSame([['Délaissée', 0], ['Concentrée', 1], ['Commune', 2]], $tableaux['raresGroupes']->lignes);
        // Seules les familles qui ont un niveau Expert ou plus sont suivies
        static::assertSame([['Délaissée', 0]], $tableaux['hautNiveau']->lignes);
    }

    public function testUnGroupeSansSoigneurOuSansCombattantEstSignale(): void
    {
        static::createClient();
        $gn = GnFactory::createOne(['label' => 'Opus']);
        $soins = $this->famille('Guérison', [1]);
        $armes = $this->famille('Armes à distance', [1]);
        $complet = $this->groupe($gn, 'Complet');
        $soigneurs = $this->groupe($gn, 'Soigneurs');
        $guerriers = $this->groupe($gn, 'Guerriers');
        $this->groupe($gn, 'Vide');
        $this->inscrire($gn, $soins, $complet);
        $this->inscrire($gn, $armes, $complet);
        $this->inscrire($gn, $soins, $soigneurs);
        $this->inscrire($gn, $armes, $guerriers);

        $tableaux = $this->tableaux($gn);

        static::assertSame(
            [
                ['Opus', 'Guerriers', 1, 'Guérison'],
                ['Opus', 'Soigneurs', 1, 'Armes'],
                ['Opus', 'Vide',      0, 'Guérison et Armes'],
            ],
            $tableaux['alertes']->lignes,
        );
        static::assertContains(['Opus', 'Complet', 2, 1, 1], $tableaux['groupes']->lignes);
        static::assertCount(4, $tableaux['groupes']->lignes);
    }

    public function testLesClassesSontCroiseesAvecLeGenreEtLAge(): void
    {
        static::createClient();
        $gn = GnFactory::createOne();
        $famille = $this->famille('Guérison', [1]);
        $profil = [
            'classe' => ClasseFactory::createOne(['label_masculin' => 'Barbare']),
            'genre' => GenreFactory::createOne(['label' => 'Féminin']),
            'age' => AgeFactory::createOne(['label' => 'Adulte']),
        ];
        $this->inscrire($gn, $famille, profil: $profil);
        $this->inscrire($gn, $famille, profil: $profil);

        $tableaux = $this->tableaux($gn);

        static::assertSame([['Barbare - Féminin', 2]], $tableaux['classesGenres']->lignes);
        static::assertSame([['Barbare - Adulte', 2]], $tableaux['classesAges']->lignes);
    }

    public function testLaPageEtLesExportsAffichentLesIndicateurs(): void
    {
        $client = static::createClient();
        $gn = GnFactory::createOne(['label' => 'Opus', 'actif' => true]);
        $soins = $this->famille('Guérison', [1]);
        $this->inscrire($gn, $soins, $this->groupe($gn, 'Les Loups'));
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $client->request('GET', '/statistique/familles');

        static::assertResponseIsSuccessful();
        static::assertSelectorExists('canvas#chart-familles');
        static::assertSelectorTextContains('#tableau-alertes', 'Les Loups');
        static::assertSelectorNotExists('canvas#chart-groupes');

        $client->request('GET', '/statistique/familles/export/alertes.csv?gn[]=' . $gn->getId());

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Les Loups', (string) $client->getInternalResponse()->getContent());
    }

    /**
     * @return array<string, \App\Service\Statistique\Tableau>
     */
    private function tableaux(Gn $gn): array
    {
        return static::getContainer()->get(Familles::class)->tableaux([$gn]);
    }

    /**
     * @param list<int> $indices
     *
     * @return list<Competence>
     */
    private function famille(string $label, array $indices): array
    {
        /** @var CompetenceFamily $famille */
        $famille = CompetenceFamilyFactory::createOne(['label' => $label]);

        return array_map(function (int $index) use ($famille): Competence {
            $this->levels[$index] ??= LevelFactory::createOne(['index' => $index, 'label' => 'Niveau ' . $index]);

            return CompetenceFactory::createOne(['competenceFamily' => $famille, 'level' => $this->levels[$index]]);
        }, $indices);
    }

    private function groupe(Gn $gn, string $nom): GroupeGn
    {
        return GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => GroupeFactory::createOne(['nom' => $nom])]);
    }

    /**
     * Inscrit au GN un personnage qui possède toutes les compétences données.
     *
     * @param list<Competence>     $competences
     * @param array<string, mixed> $profil
     */
    private function inscrire(
        Gn $gn,
        array $competences,
        ?GroupeGn $groupeGn = null,
        string $billet = 'Billet joueur',
        bool $vivant = true,
        bool $compteDansPlaces = true,
        array $profil = [],
    ): Personnage {
        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne([...$profil, 'vivant' => $vivant, 'user' => $user]);
        foreach ($competences as $competence) {
            $competence->addPersonnage($personnage);
        }

        static::getContainer()->get(EntityManagerInterface::class)->flush();

        ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $user,
            'groupeGn' => $groupeGn,
            'personnage' => $personnage,
            'billet' => BilletFactory::createOne(['gn' => $gn, 'label' => $billet, 'compteDansPlaces' => $compteDansPlaces]),
        ]);

        return $personnage;
    }
}
