<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Age;
use App\Entity\AutreMonde;
use App\Entity\Bonus;
use App\Entity\Cosmogonie;
use App\Entity\Debriefing;
use App\Entity\Document;
use App\Entity\Espece;
use App\Entity\Groupe;
use App\Entity\Intrigue;
use App\Entity\Level;
use App\Entity\Merveille;
use App\Entity\Rumeur;
use App\Entity\Technologie;
use App\Repository\BaseRepository;
use App\Service\OrderBy;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Colonnes de listes rendues triables (#239) : un clic d'en-tête (order_by=<field>) produit l'ORDER BY déclaré, avec
 * la jointure nécessaire pour les relations. Le DQL est généré puis analysé par Doctrine, sans exécuter de requête.
 */
#[Group('integration')]
final class ListesTriColonnesTest extends KernelTestCase
{
    /** @return iterable<string, array{class-string, string, string, string}> */
    public static function triProvider(): iterable
    {
        yield 'level : cout favori' => [Level::class, 'coutFavori', 'ORDER BY level.cout_favori ASC', ''];
        yield 'level : cout meconnu décroissant' => [Level::class, 'coutMeconu', 'level.cout_meconu DESC', 'DESC'];
        yield 'groupe : type (pj)' => [Groupe::class, 'pj', 'ORDER BY groupe.pj ASC', ''];
        yield 'groupe : scenariste (état civil)' => [Groupe::class, 'scenariste_nom', 'ORDER BY etatCivil.nom ASC', ''];
        yield 'merveille : territoire (jointure)' => [Merveille::class, 'territoire', 'LEFT JOIN merveille.territoire territoire', ''];
        yield 'merveille : territoire (tri)' => [Merveille::class, 'territoire', 'ORDER BY territoire.nom ASC', ''];
        yield 'merveille : bonus (tri)' => [Merveille::class, 'bonus', 'ORDER BY bonus.titre ASC', ''];
        yield 'debriefing : scénariste (tri)' => [Debriefing::class, 'user.username', 'ORDER BY user.username ASC', ''];
        yield 'debriefing : date de création' => [Debriefing::class, 'creation_date', 'ORDER BY debriefing.creation_date ASC', ''];
        yield 'rumeur : gn (jointure)' => [Rumeur::class, 'gn.label', 'LEFT JOIN rumeur.gn gn', ''];
        yield 'rumeur : gn (tri)' => [Rumeur::class, 'gn.label', 'ORDER BY gn.label ASC', ''];
        yield 'rumeur : date de mise à jour' => [Rumeur::class, 'updateDate', 'ORDER BY rumeur.update_date ASC', ''];
    }

    /** @param class-string $entite */
    #[DataProvider('triProvider')]
    public function testUnClicSurLEnTeteProduitLOrderByDeclare(string $entite, string $champ, string $attendu, string $sens): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $repository = $em->getRepository($entite);
        static::assertInstanceOf(BaseRepository::class, $repository);

        $parametres = ['order_by' => $champ];
        if ('' !== $sens) {
            $parametres['order_dir'] = $sens;
        }
        $pile = new RequestStack();
        $pile->push(Request::create('/', 'GET', $parametres));

        $qb = $repository->search(null, BaseRepository::SEARCH_NOONE, new OrderBy($pile));

        static::assertStringContainsString($attendu, $qb->getDQL());
        // Le DQL doit aussi être valide pour Doctrine (champs et jointures existants) : analyse sans connexion à la base.
        $qb->getQuery()->getAST(); // lève une exception si le DQL est invalide
    }

    /** @return iterable<string, array{class-string}> */
    public static function repositoriesModifiesProvider(): iterable
    {
        $entites = [
            Age::class,
            AutreMonde::class,
            Bonus::class,
            Cosmogonie::class,
            Debriefing::class,
            Document::class,
            Espece::class,
            Groupe::class,
            Intrigue::class,
            Level::class,
            Merveille::class,
            Rumeur::class,
            Technologie::class,
        ];

        foreach ($entites as $entite) {
            yield $entite => [$entite];
        }
    }

    /**
     * Sans order_by, le tri par défaut parcourt toutes les clés de sortAttributes() : chaque clé ajoutée (et sa
     * jointure) doit donc rester valide pour Doctrine.
     *
     * @param class-string $entite
     */
    #[DataProvider('repositoriesModifiesProvider')]
    public function testLeTriParDefautResteValide(string $entite): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(EntityManagerInterface::class)->getRepository($entite);
        static::assertInstanceOf(BaseRepository::class, $repository);

        $pile = new RequestStack();
        $pile->push(Request::create('/', 'GET'));

        $qb = $repository->search(null, BaseRepository::SEARCH_NOONE, new OrderBy($pile));

        static::assertStringContainsString('ORDER BY', $qb->getDQL());
        $qb->getQuery()->getAST(); // lève une exception si le DQL est invalide
    }
}
