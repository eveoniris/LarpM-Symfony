<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\Etat;
use App\Entity\Localisation;
use App\Entity\Objet;
use App\Entity\Proprietaire;
use App\Entity\Rangement;
use App\Entity\Tag;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Module Stock (ROLE_STOCK) : accès à chaque page, référentiels (états, localisations, rangements, propriétaires, tags)
 * et cycle de vie d'un objet (ajout, modification, clonage, tags, suppression, recherche).
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
final class StockTest extends WebTestCase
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
        yield 'accueil' => ['/stock'];
        yield 'états' => ['/stock/etat'];
        yield 'ajout d\'état' => ['/stock/etat/add'];
        yield 'modification d\'état' => ['/stock/etat/{etat}/update'];
        yield 'localisations' => ['/stock/localisation'];
        yield 'ajout de localisation' => ['/stock/localisation/add'];
        yield 'modification de localisation' => ['/stock/localisation/{localisation}/update'];
        yield 'rangements' => ['/stock/rangement'];
        yield 'ajout de rangement' => ['/stock/rangement/add'];
        yield 'modification de rangement' => ['/stock/rangement/{rangement}/update'];
        yield 'propriétaires' => ['/stock/proprietaire'];
        yield 'ajout de propriétaire' => ['/stock/proprietaire/add'];
        yield 'modification de propriétaire' => ['/stock/proprietaire/{proprietaire}/update'];
        yield 'tags' => ['/stock/tag'];
        yield 'ajout de tag' => ['/stock/tag/add'];
        yield 'modification de tag' => ['/stock/tag/{tag}'];
        yield 'objets' => ['/stock/objet'];
        yield 'ajout d\'objet' => ['/stock/objet/add'];
        yield 'détail d\'objet' => ['/stock/objet/{objet}/detail'];
        yield 'modification d\'objet' => ['/stock/objet/{objet}/update'];
        yield 'clonage d\'objet' => ['/stock/objet/{objet}/clone'];
        yield 'suppression d\'objet' => ['/stock/objet/{objet}/delete'];
        yield 'tags d\'objet' => ['/stock/objet/{objet}/tag'];
        yield 'photo d\'objet' => ['/stock/objet/{objet}/photo'];
        yield 'objets sans propriétaire' => ['/stock/objet/list-without-proprio'];
        yield 'objets sans rangement' => ['/stock/objet/list-without-rangement'];
        yield 'objets sans responsable' => ['/stock/objet/list-without-responsable'];
        yield 'export CSV' => ['/stock/objet/export'];
    }

    #[DataProvider('pages')]
    public function testChaquePageEstReserveeAuStock(string $url): void
    {
        $objet = $this->objet('Lanterne', '12');
        $url = strtr($url, [
            '{etat}' => (string) $this->etat('Neuf')->getId(),
            '{localisation}' => (string) $objet->getRangement()?->getLocalisation()?->getId(),
            '{rangement}' => (string) $objet->getRangement()?->getId(),
            '{proprietaire}' => (string) $this->proprietaire('Asso')->getId(),
            '{tag}' => (string) $this->tag('Lumière')->getId(),
            '{objet}' => (string) $objet->getId(),
        ]);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', $url);
        static::assertResponseRedirects('/access_denied', message: 'ROLE_USER sur ' . $url);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful('ROLE_STOCK sur ' . $url);
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function referentiels(): iterable
    {
        yield 'état' => ['etat', Etat::class, ['label' => 'Abîmé']];
        yield 'localisation' => ['localisation', Localisation::class, ['label' => 'Grange']];
        yield 'propriétaire' => ['proprietaire', Proprietaire::class, ['nom' => 'Prêteur', 'adresse' => '1 rue du Port']];
        yield 'tag' => ['tag', Tag::class, ['nom' => 'Costume']];
    }

    /**
     * @param class-string $classe
     * @param array<string, string> $valeurs
     */
    #[DataProvider('referentiels')]
    public function testUnReferentielSeCreeSeModifieEtSeSupprime(string $nom, string $classe, array $valeurs): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));
        $champ = (string) array_key_first($valeurs);

        $crawler = $this->client->request('GET', '/stock/' . $nom . '/add');
        $this->client->submit($crawler->filter('form[name="' . $nom . '"]')->form($this->prefixer($nom, $valeurs)));
        static::assertResponseRedirects('/stock/' . $nom);
        /** @var Etat|Localisation|Proprietaire|Tag|null $element */
        $element = $this->em->getRepository($classe)->findOneBy([$champ => $valeurs[$champ]]);
        static::assertNotNull($element);

        $id = (string) $element->getId();
        $urlModification = 'tag' === $nom ? '/stock/tag/' . $id : '/stock/' . $nom . '/' . $id . '/update';
        $crawler = $this->client->request('GET', $urlModification);
        $this->client->submit($crawler->filter('[name="' . $nom . '[update]"]')->form([$nom . '[' . $champ . ']' => 'Renommé']));
        static::assertResponseRedirects('/stock/' . $nom);
        $this->em->clear();
        static::assertNotNull($this->em->getRepository($classe)->findOneBy([$champ => 'Renommé']));

        $crawler = $this->client->request('GET', $urlModification);
        $this->client->submit($crawler->filter('[name="' . $nom . '[delete]"]')->form());
        static::assertResponseRedirects('/stock/' . $nom);
        $this->em->clear();
        static::assertNull($this->em->getRepository($classe)->findOneBy([$champ => 'Renommé']));
    }

    public function testUnRangementSeCreeDansUneLocalisation(): void
    {
        $localisation = $this->localisation('Hangar');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/rangement/add');
        $this->client->submit($crawler
            ->filter('form[name="rangement"]')
            ->form([
                'rangement[label]' => 'Étagère B',
                'rangement[localisation]' => (string) $localisation->getId(),
            ]));

        static::assertResponseRedirects('/stock/rangement');
        $rangement = $this->em->getRepository(Rangement::class)->findOneBy(['label' => 'Étagère B']);
        static::assertSame($localisation->getId(), $rangement?->getLocalisation()?->getId());
    }

    public function testUnObjetSAjouteSeModifieSeCloneEtSeSupprime(): void
    {
        $rangement = $this->objet('Témoin', '1')->getRangement();
        $tag = $this->tag('Décor');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/objet/add');
        $this->client->submit($crawler
            ->filter('[name="objet[save]"]')
            ->form([
                'objet[nom]' => 'Coffre',
                'objet[numero]' => '41',
                'objet[rangement]' => (string) $rangement?->getId(),
            ]));
        static::assertResponseRedirects('/stock/objet', 303);
        $coffre = $this->em->getRepository(Objet::class)->findOneBy(['nom' => 'Coffre']);
        static::assertNotNull($coffre);

        $crawler = $this->client->request('GET', '/stock/objet/' . $coffre->getId() . '/update');
        $this->client->submit($crawler->filter('[name="objet[update]"]')->form(['objet[nom]' => 'Coffre ferré']));
        static::assertResponseRedirects('/stock/objet');

        // Le clone prend le numéro suivant.
        $crawler = $this->client->request('GET', '/stock/objet/' . $coffre->getId() . '/clone');
        $this->client->submit($crawler->filter('[name="objet[save]"]')->form());
        static::assertResponseRedirects('/stock/objet', 303);
        $this->em->clear();
        $clone = $this->em->getRepository(Objet::class)->findOneBy(['numero' => '42']);
        static::assertSame('Coffre ferré', $clone?->getNom());

        $crawler = $this->client->request('GET', '/stock/objet/' . $coffre->getId() . '/tag');
        $this->client->submit($crawler->filter('form[name="objet_tag"]')->form(['objet_tag[tags]' => [(string) $tag->getId()]]));
        static::assertResponseRedirects('/stock/objet');
        $this->em->clear();
        static::assertCount(1, $this->em->find(Objet::class, $coffre->getId())?->getTags() ?? []);

        $crawler = $this->client->request('GET', '/stock/objet/' . $coffre->getId() . '/delete');
        $this->client->submit($crawler->filter('form[name="objet_delete"]')->form());
        static::assertResponseRedirects('/stock/objet');
        $this->em->clear();
        static::assertNull($this->em->find(Objet::class, $coffre->getId()));
    }

    /** @return iterable<string, array{string, string, list<string>}> critère, valeur, objets trouvés */
    public static function recherches(): iterable
    {
        yield 'tout critère' => ['*', 'Lanterne', ['Lanterne']];
        yield 'par nom' => ['nom', 'Corde', ['Corde']];
        yield 'par numéro' => ['numero', '77', ['Corde']];
        yield 'par description' => ['description', 'chanvre', ['Corde']];
        yield 'apostrophe dans la valeur' => ['nom', "l'arc", ["Arc de l'archer"]];
        // Concaténée dans la requête, cette saisie ferait remonter tous les objets
        yield 'tentative de détournement' => ['nom', "x%' OR objet.nom LIKE '%", []];
    }

    /** @param list<string> $attendus */
    #[DataProvider('recherches')]
    public function testLaRechercheDObjetsFiltreSansInterpreterLaSaisie(string $type, string $valeur, array $attendus): void
    {
        $this->objet('Lanterne', '12');
        $this->objet('Corde', '77', 'En chanvre');
        $this->objet("Arc de l'archer", '5');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/objet');
        $crawler = $this->client->submit($crawler
            ->filter('form[name="objet_find"]')
            ->form([
                'objet_find[type]' => $type,
                'objet_find[value]' => $valeur,
            ]));

        static::assertResponseIsSuccessful();
        $page = $crawler->filter('body')->text();
        foreach (['Lanterne', 'Corde', "Arc de l'archer"] as $nom) {
            if (\in_array($nom, $attendus, strict: true)) {
                static::assertStringContainsString($nom, $page, $type . ' = ' . $valeur);
            } else {
                static::assertStringNotContainsString($nom, $page, $type . ' = ' . $valeur);
            }
        }
    }

    /** La recherche « tout critère » ne doit pas annuler le filtre par tag. */
    public function testLaRechercheToutCritereRespecteLeFiltreParTag(): void
    {
        $tag = $this->tag('Lumière');
        $lanterne = $this->objet('Lanterne', '12');
        $lanterne->addTag($tag);
        $this->em->flush();
        // Un autre tag : avec l'ancien OR non groupé, la recherche « tout critère » le faisait remonter
        $cassee = $this->objet('Lanterne cassée', '13');
        $cassee->addTag($this->tag('Rebut'));
        $this->em->flush();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/objet');
        $option = $crawler->filter('select[name="objet_find[tag]"] option')->reduce(static fn ($o) => 'Lumière' === trim($o->text()));
        $crawler = $this->client->submit($crawler
            ->filter('form[name="objet_find"]')
            ->form([
                'objet_find[type]' => '*',
                'objet_find[value]' => 'Lanterne',
                'objet_find[tag]' => (string) $option->attr('value'),
            ]));

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Lanterne', $crawler->filter('body')->text());
        static::assertStringNotContainsString('Lanterne cassée', $crawler->filter('body')->text());
    }

    public function testLeFiltreObjetsSansTagNeListeQueLesObjetsSansTag(): void
    {
        $lanterne = $this->objet('Lanterne', '12');
        $lanterne->addTag($this->tag('Lumière'));
        $this->em->flush();
        $this->objet('Corde', '77');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/objet');
        $option = $crawler->filter('select[name="objet_find[tag]"] option')->reduce(static fn ($o) => str_starts_with(trim($o->text()), 'Objets sans tag'));
        static::assertStringContainsString('(1)', $option->text());
        $crawler = $this->client->submit($crawler
            ->filter('form[name="objet_find"]')
            ->form([
                'objet_find[type]' => '*',
                'objet_find[tag]' => (string) $option->attr('value'),
            ]));

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Corde', $crawler->filter('body')->text());
        static::assertStringNotContainsString('Lanterne', $crawler->filter('body')->text());
    }

    public function testLeFiltreObjetsSansRangementSAffiche(): void
    {
        $this->objet('Corde', '77');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/objet');
        $option = $crawler->filter('select[name="objet_find[rangement]"] option')->reduce(static fn ($o) => str_starts_with(trim($o->text()), 'Objets sans rangement'));
        static::assertStringContainsString('(0)', $option->text());
        $crawler = $this->client->submit($crawler
            ->filter('form[name="objet_find"]')
            ->form([
                'objet_find[type]' => '*',
                'objet_find[rangement]' => (string) $option->attr('value'),
            ]));

        static::assertResponseIsSuccessful();
        static::assertStringNotContainsString('Corde', $crawler->filter('body')->text());
    }

    /** Un objet sans investissement le reste quand on modifie autre chose. */
    public function testUnObjetSansInvestissementLeResteALaModification(): void
    {
        $objet = $this->objet('Corde', '77');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/objet/' . $objet->getId() . '/update');
        $this->client->submit($crawler->filter('[name="objet[update]"]')->form(['objet[nom]' => 'Corde longue']));

        $this->em->clear();
        static::assertNull($this->em->find(Objet::class, $objet->getId())?->getInvestissement());
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function investissements(): iterable
    {
        yield 'usage unique' => ['0', false, 'usage unique'];
        yield 'ré-utilisable' => ['1', true, 'ré-utilisable'];
    }

    #[DataProvider('investissements')]
    public function testLInvestissementChoisiEstEnregistreEtAffiche(string $choix, bool $attendu, string $libelle): void
    {
        $rangement = $this->objet('Témoin', '1')->getRangement();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));

        $crawler = $this->client->request('GET', '/stock/objet/add');
        $this->client->submit($crawler
            ->filter('[name="objet[save]"]')
            ->form([
                'objet[nom]' => 'Tonneau',
                'objet[numero]' => '90',
                'objet[rangement]' => (string) $rangement?->getId(),
                'objet[investissement]' => $choix,
            ]));

        $this->em->clear();
        $tonneau = $this->em->getRepository(Objet::class)->findOneBy(['nom' => 'Tonneau']);
        static::assertNotNull($tonneau);
        static::assertSame($attendu, $tonneau->getInvestissement());
        $crawler = $this->client->request('GET', '/stock/objet/' . $tonneau->getId() . '/detail');
        static::assertSame('Investissement :' . $libelle, trim($crawler->filter('li:contains("Investissement")')->text()));
    }

    /**
     * @param array<string, string> $valeurs
     *
     * @return array<string, string>
     */
    private function prefixer(string $formulaire, array $valeurs): array
    {
        $champs = [];
        foreach ($valeurs as $champ => $valeur) {
            $champs[$formulaire . '[' . $champ . ']'] = $valeur;
        }

        return $champs;
    }

    private function etat(string $label): Etat
    {
        $etat = new Etat();
        $etat->setLabel($label);

        return $this->enregistrer($etat);
    }

    private function localisation(string $label): Localisation
    {
        $localisation = new Localisation();
        $localisation->setLabel($label);

        return $this->enregistrer($localisation);
    }

    private function proprietaire(string $nom): Proprietaire
    {
        $proprietaire = new Proprietaire();
        $proprietaire->setNom($nom);
        $proprietaire->setAdresse('Adresse');

        return $this->enregistrer($proprietaire);
    }

    private function tag(string $nom): Tag
    {
        $tag = new Tag();
        $tag->setNom($nom);

        return $this->enregistrer($tag);
    }

    private function objet(string $nom, string $numero, ?string $description = null): Objet
    {
        $rangement = new Rangement();
        $rangement->setLabel('Étagère ' . $numero);
        $rangement->setLocalisation($this->localisation('Entrepôt ' . $numero));
        $this->enregistrer($rangement);

        $objet = new Objet();
        $objet->setNom($nom);
        $objet->setNumero($numero);
        $objet->setDescription($description);
        $objet->setRangement($rangement);

        return $this->enregistrer($objet);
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
