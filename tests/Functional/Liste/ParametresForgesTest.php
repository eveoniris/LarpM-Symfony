<?php

declare(strict_types=1);

namespace App\Tests\Functional\Liste;

use App\Entity\Restriction;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Listes paginées du socle commun : un type de recherche (t) ou un tri (order_by) forgé n'entre pas dans la requête
 * DQL, la page s'affiche normalement, et les recherches et tris déclarés continuent de fonctionner.
 */
#[Group('functional')]
final class ParametresForgesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
    }

    private function valeur(string $label): Restriction
    {
        $restriction = (new Restriction())->setLabel($label);
        $restriction->setAuteur(UserFactory::createOne());
        $this->em->persist($restriction);
        $this->em->flush();

        return $restriction;
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function chargesForgees(): iterable
    {
        $type = '(restriction.label) OR (restriction.id=1) OR restriction.label';
        $tri = 'restriction.id) DESC OR (1=1).label';

        yield 'restrictions, type' => ['/restriction/list', ['q' => 'x', 't' => $type]];
        yield 'restrictions, tri' => ['/restriction/list', ['order_by' => $tri]];
        yield 'espèces, type' => ['/espece', ['q' => 'x', 't' => '(espece.nom) OR (espece.id=1) OR espece.nom']];
        yield 'espèces, tri' => ['/espece', ['order_by' => 'espece.id) DESC OR (1=1).nom']];
        yield 'connaissances secrètes, tri' => ['/connaissance', ['q' => '1', 't' => 'secret', 'order_by' => 'connaissance.id) DESC OR (1=1).label']];
    }

    /** @param array<string, string> $parametres */
    #[DataProvider('chargesForgees')]
    public function testUneChargeForgeeNeCassePasLaListe(string $liste, array $parametres): void
    {
        $this->client->request('GET', $liste, $parametres);

        static::assertResponseIsSuccessful();
    }

    public function testUnTypeForgeNeFiltrePasSurUneAutreValeur(): void
    {
        $suffixe = uniqid();
        $kiwi = $this->valeur('Kiwi ' . $suffixe);
        $ananas = $this->valeur('Ananas ' . $suffixe);

        // Injectée, la charge ne garderait que la valeur d'id connu (Kiwi). Ignorée, elle ne filtre rien : la liste
        // complète s'affiche, Ananas compris.
        $charge = \sprintf('(restriction.label) OR (restriction.id=%d) OR restriction.label', $kiwi->getId());
        $crawler = $this->client->request('GET', '/restriction/list', ['q' => 'introuvable-' . $suffixe, 't' => $charge]);

        static::assertResponseIsSuccessful();
        $tableau = $crawler->filter('table')->text('');
        static::assertStringContainsString($kiwi->getLabel(), $tableau);
        static::assertStringContainsString($ananas->getLabel(), $tableau);
    }

    public function testRechercheEtTriDeclaresFonctionnent(): void
    {
        $suffixe = uniqid();
        $kiwi = $this->valeur('Kiwi ' . $suffixe);
        $ananas = $this->valeur('Ananas ' . $suffixe);

        $crawler = $this->client->request('GET', '/restriction/list', ['q' => $suffixe, 't' => 'restriction.label', 'order_by' => '-label']);
        static::assertResponseIsSuccessful();
        $lignes = $crawler->filter('tbody tr');
        static::assertCount(2, $lignes);
        static::assertStringContainsString($kiwi->getLabel(), $lignes->eq(0)->text());
        static::assertStringContainsString($ananas->getLabel(), $lignes->eq(1)->text());

        $crawler = $this->client->request('GET', '/espece', ['order_by' => 'type,espece.nom']);
        static::assertResponseIsSuccessful();
    }
}
