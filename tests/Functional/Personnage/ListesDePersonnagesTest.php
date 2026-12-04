<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Connaissance;
use App\Entity\Domaine;
use App\Entity\Personnage;
use App\Entity\Potion;
use App\Entity\Priere;
use App\Entity\Sort;
use App\Entity\Sphere;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TechnologieFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Pages « personnages ayant ... » (classe, compétence, sort, potion...) : seuls les personnages concernés, dans l'ordre demandé.
 */
#[Group('functional')]
final class ListesDePersonnagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
    }

    /** @return iterable<string, array{string}> */
    public static function listes(): iterable
    {
        yield 'classe' => ['/classe/%d/personnages'];
        yield 'compétence' => ['/competence/%d/personnages'];
        yield 'connaissance' => ['/connaissance/%d/personnages'];
        yield 'espèce' => ['/espece/%d/personnages'];
        yield 'potion' => ['/magie/potion/%d/personnages'];
        yield 'prière' => ['/magie/priere/%d/personnages'];
        yield 'sort' => ['/magie/sort/%d/personnages'];
        yield 'technologie' => ['/technologie/%d/personnages'];
    }

    #[DataProvider('listes')]
    public function testLaListeNeContientQueLesPersonnagesConcernes(string $url): void
    {
        $personnages = [
            PersonnageFactory::createOne(['nom' => 'Aldric']),
            PersonnageFactory::createOne(['nom' => 'Zoé']),
        ];
        PersonnageFactory::createOne(['nom' => 'Intrus']);
        $url = \sprintf($url, $this->relier($url, $personnages));

        static::assertSame(['Aldric', 'Zoé'], $this->noms($url . '?order_by=nom&order_dir=ASC'));
        static::assertSame(['Zoé', 'Aldric'], $this->noms($url . '?order_by=nom&order_dir=DESC'));
        // Une page de deux lignes au plus, et un tri inconnu ne fait pas planter la page
        static::assertSame(['Zoé'], $this->noms($url . '?order_by=nom&limit=1&page=2'));
        static::assertSame(['Aldric', 'Zoé'], $this->noms($url . '?order_by=status'));
    }

    /** @return iterable<string, array{string}> */
    public static function listesParGn(): iterable
    {
        yield 'compétence' => ['/competence/%d/personnages'];
        yield 'technologie' => ['/technologie/%d/personnages'];
    }

    #[DataProvider('listesParGn')]
    public function testLaListeSeRestreintAUnGn(string $url): void
    {
        $gn = GnFactory::createOne();
        $present = PersonnageFactory::createOne(['nom' => 'Présent']);
        $absent = PersonnageFactory::createOne(['nom' => 'Absent']);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $present, 'user' => UserFactory::createOne()]);
        ParticipantFactory::createOne(['personnage' => $absent, 'user' => UserFactory::createOne()]);
        $url = \sprintf($url, $this->relier($url, [$present, $absent]));

        static::assertSame(['Absent', 'Présent'], $this->noms($url . '?order_by=nom'));
        static::assertSame(['Présent'], $this->noms($url . '/gn/' . (string) $gn->getId() . '?order_by=nom'));
    }

    public function testLaListeDUnGnNeContientQueSesPersonnages(): void
    {
        $gn = GnFactory::createOne();
        foreach (['Aldric', 'Zoé'] as $nom) {
            ParticipantFactory::createOne(['gn' => $gn, 'personnage' => PersonnageFactory::createOne(['nom' => $nom]), 'user' => UserFactory::createOne()]);
        }
        ParticipantFactory::createOne(['personnage' => PersonnageFactory::createOne(['nom' => 'Intrus']), 'user' => UserFactory::createOne()]);
        $url = '/gn/' . (string) $gn->getId() . '/personnages';

        static::assertSame(['Aldric', 'Zoé'], $this->noms($url . '?order_by=nom'));
        static::assertSame(['Aldric', 'Zoé'], $this->noms($url . '?order_by=heroisme'));

        // La gestion des billets a sa propre adresse
        $this->client->request('GET', '/gn/' . (string) $gn->getId() . '/billets');
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('h5', 'Gestion des billets');
    }

    /**
     * Crée l'élément de la page demandée et le donne aux personnages.
     *
     * @param list<Personnage> $personnages
     */
    private function relier(string $url, array $personnages): int
    {
        $element = match (true) {
            str_starts_with($url, '/classe') => ClasseFactory::createOne(),
            str_starts_with($url, '/competence') => CompetenceFactory::createOne(),
            str_starts_with($url, '/espece') => EspeceFactory::createOne(),
            str_starts_with($url, '/technologie') => TechnologieFactory::createOne(),
            str_starts_with($url, '/connaissance') => (new Connaissance())
                ->setLabel('Herbes')
                ->setNiveau(1)
                ->setDocumentUrl(''),
            str_contains($url, '/potion/') => (new Potion())
                ->setLabel('Philtre')
                ->setNiveau(1)
                ->setDocumentUrl('')
                ->setSecret(false),
            str_contains($url, '/priere/') => (new Priere())
                ->setLabel('Litanie')
                ->setNiveau(1)
                ->setSphere($this->enregistrer((new Sphere())->setLabel('Vie'))),
            default => (new Sort())
                ->setLabel('Éclair')
                ->setNiveau(1)
                ->setDomaine($this->enregistrer(
                    (new Domaine())
                        ->setLabel('Foudre')
                        ->setDescription(''),
                )),
        };
        $this->em->persist($element);

        foreach ($personnages as $personnage) {
            match (true) {
                $element instanceof \App\Entity\Classe => $personnage->setClasse($element),
                $element instanceof \App\Entity\Competence => $element->addPersonnage($personnage),
                $element instanceof \App\Entity\Espece => $personnage->addEspece($element),
                $element instanceof \App\Entity\Technologie => $personnage->addTechnologie($element),
                $element instanceof Connaissance => $personnage->addConnaissance($element),
                $element instanceof Potion => $personnage->addPotion($element),
                $element instanceof Priere => $personnage->addPriere($element),
                $element instanceof Sort => $personnage->addSort($element),
            };
        }
        $this->em->flush();
        $id = (int) $element->getId();
        $this->em->clear();

        return $id;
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

        return $entite;
    }

    /** @return list<string> noms des personnages affichés, dans l'ordre */
    private function noms(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        static::assertResponseIsSuccessful($url);

        return array_values($crawler->filter('td.personnage-list-column-nom a')->each(static fn ($lien): string => trim($lien->text())));
    }
}
