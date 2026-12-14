<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Entity\EtatCivil;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Champ « problèmes médicaux » de l'état civil : facultatif, avec une aide de saisie
 * qui dit qui le lit, et pas d'étiquette vide sur la fiche imprimée.
 */
#[Group('functional')]
class ProblemeMedicauxTest extends WebTestCase
{
    public function testAideDeSaisieEtChampLaisseVide(): void
    {
        $client = static::createClient();

        $etatCivil = EtatCivilFactory::createOne([
            'dateNaissance' => new DateTime('1990-01-01'),
            'telephone' => '0100000000',
            'personneAPrevenir' => 'Contact',
            'telPap' => '0100000001',
        ]);
        $client->loginUser(UserFactory::createOne(['etatCivil' => $etatCivil]));
        $crawler = $client->request('GET', '/user/etatCivil');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Lu par les organisateurs, les scénaristes');
        static::assertCount(1, $crawler->filter('textarea[name$="[probleme_medicaux]"]:not([required])'));

        $client->submit($crawler->selectButton('Sauvegarder')->form());

        static::assertResponseStatusCodeSame(303);
    }

    public function testViderUnChampDejaRempli(): void
    {
        $client = static::createClient();

        $etatCivil = EtatCivilFactory::createOne([
            'dateNaissance' => new DateTime('1990-01-01'),
            'telephone' => '0100000000',
            'personneAPrevenir' => 'Contact',
            'telPap' => '0100000001',
            'problemeMedicaux' => 'Allergie de test',
        ]);
        $id = $etatCivil->getId();
        $client->loginUser(UserFactory::createOne(['etatCivil' => $etatCivil]));
        $crawler = $client->request('GET', '/user/etatCivil');

        $client->submit($crawler->selectButton('Sauvegarder')->form(['etat_civil[probleme_medicaux]' => '']));

        static::assertResponseStatusCodeSame(303);
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $manager->clear();
        static::assertEmpty($manager->find(EtatCivil::class, $id)?->getProblemeMedicaux());
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function fiches(): iterable
    {
        yield 'champ vide' => [null, false];
        yield 'champ rempli' => ['Allergie de test', true];
    }

    #[DataProvider('fiches')]
    public function testFicheImprimee(?string $saisie, bool $affiche): void
    {
        $client = static::createClient();
        // La fiche imprimée affiche l'espèce humaine quand le personnage n'en a pas.
        EspeceFactory::createOne();

        $attributs = null === $saisie ? [] : ['problemeMedicaux' => $saisie];
        $user = UserFactory::createOne(['etatCivil' => EtatCivilFactory::createOne($attributs)]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);

        $client->loginUser($user);
        $client->request('GET', '/personnage/' . (string) $personnage->getId() . '/export');

        static::assertResponseIsSuccessful();
        $contenu = (string) $client->getResponse()->getContent();
        static::assertSame($affiche, str_contains($contenu, 'Problèmes médicaux :'));
    }
}
