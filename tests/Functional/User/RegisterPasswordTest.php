<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\NonNull;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Un mot de passe refusé à l'inscription ne crée aucun compte et l'erreur s'affiche.
 */
#[Group('functional')]
class RegisterPasswordTest extends WebTestCase
{
    use NonNull;

    public function testConfirmationDifferenteNeCreePasDeCompte(): void
    {
        $this->verifierRefus('nouveau-mdp', 'autre-chose', "Passwords don't match.");
    }

    public function testMotDePasseTropCourtNeCreePasDeCompte(): void
    {
        $this->verifierRefus('abc', 'abc', 'Mot de passe de moins de 5 caractères');
    }

    public function testMotDePasseAccepteCreeLeCompte(): void
    {
        $email = $this->inscrire('nouveau-mdp', 'nouveau-mdp');

        static::assertNotNull($this->compte($email));
    }

    private function verifierRefus(string $motDePasse, string $confirmation, string $erreur): void
    {
        $email = $this->inscrire($motDePasse, $confirmation);

        static::assertNull($this->compte($email));
        static::assertResponseStatusCodeSame(422);
        static::assertStringContainsString($erreur, static::getClient()?->getCrawler()->filter('body')->text() ?? '');
    }

    private function compte(string $email): ?User
    {
        $repository = static::getContainer()->get(UserRepository::class);
        $compte = $repository->findOneBy(['email' => $email]);

        return $compte instanceof User ? $compte : null;
    }

    private function inscrire(string $motDePasse, string $confirmation): string
    {
        // IP propre à chaque exécution : le limiteur d'inscription est conservé en cache d'un run à l'autre.
        $client = static::createClient([], ['REMOTE_ADDR' => \sprintf('10.%d.%d.%d', random_int(min: 0, max: 255), random_int(min: 0, max: 255), random_int(min: 1, max: 254))]);
        $email = uniqid(prefix: 'refus-', more_entropy: true) . '@example.com';

        $crawler = $client->request('GET', '/user/register');
        $client->submit($crawler
            ->filter('form[name="user_register"]')
            ->form([
                'user_register[email]' => $email,
                'user_register[username]' => uniqid(prefix: 'refus-', more_entropy: true),
                'user_register[pwd]' => $motDePasse,
                'user_register[confirm_password]' => $confirmation,
            ]));

        return $email;
    }
}
