<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\NonNull;
use App\Entity\Restriction;
use App\Entity\User;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * R6 : après le verrouillage d'un GN où l'utilisateur est inscrit, ses restrictions sont figées jusqu'à la fin du jeu.
 */
#[Group('functional')]
class RestrictionsFigeesTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Utilisateur ayant déjà confirmé « Végétarien », inscrit à un GN qui commence dans $debut, verrouillé le $verrouillage.
     */
    private function inscrit(string $debut, ?string $verrouillage, ?DateTime $saisie = new DateTime()): User
    {
        $user = UserFactory::createOne(['restrictionsSaisiesLe' => $saisie]);
        $gn = GnFactory::createOne([
            'label' => 'GN figé ' . uniqid(),
            'date_debut' => new DateTime($debut),
            'date_fin' => new DateTime($debut . ' +2 days'),
            'date_verrouillage' => null === $verrouillage ? null : new DateTime($verrouillage),
        ]);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => $user]);

        $restriction = (new Restriction())->setLabel('Végétarien ' . uniqid());
        $restriction->setAuteur(UserFactory::createOne());
        $this->em->persist($restriction);
        $entite = $this->em->find(User::class, $user->getId());
        static::assertNotNull($entite);
        $entite->addRestriction($restriction);
        $this->em->flush();

        return self::nonNull($entite);
    }

    private function nombreDeRestrictions(User $user): int
    {
        $this->em->clear();

        return self::nonNull($this->em->find(User::class, $user->getId()))->getRestrictions()->count();
    }

    public function testAvantLeVerrouillageLaModificationEstLibre(): void
    {
        $user = $this->inscrit('+1 month', '+2 weeks');
        $this->client->loginUser($user);

        $this->client->request('GET', '/user/restriction');

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('[data-restrictions-figees]');
        static::assertSelectorExists('#user_restriction_save');
    }

    public function testApresLeVerrouillageLeFormulaireEstFigeEtLaSoumissionIgnoree(): void
    {
        $user = $this->inscrit('+3 days', '-1 day');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/user/restriction');
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('[data-restrictions-figees]', 'figées depuis le verrouillage');
        static::assertSelectorNotExists('#user_restriction_save');
        static::assertCount(0, $crawler->filter('input[name^="user_restriction"]:not([disabled]):not([type="hidden"])'));

        // Une soumission forgée ne change rien.
        $this->client->request('POST', '/user/restriction', ['user_restriction' => ['restrictions' => [], 'consentement' => '1', 'save' => '']]);
        static::assertSame(1, $this->nombreDeRestrictions($user));
    }

    public function testApresLaFinDuJeuLaModificationRedevientLibre(): void
    {
        $this->client->loginUser($this->inscrit('-1 month', '-5 weeks'));

        $this->client->request('GET', '/user/restriction');

        static::assertSelectorNotExists('[data-restrictions-figees]');
    }

    public function testUnePremiereSaisieResteToujoursPossible(): void
    {
        $this->client->loginUser($this->inscrit('+3 days', '-1 day', saisie: null));

        $this->client->request('GET', '/user/restriction');

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('[data-restrictions-figees]');
    }

    public function testLEtapeDInscriptionEstSauteeQuandFige(): void
    {
        $this->client->loginUser($this->inscrit('+3 days', '-1 day'));

        $this->client->request('GET', '/user/new/step3');

        static::assertResponseRedirects('/user/new/step4');
    }
}
