<?php

declare(strict_types=1);

namespace App\Tests\Functional\Referentiel;

use App\Entity\Appelation;
use App\Entity\AttributeType;
use App\Entity\Lieu;
use App\Entity\Lignee;
use App\Entity\Loi;
use App\Entity\Monnaie;
use App\Entity\PersonnageLignee;
use App\Entity\Quality;
use App\Entity\Titre;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\GenreFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Référentiels de règles et de scénario (âges, types d'attribut, bonus, genres, qualités, monnaies, appellations, titres,
 * lois, lieux, lignées) : chaque page refuse le rôle insuffisant et s'affiche pour le bon rôle.
 */
#[Group('functional')]
final class ReferentielsAccesTest extends WebTestCase
{
    private const array REGLE_OU_SCENARISTE = [
        ['ROLE_USER',  'ROLE_ORGA'],
        ['ROLE_REGLE', 'ROLE_SCENARISTE'],
    ];
    private const array REGLE = [['ROLE_USER', 'ROLE_SCENARISTE'], ['ROLE_REGLE']];
    private const array SCENARISTE = [['ROLE_USER', 'ROLE_REGLE'], ['ROLE_SCENARISTE']];

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return iterable<string, array{string, array{list<string>, list<string>}}> */
    public static function pages(): iterable
    {
        yield 'âges' => ['/age/', self::REGLE_OU_SCENARISTE];
        yield 'détail d\'âge' => ['/age/{age}/detail', self::REGLE_OU_SCENARISTE];
        yield 'personnages d\'un âge' => ['/age/{age}/perso', self::REGLE_OU_SCENARISTE];
        yield 'ajout d\'âge' => ['/age/add', self::REGLE];
        yield 'modification d\'âge' => ['/age/{age}/update', self::REGLE];
        yield 'suppression d\'âge' => ['/age/{age}/delete', self::REGLE];

        yield 'types d\'attribut' => ['/attributType/', self::REGLE_OU_SCENARISTE];
        yield 'détail de type d\'attribut' => ['/attributType/{attributeType}', self::REGLE_OU_SCENARISTE];
        yield 'ajout de type d\'attribut' => ['/attributType/add', self::REGLE];
        yield 'modification de type d\'attribut' => ['/attributType/{attributeType}/update', self::REGLE];
        yield 'suppression de type d\'attribut' => ['/attributType/{attributeType}/delete', self::REGLE];

        yield 'bonus' => ['/bonus', self::REGLE_OU_SCENARISTE];
        yield 'détail de bonus' => ['/bonus/{bonus}', self::REGLE_OU_SCENARISTE];
        yield 'détail de bonus (adresse longue)' => ['/bonus/{bonus}/detail', self::REGLE_OU_SCENARISTE];
        yield 'personnages d\'un bonus' => ['/bonus/{bonus}/personnages', self::REGLE_OU_SCENARISTE];
        yield 'ajout de bonus' => ['/bonus/add', self::REGLE];
        yield 'modification de bonus' => ['/bonus/{bonus}/update', self::REGLE];
        yield 'suppression de bonus' => ['/bonus/{bonus}/delete', self::REGLE];

        yield 'genres' => ['/genre', self::REGLE_OU_SCENARISTE];
        yield 'détail de genre' => ['/genre/{genre}', self::REGLE_OU_SCENARISTE];
        yield 'ajout de genre' => ['/genre/add', self::REGLE];
        yield 'modification de genre' => ['/genre/{genre}/update', self::REGLE];

        yield 'qualités' => ['/quality', self::SCENARISTE];
        yield 'ajout de qualité' => ['/quality/add', self::SCENARISTE];
        yield 'détail de qualité' => ['/quality/{quality}/detail', self::SCENARISTE];
        yield 'modification de qualité' => ['/quality/{quality}/update', self::SCENARISTE];
        yield 'suppression de qualité' => ['/quality/{quality}/delete', self::SCENARISTE];

        yield 'monnaies' => ['/monnaie', self::SCENARISTE];
        yield 'ajout de monnaie' => ['/monnaie/add', self::SCENARISTE];
        yield 'détail de monnaie' => ['/monnaie/{monnaie}/detail', self::SCENARISTE];
        yield 'modification de monnaie' => ['/monnaie/{monnaie}/update', self::SCENARISTE];
        yield 'suppression de monnaie' => ['/monnaie/{monnaie}/delete', self::SCENARISTE];

        yield 'appellations' => ['/appelation', self::SCENARISTE];
        yield 'ajout d\'appellation' => ['/appelation/add', self::SCENARISTE];
        yield 'détail d\'appellation' => ['/appelation/{appelation}/detail', self::SCENARISTE];
        yield 'modification d\'appellation' => ['/appelation/{appelation}/update', self::SCENARISTE];

        yield 'titres' => ['/titre', self::SCENARISTE];
        yield 'ajout de titre' => ['/titre/add', self::SCENARISTE];
        yield 'détail de titre' => ['/titre/{titre}/detail', self::SCENARISTE];
        yield 'modification de titre' => ['/titre/{titre}/update', self::SCENARISTE];
        yield 'suppression de titre' => ['/titre/{titre}/delete', self::SCENARISTE];

        yield 'lois' => ['/loi', self::SCENARISTE];
        yield 'ajout de loi' => ['/loi/add', self::SCENARISTE];
        yield 'détail de loi' => ['/loi/{loi}', self::SCENARISTE];
        yield 'modification de loi' => ['/loi/{loi}/update', self::SCENARISTE];
        yield 'suppression de loi' => ['/loi/{loi}/delete', self::SCENARISTE];

        yield 'lieux' => ['/lieu', self::SCENARISTE];
        yield 'impression des lieux' => ['/lieu/print', self::SCENARISTE];
        yield 'export des lieux' => ['/lieu/download', self::SCENARISTE];
        yield 'ajout de lieu' => ['/lieu/add', self::SCENARISTE];
        yield 'détail de lieu' => ['/lieu/{lieu}', self::SCENARISTE];
        yield 'modification de lieu' => ['/lieu/{lieu}/update', self::SCENARISTE];
        yield 'suppression de lieu' => ['/lieu/{lieu}/delete', self::SCENARISTE];
        yield 'documents d\'un lieu' => ['/lieu/{lieu}/document', self::SCENARISTE];

        yield 'lignées' => ['/lignee', self::SCENARISTE];
        yield 'ajout de lignée' => ['/lignee/add', self::SCENARISTE];
        yield 'détail de lignée' => ['/lignee/{lignee}', self::SCENARISTE];
        yield 'modification de lignée' => ['/lignee/{lignee}/update', self::SCENARISTE];
        yield 'ajout de membre à une lignée' => ['/lignee/{lignee}/addMembre', self::SCENARISTE];
    }

    /** @param array{list<string>, list<string>} $roles rôles refusés, rôles acceptés */
    #[DataProvider('pages')]
    public function testChaquePageRefuseLeRoleInsuffisantEtSAfficheAvecLeBon(string $url, array $roles): void
    {
        $url = $this->remplir($url);
        [$refuses, $acceptes] = $roles;

        foreach ($refuses as $role) {
            $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', message: $role . ' sur ' . $url);
        }

        foreach ($acceptes as $role) {
            $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $this->client->request('GET', $url);
            static::assertResponseIsSuccessful($role . ' sur ' . $url);
        }
    }

    public function testLExportDesLieuxEstUnCsv(): void
    {
        $lieu = new Lieu();
        $lieu->setNom('Taverne du Gué');
        $this->enregistrer($lieu);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/lieu/download');

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=ISO-8859-1');
        $csv = (string) $this->client->getInternalResponse()->getContent();
        static::assertStringStartsWith('nom;description;documents
', $csv);
        static::assertStringContainsString((string) mb_convert_encoding('Taverne du Gué', to_encoding: 'ISO-8859-1'), $csv);
    }

    /** @return iterable<string, array{string}> */
    public static function tris(): iterable
    {
        yield 'statut (champ calculé)' => ['status'];
        yield 'champ inconnu' => ['inexistant'];
        yield 'nom' => ['nom'];
    }

    /** Liste des personnages d'un bonus : un tri sur un champ qui n'est pas une colonne ne fait plus planter la page. */
    #[DataProvider('tris')]
    public function testLaListeDesPersonnagesDUnBonusAccepteToutTri(string $tri): void
    {
        $bonus = BonusFactory::createOne();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_REGLE']]));

        $this->client->request('GET', '/bonus/' . (string) $bonus->getId() . '/personnages?order_by=' . $tri . '&order_dir=DESC');

        static::assertResponseIsSuccessful();
    }

    public function testRetirerUnMembreDeLigneeDemandeLeFormulaire(): void
    {
        $lignee = $this->enregistrer((new Lignee())->setNom('Maison Aldric'));
        $personnage = PersonnageFactory::createOne(['nom' => 'Aldric le Jeune']);
        $membre = $this->enregistrer(
            (new PersonnageLignee())
                ->setPersonnage($personnage)
                ->setLignee($lignee),
        );
        $url = '/lignee/' . $lignee->getId() . '/removeMembre';
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        // Un lien (GET) ne retire plus rien
        $this->client->request('GET', $url . '?membre=' . $membre->getId());
        static::assertResponseStatusCodeSame(405);

        // Un envoi sans jeton est refusé
        $this->client->request('POST', $url, ['membre' => (string) $membre->getId()]);
        static::assertResponseRedirects('/lignee/' . $lignee->getId(), 303);
        $this->em->clear();
        static::assertNotNull($this->em->find(PersonnageLignee::class, $membre->getId()));

        // Le formulaire de la fiche retire le membre
        $crawler = $this->client->request('GET', '/lignee/' . $lignee->getId());
        $this->client->submit($crawler->filter('form[action="' . $url . '"]')->form());
        static::assertResponseRedirects('/lignee/' . $lignee->getId(), 303);
        $this->em->clear();
        static::assertNull($this->em->find(PersonnageLignee::class, $membre->getId()));
    }

    /** Remplace chaque {entite} de l'adresse par l'id d'un élément créé pour le test. */
    private function remplir(string $url): string
    {
        $fabriques = [
            'age' => AgeFactory::createOne(...),
            'bonus' => BonusFactory::createOne(...),
            'genre' => GenreFactory::createOne(...),
            'attributeType' => fn (): object => $this->enregistrer((new AttributeType())->setLabel('Force')),
            'quality' => $this->qualite(...),
            'monnaie' => fn (): object => $this->enregistrer(
                (new Monnaie())
                    ->setLabel('Couronne')
                    ->setDescription('Or'),
            ),
            'appelation' => fn (): object => $this->enregistrer((new Appelation())->setLabel('Baronnie')),
            'titre' => fn (): object => $this->enregistrer(
                (new Titre())
                    ->setLabel('Baron')
                    ->setRenomme(5),
            ),
            'loi' => fn (): object => $this->enregistrer((new Loi())->setLabel('Loi du sel')),
            'lieu' => fn (): object => $this->enregistrer((new Lieu())->setNom('Port')),
            'lignee' => fn (): object => $this->enregistrer((new Lignee())->setNom('Maison Aldric')),
        ];

        return (string) preg_replace_callback('/\{(\w+)\}/', static fn (array $m): string => (string) $fabriques[$m[1]]()->getId(), $url);
    }

    /** Une qualité naît avec une valeur vide (pour son formulaire) : on la renseigne pour pouvoir l'enregistrer. */
    private function qualite(): Quality
    {
        $qualite = (new Quality())->setLabel('Rare');
        $valeur = $qualite->getQualityValeurs()->first();
        static::assertNotFalse($valeur);
        $valeur
            ->setQuality($qualite)
            ->setMonnaie($this->enregistrer(
                (new Monnaie())
                    ->setLabel('Couronne')
                    ->setDescription('Or'),
            ))
            ->setNombre(3);

        return $this->enregistrer($qualite);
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
