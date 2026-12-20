<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page admin de suivi de la purge des comptes inactifs : accès, listes par décision, aucune adresse affichée.
 */
#[Group('functional')]
class ComptesInactifsAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function inactif(string $derniereManifestation): User
    {
        $user = UserFactory::createOne(['roles' => ['ROLE_USER'], 'email' => 'inactif.' . bin2hex(random_bytes(4)) . '@example.org']);
        static::getContainer()
            ->get(Connection::class)
            ->executeStatement('UPDATE user SET derniere_manifestation_at = :date, alerte_inactivite_at = NULL WHERE id = :id', ['date' => $derniereManifestation, 'id' => $user->getId()]);

        return $user;
    }

    private function connecterAdmin(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_ADMIN']]));
    }

    public function testAccesRefuseAuxNonAdmins(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/admin/comptes-inactifs');

        static::assertResponseRedirects('/access_denied');
    }

    public function testCompteInactifListeADAlerter(): void
    {
        $user = $this->inactif('2024-01-01 10:00:00');
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/comptes-inactifs');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('table', 'Fiche du compte n° ' . $user->getId());
        static::assertStringNotContainsString('@example.org', (string) $this->client->getResponse()->getContent());
    }

    public function testFiltreAnonymiserNeMontrePasUnCompteSansAlerte(): void
    {
        $user = $this->inactif('2024-01-01 10:00:00');
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/comptes-inactifs?filtre=anonymiser');

        static::assertResponseIsSuccessful();
        static::assertStringNotContainsString('Fiche du compte n° ' . $user->getId() . '<', (string) $this->client->getResponse()->getContent());
    }

    public function testFiltreInconnuRevientALaListeDesAlertes(): void
    {
        $user = $this->inactif('2024-01-01 10:00:00');
        $this->connecterAdmin();

        $this->client->request('GET', '/admin/comptes-inactifs?filtre=nimportequoi&page=99');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('table', 'Fiche du compte n° ' . $user->getId());
    }
}
