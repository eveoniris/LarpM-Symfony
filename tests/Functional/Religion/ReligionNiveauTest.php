<?php

declare(strict_types=1);

namespace App\Tests\Functional\Religion;

use App\Tests\Support\NonNull;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\PersonnagesReligions;
use App\Entity\Religion;
use App\Entity\ReligionLevel;
use App\Enum\LogActionType;
use App\Service\PersonnageReligionNiveauService;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\ReligionLevelFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * REL-03 : entre deux GN, un personnage vivant change d'un palier une seule religion, une seule fois (journalisé).
 *
 * DAMA enveloppe chaque test dans une transaction annulée à la fin.
 */
#[Group('functional')]
#[Group('REL-03')]
final class ReligionNiveauTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    /** @var array<int, ReligionLevel> niveaux par index */
    private array $niveaux = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        foreach ([1, 2, 3] as $index) {
            $this->niveaux[$index] = ReligionLevelFactory::createOne(['index' => $index]);
        }
    }

    public function testMonterDUnPalierEstJournalise(): void
    {
        [$personnage, $user] = $this->joueur();
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien, 'monter');

        static::assertResponseRedirects();
        static::assertSame(2, $this->niveau($lien));
        $logs = $this->logs();
        static::assertCount(1, $logs);
        $data = self::nonNull($logs[0]->getData())['data'];
        static::assertSame($personnage->getId(), $data['personnage_id']);
        static::assertSame(self::nonNull($lien->getReligion())->getId(), $data['religion_id']);
        static::assertSame(1, $data['ancien_niveau']);
        static::assertSame(2, $data['nouveau_niveau']);
        static::assertSame($user->getId(), $logs[0]->getUser()?->getId());
    }

    public function testDescendreDUnPalier(): void
    {
        [$personnage, $user] = $this->joueur();
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 2);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien, 'descendre');

        static::assertSame(1, $this->niveau($lien));
        static::assertCount(1, $this->logs());
    }

    public function testUneSecondeModificationEstRefusee(): void
    {
        [$personnage, $user] = $this->joueur();
        $lien1 = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $lien2 = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien1, 'monter');
        // même religion, puis une autre religion : refusé dans les deux cas
        $this->modifier($personnage, $lien1, 'monter');
        $this->modifier($personnage, $lien2, 'monter');

        static::assertSame(2, $this->niveau($lien1));
        static::assertSame(1, $this->niveau($lien2));
        static::assertCount(1, $this->logs());
    }

    public function testUnSautDeDeuxPaliersEstRefuse(): void
    {
        [$personnage, $user] = $this->joueur();
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $service = static::getContainer()->get(PersonnageReligionNiveauService::class);
        $this->em->clear();
        $personnage = $this->em->find(Personnage::class, $personnage->getId());
        $lien = $this->em->find(PersonnagesReligions::class, $lien->getId());

        static::assertNotNull($service->refus(self::nonNull($personnage), self::nonNull($lien), 2));
        static::assertNull($service->refus(self::nonNull($personnage), self::nonNull($lien), 1));

        // la route n'accepte que « monter » et « descendre »
        $this->client->loginUser($user);
        static::assertNotNull($personnage);
        static::assertNotNull($personnage);
        $this->client->request('POST', '/personnage/' . $personnage->getId() . '/religion/' . $lien->getId() . '/niveau/2');
        static::assertResponseStatusCodeSame(404);
        static::assertCount(0, $this->logs());
    }

    public function testMonterAuDelaDuNiveauMaximumEstRefuse(): void
    {
        [$personnage, $user] = $this->joueur();
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 3);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien, 'monter');

        static::assertSame(3, $this->niveau($lien));
        static::assertCount(0, $this->logs());
    }

    public function testDevenirFanatiqueAvecPlusieursReligionsEstRefuse(): void
    {
        [$personnage, $user] = $this->joueur();
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 2);
        $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien, 'monter');

        static::assertSame(2, $this->niveau($lien));
        static::assertCount(0, $this->logs());
    }

    public function testUnSecondFerventEstRefuse(): void
    {
        [$personnage, $user] = $this->joueur();
        $this->lier($personnage, ReligionFactory::createOne(), 2);
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien, 'monter');

        static::assertSame(1, $this->niveau($lien));
        static::assertCount(0, $this->logs());
    }

    public function testUnPersonnageMortEstRefuse(): void
    {
        [$personnage, $user] = $this->joueur(['vivant' => false]);
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien, 'monter');

        static::assertSame(1, $this->niveau($lien));
        static::assertCount(0, $this->logs());
    }

    public function testUnAutreJoueurEstRefuse(): void
    {
        [$personnage] = $this->joueur();
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/personnage/' . $personnage->getId() . '/religion/niveau');
        static::assertResponseRedirects('/access_denied');

        $this->client->request('POST', '/personnage/' . $personnage->getId() . '/religion/' . $lien->getId() . '/niveau/monter');
        static::assertResponseRedirects('/access_denied');
        static::assertSame(1, $this->niveau($lien));
        static::assertCount(0, $this->logs());
    }

    public function testUneNouvelleModificationEstPossibleApresLeDebutDUnGnPlusRecent(): void
    {
        [$personnage, $user] = $this->joueur();
        $this->jouer($personnage, new DateTime('-90 days'));
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser($user);

        $this->modifier($personnage, $lien, 'monter');
        static::assertSame(2, $this->niveau($lien));

        // la modification date d'il y a 30 jours ; un GN a commencé depuis : la fenêtre se rouvre
        $this->em
            ->createQuery('UPDATE ' . LogAction::class . ' la SET la.date = :d')
            ->setParameter('d', new DateTime('-30 days'))
            ->execute();
        $this->modifier($personnage, $lien, 'descendre');
        static::assertSame(2, $this->niveau($lien), 'aucun GN récent : toujours refusé');

        $this->jouer($personnage, new DateTime('-10 days'));
        $this->modifier($personnage, $lien, 'descendre');

        static::assertSame(1, $this->niveau($lien));
        static::assertCount(2, $this->logs());
    }

    public function testUnGnFuturNeRouvrePasLaFenetre(): void
    {
        [$personnage, $user] = $this->joueur();
        $lien = $this->lier($personnage, ReligionFactory::createOne(), 1);
        $this->client->loginUser($user);
        $this->modifier($personnage, $lien, 'monter');

        $this->jouer($personnage, new DateTime('+30 days'));
        $this->modifier($personnage, $lien, 'descendre');

        static::assertSame(2, $this->niveau($lien));
        static::assertCount(1, $this->logs());
    }

    /**
     * @param array<string, mixed> $attributs
     *
     * @return array{0: Personnage, 1: \App\Entity\User}
     */
    private function joueur(array $attributs = []): array
    {
        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user] + $attributs);

        return [$personnage, $user];
    }

    private function jouer(Personnage $personnage, DateTime $debut): void
    {
        $gn = GnFactory::createOne(['date_debut' => $debut]);
        ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $personnage->getUser(),
            'personnage' => $personnage,
            'billet' => BilletFactory::createOne(['gn' => $gn]),
        ]);
        $this->em->flush();
    }

    private function lier(Personnage $personnage, Religion $religion, int $niveau): PersonnagesReligions
    {
        $lien = (new PersonnagesReligions())
            ->setPersonnage($personnage)
            ->setReligion($religion)
            ->setReligionLevel($this->niveaux[$niveau]);
        $this->em->persist($lien);
        $this->em->flush();

        return $lien;
    }

    /** Passe par la page, comme le joueur : jeton CSRF et bouton du formulaire de la religion. */
    private function modifier(Personnage $personnage, PersonnagesReligions $lien, string $sens): void
    {
        $personnageId = $personnage->getId();
        $lienId = $lien->getId();
        $this->em->clear();
        $crawler = $this->client->request('GET', '/personnage/' . $personnageId . '/religion/niveau');
        static::assertResponseIsSuccessful();
        $form = $crawler->filter('form[action$="/religion/' . $lienId . '/niveau/' . $sens . '"]')->form();
        $this->client->submit($form);
    }

    private function niveau(PersonnagesReligions $lien): int
    {
        $this->em->clear();

        return self::nonNull(self::nonNull($this->em->find(PersonnagesReligions::class, $lien->getId()))->getReligionLevel())->getIndex();
    }

    /** @return list<LogAction> */
    private function logs(): array
    {
        $this->em->clear();

        return $this->em->getRepository(LogAction::class)->findBy(['type' => LogActionType::MODIFY_RELIGION_LEVEL->value]);
    }
}
