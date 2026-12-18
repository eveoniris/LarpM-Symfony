<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Debriefing;
use App\Entity\Intrigue;
use App\Entity\Rumeur;
use App\Repository\BaseRepository;
use App\Service\OrderBy;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Anomalies de listes (#247) : rumeurs sans territoire, colonne « Description » des intrigues, sens du tri par GN des
 * debriefings. Le DQL est généré puis analysé par Doctrine, sans exécuter de requête.
 */
#[Group('integration')]
final class ListesAnomaliesTriTest extends KernelTestCase
{
    /**
     * @param class-string          $entite
     * @param array<string, string> $parametres
     * @param array<string, string> $defauts
     */
    private function requete(string $entite, array $parametres = [], array $defauts = []): string
    {
        self::bootKernel();
        $repository = static::getContainer()->get(EntityManagerInterface::class)->getRepository($entite);
        static::assertInstanceOf(BaseRepository::class, $repository);

        $pile = new RequestStack();
        $pile->push(Request::create('/', 'GET', $parametres));
        $orderBy = (new OrderBy($pile))->setDefaultOrders($defauts);

        $qb = $repository->search(null, BaseRepository::SEARCH_NOONE, $orderBy);
        // Analyse le DQL : une exception est levée s'il est invalide.
        $qb->getQuery()->getAST();

        return $qb->getDQL();
    }

    public function testLesRumeursSansTerritoireRestentDansLaListe(): void
    {
        $dql = $this->requete(Rumeur::class, ['order_by' => 'territoire.nom']);

        static::assertStringContainsString('LEFT JOIN rumeur.territoire territoire', $dql);
        static::assertStringNotContainsString(' INNER JOIN rumeur.territoire', $dql);
        static::assertDoesNotMatchRegularExpression('/(?<!LEFT )JOIN rumeur\.territoire/', $dql);
        // Le tri sur territoire.nom reste valide avec la jointure externe.
        static::assertStringContainsString('ORDER BY territoire.nom ASC', $dql);
    }

    public function testLaColonneDescriptionDesIntriguesEstTriableParSaDescription(): void
    {
        $template = (string) file_get_contents(\dirname(__DIR__, 3) . '/templates/intrigue/list.twig');
        static::assertMatchesRegularExpression('/\'name\'\s*:\s*\'Description\',\s*\'field\'\s*:\s*\'description\'/', $template);
        static::assertDoesNotMatchRegularExpression('/\'description\'\s*:\s*\'numero\'/', $template);

        $dql = $this->requete(Intrigue::class, ['order_by' => 'description']);
        static::assertStringContainsString('ORDER BY intrigue.description ASC', $dql);
    }

    public function testLeTriParGnSuitLeSensDemande(): void
    {
        static::assertStringContainsString('ORDER BY debriefing.gn ASC', $this->requete(Debriefing::class, ['order_by' => 'gn', 'order_dir' => 'ASC']));
        static::assertStringContainsString('ORDER BY debriefing.gn DESC', $this->requete(Debriefing::class, ['order_by' => 'gn', 'order_dir' => 'DESC']));
    }

    public function testLeTriParDefautDuControleurPlaceLeGnLePlusRecentEnPremier(): void
    {
        $dql = $this->requete(Debriefing::class, [], ['gn' => 'DESC', 'id' => 'DESC']);

        static::assertStringContainsString('ORDER BY debriefing.gn DESC, debriefing.id DESC', $dql);
    }

    public function testLeTriParDefautDesDebriefingsResteValide(): void
    {
        static::assertStringContainsString('ORDER BY', $this->requete(Debriefing::class));
    }

    public function testLeTriParGroupeDesDebriefingsSeFaitSurLeNomDuGroupe(): void
    {
        $asc = $this->requete(Debriefing::class, ['order_by' => 'groupe', 'order_dir' => 'ASC']);
        $desc = $this->requete(Debriefing::class, ['order_by' => 'groupe', 'order_dir' => 'DESC']);

        static::assertStringContainsString('ORDER BY groupe.nom ASC', $asc);
        static::assertStringContainsString('ORDER BY groupe.nom DESC', $desc);
        // L'alias « groupe » est déjà celui de la jointure : il ne doit pas être redéclaré dans le SELECT.
        static::assertStringNotContainsString('AS groupe,', $asc);
        static::assertDoesNotMatchRegularExpression('/AS groupe(\s|,|$)/', $desc);
    }
}
