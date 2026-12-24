<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Personnage;
use App\Entity\User;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Seuls le joueur du personnage, les scénaristes et les administrateurs modifient sa photo.
 */
#[Group('functional')]
final class PersonnageTrombineAccesTest extends WebTestCase
{
    public function testUnAutreJoueurNeModifiePasLaPhoto(): void
    {
        $client = static::createClient();
        [$victime, $urlVictime] = $this->personnage(UserFactory::createOne());
        $intrus = UserFactory::createOne();
        [, $urlIntrus] = $this->personnage($intrus);
        $client->loginUser($intrus);

        $client->request('GET', $urlVictime, server: ['HTTP_REFERER' => 'http://localhost/']);
        static::assertResponseRedirects('/');

        // Envoi direct, avec le jeton obtenu sur son propre formulaire.
        $this->envoyerPhoto($client, $urlIntrus, $urlVictime);
        static::assertResponseRedirects('/');
        static::assertEmpty($this->photoEnBase($victime));
    }

    public function testLeJoueurDuPersonnageAccedeAuFormulaire(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        [, $url] = $this->personnage($joueur);
        $client->loginUser($joueur);

        $client->request('GET', $url);

        static::assertResponseIsSuccessful();
    }

    public function testUnScenaristeAccedeAuFormulaire(): void
    {
        $client = static::createClient();
        [, $url] = $this->personnage(UserFactory::createOne());
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $client->request('GET', $url);

        static::assertResponseIsSuccessful();
    }

    /** @return array{Personnage, string} */
    private function personnage(User $joueur): array
    {
        $personnage = PersonnageFactory::createOne(['user' => $joueur]);

        return [$personnage, sprintf('/personnage/%d/trombine/update', $personnage->getId())];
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
