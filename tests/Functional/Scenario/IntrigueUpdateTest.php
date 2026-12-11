<?php

declare(strict_types=1);

namespace App\Tests\Functional\Scenario;

use App\Entity\Intrigue;
use App\Entity\IntrigueHasLieu;
use App\Entity\IntrigueHasModification;
use App\Entity\Lieu;
use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Modification d'une intrigue : les liens retirés du formulaire sont supprimés,
 * les autres sont conservés, et chaque enregistrement trace une modification.
 */
#[Group('functional')]
final class IntrigueUpdateTest extends WebTestCase
{
    public function testEnregistrerSansChangementConserveLesLiens(): void
    {
        $client = static::createClient();
        [$intrigueId, $scenariste] = $this->creerIntrigue(['Tarantia', 'Shadizar']);
        $client->loginUser($scenariste);

        $this->soumettre($client, $intrigueId, []);

        static::assertResponseRedirects('/intrigue/' . $intrigueId, 303);
        static::assertSame(['Shadizar', 'Tarantia'], $this->nomsDesLieux($intrigueId));
        static::assertSame(1, $this->nombreDeModifications($intrigueId));
    }

    public function testLienRetireEstSupprime(): void
    {
        $client = static::createClient();
        [$intrigueId, $scenariste] = $this->creerIntrigue(['Tarantia', 'Shadizar']);
        $client->loginUser($scenariste);

        $this->soumettre($client, $intrigueId, ['intrigue[intrigueHasLieus][1][lieu]']);

        static::assertResponseRedirects('/intrigue/' . $intrigueId, 303);
        static::assertSame(['Tarantia'], $this->nomsDesLieux($intrigueId));
    }

    public function testAjouterUneIntrigue(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $crawler = $client->request('GET', '/intrigue/add');
        static::assertResponseIsSuccessful();

        $client->submit($crawler
            ->selectButton("Ajouter l'intrigue")
            ->form([
                'intrigue[titre]' => 'La caravane de Zamora',
                'intrigue[description]' => 'Description',
                'intrigue[text]' => 'Texte',
                'intrigue[resolution]' => 'Résolution',
                'intrigue[state]' => 'ACTIF',
            ]));

        static::assertResponseRedirects('/intrigue', 303);
        static::assertSame(1, $this->em()->getRepository(Intrigue::class)->count(['titre' => 'La caravane de Zamora']));
    }

    /**
     * @param list<string> $nomsLieux
     *
     * @return array{int, User}
     */
    private function creerIntrigue(array $nomsLieux): array
    {
        $em = $this->em();
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);

        $intrigue = (new Intrigue())
            ->setTitre('Le complot de Tarantia')
            ->setDescription('Description')
            ->setText('Texte')
            ->setResolution('Résolution')
            ->setState('ACTIF')
            ->setUser($em->getReference(User::class, $scenariste->getId()));

        foreach ($nomsLieux as $nom) {
            $lieu = (new Lieu())
                ->setNom($nom)
                ->setDescription('');
            $em->persist($lieu);
            $intrigue->addIntrigueHasLieu(
                (new IntrigueHasLieu())
                    ->setLieu($lieu)
                    ->setIntrigue($intrigue),
            );
        }

        $em->persist($intrigue);
        $em->flush();
        $id = (int) $intrigue->getId();
        $em->clear();

        return [$id, $scenariste];
    }

    /**
     * @param list<string> $champsRetires
     */
    private function soumettre(KernelBrowser $client, int $intrigueId, array $champsRetires): void
    {
        $crawler = $client->request('GET', '/intrigue/' . $intrigueId . '/update');
        static::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Enregistrer')->form();
        foreach ($champsRetires as $champ) {
            $form->remove($champ);
        }

        $client->submit($form);
    }

    /**
     * @return list<string>
     */
    private function nomsDesLieux(int $intrigueId): array
    {
        $em = $this->em();
        $em->clear();
        $noms = [];
        foreach ($em->getRepository(IntrigueHasLieu::class)->findBy(['intrigue' => $intrigueId]) as $lien) {
            $noms[] = (string) $lien->getLieu()->getNom();
        }
        sort($noms);

        return $noms;
    }

    private function nombreDeModifications(int $intrigueId): int
    {
        return $this->em()->getRepository(IntrigueHasModification::class)->count(['intrigue' => $intrigueId]);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
