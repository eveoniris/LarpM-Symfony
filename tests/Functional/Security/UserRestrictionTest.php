<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\NonNull;
use App\Entity\Restriction;
use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Restrictions alimentaires : liste fermée, « Aucune » exclusive, accord obligatoire, date de confirmation enregistrée.
 */
#[Group('functional')]
class UserRestrictionTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    /** @var array<string, Restriction> */
    private array $valeurs = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);

        $auteur = UserFactory::createOne();
        $suffixe = uniqid();
        $valeurs = [
            'aucune' => [Restriction::CODE_AUCUNE . $suffixe, 'Aucune restriction', 0, true],
            'lactose' => [null, 'Lactose ' . $suffixe, 10, true],
            'inactive' => [null, 'Ancienne valeur ' . $suffixe, 20, false],
        ];
        foreach ($valeurs as $cle => [$code, $label, $ordre, $actif]) {
            $restriction = (new Restriction())
                ->setLabel($label)
                ->setCode($code)
                ->setOrdre($ordre)
                ->setActif($actif);
            $restriction->setAuteur($auteur);
            $this->em->persist($restriction);
            $this->valeurs[$cle] = $restriction;
        }
        $this->em->flush();
    }

    public function testLaListeNeProposeQueLesValeursActivesEtPlusDeTexteLibre(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $crawler = $this->client->request('GET', '/user/restriction');

        static::assertResponseIsSuccessful();
        static::assertStringContainsString($this->valeurs['lactose']->getLabel(), $crawler->text());
        static::assertStringNotContainsString($this->valeurs['inactive']->getLabel(), $crawler->text());
        static::assertCount(0, $crawler->filter('input[name="user_restriction[new_restriction]"]'));
        static::assertCount(1, $crawler->filter('input[name="user_restriction[consentement]"]'));
        static::assertCount(1, $crawler->filter(sprintf('input[value="%d"]', $this->valeurs['lactose']->getId())));
    }

    public function testUneValeurDesactiveeDejaChoisieResteAfficheeEtConservee(): void
    {
        $user = UserFactory::createOne();
        $user->addRestriction($this->valeurs['inactive']);
        $this->em->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/user/restriction');
        static::assertCount(1, $crawler->filter(sprintf('input[value="%d"][checked]', $this->valeurs['inactive']->getId())));

        $this->soumettre([$this->valeurs['inactive'], $this->valeurs['lactose']], true);

        static::assertResponseRedirects();
        $this->em->clear();
        static::assertCount(2, self::nonNull($this->em->find(User::class, $user->getId()))->getRestrictions());
    }

    public function testAucuneAvecUneRestrictionEstRefuseeDeBoutEnBout(): void
    {
        $aucune = $this->em->getRepository(Restriction::class)->findOneBy(['code' => Restriction::CODE_AUCUNE]);
        if (null === $aucune) {
            $aucune = (new Restriction())
                ->setLabel('Aucune restriction')
                ->setCode(Restriction::CODE_AUCUNE);
            $aucune->setAuteur(UserFactory::createOne());
            $this->em->persist($aucune);
            $this->em->flush();
        }
        $user = UserFactory::createOne(['restrictionsSaisiesLe' => null]);
        $this->client->loginUser($user);

        $this->soumettre([$aucune, $this->valeurs['lactose']], true);

        static::assertResponseStatusCodeSame(422);
        $this->em->clear();
        static::assertNull(self::nonNull($this->em->find(User::class, $user->getId()))->getRestrictionsSaisiesLe());
    }

    public function testLEtapeTroisDeLInscriptionUtiliseLaListeFermee(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $crawler = $this->client->request('GET', '/user/new/step3');

        static::assertResponseIsSuccessful();
        static::assertStringContainsString($this->valeurs['lactose']->getLabel(), $crawler->text());
        static::assertCount(0, $crawler->filter('input[name="user_restriction[new_restriction]"]'));
        static::assertCount(1, $crawler->filter('input[name="user_restriction[consentement]"]'));
    }

    public function testEnregistrementDateLaConfirmation(): void
    {
        $user = UserFactory::createOne(['restrictionsSaisiesLe' => null]);
        $this->client->loginUser($user);

        $this->soumettre([$this->valeurs['lactose']], true);

        static::assertResponseRedirects();
        $this->em->clear();
        $recharge = $this->em->find(User::class, $user->getId());
        static::assertNotNull($recharge);
        static::assertNotNull($recharge->getRestrictionsSaisiesLe());
        static::assertCount(1, $recharge->getRestrictions());
    }

    public function testSansAccordRienNEstEnregistre(): void
    {
        $user = UserFactory::createOne(['restrictionsSaisiesLe' => null]);
        $this->client->loginUser($user);

        $this->soumettre([$this->valeurs['lactose']], false);

        static::assertResponseStatusCodeSame(422);
        $this->em->clear();
        static::assertNull(self::nonNull($this->em->find(User::class, $user->getId()))->getRestrictionsSaisiesLe());
    }

    /** @param list<Restriction> $choix */
    private function soumettre(array $choix, bool $accord): void
    {
        $crawler = $this->client->request('GET', '/user/restriction');
        $form = $crawler->filter('form[name="user_restriction"]')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['user_restriction']['restrictions'] = array_map(static fn (Restriction $r) => (string) $r->getId(), $choix);
        if ($accord) {
            $valeurs['user_restriction']['consentement'] = '1';
        }
        $this->client->request($form->getMethod(), $form->getUri(), $valeurs);
    }
}
