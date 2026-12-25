<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\Item;
use App\Entity\Localisation;
use App\Entity\Objet;
use App\Entity\Personnage;
use App\Entity\QrCodeScanLog;
use App\Entity\Quality;
use App\Entity\Rangement;
use App\Entity\User;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Objet de jeu scanné (API de l'application et page du site) : droit d'accès et journal des scans.
 */
#[Group('functional')]
#[Group('SEC-01')]
final class ApiJoueurObjetTest extends WebTestCase
{
    private const array BETA = ['ROLE_USER', 'ROLE_BETA_TEST'];

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        EspeceFactory::createOne(['nom' => 'Humain']);
    }

    public function testLeProprietaireLitUnObjetConnuEtLeScanEstJournalise(): void
    {
        $user = UserFactory::createOne(['roles' => self::BETA]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $item = $this->item($personnage);

        $reponse = $this->scan($item, $user, ['personnage' => $personnage->getId()]);

        static::assertResponseIsSuccessful();
        static::assertSame(['id', 'label', 'numero', 'identification', 'description', 'special'], array_keys($reponse));
        static::assertSame('Amulette', $reponse['label']);
        static::assertSame([true], $this->journal());
    }

    public function testUnObjetInconnuEstRefuseMaisJournalise(): void
    {
        $user = UserFactory::createOne(['roles' => self::BETA]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);

        $this->scan($this->item(), $user, ['personnage' => $personnage->getId()]);

        static::assertResponseStatusCodeSame(403);
        static::assertSame([false], $this->journal());
    }

    public function testLePersonnageDAutruiEstRefuseDansLApiEtSurLeSite(): void
    {
        $autre = PersonnageFactory::createOne(['user' => UserFactory::createOne()]);
        $item = $this->item($autre);
        $intrus = UserFactory::createOne(['roles' => self::BETA]);

        $this->scan($item, $intrus, ['personnage' => $autre->getId()]);
        static::assertResponseStatusCodeSame(403);

        $this->client->loginUser($intrus);
        $this->client->request('GET', '/personnage/' . (string) $autre->getId() . '/item/' . (string) $item->getId());
        static::assertResponseRedirects('/access_denied');

        static::assertSame([], $this->journal());
    }

    public function testSansBetaNiPersonnageNiObjet(): void
    {
        $item = $this->item();

        $this->scan($item, UserFactory::createOne(['roles' => ['ROLE_USER']]), []);
        static::assertResponseStatusCodeSame(403);

        $sansPersonnage = UserFactory::createOne(['roles' => self::BETA]);
        $this->scan($item, $sansPersonnage, []);
        static::assertResponseStatusCodeSame(404);
    }

    private function item(?Personnage $porteur = null): Item
    {
        $localisation = (new Localisation())->setLabel('Local');
        $this->em->persist($localisation);
        $rangement = (new Rangement())
            ->setLabel('Malle')
            ->setLocalisation($localisation);
        $this->em->persist($rangement);
        $objet = (new Objet())->setNom('Amulette');
        $objet->setNumero('42');
        $objet->setRangement($rangement);
        $this->em->persist($objet);

        $qualite = (new Quality())
            ->setLabel('Commune')
            ->setNumero(1);
        // Le constructeur ajoute une valeur vide (monnaie et nombre obligatoires) inutile ici.
        $qualite->getQualityValeurs()->clear();
        $this->em->persist($qualite);

        $item = new Item();
        $item->setLabel('Amulette');
        $item->setDescription('Une amulette.');
        $item->setNumero(42);
        $item->setIdentification('A');
        $item->setCouleur('aucune');
        $item->setObjet($objet);
        $item->setQuality($qualite);
        $this->em->persist($item);

        $porteur?->addItem($item);
        $this->em->flush();

        return $item;
    }

    /**
     * @param array<string, mixed> $corps
     *
     * @return array<array-key, mixed>
     */
    private function scan(Item $item, User $user, array $corps): array
    {
        // Le jeton embarque l'IP et l'agent de la requête courante : il en faut une.
        static::getContainer()->get(RequestStack::class)->push(Request::create('/'));
        $jeton = static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
        $this->client->request(
            'POST',
            '/api/joueur/objet/' . (string) $item->getId() . '/scan',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $jeton],
            content: (string) json_encode($corps),
        );

        return (array) json_decode((string) $this->client->getResponse()->getContent(), associative: true);
    }

    /** @return list<bool|null> */
    private function journal(): array
    {
        return array_map(static fn (QrCodeScanLog $log): ?bool => $log->isAllowed(), $this->em->getRepository(QrCodeScanLog::class)->findBy([], ['id' => 'ASC']));
    }
}
