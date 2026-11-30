<?php

declare(strict_types=1);

namespace App\Tests\Functional\Participant;

use App\Entity\Personnage;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\GenreFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Création d'un personnage hors GN (par exemple pour un inter-jeu), sans rôle de
 * relève ni de substitution : ouverte au joueur qui a déjà au moins une
 * participation à un GN, dans la limite de 3 personnages vivants.
 */
#[Group('functional')]
final class CreationPersonnageVeteranTest extends WebTestCase
{
    private const string ALERTE = 'Les conditions pour créer un personnage ne sont pas réunies.';

    /**
     * Une participation suffit, même sans groupe ni billet ; les morts ne comptent pas.
     */
    #[TestWith([0, 0])]
    #[TestWith([2, 3])]
    public function testUnJoueurAyantDejaParticipeVoitLeFormulaire(int $vivants, int $morts): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        ParticipantFactory::createOne(['user' => $user, 'gn' => GnFactory::createOne()]);
        if ($vivants > 0) {
            PersonnageFactory::createMany($vivants, ['user' => $user, 'vivant' => true]);
        }
        if ($morts > 0) {
            PersonnageFactory::createMany($morts, ['user' => $user, 'vivant' => false]);
        }
        $client->loginUser($user);

        $client->request('GET', \sprintf('/user/%d/personnage/add', $user->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('[role="alert"]');
        static::assertSelectorExists('form[name="personnage"]');
    }

    public function testSansParticipationLaCreationEstRefusee(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        PersonnageFactory::createOne(['user' => $user, 'vivant' => true]);
        $client->loginUser($user);

        $client->request('GET', \sprintf('/user/%d/personnage/add', $user->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('[role="alert"]', self::ALERTE);
        static::assertSelectorTextContains('[role="alert"]', 'avoir déjà participé à un GN');
        static::assertSelectorNotExists('form[name="personnage"]');
    }

    public function testUnQuatriemeVivantEstRefuse(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        ParticipantFactory::createOne(['user' => $user, 'gn' => GnFactory::createOne()]);
        PersonnageFactory::createMany(3, ['user' => $user, 'vivant' => true]);
        $client->loginUser($user);

        $client->request('GET', \sprintf('/user/%d/personnage/add', $user->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('[role="alert"]', '3 personnages vivants');
        static::assertSelectorNotExists('form[name="personnage"]');
    }

    public function testUnJoueurNePeutPasCreerPourUnAutre(): void
    {
        $client = static::createClient();
        $autre = UserFactory::createOne();
        ParticipantFactory::createOne(['user' => $autre, 'gn' => GnFactory::createOne()]);
        $user = UserFactory::createOne();
        ParticipantFactory::createOne(['user' => $user, 'gn' => GnFactory::createOne()]);
        $client->loginUser($user);

        $client->request('GET', \sprintf('/user/%d/personnage/add', $autre->getId()));

        static::assertResponseRedirects('/access_denied');
    }

    public function testLaCreationEnregistreUnPersonnageAuJoueur(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        ParticipantFactory::createOne(['user' => $user, 'gn' => GnFactory::createOne()]);
        $age = AgeFactory::createOne(['enableCreation' => true]);
        $genre = GenreFactory::createOne();
        $territoire = TerritoireFactory::createOne(['allowed_in_character_creation' => true]);
        $classe = ClasseFactory::createOne(['creation' => true]);
        $client->loginUser($user);

        $crawler = $client->request('GET', \sprintf('/user/%d/personnage/add', $user->getId()));
        $form = $crawler->selectButton('Valider le personnage')->form();
        $form['personnage[nom]'] = 'Personnage inter-jeu';
        $form['personnage[age]']->select((string) $age->getId());
        $form['personnage[genre]']->select((string) $genre->getId());
        $form['personnage[territoire]']->select((string) $territoire->getId());
        $form['personnage[classe]']->select((string) $classe->getId());
        $client->submit($form);

        static::assertResponseStatusCodeSame(303);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $cree = $em->getRepository(Personnage::class)->findOneBy(['nom' => 'Personnage inter-jeu']);
        static::assertNotNull($cree);
        static::assertSame($user->getId(), $cree->getUser()?->getId());
    }

    public function testLeBoutonApparaitSurLaPageDeSesPersonnages(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        ParticipantFactory::createOne(['user' => $user, 'gn' => GnFactory::createOne()]);
        $client->loginUser($user);

        $crawler = $client->request('GET', \sprintf('/user/%d/personage/list', $user->getId()));

        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter(\sprintf('a[href="/user/%d/personnage/add"]', $user->getId())));
    }
}
