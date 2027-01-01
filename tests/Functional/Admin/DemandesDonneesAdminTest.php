<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Support\NonNull;
use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Entity\ExportDonnees;
use App\Entity\LogAction;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Enum\LogActionType;
use App\Tests\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Page admin de gestion des demandes RGPD : accès, filtres, détail, refus, relance, traitement, absence de donnée civile.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
class DemandesDonneesAdminTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;

    private int $compteur = 0;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function admin(): User
    {
        return UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_ADMIN']]);
    }

    private function connecter(): void
    {
        $this->client->loginUser($this->admin());
    }

    /** @param list<string> $roles */
    private function demande(DemandeDonneesType $type = DemandeDonneesType::EFFACEMENT_PARTIEL, ?User $user = null, array $roles = ['ROLE_USER']): DemandeDonnees
    {
        $user ??= UserFactory::createOne(['roles' => $roles, 'email' => 'jean.dupont.' . ++$this->compteur . '.rgpd@example.org']);
        $demande = new DemandeDonnees($type, hash('sha256', 'pseudo'), $user, new DateTimeImmutable('2026-12-01 10:00:00'));
        $demande->setPerimetre(['blocs' => ['identite'], 'personnages' => [], 'personnage_par_defaut' => 'delier', 'export_avant' => false]);
        $this->em()->persist($demande);
        $this->em()->flush();

        return $demande;
    }

    private function confirmee(DemandeDonnees $demande): DemandeDonnees
    {
        $demande->confirmer(new DateTimeImmutable('2026-12-01 11:00:00'));
        $this->em()->flush();

        return $demande;
    }

    private function jetonCsrf(DemandeDonnees $demande): string
    {
        $this->client->request('GET', '/admin/donnees-personnelles/' . $demande->getId());
        $requete = new Request();
        $requete->setSession($this->client->getRequest()->getSession());
        $container = $this->client->getContainer();
        $container->get('request_stack')->push($requete);

        return $container
            ->get(CsrfTokenManagerInterface::class)
            ->getToken('admin_donnees_' . $demande->getId())
            ->getValue();
    }

    private function jetonInvalide(): string
    {
        return 'invalide';
    }

    private function recharger(DemandeDonnees $demande): DemandeDonnees
    {
        $this->em()->clear();

        return self::nonNull($this->em()->find(DemandeDonnees::class, $demande->getId()));
    }

    public function testAnonymeRedirige(): void
    {
        $this->client->request('GET', '/admin/donnees-personnelles');

        static::assertResponseRedirects();
    }

    public function testJoueurEtScenaristeRefuses(): void
    {
        $profils = [
            ['ROLE_USER'],
            ['ROLE_USER', 'ROLE_SCENARISTE'],
            ['ROLE_USER', 'ROLE_ORGA'],
        ];
        foreach ($profils as $roles) {
            $this->client->loginUser(UserFactory::createOne(['roles' => $roles]));
            $this->client->request('GET', '/admin/donnees-personnelles');
            static::assertResponseRedirects('/access_denied');
        }
    }

    public function testAdminVoitLaListeSansDonneesCiviles(): void
    {
        $email = self::nonNull($this->demande()->getUser())->getEmail();
        $this->connecter();

        $this->client->request('GET', '/admin/donnees-personnelles');

        static::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        static::assertStringContainsString('DD-', $html);
        static::assertStringContainsString('Fiche du compte', $html);
        static::assertStringNotContainsString($email, $html);
        static::assertStringNotContainsString('jean.dupont', $html);
    }

    public function testFiltres(): void
    {
        $ouverte = $this->demande();
        $suspendue = $this->confirmee($this->demande());
        $suspendue->suspendre(new DateTimeImmutable());
        $terminee = $this->demande();
        $terminee->annuler();
        $this->em()->flush();
        // La fabrique date les demandes du passé : sans cela l'ouverte finirait « en retard ».
        $this->em()->getConnection()->executeStatement('UPDATE demande_donnees SET echeance_le = ? WHERE id = ?', ['2099-01-01 00:00:00', $ouverte->getId()]);
        $this->connecter();

        $this->client->request('GET', '/admin/donnees-personnelles?filtre=ouvertes');
        $html = (string) $this->client->getResponse()->getContent();
        static::assertStringContainsString($ouverte->getReference(), $html);
        static::assertStringContainsString($suspendue->getReference(), $html);
        static::assertStringNotContainsString($terminee->getReference(), $html);

        $this->client->request('GET', '/admin/donnees-personnelles?filtre=suspendue');
        $html = (string) $this->client->getResponse()->getContent();
        static::assertStringContainsString($suspendue->getReference(), $html);
        static::assertStringNotContainsString($ouverte->getReference(), $html);

        $this->client->request('GET', '/admin/donnees-personnelles?filtre=terminees');
        $html = (string) $this->client->getResponse()->getContent();
        static::assertStringContainsString($terminee->getReference(), $html);
        static::assertStringNotContainsString($ouverte->getReference(), $html);

        // Relance à venir : pas « à relancer » ; échéance dépassée : « en retard » (simulée par SQL).
        $this->client->request('GET', '/admin/donnees-personnelles?filtre=a_relancer');
        static::assertStringNotContainsString($suspendue->getReference(), (string) $this->client->getResponse()->getContent());

        $this->em()->getConnection()->executeStatement('UPDATE demande_donnees SET relance_le = ?, echeance_le = ? WHERE id = ?', ['2020-01-01 00:00:00', '2020-02-01 00:00:00', $suspendue->getId()]);
        $this->client->request('GET', '/admin/donnees-personnelles?filtre=a_relancer');
        static::assertStringContainsString($suspendue->getReference(), (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/admin/donnees-personnelles?filtre=en_retard');
        $html = (string) $this->client->getResponse()->getContent();
        static::assertStringContainsString($suspendue->getReference(), $html);
        static::assertStringNotContainsString($ouverte->getReference(), $html);
        static::assertStringContainsString('badge text-bg-danger', $html);

        $this->client->request('GET', '/admin/donnees-personnelles?filtre=validation');
        static::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/donnees-personnelles?filtre=nimporte-quoi');
        static::assertResponseIsSuccessful();
    }

    public function testDetailSansEmailNiNomCivilNiJeton(): void
    {
        $demande = $this->confirmee($this->demande(DemandeDonneesType::EFFACEMENT_TOTAL));
        $email = self::nonNull($demande->getUser())->getEmail();
        $this->em()->persist(new ExportDonnees($demande, hash('sha256', 'jeton-secret-clair'), 'DD-test.zip', 7));
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_SCENARISTE']]);
        $this->em()->persist(new DemandeDonneesScenariste($demande, $scenariste, 'personnage(s) : #1 Conan ; groupe(s) : Les Loups'));
        $this->em()->flush();
        $this->connecter();

        $this->client->request('GET', '/admin/donnees-personnelles/' . $demande->getId());

        static::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        static::assertStringContainsString($demande->getReference(), $html);
        static::assertStringContainsString('Exports liés', $html);
        static::assertStringContainsString('Scénaristes notifiés', $html);
        static::assertStringContainsString('En attente', $html);
        static::assertStringNotContainsString($email, $html);
        static::assertStringNotContainsString('jeton-secret-clair', $html);
        static::assertStringNotContainsString(hash('sha256', 'jeton-secret-clair'), $html);
        static::assertStringNotContainsString('Les Loups', $html, 'le résumé des personnages reste côté scénariste');
    }

    public function testDetailCompteAnonymise(): void
    {
        $demande = $this->demande();
        $demande->refuser('test');
        $this->em()->getConnection()->executeStatement('UPDATE demande_donnees SET user_id = NULL WHERE id = ?', [$demande->getId()]);
        $this->em()->clear();
        $this->connecter();

        $this->client->request('GET', '/admin/donnees-personnelles/' . $demande->getId());

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Compte anonymisé', (string) $this->client->getResponse()->getContent());
    }

    public function testRefusAvecMotifMailEtJournal(): void
    {
        $demande = $this->demande();
        $email = self::nonNull($demande->getUser())->getEmail();
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/refuser', ['_token' => $this->jetonCsrf($demande), 'motif' => 'Identité non vérifiable']);

        static::assertResponseRedirects('/admin/donnees-personnelles/' . $demande->getId());
        $demande = $this->recharger($demande);
        static::assertSame(DemandeDonneesStatut::REFUSEE, $demande->getStatut());
        static::assertSame('Identité non vérifiable', $demande->getMotifRefus());

        $mail = $this->getMailerMessage(0);
        static::assertNotNull($mail);
        static::assertSame($email, $mail->getTo()[0]->getAddress());
        static::assertStringContainsString($demande->getReference(), (string) $mail->getSubject());
        static::assertStringNotContainsString('Identité non vérifiable', (string) $mail->getSubject());
        static::assertStringContainsString('Identité non vérifiable', (string) $mail->getTextBody());

        $logs = $this->em()->getRepository(LogAction::class)->findBy(['type' => LogActionType::DEMANDE_DONNEES->value]);
        static::assertCount(1, $logs);
    }

    public function testRefusSansMotifRejete(): void
    {
        $demande = $this->demande();
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/refuser', ['_token' => $this->jetonCsrf($demande), 'motif' => '   ']);

        static::assertResponseRedirects('/admin/donnees-personnelles/' . $demande->getId());
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
        static::assertEmailCount(0);
    }

    public function testRefusCsrfInvalideRejete(): void
    {
        $demande = $this->demande();
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/refuser', ['_token' => $this->jetonInvalide(), 'motif' => 'x']);

        static::assertResponseStatusCodeSame(403);
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
    }

    public function testRefusDemandeTermineeRejete(): void
    {
        $demande = $this->demande();
        $demande->annuler();
        $this->em()->flush();
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/refuser', ['_token' => $this->jetonCsrf($demande), 'motif' => 'trop tard']);

        static::assertSame(DemandeDonneesStatut::ANNULEE, $this->recharger($demande)->getStatut());
        static::assertEmailCount(0);
    }

    public function testNonAdminNePeutPasRefuser(): void
    {
        $demande = $this->demande();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_SCENARISTE']]));

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/refuser', ['_token' => $this->jetonInvalide(), 'motif' => 'x']);

        static::assertResponseRedirects('/access_denied');
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
    }

    public function testRelancerDemandeSuspendue(): void
    {
        $demande = $this->confirmee($this->demande(DemandeDonneesType::DESACTIVATION));
        $demande->setPerimetre(['blocage' => 'participation'] + $demande->getPerimetre());
        $demande->suspendre(new DateTimeImmutable('2026-12-10 10:00:00'));
        $this->em()->flush();
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/relancer', ['_token' => $this->jetonCsrf($demande)]);

        static::assertResponseRedirects('/admin/donnees-personnelles/' . $demande->getId());
        $demande = $this->recharger($demande);
        // Désactivation sans participation à venir : la relance immédiate exécute la demande.
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $demande->getStatut());
    }

    public function testRelancerRefuseeSiPasSuspendue(): void
    {
        $demande = $this->confirmee($this->demande());
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/relancer', ['_token' => $this->jetonCsrf($demande)]);

        static::assertResponseRedirects('/admin/donnees-personnelles/' . $demande->getId());
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->recharger($demande)->getStatut());
    }

    public function testTraiterMaintenant(): void
    {
        $demande = $this->confirmee($this->demande(DemandeDonneesType::DESACTIVATION));
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/traiter', ['_token' => $this->jetonCsrf($demande)]);
        $this->client->followRedirect();

        static::assertResponseIsSuccessful();
        static::assertStringContainsString($demande->getReference() . ' : compte désactivé', html_entity_decode((string) $this->client->getResponse()->getContent()));
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->recharger($demande)->getStatut());
    }

    public function testTraiterCsrfInvalideRejete(): void
    {
        $demande = $this->confirmee($this->demande(DemandeDonneesType::DESACTIVATION));
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/traiter', ['_token' => $this->jetonInvalide()]);

        static::assertResponseStatusCodeSame(403);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->recharger($demande)->getStatut());
    }

    /** Demande dont le dernier mail de confirmation est resté sans réponse au-delà du délai. */
    private function sansReponse(DemandeDonneesType $type = DemandeDonneesType::EFFACEMENT_PARTIEL): DemandeDonnees
    {
        $demande = $this->demande($type);
        $demande->noterEnvoiConfirmation(new DateTimeImmutable('-3 days'));
        $this->em()->flush();

        return $demande;
    }

    private function lancerSansReponse(DemandeDonnees $demande, ?string $jeton = null): void
    {
        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/lancer-sans-reponse', ['_token' => $jeton ?? $this->jetonCsrf($demande)]);
    }

    public function testLancerSansReponsePrevientEtLaisseLaRetractation(): void
    {
        $demande = $this->sansReponse(DemandeDonneesType::EFFACEMENT_TOTAL);
        $email = self::nonNull($demande->getUser())->getEmail();
        $this->connecter();

        $this->lancerSansReponse($demande);

        static::assertResponseRedirects('/admin/donnees-personnelles/' . $demande->getId());
        $demande = $this->recharger($demande);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $demande->getStatut());
        static::assertTrue($demande->estValideeSansReponse());
        static::assertFalse($demande->peutEtreExecutee(new DateTimeImmutable('+23 hours')));
        static::assertTrue($demande->peutEtreExecutee(new DateTimeImmutable('+25 hours')));

        $mail = $this->getMailerMessage(0);
        static::assertInstanceOf(\Symfony\Component\Mime\Email::class, $mail);
        static::assertSame($email, $mail->getTo()[0]->getAddress());
        static::assertStringContainsString('Mes données', (string) $mail->getTextBody());
        $logs = $this->em()->getRepository(LogAction::class)->findBy(['type' => LogActionType::DEMANDE_DONNEES->value]);
        static::assertCount(1, $logs);
    }

    public function testLancerSansReponseRefuseApresUnRenvoiRecent(): void
    {
        $demande = $this->demande();
        $demande->noterEnvoiConfirmation(new DateTimeImmutable('-1 hour'));
        $this->em()->flush();
        $this->connecter();

        $this->lancerSansReponse($demande);

        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
        static::assertEmailCount(0);
    }

    public function testLancerSansReponseRefuseUnExport(): void
    {
        $demande = $this->sansReponse(DemandeDonneesType::EXPORT);
        $this->connecter();

        $this->lancerSansReponse($demande);

        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
        static::assertEmailCount(0);
    }

    public function testLancerSansReponseRefuseSansEnvoiEnregistre(): void
    {
        $demande = $this->demande();
        $this->connecter();

        $this->lancerSansReponse($demande);

        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
        static::assertEmailCount(0);
    }

    public function testLancerSansReponseCsrfInvalideRejete(): void
    {
        $demande = $this->sansReponse();
        $this->connecter();

        $this->lancerSansReponse($demande, $this->jetonInvalide());

        static::assertResponseStatusCodeSame(403);
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
    }

    public function testBoutonSansReponseAffiche(): void
    {
        $demande = $this->sansReponse();
        $this->connecter();

        $this->client->request('GET', '/admin/donnees-personnelles/' . $demande->getId());

        static::assertSelectorExists('form[action$="/lancer-sans-reponse"]');
    }

    public function testNonAdminNePeutPasLancerSansReponse(): void
    {
        $demande = $this->demande();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_SCENARISTE']]));

        $this->lancerSansReponse($demande, $this->jetonInvalide());

        static::assertResponseRedirects('/access_denied');
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
    }
}
