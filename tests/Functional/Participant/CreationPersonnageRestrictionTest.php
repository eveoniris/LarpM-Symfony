<?php

declare(strict_types=1);

namespace App\Tests\Functional\Participant;

use App\Entity\Participant;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Persistence\Proxy;

/**
 * Restrictions de création de personnage (hotfix anti-abus du 2026-11-28).
 *
 * Règles couvertes :
 * - un joueur ne crée un personnage que depuis sa participation (groupe + billet) ;
 * - un joueur a au plus 3 personnages vivants, les morts ne comptent pas ;
 * - le staff (orga, scénariste) n'est pas limité et peut créer un personnage pour un user ;
 * - seul le staff crée une participation (sinon : billet gratuit et contournement du groupe) ;
 * - un refus affiche une alerte qui renvoie vers le scénariste du groupe, l'inter-jeu ou un orga ;
 * - l'ancienne route /personnage/{x}/add n'existe plus.
 *
 * DAMA enveloppe chaque test dans une transaction annulée automatiquement.
 */
#[Group('functional')]
class CreationPersonnageRestrictionTest extends WebTestCase
{
    private const string ALERTE = 'Les conditions pour créer un personnage ne sont pas réunies.';

    public function testUnJoueurNePeutPasCreerDeParticipation(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);

        $client->request('GET', sprintf('/participant/new/%d', $user->getId()));

        // L'application redirige vers /access_denied au lieu de renvoyer un 403.
        static::assertResponseRedirects('/access_denied');
    }

    public function testUnJoueurVoitUneAlerteDepuisSonCompte(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);

        $client->request('GET', sprintf('/user/%d/personnage/add', $user->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('[role="alert"]', self::ALERTE);
        static::assertSelectorNotExists('form[name="personnage"]');
    }

    /**
     * Groupe + billet + moins de 3 vivants : ouvert. Les morts ne comptent pas.
     */
    #[TestWith([2, 0])]
    #[TestWith([2, 3])]
    public function testLaCreationDepuisLaParticipationEstOuverte(int $vivants, int $morts): void
    {
        $client = static::createClient();
        $contexte = $this->contexte($client, vivants: $vivants, morts: $morts);

        $client->request('GET', sprintf('/participant/%d/personnageNew', $contexte['participant']->getId()));

        static::assertResponseIsSuccessful();
        static::assertAnySelectorTextNotContains('body', self::ALERTE);
    }

    /**
     * Sans groupe : pas de scénariste à proposer. Sans billet : lien vers le scénariste du groupe.
     */
    #[TestWith([false, true, 'rejoindre un groupe', false])]
    #[TestWith([true, false, 'avoir un billet', true])]
    public function testLaCreationEstRefuseeSansGroupeOuSansBillet(
        bool $avecGroupe,
        bool $avecBillet,
        string $motif,
        bool $lienScenariste,
    ): void {
        $client = static::createClient();
        $contexte = $this->contexte($client, avecGroupe: $avecGroupe, avecBillet: $avecBillet);

        $client->request('GET', sprintf('/participant/%d/personnageNew', $contexte['participant']->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('[role="alert"]', self::ALERTE);
        static::assertSelectorTextContains('[role="alert"]', $motif);
        static::assertSelectorCount($lienScenariste ? 1 : 0, '[role="alert"] a[href^="/messagerie/new"]');
    }

    #[TestWith(['ROLE_ORGA'])]
    #[TestWith(['ROLE_SCENARISTE'])]
    #[TestWith(['ROLE_ADMIN'])]
    public function testLeStaffPeutCreerUneParticipation(string $role): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('GET', sprintf('/participant/new/%d', $joueur->getId()));

        static::assertResponseIsSuccessful();
    }

    #[TestWith(['ROLE_ORGA'])]
    #[TestWith(['ROLE_SCENARISTE'])]
    public function testLeStaffPeutCreerUnPersonnagePourUnJoueurSansLimite(string $role): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        PersonnageFactory::createMany(3, ['user' => $joueur]);
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('GET', sprintf('/user/%d/personnage/add', $joueur->getId()));

        static::assertResponseIsSuccessful();
    }

    public function testUnQuatriemePersonnageVivantEstRefuse(): void
    {
        $client = static::createClient();
        $contexte = $this->contexte($client, vivants: 3);

        $client->request('GET', sprintf('/participant/%d/personnageNew', $contexte['participant']->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('[role="alert"]', '3 personnages vivants');
    }

    public function testLeStaffDepasseLaLimitePourUnJoueur(): void
    {
        $client = static::createClient();
        $contexte = $this->contexte($client, vivants: 3);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $client->request('GET', sprintf('/participant/%d/personnageNew', $contexte['participant']->getId()));

        static::assertResponseIsSuccessful();
    }

    public function testLAncienneRouteDeCreationNExistePlus(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $personnage = PersonnageFactory::createOne();

        $client->request('GET', sprintf('/personnage/%d/add', $personnage->getId()));

        static::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array{user: Proxy|object, gn: Proxy|object, participant: Participant}
     */
    private function contexte(
        KernelBrowser $client,
        bool $avecGroupe = true,
        bool $avecBillet = true,
        int $vivants = 0,
        int $morts = 0,
    ): array {
        $gn = GnFactory::createOne();
        $user = UserFactory::createOne();

        $attributs = ['gn' => $gn, 'user' => $user];

        if ($avecGroupe) {
            $groupe = GroupeFactory::createOne(['lock' => false, 'scenariste' => UserFactory::createOne()]);
            $attributs['groupeGn'] = GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $gn]);
        }

        if ($avecBillet) {
            $attributs['billet'] = BilletFactory::createOne(['gn' => $gn, 'user' => $user]);
        }

        if ($vivants > 0) {
            PersonnageFactory::createMany($vivants, ['user' => $user, 'vivant' => true]);
        }

        if ($morts > 0) {
            PersonnageFactory::createMany($morts, ['user' => $user, 'vivant' => false]);
        }

        $participant = ParticipantFactory::createOne($attributs);

        $client->loginUser($user);

        return ['user' => $user, 'gn' => $gn, 'participant' => $participant];
    }
}
