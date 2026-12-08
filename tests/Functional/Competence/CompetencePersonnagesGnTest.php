<?php

declare(strict_types=1);

namespace App\Tests\Functional\Competence;

use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La fiche d'une compétence affiche aux administrateurs le nombre de personnages du prochain GN qui la possèdent.
 */
#[Group('functional')]
final class CompetencePersonnagesGnTest extends WebTestCase
{
    public function testLaFicheCompteLesPersonnagesDuProchainGn(): void
    {
        $client = static::createClient();
        $competence = CompetenceFactory::createOne([
            'competenceFamily' => CompetenceFamilyFactory::createOne(),
            'level' => LevelFactory::createOne(),
        ]);
        $gn = GnFactory::createOne(['actif' => true, 'label' => 'GN de test']);

        // Deux personnages ont la compétence, un seul est inscrit au GN ; un troisième est inscrit sans l'avoir
        // La compétence porte la relation (Personnage::competences est le côté inverse)
        $inscrit = PersonnageFactory::createOne();
        $competence->addPersonnage($inscrit);
        $competence->addPersonnage(PersonnageFactory::createOne());
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(), 'personnage' => $inscrit]);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(), 'personnage' => PersonnageFactory::createOne()]);
        static::getContainer()->get('doctrine')->getManager()->flush();

        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        PersonnageFactory::createOne(['user' => $admin]);
        static::getContainer()->get('doctrine')->getManager()->clear();
        $client->loginUser($admin);
        $client->request('GET', '/competence/' . $competence->getId());

        static::assertResponseIsSuccessful();
        $lien = $client->getCrawler()->filter('a[title="Personnages associés sur GN de test"]');
        static::assertCount(1, $lien);
        static::assertSame('(Personnages GN de test 1 )', preg_replace('/\s+/', ' ', trim($lien->text())));
    }
}
