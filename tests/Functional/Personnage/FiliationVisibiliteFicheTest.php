<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Lignee;
use App\Entity\PersonnageLignee;
use App\Enum\FiliationVisibilite;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fiche d'un personnage, onglet biographie : les liens de filiation suivent leur visibilité.
 *
 * DAMA bundle annule chaque test.
 */
#[Group('functional')]
class FiliationVisibiliteFicheTest extends WebTestCase
{
    public function testLeJoueurNeVoitPasUnLienReserveAuxScenaristesMaisLeScenaristeSi(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $joueur = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $joueur, 'nom' => 'Filiation-Sujet']);
        $pereSecret = PersonnageFactory::createOne(['nom' => 'Filiation-Pere-Secret']);
        $pereCache = PersonnageFactory::createOne(['nom' => 'Filiation-Pere-Cache']);
        $enfantCache = PersonnageFactory::createOne(['nom' => 'Filiation-Enfant-Cache']);
        $enfantVisible = PersonnageFactory::createOne(['nom' => 'Filiation-Enfant-Visible']);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(
            (new PersonnageLignee())
                ->setPersonnage($personnage)
                ->setParent1($pereSecret)
                ->setParent2($pereCache)
                ->setParent1Visibilite(FiliationVisibilite::SECRET)
                ->setParent2Visibilite(FiliationVisibilite::SCENARISTE),
        );
        $em->persist(
            (new PersonnageLignee())
                ->setPersonnage($enfantCache)
                ->setParent1($personnage)
                ->setParent2(null)
                ->setParent1Visibilite(FiliationVisibilite::SCENARISTE),
        );
        $em->persist(
            (new PersonnageLignee())
                ->setPersonnage($enfantVisible)
                ->setParent1($personnage)
                ->setParent2(null),
        );
        $em->flush();
        // La collection personnageLignee du personnage en mémoire n'est pas rechargée sans clear
        $em->clear();
        $url = '/personnage/' . (int) $personnage->getId() . '/detail/biographie';

        $client->loginUser($joueur);
        $client->request('GET', $url);
        static::assertResponseIsSuccessful();
        $page = (string) $client->getResponse()->getContent();
        static::assertStringContainsString('Filiation-Pere-Secret', $page);
        static::assertStringContainsString('Filiation-Enfant-Visible', $page);
        static::assertStringNotContainsString('Filiation-Pere-Cache', $page);
        static::assertStringNotContainsString('Filiation-Enfant-Cache', $page);

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $client->request('GET', $url);
        static::assertResponseIsSuccessful();
        $page = (string) $client->getResponse()->getContent();
        static::assertStringContainsString('Filiation-Pere-Cache', $page);
        static::assertStringContainsString('Filiation-Enfant-Cache', $page);
        static::assertStringContainsString('Scénaristes seulement', $page);
    }

    public function testLeNomDeLigneeDUnLienCacheNApparaitPasAuJoueur(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $joueur = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $joueur]);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $lignee = (new Lignee())->setNom('Maison-Filiation-Cachee');
        $em->persist($lignee);
        $em->persist(
            (new PersonnageLignee())
                ->setPersonnage($personnage)
                ->setParent1(PersonnageFactory::createOne())
                ->setParent2(null)
                ->setLignee($lignee)
                ->setParent1Visibilite(FiliationVisibilite::SCENARISTE),
        );
        $em->flush();
        $em->clear();

        $client->loginUser($joueur);
        $client->request('GET', '/personnage/' . (int) $personnage->getId() . '/detail/biographie');
        static::assertResponseIsSuccessful();
        static::assertStringNotContainsString('Maison-Filiation-Cachee', (string) $client->getResponse()->getContent());
    }

    public function testLeScenaristeChangeLaVisibiliteDUnLien(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $personnage = PersonnageFactory::createOne(['user' => UserFactory::createOne()]);
        $parent = PersonnageFactory::createOne();
        $lien = (new PersonnageLignee())
            ->setPersonnage($personnage)
            ->setParent1($parent)
            ->setParent2(null);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($lien);
        $em->flush();
        $lienId = (int) $lien->getId();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $crawler = $client->request('GET', '/personnage/' . (int) $personnage->getId() . '/lignee/' . $lienId . '/update');
        static::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Valider les modifications')->form();
        $form['personnage_lignee_visibilite[parent1Visibilite]'] = FiliationVisibilite::SECRET->value;
        $client->submit($form);
        static::assertResponseRedirects();

        $em->clear();
        $relu = $em->find(PersonnageLignee::class, $lienId);
        static::assertInstanceOf(PersonnageLignee::class, $relu);
        static::assertSame(FiliationVisibilite::SECRET, $relu->getParent1Visibilite());
        static::assertSame($parent->getId(), $relu->getParent1()?->getId());
    }

    public function testUnLienDUnAutrePersonnageNePeutPasEtreModifieParCetteFiche(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $personnage = PersonnageFactory::createOne();
        $autre = PersonnageFactory::createOne();
        $lien = (new PersonnageLignee())
            ->setPersonnage($autre)
            ->setParent1(PersonnageFactory::createOne())
            ->setParent2(null);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($lien);
        $em->flush();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $client->request('GET', '/personnage/' . (int) $personnage->getId() . '/lignee/' . $lien->getId() . '/update');
        static::assertResponseStatusCodeSame(404);
    }
}
