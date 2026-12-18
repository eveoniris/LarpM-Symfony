<?php

declare(strict_types=1);

namespace App\Tests\Functional\Groupe;

use App\Entity\Groupe;
use App\Entity\PersonnagesReligions;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\ReligionLevelFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Export CSV des membres d'une session de groupe : contenu, en-têtes et droits.
 */
#[Group('functional')]
class GroupeExportMembresCsvTest extends WebTestCase
{
    public function testScenaristeObtientLeCsvDesMembres(): void
    {
        $client = static::createClient();
        $gn = GnFactory::createOne();
        $groupe = GroupeFactory::createOne();
        $groupeGn = GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $gn]);

        $em = static::getContainer()->get(EntityManagerInterface::class);

        $joueur = UserFactory::createOne(['email' => 'joueur@example.test']);
        $joueur->setEtatCivil(EtatCivilFactory::createOne(['nom' => 'Durand', 'prenom' => 'Alice']));
        $classe = ClasseFactory::createOne(['label_masculin' => 'Guerrier', 'label_feminin' => 'Guerrière']);
        $personnage = PersonnageFactory::createOne(['nom' => 'Aldric', 'user' => $joueur, 'classe' => $classe, 'sensible' => true]);
        $croyance = new PersonnagesReligions();
        $croyance->setPersonnage($personnage);
        $croyance->setReligion(ReligionFactory::createOne(['label' => 'Soleil']));
        $croyance->setReligionLevel(ReligionLevelFactory::createOne(['label' => 'Fervent']));
        $em->persist($croyance);
        // Premier GN du personnage : le plus ancien de ses deux participations
        $gnAncien = GnFactory::createOne(['date_debut' => new DateTime('2022-05-06')]);
        ParticipantFactory::createOne(['user' => $joueur, 'gn' => $gnAncien, 'personnage' => $personnage]);
        ParticipantFactory::createOne(['user' => $joueur, 'gn' => $gn, 'groupeGn' => $groupeGn, 'personnage' => $personnage]);
        $em->flush();
        $em->clear(); // le contrôleur relit tout depuis la base

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $client->request('GET', \sprintf('/groupe/%d/membres/export?groupeGn=%d', $groupe->getId(), $groupeGn->getId()));

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('text/csv', (string) $client->getResponse()->headers->get('Content-Type'));
        static::assertStringContainsString('.csv', (string) $client->getResponse()->headers->get('Content-Disposition'));

        $contenu = (string) $client->getInternalResponse()->getContent();
        static::assertStringStartsWith("\xEF\xBB\xBF", $contenu);
        $lignes = array_map(static fn (string $l): array => str_getcsv($l, ';', '"', ''), array_values(array_filter(explode("\n", substr($contenu, 3)))));
        static::assertSame(
            ['participant', 'nom', 'prenom', 'email', 'chef_de_groupe', 'sur_lh_depuis_gn', 'personnage_id', 'personnage', 'classe', 'croyances', 'sensible'],
            $lignes[0],
        );
        static::assertCount(2, $lignes);
        static::assertSame(['Durand', 'Alice', 'joueur@example.test'], \array_slice($lignes[1], 1, 3));
        static::assertSame('2022-05-06', $lignes[1][5]);
        static::assertSame('Aldric', $lignes[1][7]);
        static::assertSame($classe->getLabel(), $lignes[1][8]);
        static::assertSame('Soleil (Fervent)', $lignes[1][9]);
        static::assertSame('oui', $lignes[1][10]);
        // Aucune donnée de santé, d'adresse ou de téléphone dans le fichier
        static::assertStringNotContainsStringIgnoringCase('telephone', $contenu);
    }

    public function testJoueurSimpleEstRefuse(): void
    {
        $client = static::createClient();
        $gn = GnFactory::createOne();
        $groupe = GroupeFactory::createOne();
        $groupeGn = GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $gn]);
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        ParticipantFactory::createOne(['user' => $user, 'gn' => $gn, 'groupeGn' => $groupeGn]);

        $client->loginUser($user);
        $client->request('GET', \sprintf('/groupe/%d/membres/export?groupeGn=%d', $groupe->getId(), $groupeGn->getId()));

        static::assertNotSame(200, $client->getResponse()->getStatusCode());
        static::assertStringNotContainsString('participant;nom', (string) $client->getInternalResponse()->getContent());
    }

    public function testLesMembresDUnAutreGroupeNeSontPasExportes(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $gn = GnFactory::createOne();
        $groupe = GroupeFactory::createOne();
        $session = GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $gn]);
        $autreSession = GroupeGnFactory::createOne(['groupe' => GroupeFactory::createOne(), 'gn' => $gn]);
        $etranger = UserFactory::createOne(['email' => 'etranger@example.test']);
        ParticipantFactory::createOne(['user' => $etranger, 'gn' => $gn, 'groupeGn' => $autreSession]);

        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $em->flush();
        $em->clear(); // les collections du groupe sont relues depuis la base par le contrôleur

        $client->loginUser($scenariste);
        // La session d'un autre groupe passée dans l'adresse n'est pas retenue : on retombe sur la dernière session de CE groupe
        $client->request('GET', \sprintf('/groupe/%d/membres/export?groupeGn=%d', $groupe->getId(), $autreSession->getId()));

        static::assertResponseIsSuccessful();
        static::assertStringNotContainsString('etranger@example.test', (string) $client->getInternalResponse()->getContent());
        static::assertSame($session->getId(), $em->find(Groupe::class, $groupe->getId())?->getNextSession()?->getId());
    }
}
