<?php

declare(strict_types=1);

namespace App\Tests\Functional\GroupeSecondaire;

use App\Tests\Support\NonNull;
use App\Entity\Membre;
use App\Entity\Personnage;
use App\Entity\Postulant;
use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupType;
use App\Entity\User;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Issue #254 : aucun onglet du détail d'un groupe transverse ne doit être vide ni lever d'exception,
 * y compris avec des données anciennes (colonnes membre.secret et postulant.waiting à NULL, groupe sans chef, religion).
 */
#[Group('functional')]
class GroupeSecondaireOngletsDonneesTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return iterable<string, array{string, list<string>}> rôle => onglets attendus */
    public static function roles(): iterable
    {
        yield 'admin' => ['admin', ['presentation', 'membres', 'postulants', 'emails', 'scenarisation']];
        yield 'chef' => ['chef', ['presentation', 'membres', 'postulants', 'emails']];
        yield 'membre' => ['membre', ['presentation', 'membres']];
    }

    /** @param list<string> $tabs */
    #[DataProvider('roles')]
    public function testChaqueOngletAutoriseAfficheUnContenuAvecDesColonnesAnciennesNulles(string $role, array $tabs): void
    {
        $group = $this->createGroup(withChef: true, religion: 'membre' !== $role);
        $this->setLegacyNulls($group);
        $this->client->loginUser($this->userFor($role, $group));

        foreach ($tabs as $tab) {
            $this->client->request('GET', \sprintf('/groupeSecondaire/%d/detail/%s', $group->getId(), $tab));
            static::assertResponseIsSuccessful(\sprintf('%s / %s', $role, $tab));
            static::assertSelectorExists('.tab-pane.active .card, .tab-pane.active .lm-card, .tab-pane.active .alert', \sprintf('%s / %s : onglet vide', $role, $tab));
        }
    }

    public function testGroupeSansChefAfficheTousLesOngletsPourUnAdmin(): void
    {
        $group = $this->createGroup(withChef: false);
        $this->client->loginUser($this->userFor('admin', $group));

        foreach (['presentation', 'membres', 'postulants', 'emails', 'scenarisation'] as $tab) {
            $this->client->request('GET', \sprintf('/groupeTransverse/%d/detail/%s', $group->getId(), $tab));
            static::assertResponseIsSuccessful($tab);
            static::assertSelectorExists('.tab-pane.active .card, .tab-pane.active .lm-card, .tab-pane.active .alert', $tab);
        }
    }

    public function testJoueurSansLienAvecLeGroupeEstRefuse(): void
    {
        $group = $this->createGroup(withChef: true);
        $outsider = PersonnageFactory::createOne()->getUser();
        static::assertInstanceOf(User::class, $outsider);
        $this->client->loginUser($outsider);

        $this->client->request('GET', \sprintf('/groupeSecondaire/%d/detail/presentation', $group->getId()));
        static::assertResponseRedirects('/access_denied');
    }

    private function setLegacyNulls(SecondaryGroup $group): void
    {
        $connection = static::getContainer()->get(Connection::class);
        $connection->executeStatement('UPDATE membre SET secret = NULL WHERE secondary_group_id = ? AND secret = 0', [$group->getId()]);
        $connection->executeStatement('UPDATE postulant SET waiting = NULL WHERE secondary_group_id = ?', [$group->getId()]);
        $this->em->clear();
    }

    private function userFor(string $role, SecondaryGroup $group): User
    {
        if ('admin' === $role) {
            return UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_GROUPE_TRANSVERSE']]);
        }

        if ('chef' === $role) {
            $user = $group->getResponsable()?->getUser();
            static::assertInstanceOf(User::class, $user);

            return $user;
        }

        foreach ($group->getMembres() as $membre) {
            if ($membre->getPersonnage()->getId() !== $group->getResponsable()?->getId()) {
                $user = $membre->getPersonnage()->getUser();
                static::assertInstanceOf(User::class, $user);

                return $user;
            }
        }

        throw new \LogicException('Aucun membre simple.');
    }

    private function createGroup(bool $withChef, bool $religion = false): SecondaryGroup
    {
        $type = new SecondaryGroupType();
        $type->setLabel($religion ? 'Religion' : 'Ordre');
        $this->em->persist($type);

        $group = new SecondaryGroup();
        $group->setLabel('Confrérie du savoir');
        $group->setDescription('Ils savent beaucoup de choses.');
        $group->setDescriptionSecrete('Le secret.');
        $group->setSecret(false);
        $group->setPrivate(false);
        $group->setShowDiscord(false);
        $group->setSecondaryGroupType($type);

        $chef = null;
        if ($withChef) {
            $chef = $this->createPersonnage();
            $group->setResponsable($chef);
        }
        $this->em->persist($group);

        $personnages = [$this->createPersonnage(), $this->createPersonnage()];
        if ($chef) {
            array_unshift($personnages, $chef);
        }

        foreach ($personnages as $personnage) {
            $membre = new Membre();
            $membre->setPersonnage($personnage);
            $membre->setSecondaryGroup($group);
            $membre->setSecret($personnage === $chef);
            $this->em->persist($membre);
            $group->addMembre($membre);
        }

        $postulant = new Postulant();
        $postulant->setPersonnage($this->createPersonnage());
        $postulant->setSecondaryGroup($group);
        $postulant->setExplanation('Je souhaite rejoindre la confrérie.');
        $postulant->setWaiting(false);
        $postulant->setDate(new DateTime());
        $this->em->persist($postulant);
        $group->addPostulant($postulant);

        $this->em->flush();
        $this->em->clear();

        return self::nonNull($this->em->getRepository(SecondaryGroup::class)->find($group->getId()));
    }

    private function createPersonnage(): Personnage
    {
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $user->setPersonnage($personnage);
        $this->em->flush();

        return $personnage;
    }
}
