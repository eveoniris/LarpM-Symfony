<?php

declare(strict_types=1);

namespace App\Tests\Functional\Gn;

use App\Entity\Gn;
use App\Entity\ParticipantHasRestauration;
use App\Entity\Restauration;
use App\Entity\Restriction;
use App\Entity\User;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Pages d'une restauration : chaque personne figure une fois, avec ou sans restriction alimentaire, avec sa quantité, et
 * le nombre de requêtes ne dépend pas du nombre d'inscrits.
 */
#[Group('functional')]
final class RestaurationPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Restauration $auberge;
    private Gn $gn;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->gn = GnFactory::createOne(['label' => 'GN du Gué']);
        $this->auberge = (new Restauration())
            ->setLabel('Auberge du Gué')
            ->setDescription('Menu du soir');
        $this->em->persist($this->auberge);
        $this->em->flush();
    }

    public function testChaquePersonneFigureUneFoisAvecSaQuantite(): void
    {
        $arachide = $this->restriction('Arachide');
        $gluten = $this->restriction('Gluten');
        // Deux restrictions, et deux exemplaires (par exemple deux cartes de boissons)
        $this->inscrire('Zoé', [$arachide, $gluten], fois: 2);
        $this->inscrire('Yvon', [$arachide]);
        $this->inscrire('Xavier', []);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));
        $id = (string) $this->auberge->getId();

        $this->client->request('GET', '/restauration/list');
        static::assertResponseIsSuccessful();
        static::assertAnySelectorTextContains('td', 'GN du Gué : 4');

        $this->client->request('GET', '/restauration/' . $id . '/users');
        static::assertResponseIsSuccessful();
        static::assertAnySelectorTextContains('h5', 'GN du Gué - 3 utilisateurs');
        static::assertAnySelectorTextContains('li', 'Xavier');
        static::assertAnySelectorTextContains('li', 'x 2');
        static::assertAnySelectorTextContains('li', 'Arachide, Gluten');

        $this->client->request('GET', '/restauration/' . $id . '/restrictions');
        static::assertResponseIsSuccessful();
        static::assertAnySelectorTextContains('li', 'Arachide -- nombre de personnes : 2');
        static::assertAnySelectorTextContains('li', 'Gluten -- nombre de personnes : 1');
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'liste' => ['/restauration/list'];
        yield 'utilisateurs' => ['/restauration/{id}/users'];
        yield 'export des utilisateurs' => ['/restauration/{id}/users-export'];
        yield 'restrictions' => ['/restriction/list'];
    }

    #[DataProvider('pages')]
    public function testLeNombreDeRequetesNeDependPasDesInscrits(string $url): void
    {
        $url = str_replace('{id}', (string) $this->auberge->getId(), $url);
        $arachide = $this->restriction('Arachide');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $this->inscrire('Zoé', [$arachide]);
        $avant = $this->compterRequetes($url);

        foreach (range(1, end: 8) as $i) {
            $this->inscrire('Convive ' . (string) $i, [$arachide]);
        }

        static::assertSame($avant, $this->compterRequetes($url));
    }

    /** L'enveloppe d'un personnage ne liste que les bons à y glisser (carte de boissons, repas...). */
    public function testLEnveloppeDuPersonnageListeSesBons(): void
    {
        EspeceFactory::createOne(['nom' => 'Humain']);
        $personnage = PersonnageFactory::createOne();
        $participant = ParticipantFactory::createOne(['gn' => $this->gn, 'personnage' => $personnage, 'user' => UserFactory::new()]);
        $carte = (new Restauration())
            ->setLabel('Carte de boissons')
            ->setDescription('')
            ->setBonEnveloppe(true);
        $this->em->persist($carte);
        foreach ([$carte, $this->auberge] as $restauration) {
            $this->em->persist(
                (new ParticipantHasRestauration())
                    ->setDate(new DateTime())
                    ->setParticipant($participant)
                    ->setRestauration($restauration),
            );
        }
        $this->em->flush();
        $this->em->clear();

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/personnage/' . (string) $personnage->getId() . '/enveloppe/print');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Carte de boissons');
        static::assertSelectorTextNotContains('body', 'Auberge du Gué');
    }

    private function compterRequetes(string $url): int
    {
        // Échauffement : le second appel redémarre le noyau, le compteur ne contient plus la préparation des données
        $this->client->request('GET', $url);
        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        static::assertNotFalse($profile, 'Profiler indisponible.');

        $collecteur = $profile?->getCollector('db');
        static::assertInstanceOf(DoctrineDataCollector::class, $collecteur);

        return $collecteur->getQueryCount();
    }

    /** @param list<Restriction> $restrictions */
    private function inscrire(string $nom, array $restrictions, int $fois = 1): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = UserFactory::createOne(['etatCivil' => EtatCivilFactory::createOne(['nom' => $nom])]);
        static::assertInstanceOf(User::class, $user);
        foreach ($restrictions as $restriction) {
            $geree = $em->find(Restriction::class, $restriction->getId());
            static::assertInstanceOf(Restriction::class, $geree);
            $user->addRestriction($geree);
        }
        // La fabrique suivante recharge l'utilisateur : ses restrictions doivent déjà être en base
        $em->flush();
        $participant = ParticipantFactory::createOne(['gn' => $em->getReference(Gn::class, $this->gn->getId()), 'user' => $user]);
        foreach (range(1, $fois) as $_) {
            $em->persist(
                (new ParticipantHasRestauration())
                    ->setDate(new DateTime())
                    ->setParticipant($participant)
                    ->setRestauration($em->getReference(Restauration::class, $this->auberge->getId())),
            );
        }
        $em->flush();
    }

    private function restriction(string $label): Restriction
    {
        $restriction = (new Restriction())
            ->setLabel($label)
            ->setCreationDate(new DateTime())
            ->setUpdateDate(new DateTime())
            ->setUserRelatedByAuteurId(UserFactory::createOne());
        $this->em->persist($restriction);
        $this->em->flush();

        return $restriction;
    }
}
