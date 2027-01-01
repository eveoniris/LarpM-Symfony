<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Personnage;
use App\Entity\PersonnageLignee;
use App\Enum\FiliationVisibilite;
use App\Entity\User;
use App\Service\DescendanceService;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('functional')]
class DescendantsTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
    }

    public function testRattacherCompleteLaLigneExistante(): void
    {
        [$mere, $pere, $heritier] = [$this->personnage('Mère'), $this->personnage('Père'), $this->personnage('Héritier')];
        $service = $this->service();

        $premier = $service->rattacher($mere, $heritier, null, FiliationVisibilite::PUBLIC);
        $second = $service->rattacher($pere, $heritier, null, FiliationVisibilite::SECRET);

        self::assertSame($premier->getId(), $second->getId());
        self::assertCount(1, $this->em()->getRepository(PersonnageLignee::class)->findBy(['personnage' => $heritier]));
    }

    public function testRattacherRefuseLesSaisiesIncoherentes(): void
    {
        [$aieul, $parent, $heritier] = [$this->personnage('Aldebert'), $this->personnage('Brunehilde'), $this->personnage('Héritier')];
        $service = $this->service();
        $service->rattacher($aieul, $parent, null, FiliationVisibilite::SECRET);
        $service->rattacher($parent, $heritier, null, FiliationVisibilite::PUBLIC);

        $refus = [
            'soi-même' => [$parent, $parent],
            'doublon' => [$parent, $heritier],
            'boucle' => [$heritier, $aieul],
        ];
        foreach ($refus as $cas => [$source, $cible]) {
            try {
                $service->rattacher($source, $cible, null, FiliationVisibilite::PUBLIC);
                self::fail('Saisie acceptée : ' . $cas);
            } catch (\DomainException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function testSaisieDepuisLaFicheDuParent(): void
    {
        $parent = $this->personnage('Brunehilde');
        $heritier = $this->personnage('Héritier');

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/personnage/' . $parent->getId() . '/addDescendant');
        self::assertResponseIsSuccessful();

        $form = $this->client->getCrawler()->selectButton('Ajouter cet héritier')->form();
        $this->client->request(
            'POST',
            $form->getUri(),
            array_replace_recursive($form->getPhpValues(), [
                $form->getName() => ['heritier' => (string) $heritier->getId()],
            ]),
        );

        self::assertResponseRedirects('/personnage/' . $parent->getId() . '/detail/biographie', 303);
        self::assertCount(1, $this->em()->getRepository(PersonnageLignee::class)->findBy(['personnage' => $heritier->getId()]));
    }

    public function testSaisieRefuseeAuJoueur(): void
    {
        $parent = $this->personnage('Brunehilde');

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/personnage/' . $parent->getId() . '/addDescendant');

        self::assertResponseRedirects('/access_denied');
    }

    public function testSuppressionDepuisUneAutreFicheIntrouvable(): void
    {
        [$parent, $heritier] = [$this->personnage('Brunehilde'), $this->personnage('Héritier')];
        $lien = $this->service()->rattacher($parent, $heritier, null, FiliationVisibilite::PUBLIC);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/personnage/' . $parent->getId() . '/lignee/' . $lien->getId() . '/delete');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLiensSecretsSansTransitivite(): void
    {
        $joueurs = [];
        $personnages = [];
        foreach (['aieul' => 'Aldebert', 'parent' => 'Brunehilde', 'petit' => 'Cunegonde'] as $cle => $nom) {
            $joueurs[$cle] = UserFactory::createOne(['roles' => ['ROLE_USER']]);
            $personnages[$cle] = $this->personnage($nom, ['user' => $joueurs[$cle]]);
        }
        $service = $this->service();
        $service->rattacher($personnages['aieul'], $personnages['parent'], null, FiliationVisibilite::SECRET);
        $service->rattacher($personnages['parent'], $personnages['petit'], null, FiliationVisibilite::SECRET);

        $this->em()->clear();

        // L'aïeul voit son héritier direct, pas celui de la génération suivante
        $contenu = $this->fiche($joueurs['aieul']->getId(), (int) $personnages['aieul']->getId());
        self::assertStringContainsString('Brunehilde', $contenu);
        self::assertStringNotContainsString('Cunegonde', $contenu);

        $contenu = $this->fiche($joueurs['parent']->getId(), (int) $personnages['parent']->getId());
        self::assertStringContainsString('Cunegonde', $contenu);

        $contenu = $this->fiche($joueurs['petit']->getId(), (int) $personnages['petit']->getId());
        self::assertStringNotContainsString('Aldebert', $contenu);
    }

    public function testUnLienCacheArreteLaBranche(): void
    {
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $aieul = $this->personnage('Aldebert', ['user' => $joueur]);
        [$parent, $petit] = [$this->personnage('Brunehilde'), $this->personnage('Cunegonde')];
        $service = $this->service();
        $service->rattacher($aieul, $parent, null, FiliationVisibilite::SCENARISTE);
        $service->rattacher($parent, $petit, null, FiliationVisibilite::PUBLIC);

        $this->em()->clear();

        $contenu = $this->fiche($joueur->getId(), (int) $aieul->getId());
        self::assertStringNotContainsString('Brunehilde', $contenu);
        self::assertStringNotContainsString('Cunegonde', $contenu);
    }

    public function testLeStaffVoitToutesLesGenerations(): void
    {
        [$aieul, $parent, $petit] = [$this->personnage('Aldebert'), $this->personnage('Brunehilde'), $this->personnage('Cunegonde')];
        $service = $this->service();
        $service->rattacher($aieul, $parent, null, FiliationVisibilite::SECRET);
        $service->rattacher($parent, $petit, null, FiliationVisibilite::SCENARISTE);

        $this->em()->clear();

        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        self::assertStringContainsString('Cunegonde', $this->fiche($scenariste->getId(), (int) $aieul->getId()));
    }

    private function fiche(?int $userId, int $personnageId): string
    {
        $user = $this->em()->getRepository(User::class)->find($userId);
        self::assertNotNull($user);
        $this->client->loginUser($user);
        $this->client->request('GET', '/personnage/' . $personnageId . '/detail/biographie');
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    /** @param array<string, mixed> $attributs */
    private function personnage(string $nom, array $attributs = []): Personnage
    {
        return PersonnageFactory::createOne(['nom' => $nom] + $attributs);
    }

    private function service(): DescendanceService
    {
        return static::getContainer()->get(DescendanceService::class);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
