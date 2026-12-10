<?php

declare(strict_types=1);

namespace App\Tests\Functional\Gn;

use App\Entity\ParticipantHasRestauration;
use App\Entity\Rarete;
use App\Entity\Ressource;
use App\Entity\Restauration;
use App\Entity\Restriction;
use App\Entity\User;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Exports CSV des orgas (FédéGN, participants incomplets, quêtes, restauration, restrictions) : en ISO-8859-1, en-tête
 * compris, et lisibles même pour un participant sans état civil.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
final class ExportsCsvOrgaTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testLExportFedeGnListeLesBilletsConcernes(): void
    {
        $gn = GnFactory::createOne();
        $federe = BilletFactory::createOne(['gn' => $gn, 'fedegn' => true]);
        $simple = BilletFactory::createOne(['gn' => $gn, 'fedegn' => false]);
        ParticipantFactory::createOne(['gn' => $gn, 'billet' => $federe, 'user' => $this->user('Gédéon', 'gedeon@example.test')]);
        ParticipantFactory::createOne(['gn' => $gn, 'billet' => $federe, 'user' => UserFactory::createOne(['email' => 'sans-ec@example.test'])]);
        ParticipantFactory::createOne(['gn' => $gn, 'billet' => $simple, 'user' => $this->user('Autre', 'autre@example.test')]);

        $lignes = $this->exporter('/gn/' . (string) $gn->getId() . '/fedegn', 'ROLE_ORGA', 'eveoniris_fedegn');

        static::assertSame(['Nom', 'Prénom', 'Email', 'Date de naissance', 'fedegn'], $lignes[0]);
        static::assertCount(3, $lignes);
        $parEmail = self::indexer($lignes, colonne: 2);
        static::assertSame(['Gédéon', '1990-05-17'], [$parEmail['gedeon@example.test'][0], $parEmail['gedeon@example.test'][3]]);
        static::assertSame(['', '', 'sans-ec@example.test', '?', '?'], $parEmail['sans-ec@example.test']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function exportsDeContacts(): iterable
    {
        yield 'sans billet' => ['withoutbillet', 'sans_billet'];
        yield 'sans groupe' => ['withoutgroup', 'sans_groupe'];
        yield 'sans personnage' => ['withoutperso', 'sans_perso'];
    }

    #[DataProvider('exportsDeContacts')]
    public function testLExportListeLesParticipantsIncomplets(string $route, string $fichier): void
    {
        $gn = GnFactory::createOne();
        $billet = BilletFactory::createOne(['gn' => $gn]);
        // Sans billet, puis avec billet mais sans groupe ni personnage
        ParticipantFactory::createOne(['gn' => $gn, 'billet' => null, 'user' => $this->user('Élise', 'sans-billet@example.test')]);
        ParticipantFactory::createOne([
            'gn' => $gn,
            'billet' => $billet,
            'groupeGn' => null,
            'personnage' => null,
            'user' => $this->user('Élise', 'incomplet@example.test'),
        ]);

        $lignes = $this->exporter('/gn/' . (string) $gn->getId() . '/participants/' . $route . '/csv', 'ROLE_ORGA', 'eveoniris_participants_' . $fichier);

        $attendu = 'withoutbillet' === $route ? 'sans-billet@example.test' : 'incomplet@example.test';
        static::assertSame(['Nom', 'Prénom', 'Email'], $lignes[0]);
        static::assertCount(2, $lignes);
        static::assertSame(['Élise', $attendu], [$lignes[1][0], $lignes[1][2]]);
    }

    /** Avec moins de 7 ressources disponibles, les récompenses restent sous leur titre. */
    public function testLExportDesQuetesGardeSesColonnesAlignees(): void
    {
        GroupeFactory::createOne(['nom' => 'Gardiens du Gué', 'numero' => 4242]);
        $commun = $this->enregistrer(
            (new Rarete())
                ->setLabel('Commun')
                ->setValue(1),
        );
        $this->enregistrer(
            (new Ressource())
                ->setLabel('Blé')
                ->setRarete($commun),
        );

        $lignes = $this->exporter('/groupe/quetes?csv=1', 'ROLE_SCENARISTE', 'eveoniris_quetes');

        $quete = self::indexer($lignes, colonne: 0)['#4242 Gardiens du Gué'];
        static::assertSame(['Blé', '', '', '', '', '', '', '', ''], \array_slice($quete, offset: 2, length: 9));
        static::assertSame('recompense 1', $lignes[0][11]);
        static::assertNotSame('', $quete[11]);
    }

    public function testLesExportsDeRestauration(): void
    {
        $restauration = (new Restauration())
            ->setLabel('Auberge du Gué')
            ->setDescription('Menu du soir');
        $this->em->persist($restauration);
        $mangeur = $this->user('Zoé', 'zoe@example.test');
        foreach (['Végétarien', 'Sans gluten'] as $label) {
            $mangeur->addRestriction($this->restriction($label));
        }
        $autre = $this->em->getRepository(Restriction::class)->findOneBy(['code' => Restriction::CODE_AUTRE]) ?? $this->restriction('Autre')->setCode(Restriction::CODE_AUTRE);
        $mangeur->addRestriction($autre);
        foreach ([$mangeur, UserFactory::createOne(['restrictionsSaisiesLe' => null])] as $user) {
            $this->em->persist(
                (new ParticipantHasRestauration())
                    ->setDate(new DateTime())
                    ->setParticipant(ParticipantFactory::createOne(['user' => $user]))
                    ->setRestauration($restauration),
            );
        }
        $this->em->flush();
        $id = (string) $restauration->getId();
        $this->em->clear();

        $lignes = $this->exporter('/restauration/download', 'ROLE_ADMIN', 'eveoniris_restaurations');
        static::assertSame(['nom', 'nombre'], $lignes[0]);
        static::assertContains(['Auberge du Gué', '2'], $lignes);

        $this->em->clear();
        $lignes = $this->exporter('/restauration/' . $id . '/users-export', 'ROLE_ORGA', 'eveoniris_restaurations_' . $id);
        static::assertSame(['nom', 'prenom', 'restriction', 'quantite', 'autre_a_preciser', 'a_confirmer'], $lignes[0]);
        static::assertCount(3, $lignes);
        $zoe = self::indexer($lignes, colonne: 0)['Zoé'];
        static::assertEqualsCanonicalizing(['Végétarien', 'Sans gluten', $autre->getLabel()], explode(' - ', (string) $zoe[2]));
        static::assertSame(['oui', 'non'], [$zoe[4], $zoe[5]], '« Autre » est signalée, la saisie est confirmée');
        static::assertContains(['', '', '', '1', 'non', 'oui'], $lignes, 'Sans état civil ni confirmation, la ligne sort quand même');

        // Les pages signalent aussi « Autre ».
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));
        $this->client->request('GET', '/restauration/' . $id . '/users');
        static::assertSelectorTextContains('[data-restriction-autre]', 'Autre, à préciser');
        $this->client->request('GET', '/restauration/' . $id . '/restrictions');
        static::assertSelectorExists('[data-restriction-autre]');
    }

    public function testLExportDesRestrictions(): void
    {
        $this->restriction('Végétarien');

        $lignes = $this->exporter('/restriction/download', 'ROLE_ORGA', 'eveoniris_restrictions');

        static::assertSame(['nom', 'categorie', 'proposee', 'nombre'], $lignes[0]);
        static::assertContains(['Végétarien', '', 'oui', '0'], $lignes);
    }

    /**
     * Télécharge l'export, vérifie ses en-têtes et renvoie ses lignes relues en UTF-8. Le rôle joueur est refusé.
     *
     * @return list<list<string|null>>
     */
    private function exporter(string $url, string $role, string $fichier): array
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', $url);
        static::assertResponseRedirects('/access_denied');

        $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=ISO-8859-1');
        static::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=' . $fichier . '_' . date('Ymd') . '.csv');

        $csv = (string) mb_convert_encoding($this->client->getInternalResponse()->getContent(), to_encoding: 'UTF-8', from_encoding: 'ISO-8859-1');

        $lignes = [];
        foreach (explode("\n", trim($csv)) as $ligne) {
            /** @var list<string|null> $cellules */
            $cellules = str_getcsv($ligne, separator: ';', escape: '');
            $lignes[] = $cellules;
        }

        return $lignes;
    }

    /**
     * Lignes indexées par la valeur d'une colonne.
     *
     * @param list<list<string|null>> $lignes
     *
     * @return array<string, list<string|null>>
     */
    private static function indexer(array $lignes, int $colonne): array
    {
        $index = [];
        foreach ($lignes as $ligne) {
            $index[(string) $ligne[$colonne]] = $ligne;
        }

        return $index;
    }

    private function user(string $nom, string $email): User
    {
        return UserFactory::createOne([
            'email' => $email,
            'etatCivil' => EtatCivilFactory::createOne(['nom' => $nom, 'date_naissance' => new DateTime('1990-05-17')]),
        ]);
    }

    private function restriction(string $label): Restriction
    {
        return $this->enregistrer(
            (new Restriction())
                ->setLabel($label)
                ->setCreationDate(new DateTime())
                ->setUpdateDate(new DateTime())
                ->setUserRelatedByAuteurId(UserFactory::createOne()),
        );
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
