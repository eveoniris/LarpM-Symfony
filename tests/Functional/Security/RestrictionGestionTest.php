<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\NonNull;
use App\Entity\Restriction;
use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Gestion de la liste des restrictions alimentaires par ROLE_GESTION : ajout, retrait, fusion, suppression limitée.
 */
#[Group('functional')]
class RestrictionGestionTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_GESTION']]));
    }

    private function valeur(string $label, ?string $code = null): Restriction
    {
        $restriction = (new Restriction())
            ->setLabel($label . ' ' . uniqid())
            ->setCode($code);
        $restriction->setAuteur(UserFactory::createOne());
        $this->em->persist($restriction);
        $this->em->flush();

        return $restriction;
    }

    private function choisir(Restriction ...$restrictions): User
    {
        $user = $this->em->find(User::class, UserFactory::createOne()->getId());
        foreach ($restrictions as $restriction) {
            static::assertNotNull($user);
            $user->addRestriction($restriction);
        }
        $this->em->flush();

        return self::nonNull($user);
    }

    private function existe(int $id): bool
    {
        $this->em->clear();

        return null !== $this->em->find(Restriction::class, $id);
    }

    public function testLaListeSeFiltreSeTrieEtCompteLesUtilisateurs(): void
    {
        $suffixe = uniqid();
        $kiwi = $this->valeur('Kiwi ' . $suffixe);
        $ananas = $this->valeur('Ananas ' . $suffixe);
        $this->valeur('Lupin');
        $this->choisir($kiwi);
        $this->choisir($kiwi);

        $crawler = $this->client->request('GET', '/restriction/list', ['q' => $suffixe, 't' => '*']);
        static::assertResponseIsSuccessful();
        $lignes = $crawler->filter('tbody tr');
        static::assertCount(2, $lignes);
        static::assertStringContainsString('Ananas', $lignes->eq(0)->text());
        static::assertStringContainsString('2', $lignes->eq(1)->filter('td')->eq(4)->text());
        static::assertCount(1, $crawler->filter('thead a[href*="label"]'));

        $crawler = $this->client->request('GET', '/restriction/list', ['q' => $suffixe, 't' => '*', 'order_by' => '-label']);
        static::assertStringContainsString($kiwi->getLabel(), $crawler->filter('tbody tr')->eq(0)->text());
        static::assertStringContainsString($ananas->getLabel(), $crawler->filter('tbody tr')->eq(1)->text());

        foreach (['label', '-categorie', 'ordre', '-actif', 'categorie,label', 'inconnu'] as $tri) {
            $this->client->request('GET', '/restriction/list', ['order_by' => $tri]);
            static::assertResponseIsSuccessful($tri);
        }

        // Un tri inconnu garde l'ordre par section, et le choix « Rechercher dans » est lisible.
        $crawler = $this->client->request('GET', '/restriction/list', ['q' => $suffixe, 't' => '*', 'order_by' => 'inconnu']);
        static::assertStringContainsString('Ananas', $crawler->filter('tbody tr')->eq(0)->text());
        static::assertStringNotContainsString('restriction.label', $crawler->filter('select')->text());
    }

    public function testUnJoueurNAccedePasALaGestion(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $this->client->request('GET', '/restriction/add');

        static::assertResponseRedirects('/access_denied');
    }

    public function testLaGestionAjouteUneValeur(): void
    {
        $crawler = $this->client->request('GET', '/restriction/add');
        static::assertResponseIsSuccessful();

        $label = 'Sarrasin ' . uniqid();
        $this->client->submit($crawler
            ->selectButton('restriction_save')
            ->form([
                'restriction[label]' => $label,
                'restriction[categorie]' => 'Intolérance / aliment',
                'restriction[ordre]' => '250',
                'restriction[actif]' => '1',
            ]));

        static::assertResponseRedirects('/restriction/list');
        $creee = $this->em->getRepository(Restriction::class)->findOneBy(['label' => $label]);
        static::assertNotNull($creee);
        static::assertSame(250, $creee->getOrdre());
        static::assertTrue($creee->isActif());
    }

    public function testRetirerPuisRemettreUneValeurAvecUnJetonValide(): void
    {
        $valeur = $this->valeur('Kiwi');
        $action = '/restriction/' . $valeur->getId() . '/actif';

        // Sans jeton valide, rien ne change.
        $this->client->request('POST', $action, ['_token' => str_repeat('x', times: 8)]);
        $this->em->clear();
        static::assertTrue(self::nonNull($this->em->find(Restriction::class, $valeur->getId()))->isActif());

        $crawler = $this->client->request('GET', '/restriction/list');
        $this->client->submit($crawler->filter('form[action="' . $action . '"]')->form());
        static::assertResponseRedirects('/restriction/list');
        $this->em->clear();
        static::assertFalse(self::nonNull($this->em->find(Restriction::class, $valeur->getId()))->isActif());

        $crawler = $this->client->request('GET', '/restriction/list');
        $this->client->submit($crawler->filter('form[action="' . $action . '"]')->form());
        $this->em->clear();
        static::assertTrue(self::nonNull($this->em->find(Restriction::class, $valeur->getId()))->isActif());
    }

    public function testFusionReporteLesChoixSansDoublonEtSupprimeLaSource(): void
    {
        $source = $this->valeur('Fruits de mer');
        $cible = $this->valeur('Crustacés');
        $seulementSource = $this->choisir($source);
        $lesDeux = $this->choisir($source, $cible);
        $sourceId = (int) $source->getId();

        $crawler = $this->client->request('GET', '/restriction/' . $sourceId . '/fusionner');
        static::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Fusionner')->form(['form[cible]' => (string) $cible->getId()]));

        static::assertResponseRedirects('/restriction/list');
        static::assertFalse($this->existe($sourceId));
        foreach ([$seulementSource, $lesDeux] as $user) {
            $restrictions = self::nonNull($this->em->find(User::class, $user->getId()))->getRestrictions();
            static::assertCount(1, $restrictions);
            static::assertSame(self::nonNull($cible)->getId(), self::nonNull($restrictions->first())->getId());
        }
    }

    public function testSeuleUneValeurNonChoisieSeSupprime(): void
    {
        $choisie = $this->valeur('Kiwi');
        $this->choisir($choisie);
        $this->client->request('GET', '/restriction/delete/' . $choisie->getId());
        static::assertResponseRedirects('/restriction/list');
        static::assertTrue($this->existe((int) $choisie->getId()));

        $orpheline = (int) $this->valeur('Faute de frappe')->getId();
        $crawler = $this->client->request('GET', '/restriction/delete/' . $orpheline);
        static::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Supprimer')->form());
        static::assertResponseRedirects('/restriction/list');
        static::assertFalse($this->existe($orpheline));
    }

    public function testAucuneEtAutreSontProtegees(): void
    {
        $autre = $this->em->getRepository(Restriction::class)->findOneBy(['code' => Restriction::CODE_AUTRE]) ?? $this->valeur('Autre', Restriction::CODE_AUTRE);
        $crawler = $this->client->request('GET', '/restriction/list');
        static::assertCount(0, $crawler->filter('form[action="/restriction/' . $autre->getId() . '/actif"]'));

        $this->client->request('GET', '/restriction/' . $autre->getId() . '/fusionner');
        static::assertResponseRedirects('/restriction/list');

        $this->client->request('GET', '/restriction/delete/' . $autre->getId());
        static::assertResponseRedirects('/restriction/list');
        static::assertTrue($this->existe((int) $autre->getId()));
    }
}
