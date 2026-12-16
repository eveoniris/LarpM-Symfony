<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Une connexion réussie (web, API, renouvellement du jeton) repousse la purge des comptes inactifs et annule l'alerte ;
 * un échec ou la prise de contrôle par un admin ne comptent pas.
 */
#[Group('functional')]
final class ManifestationConnexionTest extends WebTestCase
{
    private const string MOT_DE_PASSE = 'test123';
    private const string ANCIENNE = '2020-01-01 00:00:00';
    private const string ALERTE = '2020-12-01 00:00:00';

    public function testConnexionWebEnregistreLaManifestationEtAnnuleLAlerte(): void
    {
        $client = static::createClient();
        $user = $this->creerCompte('manif-web@example.com');

        $this->connexionWeb($client, 'manif-web@example.com', self::MOT_DE_PASSE);

        $ligne = $this->ligne($user);
        static::assertGreaterThan('2026-01-01', (string) $ligne['derniere_manifestation_at']);
        static::assertNull($ligne['alerte_inactivite_at']);
        static::assertSame($ligne['derniere_manifestation_at'], $ligne['lastConnectionDate']);
    }

    public function testEchecDeConnexionNeComptePas(): void
    {
        $client = static::createClient();
        $user = $this->creerCompte('manif-ko@example.com');

        $this->connexionWeb($client, 'manif-ko@example.com', 'mauvais');

        $ligne = $this->ligne($user);
        static::assertSame(self::ANCIENNE, $ligne['derniere_manifestation_at']);
        static::assertSame(self::ALERTE, $ligne['alerte_inactivite_at']);
    }

    public function testConnexionApiEnregistreLaManifestation(): void
    {
        $client = static::createClient();
        $user = $this->creerCompte('manif-api@example.com');

        $client->request('POST', '/api/login_check', [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode(['username' => 'manif-api@example.com', 'password' => self::MOT_DE_PASSE]));
        static::assertResponseIsSuccessful();

        $ligne = $this->ligne($user);
        static::assertGreaterThan('2026-01-01', (string) $ligne['derniere_manifestation_at']);
        static::assertNull($ligne['alerte_inactivite_at']);
    }

    public function testRenouvellementDuJetonApiCompteCommeManifestation(): void
    {
        $client = static::createClient();
        $user = $this->creerCompte('manif-refresh@example.com');
        $client->request(
            'POST',
            '/api/login_check',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            (string) json_encode(['username' => 'manif-refresh@example.com', 'password' => self::MOT_DE_PASSE]),
        );
        /** @var array<string, string> $jetons */
        $jetons = json_decode((string) $client->getResponse()->getContent(), true);
        $this->connexion()->executeStatement('UPDATE user SET derniere_manifestation_at = ?, alerte_inactivite_at = ? WHERE id = ?', [self::ANCIENNE, self::ALERTE, $user->getId()]);

        $client->request('POST', '/api/token/refresh', [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode(['refresh_token' => $jetons['refresh_token']]));
        static::assertResponseIsSuccessful();

        $ligne = $this->ligne($user);
        static::assertGreaterThan('2026-01-01', (string) $ligne['derniere_manifestation_at']);
        static::assertNull($ligne['alerte_inactivite_at']);
    }

    public function testPriseDeControleParUnAdminNeComptePas(): void
    {
        $client = static::createClient();
        $admin = UserFactory::createOne(['email' => 'manif-super@example.com', 'roles' => ['ROLE_SUPER_ADMIN']]);
        $cible = $this->creerCompte('manif-cible@example.com');
        $client->loginUser($admin);

        $client->request('GET', '/?_switch_user=manif-cible@example.com');

        $ligne = $this->ligne($cible);
        static::assertSame(self::ANCIENNE, $ligne['derniere_manifestation_at']);
        static::assertSame(self::ALERTE, $ligne['alerte_inactivite_at']);
    }

    private function creerCompte(string $email): User
    {
        $user = UserFactory::createOne([
            'email' => $email,
            'pwd' => password_hash(self::MOT_DE_PASSE, \PASSWORD_BCRYPT),
            'roles' => ['ROLE_USER'],
        ]);
        $this->connexion()->executeStatement('UPDATE user SET derniere_manifestation_at = ?, alerte_inactivite_at = ? WHERE id = ?', [self::ANCIENNE, self::ALERTE, $user->getId()]);

        return $user;
    }

    private function connexionWeb(KernelBrowser $client, string $email, #[\SensitiveParameter] string $motDePasse): void
    {
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Se connecter')->form(['username' => $email, 'password' => $motDePasse]));
    }

    /** @return array<string, mixed> */
    private function ligne(User $user): array
    {
        return (array) $this->connexion()->fetchAssociative('SELECT derniere_manifestation_at, alerte_inactivite_at, lastConnectionDate FROM user WHERE id = ?', [$user->getId()]);
    }

    private function connexion(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }
}
