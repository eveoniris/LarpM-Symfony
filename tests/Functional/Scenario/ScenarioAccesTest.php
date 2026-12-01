<?php

declare(strict_types=1);

namespace App\Tests\Functional\Scenario;

use App\Entity\Construction;
use App\Entity\Document;
use App\Entity\Ingredient;
use App\Entity\Merveille;
use App\Entity\Rumeur;
use App\Entity\Token;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\PersonnageSecondaireFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Éléments de scénario et de règles (rumeurs, merveilles, constructions, ingrédients, jetons, personnages secondaires,
 * documents) : chaque page refuse le rôle insuffisant et s'affiche pour le bon rôle.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
final class ScenarioAccesTest extends WebTestCase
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
        yield 'rumeurs' => ['/rumeur', self::SCENARISTE];
        yield 'détail de rumeur' => ['/rumeur/{rumeur}/detail', self::SCENARISTE];
        yield 'ajout de rumeur' => ['/rumeur/add', self::SCENARISTE];
        yield 'modification de rumeur' => ['/rumeur/{rumeur}/update', self::SCENARISTE];
        yield 'suppression de rumeur' => ['/rumeur/{rumeur}/delete', self::SCENARISTE];

        yield 'merveilles' => ['/merveille', self::REGLE_OU_SCENARISTE];
        yield 'détail de merveille' => ['/merveille/{merveille}/detail', self::REGLE_OU_SCENARISTE];
        yield 'impression des merveilles' => ['/merveille/print', self::REGLE_OU_SCENARISTE];
        yield 'ajout de merveille' => ['/merveille/add', self::REGLE];
        yield 'modification de merveille' => ['/merveille/{merveille}/udpate', self::REGLE];
        yield 'suppression de merveille' => ['/merveille/{merveille}/delete', self::REGLE];

        yield 'constructions' => ['/construction/', self::REGLE_OU_SCENARISTE];
        yield 'détail de construction' => ['/construction/{construction}/detail', self::REGLE_OU_SCENARISTE];
        yield 'territoires d\'une construction' => ['/construction/{construction}/territoires', self::REGLE_OU_SCENARISTE];
        yield 'ajout de construction' => ['/construction/add', self::REGLE];
        yield 'modification de construction' => ['/construction/{construction}/update', self::REGLE];
        yield 'suppression de construction' => ['/construction/{construction}/delete', self::REGLE];

        yield 'ingrédients' => ['/ingredient', self::REGLE_OU_SCENARISTE];
        yield 'détail d\'ingrédient' => ['/ingredient/{ingredient}/detail', self::REGLE_OU_SCENARISTE];
        yield 'ajout d\'ingrédient' => ['/ingredient/add', self::REGLE_OU_SCENARISTE];
        yield 'modification d\'ingrédient' => ['/ingredient/{ingredient}/update', self::REGLE_OU_SCENARISTE];
        yield 'suppression d\'ingrédient' => ['/ingredient/{ingredient}/delete', self::REGLE_OU_SCENARISTE];

        yield 'jetons' => ['/token/', self::REGLE_OU_SCENARISTE];
        yield 'détail de jeton' => ['/token/{token}', self::REGLE_OU_SCENARISTE];
        yield 'impression des jetons' => ['/token/print', self::REGLE_OU_SCENARISTE];
        yield 'export des jetons' => ['/token/download', self::REGLE_OU_SCENARISTE];
        yield 'ajout de jeton' => ['/token/add', self::REGLE];
        yield 'modification de jeton' => ['/token/{token}/update', self::REGLE];
        yield 'suppression de jeton' => ['/token/{token}/delete', self::REGLE];

        yield 'personnages secondaires' => ['/personnageSecondaire', self::REGLE_OU_SCENARISTE];
        yield 'détail de personnage secondaire' => ['/personnageSecondaire/{personnageSecondaire}/detail/', self::REGLE_OU_SCENARISTE];
        yield 'impression de personnage secondaire' => ['/personnageSecondaire/{personnageSecondaire}/print/', self::REGLE_OU_SCENARISTE];
        yield 'ajout de personnage secondaire' => ['/personnageSecondaire/add', self::REGLE];
        yield 'modification de personnage secondaire' => ['/personnageSecondaire/update/{personnageSecondaire}', self::REGLE];
        yield 'suppression de personnage secondaire' => ['/personnageSecondaire/delete/{personnageSecondaire}', self::REGLE];

        yield 'documents' => ['/document', self::SCENARISTE];
        yield 'détail de document' => ['/document/{document}', self::SCENARISTE];
        yield 'impression des documents' => ['/document/print', self::SCENARISTE];
        yield 'export des documents' => ['/document/download', self::SCENARISTE];
        yield 'ajout de document' => ['/document/add', self::SCENARISTE];
        yield 'modification de document' => ['/document/{document}/update', self::SCENARISTE];
        yield 'suppression de document' => ['/document/{document}/delete', self::SCENARISTE];
    }

    /** @param array{list<string>, list<string>} $roles rôles refusés, rôles acceptés */
    #[DataProvider('pages')]
    public function testChaquePageRefuseLeRoleInsuffisantEtSAfficheAvecLeBon(string $url, array $roles): void
    {
        $url = $this->remplir($url);
        [$refuses, $acceptes] = $roles;

        foreach ($refuses as $role) {
            $this->connecter($role);
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', message: $role . ' sur ' . $url);
        }

        foreach ($acceptes as $role) {
            $this->connecter($role);
            $this->client->request('GET', $url);
            static::assertResponseIsSuccessful($role . ' sur ' . $url);
        }
    }

    /** Une rumeur sans territoire (colonne facultative) s'affiche : elle vaut pour tous les territoires. */
    public function testUneRumeurSansTerritoireSAffiche(): void
    {
        $rumeur = $this->rumeur();

        $this->connecter('ROLE_SCENARISTE');
        $this->client->request('GET', '/rumeur/' . (string) $rumeur->getId() . '/detail');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Tous');
    }

    public function testLExportDesDocumentsEstUnCsvEnIso(): void
    {
        $this->document('Carte du Gué');

        $this->connecter('ROLE_SCENARISTE');
        $this->client->request('GET', '/document/download');

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=ISO-8859-1');
        $csv = $this->client->getInternalResponse()->getContent();
        static::assertStringStartsWith('code;titre;impression;', $csv);
        // L'en-tête est converti comme les lignes
        static::assertStringContainsString((string) mb_convert_encoding('date de création', to_encoding: 'ISO-8859-1'), $csv);
        static::assertStringContainsString((string) mb_convert_encoding('Carte du Gué', to_encoding: 'ISO-8859-1'), $csv);
    }

    /** Fichier absent du disque : page introuvable plutôt qu'une erreur. */
    public function testLeFichierAbsentDUnDocumentRenvoieUne404(): void
    {
        $document = $this->document('Lettre perdue');

        $this->connecter('ROLE_SCENARISTE');
        $this->client->request('GET', '/document/get/' . (string) $document->getId());

        static::assertResponseStatusCodeSame(404);
    }

    /** Utilisateur du rôle donné, avec un état civil (l'ajout de personnage secondaire l'exige). */
    private function connecter(string $role): void
    {
        $this->client->loginUser(UserFactory::createOne([
            'roles' => [$role],
            'etatCivil' => EtatCivilFactory::createOne(),
        ]));
    }

    /** Remplace chaque {entite} de l'adresse par l'id d'un élément créé pour le test. */
    private function remplir(string $url): string
    {
        $fabriques = [
            'rumeur' => $this->rumeur(...),
            'merveille' => fn (): object => $this->enregistrer((new Merveille())->setNom('Colosse de bronze')),
            'construction' => fn (): object => $this->enregistrer(
                (new Construction())
                    ->setLabel('Tour de guet')
                    ->setDefense(2),
            ),
            'ingredient' => fn (): object => $this->enregistrer(
                (new Ingredient())
                    ->setLabel('Lotus noir')
                    ->setNiveau(1)
                    ->setDose('une pincée'),
            ),
            'token' => fn (): object => $this->enregistrer(
                (new Token())
                    ->setLabel('Jeton de cuivre')
                    ->setTag('cuivre'),
            ),
            'personnageSecondaire' => PersonnageSecondaireFactory::createOne(...),
            'document' => fn (): object => $this->document('Carte du Gué'),
        ];

        return (string) preg_replace_callback('/\{(\w+)\}/', static fn (array $m): string => (string) $fabriques[$m[1]]()->getId(), $url);
    }

    private function rumeur(): Rumeur
    {
        return $this->enregistrer(
            (new Rumeur())
                ->setText('On dit que le gué est gardé.')
                ->setGn(GnFactory::createOne())
                ->setUser(UserFactory::createOne()),
        );
    }

    private function document(string $titre): Document
    {
        return $this->enregistrer(
            (new Document())
                ->setCode('DOC-' . $titre)
                ->setTitre($titre)
                ->setDocumentUrl('absent-du-disque.pdf')
                ->setImpression(false)
                ->setUser(UserFactory::createOne())
                ->setCreationDate(new DateTime())
                ->setUpdateDate(new DateTime()),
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
