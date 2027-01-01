<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Support\NonNull;
use App\Entity\User;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Le changement de mot de passe est isolé de l'édition du compte (/user/{id}/password).
 *
 * @mago-ignore lint:no-literal-password
 */
#[Group('functional')]
class ChangePasswordTest extends WebTestCase
{
    use NonNull;

    private function creerUtilisateurAvecMotDePasse(string $motDePasse): User
    {
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $entity = static::getContainer()->get('doctrine')->getManager()->find(User::class, $user->getId());
        static::assertNotNull($entity);
        $entity->setPassword($hasher->hashPassword(self::nonNull($entity), $motDePasse));
        static::getContainer()->get('doctrine')->getManager()->flush();

        return self::nonNull($entity);
    }

    /** @param array<string, string> $champs */
    private function envoyer(KernelBrowser $client, User $cible, array $champs): void
    {
        $crawler = $client->request('GET', '/user/' . $cible->getId() . '/password');
        static::assertResponseIsSuccessful();
        $token = (string) $crawler->filter('input[name="_token"]')->attr('value');

        $client->request('POST', '/user/' . $cible->getId() . '/password', $champs + ['_token' => $token]);
    }

    private function hashActuel(User $user): ?string
    {
        static::getContainer()->get('doctrine')->getManager()->clear();

        return self::nonNull(static::getContainer()->get('doctrine')->getManager()->find(User::class, $user->getId()))->getPassword();
    }

    /** @return list<TemplatedEmail> */
    private function alertesEnFile(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        static::assertInstanceOf(InMemoryTransport::class, $transport);

        $alertes = [];
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if (!$message instanceof SendEmailMessage) {
                continue;
            }

            $email = $message->getMessage();
            if ($email instanceof TemplatedEmail && 'Votre mot de passe a été modifié' === $email->getSubject()) {
                $alertes[] = $email;
            }
        }

        return $alertes;
    }

    private function texte(TemplatedEmail $email): string
    {
        $renderer = new BodyRenderer(static::getContainer()->get('twig'));
        $renderer->render($email);

        return (string) $email->getTextBody();
    }

    public function testLeFormulaireDEditionNeContientPlusLeMotDePasse(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/user/' . $user->getId() . '/edit');
        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('input[type="password"]'));
    }

    public function testEnregistrerLEditionNeToucheRienAuMotDePasse(): void
    {
        $client = static::createClient();
        $user = $this->creerUtilisateurAvecMotDePasse('ancien-mdp');
        $avant = $user->getPassword();
        $client->loginUser($user);

        $client->request('POST', '/user/' . $user->getId() . '/edit', [
            'email' => (string) $user->getEmail(),
            'password' => 'prerempli-par-le-navigateur',
            'confirm_password' => 'different',
        ]);

        static::assertSame($avant, $this->hashActuel($user));
    }

    public function testChangementSurSonCompteExigeLeMotDePasseActuel(): void
    {
        $client = static::createClient();
        $user = $this->creerUtilisateurAvecMotDePasse('ancien-mdp');
        $avant = $user->getPassword();
        $client->loginUser($user);

        $this->envoyer($client, $user, ['current_password' => 'faux', 'password' => 'nouveau-mdp', 'confirm_password' => 'nouveau-mdp']);

        static::assertSame($avant, $this->hashActuel($user));
        static::assertCount(0, $this->alertesEnFile());
    }

    public function testConfirmationDifferenteOuTropCourtEstRefuse(): void
    {
        $client = static::createClient();
        $user = $this->creerUtilisateurAvecMotDePasse('ancien-mdp');
        $avant = $user->getPassword();
        $client->loginUser($user);

        $this->envoyer($client, $user, ['current_password' => 'ancien-mdp', 'password' => 'nouveau-mdp', 'confirm_password' => 'autre-chose']);
        static::assertSame($avant, $this->hashActuel($user));

        $this->envoyer($client, $user, ['current_password' => 'ancien-mdp', 'password' => 'abc', 'confirm_password' => 'abc']);
        static::assertSame($avant, $this->hashActuel($user));
    }

    public function testChangementReussiSurSonCompte(): void
    {
        $client = static::createClient();
        $user = $this->creerUtilisateurAvecMotDePasse('ancien-mdp');
        $avant = $user->getPassword();
        $client->loginUser($user);

        $this->envoyer($client, $user, ['current_password' => 'ancien-mdp', 'password' => 'nouveau-mdp', 'confirm_password' => 'nouveau-mdp']);

        static::assertResponseRedirects('/user/' . $user->getId());
        $alertes = $this->alertesEnFile();
        static::assertCount(1, $alertes);
        static::assertSame($user->getEmail(), $alertes[0]->getTo()[0]->getAddress());
        $texte = $this->texte($alertes[0]);
        static::assertStringContainsString('/user/forgot', $texte);
        static::assertStringNotContainsString('membre de l\'équipe', $texte);
        $apres = $this->hashActuel($user);
        static::assertNotSame($avant, $apres);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $fresh = static::getContainer()->get('doctrine')->getManager()->find(User::class, $user->getId());
        static::assertTrue($hasher->isPasswordValid(self::nonNull($fresh), 'nouveau-mdp'));
    }

    public function testUnAdminChangeLeMotDePasseDUnAutreSansLActuel(): void
    {
        $client = static::createClient();
        $cible = $this->creerUtilisateurAvecMotDePasse('ancien-mdp');
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $client->loginUser($admin);

        $this->envoyer($client, $cible, ['password' => 'nouveau-mdp', 'confirm_password' => 'nouveau-mdp']);

        static::assertResponseRedirects('/user/' . $cible->getId());
        $alertes = $this->alertesEnFile();
        static::assertCount(1, $alertes);
        static::assertSame($cible->getEmail(), $alertes[0]->getTo()[0]->getAddress());
        static::assertStringContainsString('par un membre de l\'équipe', $this->texte($alertes[0]));
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $fresh = static::getContainer()->get('doctrine')->getManager()->find(User::class, $cible->getId());
        static::assertTrue($hasher->isPasswordValid(self::nonNull($fresh), 'nouveau-mdp'));
    }

    public function testUneReinitialisationParLienPrevientLeTitulaire(): void
    {
        $client = static::createClient();
        $user = $this->creerUtilisateurAvecMotDePasse('ancien-mdp');
        $user->setConfirmationToken('jeton-de-reinitialisation');
        $user->setTimePasswordResetRequested(time());
        static::getContainer()->get('doctrine')->getManager()->flush();

        $crawler = $client->request('GET', '/user/reset-password/jeton-de-reinitialisation');
        static::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Modifier')->form();
        $nom = $form->getFormNode()->getAttribute('name');
        $client->submit($form, [
            $nom . '[password]' => 'Nouveau-mdp-2027!',
            $nom . '[confirm_password]' => 'Nouveau-mdp-2027!',
        ]);

        static::assertResponseRedirects('/user/' . $user->getId());
        $alertes = $this->alertesEnFile();
        static::assertCount(1, $alertes);
        static::assertSame($user->getEmail(), $alertes[0]->getTo()[0]->getAddress());
    }

    public function testUnJoueurNePeutPasChangerLeMotDePasseDUnAutre(): void
    {
        $client = static::createClient();
        $cible = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $autre = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $client->loginUser($autre);

        $client->request('GET', '/user/' . $cible->getId() . '/password');

        static::assertResponseRedirects('/access_denied');
    }
}
