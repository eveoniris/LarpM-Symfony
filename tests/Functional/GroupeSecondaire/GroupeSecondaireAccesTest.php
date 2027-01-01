<?php

declare(strict_types=1);

namespace App\Tests\Functional\GroupeSecondaire;

use App\Entity\Membre;
use App\Entity\Personnage;
use App\Entity\Postulant;
use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupType;
use App\Entity\User;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Droits sur un groupe transverse : le responsable et les membres sont reconnus par les personnages du compte
 * connecté, jamais par un personnage désigné dans l'URL.
 *
 * DAMA bundle annule chaque test (transaction).
 */
#[Group('functional')]
class GroupeSecondaireAccesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        EspeceFactory::createOne(['nom' => 'Humain']);
    }

    public function testLeResponsablePeutModifierSonGroupe(): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();

        $this->client->loginUser($responsable);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update');

        static::assertResponseIsSuccessful();
    }

    public function testUnAutreJoueurNeDevientPasResponsableParLUrl(): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $personnageResponsable = $groupe->getPersonnage();
        static::assertInstanceOf(Personnage::class, $personnageResponsable);

        $intrus = $this->joueurAvecPersonnage();
        $this->client->loginUser($intrus);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update?personnage=' . $personnageResponsable->getId());

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnNonMembreNePeutPasOuvrirLeDetail(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();

        $this->client->loginUser($this->joueurAvecPersonnage());
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnMembrePriveNOuvrePasLeGroupeAuxAutresJoueurs(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $this->ajouterMembre($groupe, $this->joueurAvecPersonnage(), private: true);

        $this->client->loginUser($this->joueurAvecPersonnage());
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnMembreOuvreLeDetail(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: false);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseIsSuccessful();
    }

    public function testUnMembreNePeutPasModifierLeGroupe(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: false);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update');

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnCompteSansPersonnageNeGerePasUnGroupeSansResponsable(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $groupe->setPersonnage(null);
        $this->em->flush();

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/update');

        static::assertResponseRedirects('/access_denied');
    }

    public function testLeMembrePriveOuvreToujoursLeDetail(): void
    {
        [, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: true);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseIsSuccessful();
    }

    public function testDansUnGroupeAnonymeLeMembreSansDroitNeVoitPasLeResponsable(): void
    {
        [, $groupe] = $this->groupeAnonyme();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: false);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertSelectorTextContains('body', 'Identité masquée');
    }

    public function testDansUnGroupeAnonymeLeMembreAvecDroitVoitLeResponsable(): void
    {
        [, $groupe] = $this->groupeAnonyme();
        $membre = $this->joueurAvecPersonnage();
        $this->ajouterMembre($groupe, $membre, private: true);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/detail');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextNotContains('body', 'Identité masquée');
    }

    public function testLeResponsableCochePuisDecocheLeDroit(): void
    {
        [$responsable, $groupe] = $this->groupeAnonyme();
        $membre = $this->ajouterMembre($groupe, $this->joueurAvecPersonnage(), private: false);
        $membreId = $membre->getId();
        $onglet = '/groupeTransverse/' . $groupe->getId() . '/detail/membres';

        $this->client->loginUser($responsable);

        foreach ([true, false] as $coche) {
            $crawler = $this->client->request('GET', $onglet);
            $form = $crawler->filter('#membre-private-' . $membreId)->closest('form');
            static::assertNotNull($form);
            $formulaire = $form->form();
            $coche ? $formulaire['private']->tick() : $formulaire['private']->untick();
            $this->client->submit($formulaire);

            static::assertResponseStatusCodeSame(303);
            $this->em->clear();
            static::assertSame($coche, $this->em->find(Membre::class, $membreId)?->isPrivate());
        }
    }

    public function testUnSimpleMembreNePeutPasAccorderLeDroit(): void
    {
        [, $groupe] = $this->groupeAnonyme();
        $joueur = $this->joueurAvecPersonnage();
        $membre = $this->ajouterMembre($groupe, $joueur, private: false);

        $this->client->loginUser($joueur);
        $this->client->request('POST', '/groupeTransverse/' . $groupe->getId() . '/private/' . $membre->getId(), [
            'private' => '1',
        ]);

        static::assertResponseRedirects('/access_denied');
    }

    public function testLeResponsableNAgitPasSurLeMembreDUnAutreGroupe(): void
    {
        [$responsable, $groupe] = $this->groupeAnonyme();
        [, $autre] = $this->groupeAnonyme();
        $membre = $this->ajouterMembre($autre, $this->joueurAvecPersonnage(), private: false);

        $this->client->loginUser($responsable);
        $this->client->request('POST', '/groupeTransverse/' . $groupe->getId() . '/private/' . $membre->getId(), [
            'private' => '1',
        ]);

        static::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('actionsSurUnMembre')]
    public function testUnMembreDUnAutreGroupeEstIntrouvable(string $methode, string $action): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        [, $autre] = $this->groupeAvecResponsable();
        $membre = $this->ajouterMembre($autre, $this->joueurAvecPersonnage(), private: false);
        $membreId = $membre->getId();

        $this->client->loginUser($responsable);
        $this->client->request($methode, sprintf('/groupeTransverse/%d/' . $action, $groupe->getId(), $membreId));

        static::assertResponseStatusCodeSame(404);
        $this->em->clear();
        $relu = $this->em->find(Membre::class, $membreId);
        static::assertNotNull($relu);
        static::assertFalse($relu->getSecret());
    }

    /** @return iterable<string, array{string, string}> */
    public static function actionsSurUnMembre(): iterable
    {
        yield 'contact' => ['GET', 'contact/membre/%d'];
        yield 'retrait, confirmation' => ['GET', 'membre/%d/remove'];
        yield 'retrait, DELETE' => ['DELETE', 'membre/%d/remove'];
        yield 'secret on' => ['POST', 'secretOn/%d'];
        yield 'secret off' => ['POST', 'secretOff/%d'];
    }

    public function testLeResponsablePromeutPuisRetrograde(): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->ajouterMembre($groupe, $this->joueurAvecPersonnage(), private: false);
        $membreId = $membre->getId();
        $base = '/groupeTransverse/' . $groupe->getId();

        $this->client->loginUser($responsable);

        foreach (['secretOn' => true, 'secretOff' => false] as $action => $attendu) {
            $crawler = $this->client->request('GET', $base . '/detail/membres');
            $formulaire = $crawler
                ->filter('form[action$="/' . $action . '/' . $membreId . '"]')
                ->first()
                ->form();
            $this->client->submit($formulaire);

            static::assertResponseStatusCodeSame(303);
            $this->em->clear();
            static::assertSame($attendu, (bool) $this->em->find(Membre::class, $membreId)?->getSecret());
        }
    }

    #[DataProvider('actionsSecret')]
    public function testLAccesSecretExigeUnJeton(string $action, bool $initial): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->ajouterMembre($groupe, $this->joueurAvecPersonnage(), private: false);
        $membre->setSecret($initial);
        $this->em->flush();
        $membreId = $membre->getId();

        $this->client->loginUser($responsable);
        $this->client->request('POST', '/groupeTransverse/' . $groupe->getId() . '/' . $action . '/' . $membreId);

        static::assertResponseRedirects('/access_denied');
        $this->em->clear();
        static::assertSame($initial, (bool) $this->em->find(Membre::class, $membreId)?->getSecret());
    }

    #[DataProvider('actionsSecret')]
    public function testLAccesSecretNeChangePasParUnSimpleLien(string $action, bool $initial): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->ajouterMembre($groupe, $this->joueurAvecPersonnage(), private: false);
        $this->client->loginUser($responsable);

        foreach (['groupeSecondaire', 'groupeTransverse'] as $prefixe) {
            $this->client->request('GET', '/' . $prefixe . '/' . $groupe->getId() . '/' . $action . '/' . $membre->getId());

            static::assertResponseStatusCodeSame(405);
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function actionsSecret(): iterable
    {
        yield 'secret on' => ['secretOn', false];
        yield 'secret off' => ['secretOff', true];
    }

    public function testLeResponsableRetireUnMembreApresConfirmation(): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $membre = $this->ajouterMembre($groupe, $this->joueurAvecPersonnage(), private: false);
        $membreId = $membre->getId();

        $this->client->loginUser($responsable);
        $this->client->request('GET', '/groupeTransverse/' . $groupe->getId() . '/membre/' . $membreId . '/remove');
        $this->client->submitForm('Supprimer');

        static::assertResponseStatusCodeSame(303);
        $this->em->clear();
        static::assertNull($this->em->find(Membre::class, $membreId));
    }

    /** @return array{User, SecondaryGroup} */
    private function groupeAnonyme(): array
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $groupe->setPrivate(true);
        $this->em->flush();

        return [$responsable, $groupe];
    }

    /** @return array{User, SecondaryGroup} */
    private function groupeAvecResponsable(): array
    {
        $responsable = $this->joueurAvecPersonnage();
        $personnage = $responsable->getPersonnages()->first();
        static::assertInstanceOf(Personnage::class, $personnage);

        $type = new SecondaryGroupType();
        $type->setLabel('Confrérie');
        $this->em->persist($type);

        $groupe = new SecondaryGroup();
        $groupe->setLabel('Guilde des marchands');
        $groupe->setDescription('Description du groupe.');
        $groupe->setSecondaryGroupType($type);
        $groupe->setSecret(false);
        $groupe->setPrivate(false);
        $groupe->setPersonnage($personnage);
        $this->em->persist($groupe);
        $this->em->flush();

        return [$responsable, $groupe];
    }

    #[DataProvider('actionsSurUneCandidature')]
    public function testUneCandidatureDUnAutreGroupeEstIntrouvable(string $methode, string $action): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        [, $autreGroupe] = $this->groupeAnonyme();
        $candidature = $this->ajouterPostulant($autreGroupe, $this->joueurAvecPersonnage());
        $candidatureId = $candidature->getId();
        $membres = $this->em->getRepository(Membre::class)->count([]);
        $this->client->loginUser($responsable);

        foreach (['groupeSecondaire', 'groupeTransverse'] as $prefixe) {
            $this->client->request($methode, '/' . $prefixe . '/' . $groupe->getId() . '/postulant/' . $candidatureId . '/' . $action);

            static::assertResponseStatusCodeSame(404);
        }

        $this->em->clear();
        $relue = $this->em->find(Postulant::class, $candidatureId);
        static::assertInstanceOf(Postulant::class, $relue);
        static::assertFalse((bool) $relue->getWaiting());
        static::assertSame($membres, $this->em->getRepository(Membre::class)->count([]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function actionsSurUneCandidature(): iterable
    {
        yield 'accept' => ['POST', 'accept'];
        yield 'remove' => ['POST', 'remove'];
        yield 'response' => ['GET', 'response'];
        yield 'wait' => ['GET', 'wait'];
    }

    #[DataProvider('decisionsSurUneCandidature')]
    public function testUneDecisionSurUneCandidatureExigeUnJeton(string $action): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $candidatureId = $this->ajouterPostulant($groupe, $this->joueurAvecPersonnage())->getId();
        $membres = $this->em->getRepository(Membre::class)->count([]);
        $this->client->loginUser($responsable);

        $this->client->request('POST', '/groupeTransverse/' . $groupe->getId() . '/postulant/' . $candidatureId . '/' . $action);

        static::assertResponseRedirects('/access_denied');
        $this->em->clear();
        static::assertNotNull($this->em->find(Postulant::class, $candidatureId));
        static::assertSame($membres, $this->em->getRepository(Membre::class)->count([]));
    }

    #[DataProvider('decisionsSurUneCandidature')]
    public function testUneDecisionSurUneCandidatureNePassePasParUnSimpleLien(string $action): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $candidatureId = $this->ajouterPostulant($groupe, $this->joueurAvecPersonnage())->getId();
        $this->client->loginUser($responsable);

        foreach (['groupeSecondaire', 'groupeTransverse'] as $prefixe) {
            $this->client->request('GET', '/' . $prefixe . '/' . $groupe->getId() . '/postulant/' . $candidatureId . '/' . $action);

            static::assertResponseStatusCodeSame(405);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function decisionsSurUneCandidature(): iterable
    {
        yield 'accept' => ['accept'];
        yield 'remove' => ['remove'];
    }

    #[DataProvider('decisionsSurUneCandidature')]
    public function testLeResponsableDecideDUneCandidature(string $action): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $candidature = $this->ajouterPostulant($groupe, $this->joueurAvecPersonnage());
        $candidatureId = $candidature->getId();
        $personnageId = $candidature->getPersonnage()->getId();
        $groupeId = $groupe->getId();
        $this->client->loginUser($responsable);

        $crawler = $this->client->request('GET', '/groupeTransverse/' . $groupeId . '/detail/postulants');
        $this->client->submit($crawler->filter('form[action$="/postulant/' . $candidatureId . '/' . $action . '"]')->form());

        static::assertResponseStatusCodeSame(303);
        $this->em->clear();
        static::assertNull($this->em->find(Postulant::class, $candidatureId));
        $membre = $this->em
            ->getRepository(Membre::class)
            ->findOneBy([
                'personnage' => $personnageId,
                'secondaryGroup' => $groupeId,
            ]);
        static::assertSame('accept' === $action, null !== $membre);
    }

    public function testLeResponsableRepondOuMetEnAttente(): void
    {
        [$responsable, $groupe] = $this->groupeAvecResponsable();
        $candidatureId = $this->ajouterPostulant($groupe, $this->joueurAvecPersonnage())->getId();
        $url = '/groupeTransverse/' . $groupe->getId() . '/postulant/' . $candidatureId;
        $this->client->loginUser($responsable);

        $this->client->request('GET', $url . '/response');
        static::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', $url . '/wait');
        $this->client->submit($crawler->selectButton('Laisser en attente')->form());

        static::assertResponseStatusCodeSame(303);
        $this->em->clear();
        static::assertTrue($this->em->find(Postulant::class, $candidatureId)?->getWaiting());
    }

    private function ajouterPostulant(SecondaryGroup $groupe, User $joueur): Postulant
    {
        $personnage = $joueur->getPersonnages()->first();
        static::assertInstanceOf(Personnage::class, $personnage);

        $postulant = new Postulant();
        $postulant->setPersonnage($personnage);
        $postulant->setSecondaryGroup($groupe);
        $postulant->setExplanation('Candidature de test');
        $postulant->setDate(new DateTime());
        $postulant->setWaiting(false);
        $groupe->addPostulant($postulant);
        $this->em->persist($postulant);
        $this->em->flush();

        return $postulant;
    }

    private function joueurAvecPersonnage(): User
    {
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $user->addPersonnage($personnage);
        $user->setPersonnage($personnage);
        $this->em->flush();

        return $user;
    }

    private function ajouterMembre(SecondaryGroup $groupe, User $joueur, bool $private): Membre
    {
        $personnage = $joueur->getPersonnages()->first();
        static::assertInstanceOf(Personnage::class, $personnage);

        $membre = new Membre();
        $membre->setPersonnage($personnage);
        $membre->setSecondaryGroup($groupe);
        $membre->setPrivate($private);
        $groupe->addMembre($membre);
        $this->em->persist($membre);
        $this->em->flush();

        return $membre;
    }
}
