<?php

declare(strict_types=1);

namespace App\Tests\Functional\Participant;

use App\Tests\Support\NonNull;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le joueur change lui-même son personnage principal tant que son groupe n'est pas verrouillé.
 */
#[Group('functional')]
final class ChangementPrincipalTest extends WebTestCase
{
    use NonNull;

    public function testLeJoueurChangeSonPrincipal(): void
    {
        $client = static::createClient();
        [$participant, , $autre] = $this->contexte($client);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageOld', $participant->getId()));
        static::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Valider')->form();
        $form['form[personnage]']->select((string) $autre->getId());
        $client->submit($form);

        static::assertResponseRedirects(\sprintf('/gn/%d', $participant->getGn()->getId()));
        static::assertSame($autre->getId(), $this->recharger($participant)->getPersonnage()?->getId());
    }

    public function testChoisirSaReleveEchangeLesRoles(): void
    {
        $client = static::createClient();
        [$participant, $principal, $releve] = $this->contexte($client, avecReleve: true);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageOld', $participant->getId()));
        $form = $crawler->selectButton('Valider')->form();
        $form['form[personnage]']->select((string) $releve->getId());
        $client->submit($form);

        $recharge = $this->recharger($participant);
        static::assertSame($releve->getId(), $recharge->getPersonnage()?->getId());
        static::assertSame($principal->getId(), $recharge->getPersonnageReleve()?->getId());
    }

    public function testUnHeritierAClasseSecreteNEstPasPropose(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);
        $heritier = PersonnageFactory::createOne([
            'user' => $participant->getUser(),
            'vivant' => true,
            'classe' => ClasseFactory::createOne(['secrete' => true]),
        ]);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageOld', $participant->getId()));

        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter(\sprintf('select[name="form[personnage]"] option[value="%d"]', $heritier->getId())));
    }

    public function testLeJoueurNePeutPasLibererLaParticipation(): void
    {
        $client = static::createClient();
        [$participant, $principal] = $this->contexte($client);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageOld', $participant->getId()));
        $form = $crawler->selectButton('Valider')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['form']['personnage'] = '';
        $client->request('POST', $form->getUri(), $valeurs);

        static::assertSame($principal->getId(), $this->recharger($participant)->getPersonnage()?->getId());
    }

    public function testLeGroupeVerrouilleBloqueLeChangement(): void
    {
        $client = static::createClient();
        [$participant, $principal] = $this->contexte($client, verrouille: true);

        $client->request('GET', \sprintf('/participant/%d/personnageOld', $participant->getId()));

        static::assertResponseRedirects(\sprintf('/gn/%d', $participant->getGn()->getId()));
        static::assertSame($principal->getId(), $this->recharger($participant)->getPersonnage()?->getId());
    }

    public function testUnAutreJoueurNePeutPasChanger(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', \sprintf('/participant/%d/personnageOld', $participant->getId()));

        static::assertResponseRedirects('/access_denied');
    }

    public function testLeBoutonModifierDuPrincipalMeneALaPageDeChangement(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);

        $crawler = $client->request('GET', \sprintf('/participant/%d/index', $participant->getId()));

        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter(\sprintf('a[href="/participant/%d/personnageOld"]', $participant->getId())));
    }

    /**
     * @return array{0: Participant, 1: Personnage, 2: Personnage}
     */
    private function contexte(KernelBrowser $client, bool $verrouille = false, bool $avecReleve = false): array
    {
        $gn = GnFactory::createOne(['date_fin' => new \DateTime('+2 months')]);
        $user = UserFactory::createOne();
        $principal = PersonnageFactory::createOne(['user' => $user, 'vivant' => true]);
        $autre = PersonnageFactory::createOne(['user' => $user, 'vivant' => true]);
        $participant = ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $user,
            'groupeGn' => GroupeGnFactory::createOne(['groupe' => GroupeFactory::createOne(['lock' => $verrouille]), 'gn' => $gn]),
            'billet' => BilletFactory::createOne(['gn' => $gn, 'user' => $user]),
            'personnage' => $principal,
            'personnageReleve' => $avecReleve ? $autre : null,
        ]);
        $client->loginUser($user);

        return [$participant, $principal, $autre];
    }

    private function recharger(Participant $participant): Participant
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return self::nonNull($em->find(Participant::class, $participant->getId()));
    }
}
