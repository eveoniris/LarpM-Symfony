<?php

declare(strict_types=1);

namespace App\Tests\Functional\InterJeu;

use App\Entity\InterJeu;
use App\Entity\Personnage;
use App\Entity\User;
use App\Enum\InterJeuParticipantStatut;
use App\Service\CreationInterJeuService;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GenreFactory;
use App\Tests\Factory\InterJeuFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Voie inter-jeu : autorisation à usage unique pour un joueur qui n'a participé à aucun GN. */
#[Group('functional')]
#[Group('PERS-03')]
final class CreationInterJeuTest extends WebTestCase
{
    #[TestWith(['ROLE_INTER_JEU'])]
    #[TestWith(['ROLE_ADMIN'])]
    #[TestWith(['ROLE_SCENARISTE'])]
    public function testLeStaffAccordeUneAutorisation(string $role): void
    {
        $client = static::createClient();
        $joueur = $this->joueur();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $this->accorder($client, $joueur);

        static::assertTrue($this->recharger($joueur)->hasAutorisationInterJeu());
    }

    public function testSansEtatCivilLAutorisationEstRefusee(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_INTER_JEU']]));

        $this->accorder($client, $joueur);

        static::assertFalse($this->recharger($joueur)->hasAutorisationInterJeu());
    }

    public function testUnJoueurNAccordePasDAutorisation(): void
    {
        $client = static::createClient();
        $client->loginUser($this->joueur());

        $client->request('GET', '/inter-jeu/autorisations');

        static::assertFalse($client->getResponse()->isSuccessful());
    }

    public function testLAutorisationNOuvrePasLaCreationHorsGn(): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        $client->loginUser($joueur);

        $client->request('GET', \sprintf('/user/%d/personnage/add', $joueur->getId()));

        static::assertSelectorNotExists('form[name="personnage"]');
    }

    public function testLeJoueurAutoriseCreeUnSeulPersonnageEnAttente(): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        $interJeu = $this->interJeuAVenir();
        $age = AgeFactory::createOne(['enableCreation' => true]);
        $genre = GenreFactory::createOne();
        $territoire = TerritoireFactory::createOne(['allowed_in_character_creation' => true]);
        $classe = ClasseFactory::createOne(['creation' => true]);
        $client->loginUser($joueur);

        $url = \sprintf('/inter-jeu/%d/mon-personnage', $interJeu->getId());
        $form = $client->request('GET', $url)->selectButton('Valider le personnage')->form();
        $form['personnage[nom]'] = 'Nouveau venu';
        $form['personnage[age]']->select((string) $age->getId());
        $form['personnage[genre]']->select((string) $genre->getId());
        $form['personnage[territoire]']->select((string) $territoire->getId());
        $form['personnage[classe]']->select((string) $classe->getId());
        $client->submit($form);

        static::assertResponseStatusCodeSame(303);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $cree = $em->getRepository(Personnage::class)->findOneBy(['nom' => 'Nouveau venu']);
        static::assertNotNull($cree);
        static::assertSame($joueur->getId(), $cree->getUser()?->getId());
        $inscription = $em->find(InterJeu::class, $interJeu->getId())?->getParticipation($cree);
        static::assertSame(InterJeuParticipantStatut::EN_ATTENTE, $inscription?->getStatut());
        static::assertFalse($this->recharger($joueur)->hasAutorisationInterJeu());

        $client->request('GET', $url);
        static::assertSelectorNotExists('form[name="personnage"]');

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_INTER_JEU']]));
        $client->request('GET', \sprintf('/inter-jeu/%d', $interJeu->getId()));
        static::assertSelectorTextContains('.badge.text-bg-info', '1 en attente');
    }

    public function testUnNomFaitDEspacesEstRefuseSansErreurServeur(): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        $age = AgeFactory::createOne(['enableCreation' => true]);
        $genre = GenreFactory::createOne();
        $territoire = TerritoireFactory::createOne(['allowed_in_character_creation' => true]);
        $classe = ClasseFactory::createOne(['creation' => true]);
        $client->loginUser($joueur);

        $url = \sprintf('/inter-jeu/%d/mon-personnage', $this->interJeuAVenir()->getId());
        $form = $client->request('GET', $url)->selectButton('Valider le personnage')->form();
        $form['personnage[nom]'] = '   ';
        $form['personnage[age]']->select((string) $age->getId());
        $form['personnage[genre]']->select((string) $genre->getId());
        $form['personnage[territoire]']->select((string) $territoire->getId());
        $form['personnage[classe]']->select((string) $classe->getId());
        $client->submit($form);

        static::assertResponseStatusCodeSame(422);
        static::assertSelectorExists('form[name="personnage"]');
        static::assertTrue($this->recharger($joueur)->hasAutorisationInterJeu());
    }

    #[TestWith(['ROLE_INTER_JEU', 0])]
    #[TestWith(['ROLE_ADMIN', 1])]
    public function testLeLienVersLaFicheSuitLeDroitDeLaConsulter(string $role, int $liens): void
    {
        $client = static::createClient();
        $interJeu = $this->interJeuAVenir();
        $personnage = PersonnageFactory::createOne();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $inter = $em->find(InterJeu::class, $interJeu->getId());
        $entite = $em->find(Personnage::class, $personnage->getId());
        static::assertNotNull($inter);
        static::assertNotNull($entite);
        $inter->addPersonnage($entite);
        $em->flush();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $crawler = $client->request('GET', \sprintf('/inter-jeu/%d/personnages', $interJeu->getId()));

        static::assertSelectorTextContains('table', (string) $personnage->getNom());
        static::assertCount($liens, $crawler->filter(\sprintf('table a[href="/personnage/%d"]', $personnage->getId())));
        static::assertSelectorExists('a[href="/inter-jeu/autorisations"]');
    }

    public function testLeScenaristeAccedeAuxAutorisationsParLeMenu(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $client->request('GET', '/inter-jeu/autorisations');

        static::assertResponseIsSuccessful();
        static::assertSelectorExists('a.dropdown-item[href="/inter-jeu/autorisations"]');
        static::assertSelectorNotExists('a.dropdown-item[href="/inter-jeu"]');
    }

    public function testLeStaffInterJeuNAPasDeLienVersUnCompteQuIlNePeutPasVoir(): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_INTER_JEU']]));

        $client->request('GET', '/inter-jeu/autorisations');

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists(\sprintf('table a[href="/user/%d"]', $joueur->getId()));
    }

    public function testLeJoueurAutoriseEstInformeSurSaFiche(): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        $client->loginUser($joueur);

        $client->request('GET', \sprintf('/user/%d', $joueur->getId()));

        static::assertSelectorTextContains('body', 'voir mes personnages et les inter-jeux');
    }

    /** Une création refusée conserve l'autorisation. */
    #[TestWith(['today', 0])]
    #[TestWith(['-1 day', 0])]
    #[TestWith(['+30 days', 3])]
    public function testInterJeuPasseOuLimiteAtteinteLaCreationEstRefusee(string $date, int $vivants): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        if ($vivants > 0) {
            PersonnageFactory::createMany($vivants, ['user' => $joueur, 'vivant' => true]);
        }
        $interJeu = InterJeuFactory::createOne(['dateReel' => new DateTime($date)]);
        $client->loginUser($joueur);

        $client->request('GET', \sprintf('/inter-jeu/%d/mon-personnage', $interJeu->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('form[name="personnage"]');
        static::assertTrue($this->recharger($joueur)->hasAutorisationInterJeu());
    }

    public function testLaMortLibereUnePlace(): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        PersonnageFactory::createMany(2, ['user' => $joueur, 'vivant' => true]);
        PersonnageFactory::createOne(['user' => $joueur, 'vivant' => false]);
        $client->loginUser($joueur);

        $client->request('GET', \sprintf('/inter-jeu/%d/mon-personnage', $this->interJeuAVenir()->getId()));

        static::assertSelectorExists('form[name="personnage"]');
    }

    /** Double soumission : l'entité en mémoire croit encore à l'autorisation déjà consommée. */
    public function testUneAutorisationDejaConsommeeNeSertPasDeuxFois(): void
    {
        static::createClient();
        $joueur = $this->autorise();
        $interJeu = $this->interJeuAVenir();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('UPDATE user SET autorisation_interjeu_at = NULL WHERE id = ?', [
            $joueur->getId(),
        ]);
        static::assertTrue($joueur->hasAutorisationInterJeu());

        $refus = static::getContainer()
            ->get(CreationInterJeuService::class)
            ->creer(new Personnage(), $joueur, $interJeu);

        static::assertSame('Votre autorisation a déjà été utilisée ou retirée.', $refus);
    }

    public function testUnJoueurAvecParticipationSansGroupeNEstPasAutorise(): void
    {
        $client = static::createClient();
        $joueur = $this->joueur();
        ParticipantFactory::createOne(['user' => $joueur]);
        $joueur = $this->recharger($joueur);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_INTER_JEU']]));

        $this->accorder($client, $joueur);

        static::assertFalse($this->recharger($joueur)->hasAutorisationInterJeu());
    }

    /** L'autorisation accordée avant la première participation ne sert plus, mais reste retirable. */
    public function testUneParticipationFermeLaVoieInterJeu(): void
    {
        $client = static::createClient();
        $joueur = $this->autorise();
        $interJeu = $this->interJeuAVenir();
        ParticipantFactory::createOne(['user' => $joueur]);
        $joueur = $this->recharger($joueur);
        $client->loginUser($joueur);

        $client->request('GET', \sprintf('/inter-jeu/%d/mon-personnage', $interJeu->getId()));

        static::assertSelectorNotExists('form[name="personnage"]');

        $client->request('GET', \sprintf('/user/%d', $joueur->getId()));

        static::assertSelectorTextNotContains('body', 'voir mes personnages et les inter-jeux');

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_INTER_JEU']]));
        $client->submit($client->request('GET', '/inter-jeu/autorisations')->selectButton('Retirer')->form());

        static::assertFalse($this->recharger($joueur)->hasAutorisationInterJeu());
    }

    private function joueur(): User
    {
        return UserFactory::createOne(['etatCivil' => EtatCivilFactory::createOne()]);
    }

    private function autorise(): User
    {
        $joueur = $this->joueur();
        $joueur->accorderAutorisationInterJeu(UserFactory::createOne(['roles' => ['ROLE_INTER_JEU']]));
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        return $joueur;
    }

    private function interJeuAVenir(): InterJeu
    {
        return InterJeuFactory::createOne(['dateReel' => new DateTime('+30 days')]);
    }

    private function accorder(KernelBrowser $client, User $joueur): void
    {
        $form = $client->request('GET', '/inter-jeu/autorisations')->selectButton('Accorder')->form();
        $form['joueur'] = (string) $joueur->getId();
        $client->submit($form);
    }

    private function recharger(User $joueur): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $recharge = $em->find(User::class, $joueur->getId());
        static::assertNotNull($recharge);

        return $recharge;
    }
}
