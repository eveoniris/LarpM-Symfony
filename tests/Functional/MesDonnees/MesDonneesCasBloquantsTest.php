<?php

declare(strict_types=1);

namespace App\Tests\Functional\MesDonnees;

use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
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
 * Page « Mes données » : cas qui bloquent ou suspendent un effacement (GN à venir, héritier),
 * prise en compte des choix par personnage et étanchéité entre comptes.
 */
#[Group('functional')]
// @mago-expect lint:too-many-methods
class MesDonneesCasBloquantsTest extends WebTestCase
{
    private KernelBrowser $client;

    private User $user;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function ouvrirPage(): string
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/mes-donnees');
        static::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    /** Crée un héritier (autre compte) qui reprend le personnage via la colonne donnée de participant. */
    private function donnerHeritier(int $personnageId, string $colonne): User
    {
        $heritier = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $gnPasse = GnFactory::createOne(['date_fin' => new DateTime('-30 days')]);
        $participant = ParticipantFactory::createOne(['user' => $heritier, 'gn' => $gnPasse]);
        $this->db()->executeStatement('UPDATE participant SET ' . $colonne . ' = ? WHERE id = ?', [$personnageId, $participant->getId()]);

        return $heritier;
    }

    /** @return array<string, mixed> */
    private function derniereDemande(): array
    {
        $this->em()->clear();
        $demande = $this->em()->getRepository(DemandeDonnees::class)->findOneBy(['user' => $this->user->getId()], ['id' => 'DESC']);
        static::assertInstanceOf(DemandeDonnees::class, $demande);

        return $demande->getPerimetre();
    }

    /** @param array<string, mixed> $donnees */
    private function poster(array $donnees): void
    {
        $crawler = $this->client->request('GET', '/mes-donnees');
        $jeton = (string) $crawler->filter('form[action="/mes-donnees/demande"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/mes-donnees/demande', ['_token' => $jeton, 'export_jours' => '7'] + $donnees);
    }

    public function testBandeauAffichePourUnGnAVenir(): void
    {
        $futur = GnFactory::createOne(['date_fin' => new DateTime('+60 days')]);
        ParticipantFactory::createOne(['user' => $this->user, 'gn' => $futur]);

        $contenu = $this->ouvrirPage();

        static::assertSelectorExists('.alert.alert-danger');
        static::assertSelectorTextContains('.alert.alert-danger', 'Participation à un GN à venir');
        static::assertSelectorTextContains('.alert.alert-danger', 'gestion@eveoniris.com');
        static::assertStringContainsString('un effacement est bloqué en totalité', $contenu);
    }

    public function testBandeauAbsentSansParticipation(): void
    {
        $contenu = $this->ouvrirPage();

        static::assertSelectorNotExists('.alert.alert-danger');
        static::assertStringNotContainsString('Participation à un GN à venir', $contenu);
    }

    public function testBandeauAbsentPourUnGnTermine(): void
    {
        $passe = GnFactory::createOne(['date_fin' => new DateTime('-10 days')]);
        ParticipantFactory::createOne(['user' => $this->user, 'gn' => $passe]);

        $contenu = $this->ouvrirPage();

        static::assertStringNotContainsString('Participation à un GN à venir', $contenu);
    }

    public function testBandeauIgnoreLesParticipationsDesAutres(): void
    {
        $futur = GnFactory::createOne(['date_fin' => new DateTime('+60 days')]);
        ParticipantFactory::createOne(['user' => UserFactory::createOne(), 'gn' => $futur]);

        $contenu = $this->ouvrirPage();

        static::assertStringNotContainsString('Participation à un GN à venir', $contenu);
    }

    /** @return iterable<string, array{string}> */
    public static function colonnesHeritier(): iterable
    {
        yield 'relève' => ['personnage_releve_id'];
        yield 'substitution' => ['personnage_substitution_id'];
    }

    #[DataProvider('colonnesHeritier')]
    public function testPersonnageAvecHeritierAfficheLeBadgeEtLeTexte(string $colonne): void
    {
        $personnage = PersonnageFactory::createOne(['user' => $this->user, 'nom' => 'Cimmerien']);
        $this->donnerHeritier((int) $personnage->getId(), $colonne);

        $contenu = $this->ouvrirPage();

        static::assertSelectorTextContains('body', 'Cimmerien');
        static::assertStringContainsString('Héritier', $contenu);
        static::assertStringContainsString('l\'option Anonymiser est suspendue', $contenu);
    }

    public function testPersonnageSansHeritierSansBadge(): void
    {
        PersonnageFactory::createOne(['user' => $this->user, 'nom' => 'Solitaire']);

        $contenu = $this->ouvrirPage();

        static::assertSelectorTextContains('body', 'Solitaire');
        static::assertStringNotContainsString('Héritier', $contenu);
        static::assertStringNotContainsString('l\'option Anonymiser est suspendue', $contenu);
    }

    public function testSeulLePersonnageAvecHeritierPorteLeBadge(): void
    {
        $avec = PersonnageFactory::createOne(['user' => $this->user, 'nom' => 'Avec']);
        PersonnageFactory::createOne(['user' => $this->user, 'nom' => 'Sans']);
        $this->donnerHeritier((int) $avec->getId(), 'personnage_releve_id');

        $this->ouvrirPage();

        static::assertSame(1, substr_count((string) $this->client->getResponse()->getContent(), needle: 'l\'option Anonymiser est suspendue'));
    }

    public function testDemandeAnonymiserSurPersonnageAHeritierAcceptee(): void
    {
        $personnage = PersonnageFactory::createOne(['user' => $this->user, 'nom' => 'Heritable']);
        $id = (int) $personnage->getId();
        $this->donnerHeritier($id, 'personnage_releve_id');

        $this->client->loginUser($this->user);
        $this->poster(['type' => 'effacement_total', 'choix_defaut' => 'conserver', 'choix' => [(string) $id => 'anonymiser']]);

        static::assertResponseStatusCodeSame(303);
        $perimetre = $this->derniereDemande();
        static::assertSame('anonymiser', $perimetre['personnages'][$id]);
        static::assertSame('conserver', $perimetre['personnage_par_defaut']);
    }

    public function testChoixSurPersonnageDUnAutreCompteIgnore(): void
    {
        $mien = PersonnageFactory::createOne(['user' => $this->user, 'nom' => 'Mien']);
        $autre = PersonnageFactory::createOne(['user' => UserFactory::createOne(), 'nom' => 'Etranger']);
        $idMien = (int) $mien->getId();
        $idAutre = (int) $autre->getId();

        $this->client->loginUser($this->user);
        $this->poster(['type' => 'effacement_total', 'choix' => [(string) $idMien => 'anonymiser', (string) $idAutre => 'anonymiser']]);

        static::assertResponseStatusCodeSame(303);
        $perimetre = $this->derniereDemande();
        static::assertSame(['anonymiser'], array_values($perimetre['personnages']));
        static::assertArrayHasKey($idMien, $perimetre['personnages']);
        static::assertArrayNotHasKey($idAutre, $perimetre['personnages']);
    }

    public function testLaPageNAffichePasLEmailNiLesPersonnagesDUnAutre(): void
    {
        $autre = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        PersonnageFactory::createOne(['user' => $autre, 'nom' => 'PersonnageEtranger']);
        $personnage = PersonnageFactory::createOne(['user' => $this->user, 'nom' => 'Mien']);
        $this->donnerHeritier((int) $personnage->getId(), 'personnage_releve_id');
        $heritier = $this->db()->fetchOne('SELECT u.email FROM participant p JOIN user u ON u.id = p.user_id WHERE p.personnage_releve_id = ?', [$personnage->getId()]);

        $contenu = $this->ouvrirPage();

        static::assertStringNotContainsString($autre->getEmail(), $contenu);
        static::assertStringNotContainsString((string) $heritier, $contenu);
        static::assertStringNotContainsString('PersonnageEtranger', $contenu);
        static::assertStringContainsString('Mien', $contenu);
    }
}
