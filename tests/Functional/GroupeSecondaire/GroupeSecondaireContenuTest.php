<?php

declare(strict_types=1);

namespace App\Tests\Functional\GroupeSecondaire;

use App\Entity\Document;
use App\Entity\Gn;
use App\Entity\Membre;
use App\Entity\Personnage;
use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupBackground;
use App\Entity\SecondaryGroupType;
use App\Entity\User;
use App\Enum\VisibilityType;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\NonNull;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Onglets Background et Documents d'un groupe secondaire : lecture selon la visibilité, saisie par la scénarisation.
 */
#[Group('functional')]
class GroupeSecondaireContenuTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $groupId;
    private int $gnId;
    /** @var array<string, int> */
    private array $users = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->createGroup();
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function lecteurs(): iterable
    {
        yield 'membre' => ['membre', ['PUBLIC', 'GROUPE_MEMBER']];
        yield 'responsable' => ['responsable', ['PUBLIC', 'GROUPE_MEMBER', 'GROUPE_OWNER']];
        yield 'scénariste' => ['scenariste', ['PUBLIC', 'GROUPE_MEMBER', 'GROUPE_OWNER', 'AUTHOR', 'PRIVATE']];
    }

    /** @param list<string> $visibles */
    #[DataProvider('lecteurs')]
    public function testBackgroundTabFollowsVisibility(string $lecteur, array $visibles): void
    {
        foreach (VisibilityType::cases() as $visibility) {
            $this->createBackground($visibility);
        }

        $this->login($lecteur);
        $crawler = $this->client->request('GET', $this->tabUrl('backgrounds'));
        static::assertResponseIsSuccessful();
        $html = $crawler->html();

        foreach (VisibilityType::cases() as $visibility) {
            $marker = 'Récit ' . $visibility->name . '.';
            if (\in_array($visibility->name, $visibles, true)) {
                static::assertStringContainsString($marker, $html);
            } else {
                static::assertStringNotContainsString($marker, $html);
            }
        }
    }

    /** La page d'un groupe est réservée à ses membres : la visibilité publique ne l'ouvre pas aux autres. */
    public function testOutsidersDoNotReachTheBackgroundTab(): void
    {
        $this->createBackground(VisibilityType::PUBLIC);

        foreach (['exterieur', 'auteur'] as $profil) {
            $this->login($profil);
            $this->client->request('GET', $this->tabUrl('backgrounds'));
            static::assertResponseRedirects('/access_denied');
        }
    }

    /** @return iterable<string, array{string}> */
    public static function nonScenaristes(): iterable
    {
        yield 'responsable' => ['responsable'];
        yield 'orga' => ['orga'];
    }

    #[DataProvider('nonScenaristes')]
    public function testWritingIsReservedToScenaristes(string $profil): void
    {
        $backgroundId = $this->createBackground(VisibilityType::PUBLIC);
        $this->login($profil);
        $base = '/groupeSecondaire/' . $this->groupId;

        $urls = [
            $base . '/background/add',
            $base . '/background/' . $backgroundId . '/update',
            $base . '/background/' . $backgroundId . '/delete',
            $base . '/documents',
        ];
        foreach ($urls as $url) {
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', null, $url);
        }

        $crawler = $this->client->request('GET', $this->tabUrl('backgrounds'));
        static::assertCount(0, $crawler->filter(\sprintf('a[href^="%s/background/"]', $base)));
    }

    public function testScenaristeAddsUpdatesAndDeletesABackground(): void
    {
        $this->login('scenariste');
        $this->client->request('GET', '/groupeSecondaire/' . $this->groupId . '/background/add');
        static::assertResponseIsSuccessful();
        $this->client->submitForm('Enregistrer', [
            'groupe_secondaire_background[titre]' => 'Les origines',
            'groupe_secondaire_background[text]' => 'Il était une fois.',
            'groupe_secondaire_background[gn]' => (string) $this->gnId,
            'groupe_secondaire_background[visibility]' => VisibilityType::PUBLIC->value,
        ]);
        static::assertResponseRedirects($this->tabUrl('backgrounds'));

        $background = self::nonNull($this->em->getRepository(SecondaryGroupBackground::class)->findOneBy(['titre' => 'Les origines']));
        static::assertSame($this->users['scenariste'], $background->getUser()?->getId());
        static::assertSame($this->groupId, $background->getSecondaryGroup()?->getId());
        $id = $background->getId();

        $this->client->request('GET', \sprintf('/groupeSecondaire/%d/background/%d/update', $this->groupId, $id));
        $this->client->submitForm('Enregistrer', ['groupe_secondaire_background[titre]' => 'Les débuts']);
        static::assertResponseRedirects($this->tabUrl('backgrounds'));
        $this->client->followRedirect();
        static::assertSelectorTextContains('body', 'Les débuts');

        $crawler = $this->client->request('GET', \sprintf('/groupeSecondaire/%d/background/%d/delete', $this->groupId, $id));
        static::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[method="post"]')->last()->form());
        static::assertResponseRedirects($this->tabUrl('backgrounds'));
        static::assertSame(0, $this->countBackgrounds());
    }

    public function testBackgroundWithoutTitleOrGnIsRefused(): void
    {
        $this->login('scenariste');
        $this->client->request('GET', '/groupeSecondaire/' . $this->groupId . '/background/add');
        $this->client->submitForm('Enregistrer', ['groupe_secondaire_background[titre]' => '']);

        static::assertResponseIsSuccessful();
        static::assertSame(0, $this->countBackgrounds());
    }

    public function testBackgroundOfAnotherGroupIsNotFound(): void
    {
        $backgroundId = $this->createBackground(VisibilityType::PUBLIC);
        $firstGroupId = $this->groupId;
        $this->createGroup();
        $this->login('scenariste');

        static::assertNotSame($firstGroupId, $this->groupId);
        foreach (['update', 'delete'] as $action) {
            $this->client->request('GET', \sprintf('/groupeSecondaire/%d/background/%d/%s', $this->groupId, $backgroundId, $action));
            static::assertResponseStatusCodeSame(404);
        }
    }

    public function testDocumentsAreManagedByScenaristesAndReadByMembers(): void
    {
        $documentId = $this->createDocument();

        $this->login('scenariste');
        $crawler = $this->client->request('GET', '/groupeSecondaire/' . $this->groupId . '/documents');
        static::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Enregistrer')->form();
        $checkboxes = $form['groupe_secondaire_document[documents]'];
        static::assertIsArray($checkboxes);
        foreach ($checkboxes as $checkbox) {
            static::assertInstanceOf(ChoiceFormField::class, $checkbox);
            if (\in_array((string) $documentId, $checkbox->availableOptionValues(), true)) {
                $checkbox->tick();
            }
        }
        $this->client->submit($form);
        static::assertResponseRedirects($this->tabUrl('documents'));
        $this->client->followRedirect();
        static::assertSelectorTextContains('body', 'Carte ancienne');
        static::assertSelectorExists('a[href="/document/' . $documentId . '"]');

        $this->login('membre');
        $this->client->request('GET', $this->tabUrl('documents'));
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Carte ancienne');
        static::assertSelectorNotExists('a[href="/document/' . $documentId . '"]');

        $this->login('exterieur');
        $this->client->request('GET', $this->tabUrl('documents'));
        static::assertResponseRedirects();
    }

    public function testDeletingTheGroupRemovesItsBackgroundsAndDocumentLinks(): void
    {
        $this->createBackground(VisibilityType::PUBLIC);
        $documentId = $this->createDocument();
        $group = $this->group();
        $group->addDocument(self::nonNull($this->em->find(Document::class, $documentId)));
        // La suppression d'un groupe qui a encore des membres échoue déjà sur la clé étrangère de `membre`.
        foreach ($group->getMembres() as $membre) {
            $this->em->remove($membre);
        }
        $this->em->flush();

        $this->login('scenariste');
        $crawler = $this->client->request('GET', '/groupeSecondaire/' . $this->groupId . '/update');
        static::assertResponseIsSuccessful();
        $button = $crawler->selectButton('Supprimer');
        static::assertCount(1, $button);
        $this->client->submit($button->form());
        static::assertResponseRedirects();

        $this->em->clear();
        static::assertNull($this->em->find(SecondaryGroup::class, $this->groupId));
        static::assertSame(0, $this->countBackgrounds());
        static::assertNotNull($this->em->find(Document::class, $documentId));
    }

    private function tabUrl(string $tab): string
    {
        return \sprintf('/groupeSecondaire/%d/detail/%s', $this->groupId, $tab);
    }

    private function countBackgrounds(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM secondary_group_background');
    }

    private function group(): SecondaryGroup
    {
        return self::nonNull($this->em->find(SecondaryGroup::class, $this->groupId));
    }

    private function login(string $profil): void
    {
        $this->client->loginUser(self::nonNull($this->em->find(User::class, $this->users[$profil])));
    }

    private function createBackground(VisibilityType $visibility): int
    {
        $background = new SecondaryGroupBackground();
        $background->setSecondaryGroup($this->group());
        $background->setGn(self::nonNull($this->em->find(Gn::class, $this->gnId)));
        $background->setUser(self::nonNull($this->em->find(User::class, $this->users['auteur'])));
        $background->setTitre('Titre ' . $visibility->name);
        $background->setText('Récit ' . $visibility->name . '.');
        $background->setVisibility($visibility);
        $this->em->persist($background);
        $this->em->flush();

        return (int) $background->getId();
    }

    private function createDocument(): int
    {
        $document = new Document();
        $document->setCode('DOC-254');
        $document->setTitre('Carte ancienne');
        $document->setDocumentUrl('carte.pdf');
        $document->setCryptage(false);
        $document->setImpression(false);
        $document->setUser(self::nonNull($this->em->find(User::class, $this->users['auteur'])));
        $this->em->persist($document);
        $this->em->flush();

        return (int) $document->getId();
    }

    private function createGroup(): void
    {
        $type = new SecondaryGroupType();
        $type->setLabel('Ordre');
        $this->em->persist($type);

        $chef = $this->createPersonnage('responsable');
        $simple = $this->createPersonnage('membre');

        $group = new SecondaryGroup();
        $group->setLabel('Confrérie du savoir');
        $group->setDescription('Des érudits.');
        $group->setSecret(false);
        $group->setPrivate(false);
        $group->setShowDiscord(false);
        $group->setSecondaryGroupType($type);
        $group->setResponsable($chef);
        $this->em->persist($group);

        foreach ([$chef, $simple] as $personnage) {
            $membre = new Membre();
            $membre->setPersonnage($personnage);
            $membre->setSecondaryGroup($group);
            $membre->setSecret(false);
            $this->em->persist($membre);
            $group->addMembre($membre);
        }

        $this->createPersonnage('exterieur');
        $this->createPersonnage('auteur');
        $this->users['scenariste'] = (int) UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_SCENARISTE']])->getId();
        $this->users['orga'] = (int) UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_ORGA']])->getId();
        $gn = GnFactory::createOne();

        $this->em->flush();
        $this->groupId = (int) $group->getId();
        $this->gnId = (int) $gn->getId();
        $this->em->clear();
    }

    private function createPersonnage(string $profil): Personnage
    {
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $user->setPersonnage($personnage);
        $this->em->flush();
        $this->users[$profil] = (int) $user->getId();

        return $personnage;
    }
}
