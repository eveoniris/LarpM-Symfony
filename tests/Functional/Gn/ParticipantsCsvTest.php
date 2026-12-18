<?php

declare(strict_types=1);

namespace App\Tests\Functional\Gn;

use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Export CSV de /gn/{gn}/participants : tous les participants du jeu demandé (et seulement eux),
 * colonnes dans l'ordre de l'en-tête.
 */
#[Group('functional')]
class ParticipantsCsvTest extends WebTestCase
{
    public function testExportDuJeuDemandeAvecColonnesAlignees(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $gn = GnFactory::createOne();
        $autreGn = GnFactory::createOne();

        $avecEtatCivil = UserFactory::createOne([
            'email' => 'complet@example.test',
            'discordPseudo' => 'pseudo_discord',
            'etatCivil' => EtatCivilFactory::new(['nom' => 'Dupont', 'prenom' => 'Jeanne']),
        ]);
        $participant = ParticipantFactory::createOne(['gn' => $gn, 'user' => $avecEtatCivil]);

        // Plus que la taille de page de la liste (10).
        for ($i = 0; $i < 11; ++$i) {
            ParticipantFactory::createOne([
                'gn' => $gn,
                'user' => UserFactory::createOne([
                    'email' => sprintf('sans-ec-%d@example.test', $i),
                    'username' => sprintf('pseudo_%d', $i),
                ]),
            ]);
        }

        ParticipantFactory::createOne(['gn' => $autreGn, 'user' => UserFactory::createOne(['email' => 'autre-gn@example.test'])]);

        ob_start();
        $client->request('GET', sprintf('/gn/%d/participantsCSV', $gn->getId()));
        $csv = (string) ob_get_clean() . (string) $client->getInternalResponse()->getContent();

        static::assertResponseIsSuccessful();

        $lignes = array_values(array_filter(explode("\n", str_replace(search: "\xEF\xBB\xBF", replace: '', subject: $csv))));
        $entete = str_getcsv($lignes[0], separator: ';', enclosure: '"', escape: '\\');
        static::assertSame(['ID participant', 'Participant', 'Email', 'Discord', 'Billet', 'Restauration', 'ID personnage', 'Personnage', 'N° groupe', 'Groupe'], $entete);
        static::assertCount(1 + 12, $lignes, 'Un en-tête puis les 12 participants du jeu, sans pagination.');

        $parId = [];
        foreach (array_slice($lignes, offset: 1) as $ligne) {
            $colonnes = str_getcsv($ligne, separator: ';', enclosure: '"', escape: '\\');
            static::assertCount(\count($entete), $colonnes);
            $parId[$colonnes[0]] = $colonnes;
        }

        $complet = $parId[(string) $participant->getId()];
        static::assertSame('Dupont Jeanne', $complet[1]);
        static::assertSame('complet@example.test', $complet[2]);
        static::assertSame('pseudo_discord', $complet[3]);

        // Sans état civil : repli sur le nom d'utilisateur, comme la page.
        static::assertStringContainsString(';pseudo_0;sans-ec-0@example.test;', $csv);
        static::assertStringNotContainsString('autre-gn@example.test', $csv);
    }

    /**
     * Le bouton « Télécharger la liste » est proposé aux orgas comme aux admins ; un simple joueur n'accède pas à la page.
     *
     * @return iterable<string, array{string}>
     */
    public static function rolesAvecBouton(): iterable
    {
        yield 'orga' => ['ROLE_ORGA'];
        yield 'admin' => ['ROLE_ADMIN'];
    }

    #[DataProvider('rolesAvecBouton')]
    public function testLeBoutonDeTelechargementEstAffichePourOrgaEtAdmin(string $role): void
    {
        $client = static::createClient();
        $gn = GnFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('GET', sprintf('/gn/%d/participants', $gn->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorExists(sprintf('a[href="/gn/%d/participantsCSV"]', $gn->getId()));
    }

    public function testUnJoueurNeVoitNiLaPageNiLeBouton(): void
    {
        $client = static::createClient();
        $gn = GnFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', sprintf('/gn/%d/participants', $gn->getId()));
        static::assertResponseRedirects('/access_denied');

        $client->request('GET', sprintf('/gn/%d/participantsCSV', $gn->getId()));
        static::assertResponseRedirects('/access_denied');
    }
}
