<?php

declare(strict_types=1);

namespace App\Tests\Functional\Scenario;

use App\Entity\GroupeHasRessource;
use App\Entity\Rarete;
use App\Entity\Ressource;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Jeux économique et stratégique, trombinoscope : pages réservées aux scénaristes, calées sur le prochain GN (le GN actif).
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
final class JeuStrategiqueTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'économie' => ['/economie'];
        yield 'export économie' => ['/economie/csv'];
        yield 'stratégie' => ['/strategie'];
        yield 'export stratégie' => ['/strategie/csv'];
        yield 'trombinoscope' => ['/trombinoscope'];
        yield 'trombinoscope personnalisé' => ['/trombinoscope/perso'];
    }

    #[DataProvider('pages')]
    public function testLaPageEstReserveeAuxScenaristes(string $url): void
    {
        GnFactory::createOne(['actif' => true]);

        foreach (['ROLE_USER', 'ROLE_REGLE', 'ROLE_ORGA'] as $role) {
            $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', message: $role . ' sur ' . $url);
        }

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful($url);
    }

    /** @return iterable<string, array{string}> */
    public static function pagesDuProchainGn(): iterable
    {
        yield 'économie' => ['/economie'];
        yield 'export économie' => ['/economie/csv'];
        yield 'stratégie' => ['/strategie'];
        yield 'trombinoscope' => ['/trombinoscope'];
    }

    /** Sans GN actif, retour à l'accueil avec un message au lieu d'une erreur. */
    #[DataProvider('pagesDuProchainGn')]
    public function testSansGnActifLaPageRenvoieALAccueil(string $url): void
    {
        $this->em->getConnection()->executeStatement('UPDATE gn SET actif = 0');

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', $url);

        static::assertResponseRedirects('/');
        $this->client->followRedirect();
        static::assertSelectorTextContains('body', 'Aucun GN actif');
    }

    public function testLExportStrategiqueEstUnCsvEnIso(): void
    {
        // Un fief est un territoire rattaché à un territoire parent et sans territoire enfant
        TerritoireFactory::createOne(['nom' => 'Fief du Gué', 'territoire' => TerritoireFactory::createOne(['nom' => 'Baronnie'])]);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/strategie/csv');

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=ISO-8859-1');
        $csv = $this->client->getInternalResponse()->getContent();
        static::assertStringStartsWith('fief;groupe;Statut;Constructions;', $csv);
        static::assertStringContainsString((string) mb_convert_encoding('Défense max', to_encoding: 'ISO-8859-1'), $csv);
        static::assertStringContainsString((string) mb_convert_encoding('"Fief du Gué";Aucun;stable;', to_encoding: 'ISO-8859-1'), $csv);
        static::assertStringNotContainsString('Baronnie', $csv);
    }

    /** Une ressource détenue par plusieurs groupes du GN est cumulée (le total était perdu au-delà du premier groupe). */
    public function testLaPageEconomiqueCumuleLesRessourcesDesGroupes(): void
    {
        $gn = GnFactory::createOne(['actif' => true]);
        $rarete = $this->enregistrer(
            (new Rarete())
                ->setLabel('Commune')
                ->setValue(1),
        );
        $sel = $this->enregistrer(
            (new Ressource())
                ->setLabel('Sel gemme')
                ->setRarete($rarete),
        );
        foreach ([2, 3, 4] as $quantite) {
            $groupe = GroupeFactory::createOne();
            GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
            $this->enregistrer(
                (new GroupeHasRessource())
                    ->setGroupe($groupe)
                    ->setRessource($sel)
                    ->setQuantite($quantite),
            );
        }

        $this->em->clear();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/economie');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Sel gemme : 9');
    }

    /** Fiefs des groupes inscrits au prochain GN, avec leur statut (une énumération, qui faisait planter l'export). */
    public function testLExportEconomiqueListeLesFiefsDesGroupesDuGn(): void
    {
        $groupe = GroupeFactory::createOne(['nom' => 'Gardiens du Gué']);
        GroupeGnFactory::createOne(['gn' => GnFactory::createOne(['actif' => true]), 'groupe' => $groupe]);
        TerritoireFactory::createOne(['nom' => 'Fief du Gué', 'groupe' => $groupe]);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/economie/csv');

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=ISO-8859-1');
        $csv = $this->client->getInternalResponse()->getContent();
        static::assertStringContainsString((string) mb_convert_encoding('Fief du Gué', to_encoding: 'ISO-8859-1'), $csv);
        static::assertStringContainsString('Gardiens', $csv);
        static::assertStringContainsString(';stable;', $csv);
    }

    /** Le trombinoscope personnalisé retrouve les personnages par leurs numéros, quel que soit le séparateur. */
    public function testLeTrombinoscopePersonnaliseListeLesPersonnagesDemandes(): void
    {
        $aldric = PersonnageFactory::createOne(['nom' => 'Aldric le Jeune']);
        $berthe = PersonnageFactory::createOne(['nom' => 'Berthe la Rousse']);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $crawler = $this->client->request('GET', '/trombinoscope/perso');
        // Une seule balise de formulaire (le gabarit en imbriquait une seconde)
        static::assertSame(1, substr_count($this->client->getInternalResponse()->getContent(), needle: '<form name="form"'));

        $this->client->submit($crawler
            ->selectButton('Envoyer')
            ->form([
                'form[titre]' => 'Conseil du Gué',
                'form[ids]' => (string) $aldric->getId() . "  \n" . (string) $berthe->getId(),
            ]));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Conseil du Gué');
        static::assertSelectorTextContains('body', 'Aldric le Jeune');
        static::assertSelectorTextContains('body', 'Berthe la Rousse');
    }

    public function testLeTrombinoscopePersonnaliseSImprime(): void
    {
        $aldric = PersonnageFactory::createOne(['nom' => 'Aldric le Jeune']);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $crawler = $this->client->request('GET', '/trombinoscope/perso');
        $this->client->submit($crawler
            ->selectButton('Imprimer')
            ->form([
                'form[titre]' => 'Conseil du Gué',
                'form[ids]' => (string) $aldric->getId(),
            ]));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Aldric le Jeune');
    }

    /**
     * @template T of object
     *
     * @param T $entite
     *
     * @return T
     */
    private function enregistrer(object $entite): object
    {
        $this->em->persist($entite);
        $this->em->flush();

        return $entite;
    }
}
