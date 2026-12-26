<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Module « Gestion du stock » (/gestion-stock) : règles métier et écrans, vérifiés par les commandes app:stock:verifier*,
 * et accès à l'accueil et aux dossiers selon le rôle.
 */
#[Group('functional')]
final class GestionStockTest extends WebTestCase
{
    /** @return iterable<string, array{string, array<string, string>}> */
    public static function commandes(): iterable
    {
        yield 'règles métier' => ['app:stock:verifier-gestion', ['mode' => 'tout']];
        yield 'écrans' => ['app:stock:verifier-ecrans', []];
        yield 'retour partiel' => ['app:stock:verifier', ['quoi' => 'retour']];
        yield 'dossier clôturé' => ['app:stock:verifier', ['quoi' => 'cloture']];
        yield 'retour en excès' => ['app:stock:verifier', ['quoi' => 'exces']];
        yield 'emprunt' => ['app:stock:verifier-emprunt', ['quoi' => 'emprunt']];
        yield 'emprunt refusé' => ['app:stock:verifier-emprunt', ['quoi' => 'refus']];
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('commandes')]
    public function testLesVerificationsDuModuleReussissent(string $commande, array $arguments): void
    {
        $noyau = static::bootKernel();
        UserFactory::createOne(['roles' => ['ROLE_USER']]);

        $testeur = new CommandTester((new Application($noyau))->find($commande));
        $code = $testeur->execute($arguments);

        static::assertSame(0, $code, $testeur->getDisplay());
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function acces(): iterable
    {
        yield 'administrateur du stock, accueil' => ['ROLE_STOCK_ADMIN', '/gestion-stock', true];
        yield 'administrateur du stock, dossiers' => ['ROLE_STOCK_ADMIN', '/gestion-stock/dossiers', true];
        yield 'scénariste, accueil' => ['ROLE_SCENARISTE', '/gestion-stock', true];
        yield 'scénariste, dossiers' => ['ROLE_SCENARISTE', '/gestion-stock/dossiers', false];
        yield 'compte simple, accueil' => ['ROLE_USER', '/gestion-stock', false];
        yield 'ancien rôle stock, accueil' => ['ROLE_STOCK', '/gestion-stock', false];
    }

    #[DataProvider('acces')]
    public function testAccesSelonLeRole(string $role, string $url, bool $autorise): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));
        $client->request('GET', $url);

        if ($autorise) {
            static::assertResponseIsSuccessful();
        } else {
            static::assertResponseRedirects('/access_denied');
        }
    }
}
