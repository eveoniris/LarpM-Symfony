<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Age;
use App\Entity\Personnage;
use App\Entity\PersonnageChronologie;
use App\Entity\PersonnageHasToken;
use App\Entity\Token;
use App\Enum\ChronologyType;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Jetons posés sur un personnage : effet signé sur l'âge réel et l'espérance de vie, tranche d'âge déduite de l'âge
 * réel (sauf tranche immortelle), retrait qui annule l'effet. Voir PERS-02.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
#[Group('PERS-02')]
final class JetonAgeTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Age $jeune;
    private Age $adulte;
    private Age $vieux;
    private Token $vieillesse;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        // Espèce de référence lue par la fiche de personnage
        EspeceFactory::createOne(['nom' => 'Humain']);
        $this->jeune = AgeFactory::createOne(['label' => 'Jeune', 'minimumValue' => 15]);
        $this->adulte = AgeFactory::createOne(['label' => 'Adulte', 'minimumValue' => 25]);
        $this->vieux = AgeFactory::createOne(['label' => 'Vieux', 'minimumValue' => 55]);
        $this->vieillesse = (new Token())
            ->setLabel('Vieillesse')
            ->setTag('VIEILLESSE')
            ->setAnneesAge(5);
        $this->em->persist($this->vieillesse);
        $this->em->flush();
    }

    public function testSansValeurLEffetParDefautDuJetonSApplique(): void
    {
        $personnage = $this->personnage(22, $this->jeune);

        $this->poser($personnage);

        $relu = $this->relire($personnage);
        static::assertSame(27, $relu->getAgeReel());
        static::assertSame('Adulte', $relu->getAge()->getLabel());
    }

    public function testUnJetonPeutRajeunirAvecUnMotifPuisEtreAnnule(): void
    {
        $personnage = $this->personnage(27, $this->adulte);

        $this->poser($personnage, ['anneesAge' => '-10', 'motif' => 'Source de jouvence']);

        $relu = $this->relire($personnage);
        static::assertSame([17, 'Jeune'], [$relu->getAgeReel(), $relu->getAge()->getLabel()]);

        $crawler = $this->client->request('GET', $this->urlFiche($personnage));
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Source de jouvence');
        static::assertSelectorTextContains('body', "-10 an(s) d'âge");
        $this->client->submit($crawler->selectButton('Retirer')->form());

        static::assertResponseRedirects($this->urlFiche($personnage));
        $relu = $this->relire($personnage);
        static::assertSame([27, 'Adulte'], [$relu->getAgeReel(), $relu->getAge()->getLabel()]);
        static::assertSame([], $this->jetons($personnage));
        // Le retrait est une annulation : il ne vaut plus consommation de fruits et légumes
        static::assertSame(0, $this->em
            ->getRepository(PersonnageChronologie::class)
            ->count([
                'personnage' => $personnage->getId(),
                'evenement' => ChronologyType::FRUITS_AND_VEGETABLES->value,
            ]));
    }

    /** L'âge ne descend pas sous zéro, et le retrait ne rend que les années réellement prises. */
    public function testLeRetraitRendLesAnneesReellementPrises(): void
    {
        $personnage = $this->personnage(16, $this->jeune);

        $this->poser($personnage, ['anneesAge' => '-30']);

        static::assertSame(0, $this->relire($personnage)->getAgeReel());
        static::assertSame(-16, $this->jetons($personnage)[0]->getAnneesAge());

        $this->retirer($personnage, $this->jetons($personnage)[0]);
        static::assertSame(16, $this->relire($personnage)->getAgeReel());
    }

    public function testUneEsperanceDeVieReduitePeutTuer(): void
    {
        $personnage = $this->personnage(45, $this->adulte);

        $this->poser($personnage, ['anneesAge' => '0', 'anneesEsperance' => '-15']);

        $relu = $this->relire($personnage);
        static::assertFalse($relu->getVivant());
        static::assertSame(45, $relu->getAgeReel());
        static::assertSame(1, $this->em
            ->getRepository(PersonnageChronologie::class)
            ->count([
                'personnage' => $personnage->getId(),
                'evenement' => 'Mort de vieillesse',
            ]));
    }

    /** La mort par jeton suit les seuils habituels : ici, une espérance de vie prolongée sauve le personnage. */
    public function testUneEsperanceDeVieProlongeeRepousseLaMort(): void
    {
        $personnage = $this->personnage(58, $this->vieux);

        $this->poser($personnage, ['anneesAge' => '0', 'anneesEsperance' => '10']);
        $this->poser($personnage);

        $relu = $this->relire($personnage);
        static::assertTrue($relu->getVivant());
        static::assertSame(63, $relu->getAgeReel());
    }

    public function testUnImmortelGardeSaTranche(): void
    {
        $ancestral = AgeFactory::createOne(['label' => 'Ancestral', 'minimumValue' => 500, 'immortel' => true]);
        $beni = $this->personnage(35, $ancestral);

        $this->poser($beni, ['anneesAge' => '50']);

        $relu = $this->relire($beni);
        static::assertTrue($relu->getVivant());
        static::assertSame([85, 'Ancestral'], [$relu->getAgeReel(), $relu->getAge()->getLabel()]);
    }

    /** Vieillir d'un coup de plusieurs siècles tue un mortel au lieu de le ranger parmi les immortels. */
    public function testUnMortelNeDevientPasImmortelParUnJeton(): void
    {
        AgeFactory::createOne(['label' => 'Ancestral', 'minimumValue' => 500, 'immortel' => true]);
        $personnage = $this->personnage(40, $this->adulte);

        $this->poser($personnage, ['anneesAge' => '600']);

        $relu = $this->relire($personnage);
        static::assertFalse($relu->getVivant());
        static::assertSame('Vieux', $relu->getAge()->getLabel());
    }

    public function testUnEffetHorsLimitesEstRefuse(): void
    {
        $personnage = $this->personnage(30, $this->adulte);

        $this->poser($personnage, ['anneesAge' => '5000'], attendu: 200);

        static::assertSame(30, $this->relire($personnage)->getAgeReel());
        static::assertSame([], $this->jetons($personnage));
    }

    public function testLesJetonsSontReservesAuxScenaristesEtOrgas(): void
    {
        $personnage = $this->personnage(30, $this->adulte);
        $jeton = $this->jeton($personnage);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/personnage/' . (string) $personnage->getId() . '/addToken');
        static::assertResponseRedirects('/access_denied');
        $this->client->request('POST', $this->urlRetrait($personnage, $jeton));
        static::assertResponseRedirects('/access_denied');

        static::assertCount(1, $this->jetons($personnage));
    }

    /** Ni lien simple, ni requête sans jeton CSRF, ni jeton d'un autre personnage. */
    public function testLeRetraitEstProtege(): void
    {
        $personnage = $this->personnage(30, $this->adulte);
        $jeton = $this->jeton($personnage);
        $autre = $this->personnage(30, $this->adulte);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $this->client->request('GET', $this->urlRetrait($personnage, $jeton));
        static::assertResponseStatusCodeSame(405);
        $this->client->request('POST', $this->urlRetrait($personnage, $jeton));
        static::assertCount(1, $this->jetons($personnage));

        $crawler = $this->client->request('GET', $this->urlFiche($personnage));
        $csrf = $crawler->filter('form[action="' . $this->urlRetrait($personnage, $jeton) . '"] input[name="_token"]')->attr('value');
        $this->client->request('POST', $this->urlRetrait($autre, $jeton), ['_token' => $csrf]);
        static::assertResponseStatusCodeSame(404);
        static::assertCount(1, $this->jetons($personnage));
    }

    private function personnage(int $age, Age $tranche): Personnage
    {
        return PersonnageFactory::createOne(['ageReel' => $age, 'age' => $tranche]);
    }

    private function jeton(Personnage $personnage): PersonnageHasToken
    {
        $jeton = (new PersonnageHasToken())
            ->setPersonnage($personnage)
            ->setToken($this->vieillesse)
            ->setAnneesAge(5);
        $this->em->persist($jeton);
        $this->em->flush();
        $this->em->clear();

        return $jeton;
    }

    /** @param array<string, string> $valeurs */
    private function poser(Personnage $personnage, array $valeurs = [], int $attendu = 303): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $crawler = $this->client->request('GET', '/personnage/' . (string) $personnage->getId() . '/addToken');
        static::assertResponseIsSuccessful();

        $champs = ['personnage_jeton[token]' => (string) $this->vieillesse->getId()];
        foreach ($valeurs as $champ => $valeur) {
            $champs['personnage_jeton[' . $champ . ']'] = $valeur;
        }
        $this->client->submit($crawler->selectButton('Poser le jeton')->form($champs));
        static::assertResponseStatusCodeSame($attendu);
    }

    private function retirer(Personnage $personnage, PersonnageHasToken $jeton): void
    {
        $crawler = $this->client->request('GET', $this->urlFiche($personnage));
        $this->client->submit($crawler->filter('form[action="' . $this->urlRetrait($personnage, $jeton) . '"]')->form());
        static::assertResponseStatusCodeSame(303);
    }

    private function urlFiche(Personnage $personnage): string
    {
        return '/personnage/' . (string) $personnage->getId() . '/detail/competences';
    }

    private function urlRetrait(Personnage $personnage, PersonnageHasToken $jeton): string
    {
        return '/personnage/' . (string) $personnage->getId() . '/deleteToken/' . (string) $jeton->getId();
    }

    private function relire(Personnage $personnage): Personnage
    {
        $this->em->clear();
        $relu = $this->em->find(Personnage::class, $personnage->getId());
        static::assertInstanceOf(Personnage::class, $relu);

        return $relu;
    }

    /** @return list<PersonnageHasToken> */
    private function jetons(Personnage $personnage): array
    {
        $this->em->clear();

        return $this->em->getRepository(PersonnageHasToken::class)->findBy(['personnage' => $personnage->getId()]);
    }
}
