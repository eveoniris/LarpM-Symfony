<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Personnage;
use App\Entity\User;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Seuls le joueur du personnage, les scénaristes et les administrateurs modifient sa photo, par l'une ou
 * l'autre des deux adresses d'envoi.
 */
#[Group('functional')]
final class PersonnageTrombineAccesTest extends WebTestCase
{
    /** @return iterable<string, array{string}> */
    public static function adresses(): iterable
    {
        yield 'fiche du personnage' => ['/personnage/%2$d/trombine/update'];
        yield 'participation' => ['/participant/%1$d/personnage/%2$d/trombine'];
    }

    #[DataProvider('adresses')]
    public function testUnAutreJoueurNeModifiePasLaPhoto(string $adresse): void
    {
        $client = static::createClient();
        [$victime, $urlVictime] = $this->personnageAvecParticipation(UserFactory::createOne(), $adresse);
        $intrus = UserFactory::createOne();
        [, $urlIntrus] = $this->personnageAvecParticipation($intrus, $adresse);
        $client->loginUser($intrus);

        $client->request('GET', $urlVictime, server: ['HTTP_REFERER' => 'http://localhost/']);
        static::assertResponseRedirects('/');

        // Envoi direct, avec le jeton obtenu sur son propre formulaire.
        $this->envoyerPhoto($client, $urlIntrus, $urlVictime);
        static::assertResponseRedirects('/');
        static::assertEmpty($this->photoEnBase($victime));
    }

    #[DataProvider('adresses')]
    public function testLeJoueurDuPersonnageAccedeAuFormulaire(string $adresse): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        [, $url] = $this->personnageAvecParticipation($joueur, $adresse);
        $client->loginUser($joueur);

        $client->request('GET', $url);

        static::assertResponseIsSuccessful();
    }

    #[DataProvider('adresses')]
    public function testUnScenaristeAccedeAuFormulaire(string $adresse): void
    {
        $client = static::createClient();
        [, $url] = $this->personnageAvecParticipation(UserFactory::createOne(), $adresse);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $client->request('GET', $url);

        static::assertResponseIsSuccessful();
    }

    /** @return array{Personnage, string} */
    private function personnageAvecParticipation(User $joueur, string $adresse): array
    {
        $personnage = PersonnageFactory::createOne(['user' => $joueur]);
        $participant = ParticipantFactory::createOne([
            'user' => $joueur,
            'gn' => GnFactory::createOne(),
            'personnage' => $personnage,
        ]);

        return [$personnage, sprintf($adresse, $participant->getId(), $personnage->getId())];
    }

    private function envoyerPhoto(KernelBrowser $client, string $formulaire, string $destination): void
    {
        $crawler = $client->request('GET', $formulaire);
        $valeurs = $crawler->selectButton('Envoyer')->form()->getPhpValues();

        $image = tempnam(sys_get_temp_dir(), 'trombine') . '.png';
        imagepng(imagecreatetruecolor(200, 200), $image);

        $client->request(
            'POST',
            $destination,
            $valeurs,
            [
                'trombine' => [
                    'file' => [
                        'name' => 'intrus.png',
                        'type' => 'image/png',
                        'tmp_name' => $image,
                        'error' => \UPLOAD_ERR_OK,
                        'size' => filesize($image),
                    ],
                ],
            ],
            ['HTTP_REFERER' => 'http://localhost/'],
        );

        if (is_file($image)) {
            unlink($image);
        }
    }

    private function photoEnBase(Personnage $personnage): ?string
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Personnage::class)->find($personnage->getId())?->getTrombineUrl();
    }
}
