<?php

declare(strict_types=1);

namespace App\Tests\Functional\GroupeSecondaire;

use App\Entity\Membre;
use App\Entity\Personnage;
use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupType;
use App\Entity\User;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Droits sur un groupe transverse : le responsable et les membres sont reconnus par les personnages du compte
 * connecté, jamais par un personnage désigné dans l'URL.
 *
 * DAMA bundle annule chaque test (transaction).
 */
#[Group('functional')]
class GroupeSecondaireAccesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        EspeceFactory::createOne(['nom' => 'Humain']);
    }

    public function testLeResponsablePeutModifierSonGroupe(): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();

        $this->client->loginUser($responsable);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update');

        static::assertResponseIsSuccessful();
    }

    public function testUnAutreJoueurNeDevientPasResponsableParLUrl(): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $personnageResponsable = $groupe->getPersonnage();
        static::assertInstanceOf(Personnage::class, $personnageResponsable);

        $intrus = $this->joueurAvecPersonnage();
        $this->client->loginUser($intrus);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update?personnage=' . $personnageResponsable->getId());

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnNonMembreNePeutPasOuvrirLeDetail(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();

        $this->client->loginUser($this->joueurAvecPersonnage());
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnMembrePriveNOuvrePasLeGroupeAuxAutresJoueurs(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $this->ajouterMembre($groupe, $this->joueurAvecPersonnage(), private: true);

        $this->client->loginUser($this->joueurAvecPersonnage());
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnMembreOuvreLeDetail(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: false);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseIsSuccessful();
    }

    public function testUnMembreNePeutPasModifierLeGroupe(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: false);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update');

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnCompteSansPersonnageNeGerePasUnGroupeSansResponsable(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $groupe->setPersonnage(null);
        $this->em->flush();

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update');

        static::assertResponseRedirects('/access_denied');
    }

    public function testLeMembrePriveOuvreToujoursLeDetail(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: true);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseIsSuccessful();
    }

    /** @return array{User, SecondaryGroup} */
    private function groupeAvecResponsable(): array
    {
        $responsable = $this->joueurAvecPersonnage();
        $personnage = $responsable->getPersonnages()->first();
        static::assertInstanceOf(Personnage::class, $personnage);

        $type = new SecondaryGroupType();
        $type->setLabel('Confrérie');
        $this->em->persist($type);

        $groupe = new SecondaryGroup();
        $groupe->setLabel('Guilde des marchands');
        $groupe->setDescription('Description du groupe.');
        $groupe->setSecondaryGroupType($type);
        $groupe->setSecret(false);
        $groupe->setPrivate(false);
        $groupe->setPersonnage($personnage);
        $this->em->persist($groupe);
        $this->em->flush();

        return [$responsable, $groupe];
    }

    private function joueurAvecPersonnage(): User
    {
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $user->addPersonnage($personnage);
        $user->setPersonnage($personnage);
        $this->em->flush();

        return $user;
    }

    private function ajouterMembre(SecondaryGroup $groupe, User $joueur, bool $private): void
    {
        $personnage = $joueur->getPersonnages()->first();
        static::assertInstanceOf(Personnage::class, $personnage);

        $membre = new Membre();
        $membre->setPersonnage($personnage);
        $membre->setSecondaryGroup($groupe);
        $membre->setPrivate($private);
        $groupe->addMembre($membre);
        $this->em->persist($membre);
        $this->em->flush();
    }
}
