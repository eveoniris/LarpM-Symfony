<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\Gn;
use App\Entity\Rumeur;
use App\Entity\Territoire;
use App\Entity\User;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Rumeurs et annuaire lus par l'app mobile : bêta-testeurs inscrits au GN, rien qui ne les concerne.
 */
#[Group('functional')]
class ApiJoueurRumeurAnnuaireTest extends WebTestCase
{
    private const array BETA = ['ROLE_USER', 'ROLE_BETA_TEST'];

    private KernelBrowser $client;

    private Gn $gn;

    public function testLeJoueurNeLitQueLesRumeursDisponiblesDeSonTerritoire(): void
    {
        $nation = TerritoireFactory::createOne();
        $fief = TerritoireFactory::createOne(['territoire' => $nation]);
        $ailleurs = TerritoireFactory::createOne();
        $user = $this->joueur(['territoire' => $fief]);

        $this->rumeur('pour tous');
        $this->rumeur('de la nation', $nation);
        $this->rumeur('du fief', $fief);
        $this->rumeur('d ailleurs', $ailleurs);
        $this->rumeur('brouillon', visibilite: 'non_disponible');
        $this->rumeur('autre gn', gn: GnFactory::createOne());

        $reponse = $this->appel('/rumeurs', $user);

        $textes = array_column($reponse['rumeurs'], 'texte');
        sort($textes);
        static::assertSame(['de la nation', 'du fief', 'pour tous'], $textes);
        static::assertSame(['id', 'texte', 'date', 'territoire'], array_keys($reponse['rumeurs'][0]));
    }

    public function testSansTerritoireLeJoueurNeLitQueLesRumeursPourTous(): void
    {
        $user = $this->joueur();
        $this->rumeur('pour tous');
        $this->rumeur('locale', TerritoireFactory::createOne());

        static::assertSame(['pour tous'], array_column($this->appel('/rumeurs', $user)['rumeurs'], 'texte'));
    }

    public function testLAnnuaireListeLesVivantsDuGnSansDonneeDuJoueur(): void
    {
        $user = $this->joueur(['nom' => 'Zorah', 'surnom' => '']);
        $this->joueur(['nom' => 'Éléonore', 'surnom' => '']);
        $this->joueur(['nom' => 'Mort', 'surnom' => '', 'vivant' => false]);
        $this->joueur(['nom' => 'Ailleurs', 'surnom' => ''], gn: GnFactory::createOne());

        $reponse = $this->appel('/annuaire', $user);

        static::assertSame(['Zorah', 'Éléonore'], array_column($reponse['personnages'], 'nom'));
        static::assertTrue($reponse['complet']);
        static::assertSame(['numero', 'nom', 'groupe'], array_keys($reponse['personnages'][0]));
        static::assertStringNotContainsString((string) $user->getEmail(), (string) $this->client->getResponse()->getContent());

        static::assertSame(['Éléonore'], array_column($this->appel('/annuaire?q=eleo', $user)['personnages'], 'nom'));
    }

    public function testSansRoleBetaOuSansInscriptionLAccesEstRefuse(): void
    {
        $sansBeta = $this->joueur(roles: ['ROLE_USER']);
        $nonInscrit = UserFactory::createOne(['roles' => self::BETA]);

        foreach (['/rumeurs', '/annuaire'] as $chemin) {
            $this->appel($chemin, null, 401);
            $this->appel($chemin, $sansBeta, 403);
            $this->appel($chemin, $nonInscrit, 404);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->gn = GnFactory::createOne();
    }

    /**
     * @param array<string, mixed> $personnage
     * @param list<string>         $roles
     */
    private function joueur(array $personnage = [], array $roles = self::BETA, ?Gn $gn = null): User
    {
        $gn ??= $this->gn;
        $user = UserFactory::createOne(['roles' => $roles]);
        ParticipantFactory::createOne([
            'user' => $user,
            'gn' => $gn,
            'groupeGn' => GroupeGnFactory::createOne(['groupe' => GroupeFactory::createOne(), 'gn' => $gn]),
            'personnage' => PersonnageFactory::createOne(['user' => $user, ...$personnage]),
        ]);

        return $user;
    }

    private function rumeur(string $texte, ?Territoire $territoire = null, string $visibilite = 'disponible', ?Gn $gn = null): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $rumeur = new Rumeur();
        $rumeur->setText($texte);
        $rumeur->setVisibility($visibilite);
        $rumeur->setUser($entityManager->getReference(User::class, UserFactory::createOne()->getId()));
        $rumeur->setGn($entityManager->getReference(Gn::class, ($gn ?? $this->gn)->getId()));
        if (null !== $territoire) {
            $rumeur->setTerritoire($entityManager->getReference(Territoire::class, $territoire->getId()));
        }

        $entityManager->persist($rumeur);
        $entityManager->flush();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function appel(string $chemin, ?User $user, int $statut = 200): array
    {
        $serveur = [];
        if (null !== $user) {
            // Le jeton embarque l'IP et l'agent de la requête courante : il en faut une.
            static::getContainer()->get(RequestStack::class)->push(Request::create('/'));
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer ' . static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
        }

        $this->client->request('GET', '/api/joueur/gn/' . $this->gn->getId() . $chemin, [], [], $serveur);
        static::assertSame($statut, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $donnees = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($donnees) ? $donnees : [];
    }
}
