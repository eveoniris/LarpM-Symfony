<?php

declare(strict_types=1);

namespace App\Tests\Functional\MesDonnees;

use App\Tests\Support\NonNull;
use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Service\Rgpd\DemandeDonneesService;
use App\Service\Rgpd\ExportLienService;
use App\Tests\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Parcours « Mes données » : demande, confirmation par lien signé, export, annulation, accès des tiers.
 * DAMA annule la base à la fin de chaque test ; les zips créés sur disque sont supprimés ici.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
class MesDonneesTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;

    private User $user;

    /** Texte du dernier mail de confirmation (le client redémarre le noyau à chaque requête : le compteur de mails aussi). */
    private string $texteConfirmation = '';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = $this->creerUtilisateur();
    }

    protected function tearDown(): void
    {
        $fichiers = glob(static::getContainer()->get(ExportLienService::class)->getDossier() . '/DD-*.zip');
        foreach (false === $fichiers ? [] : $fichiers as $fichier) {
            if (is_file($fichier)) {
                unlink($fichier);
            }
        }

        parent::tearDown();
    }

    private function creerUtilisateur(): User
    {
        return UserFactory::createOne(['roles' => ['ROLE_USER']]);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function jetonFormulaire(): string
    {
        $crawler = $this->client->request('GET', '/mes-donnees');
        $this->assertResponseIsSuccessful();

        return (string) $crawler->filter('form[action="/mes-donnees/demande"] input[name="_token"]')->attr('value');
    }

    /**
     * Mails dont le sujet contient le fragment. Le compteur de mails du client de test dépend du
     * redémarrage du noyau entre deux requêtes : on filtre donc par sujet plutôt que par index ou total.
     *
     * @return list<Email>
     */
    private function mailsParSujet(string $fragment): array
    {
        return array_values(array_filter($this->getMailerMessages(), static fn ($message): bool => $message instanceof Email && str_contains((string) $message->getSubject(), $fragment)));
    }

    private function mailParSujet(string $fragment): ?Email
    {
        $mails = $this->mailsParSujet($fragment);

        return [] === $mails ? null : $mails[array_key_last($mails)];
    }

    private function nombreMails(string $fragment): int
    {
        return count($this->mailsParSujet($fragment));
    }

    /** @param array<string, mixed> $donnees */
    private function poster(array $donnees): void
    {
        $this->client->request('POST', '/mes-donnees/demande', ['_token' => $this->jetonFormulaire()] + $donnees);
        $mail = $this->mailParSujet('Confirmez');
        $this->texteConfirmation = $mail instanceof Email ? (string) $mail->getTextBody() : '';
    }

    private function derniereDemande(): DemandeDonnees
    {
        $this->em()->clear();
        $demande = $this->em()->getRepository(DemandeDonnees::class)->findOneBy(['user' => $this->user->getId()], ['id' => 'DESC']);
        $this->assertInstanceOf(DemandeDonnees::class, $demande);

        return $demande;
    }

    private function recharger(DemandeDonnees $demande): DemandeDonnees
    {
        $this->em()->clear();

        return self::nonNull($this->em()->find(DemandeDonnees::class, $demande->getId()));
    }

    /** Chemin + requête du lien signé contenu dans le dernier mail. */
    private function lienConfirmation(): string
    {
        $this->assertSame(1, preg_match('#https?://[^\s/]+(/mes-donnees/confirmer/\d+\?\S+)#', $this->texteConfirmation, $m));

        return $m[1];
    }

    private function jetonInvalide(): string
    {
        return 'invalide';
    }

    private function jetonCsrf(string $id): string
    {
        $requete = new Request();
        $requete->setSession($this->client->getRequest()->getSession());
        $container = $this->client->getContainer();
        $container->get('request_stack')->push($requete);

        return $container->get(CsrfTokenManagerInterface::class)->getToken($id)->getValue();
    }

    private function creerDemande(User $proprietaire, DemandeDonneesType $type = DemandeDonneesType::EXPORT): DemandeDonnees
    {
        return static::getContainer()->get(DemandeDonneesService::class)->creer($proprietaire, $type);
    }

    private function assertRefuse(): void
    {
        $reponse = $this->client->getResponse();
        $refuse = 403 === $reponse->getStatusCode() || 404 === $reponse->getStatusCode() || $reponse->isRedirect() && str_contains((string) $reponse->headers->get('Location'), 'access_denied');
        $this->assertTrue($refuse, 'Accès attendu refusé, reçu ' . $reponse->getStatusCode());
    }

    /** Fait confirmer un export seul et renvoie le chemin du lien de téléchargement du second mail. */
    private function exportPret(): string
    {
        $this->poster(['type' => 'export', 'export_jours' => '7']);
        $lien = $this->lienConfirmation();
        $this->client->request('GET', $lien);
        $mail = $this->mailParSujet('prêt');
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertSame(1, preg_match('#https?://[^\s/]+(/mes-donnees/export/[a-f0-9]{64})#', (string) $mail->getTextBody(), $m));

        return $m[1];
    }

    public function testAnonymeEstRedirige(): void
    {
        $this->client->request('GET', '/mes-donnees');

        $this->assertResponseRedirects();
    }

    public function testPageAccessibleSansRoleBeta(): void
    {
        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', '/mes-donnees');

        $this->assertResponseIsSuccessful();
    }

    public function testPageAfficheLeFormulaireEtLeContact(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/mes-donnees');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Mes données');
        $this->assertSelectorExists('form[action="/mes-donnees/demande"]');
        $this->assertSelectorTextContains('body', 'gestion@eveoniris.com');
    }

    public function testCreationEnvoieLeMailDeConfirmationAvecLienSigne(): void
    {
        $this->client->loginUser($this->user);
        $this->poster(['type' => 'export', 'export_jours' => '7']);

        $this->assertResponseStatusCodeSame(303);
        $this->assertEmailCount(1);
        $mail = $this->getMailerMessage(0);
        $this->assertEmailAddressContains(self::nonNull($mail), 'To', $this->user->getEmail());
        $this->assertEmailAddressContains(self::nonNull($mail), 'Reply-To', 'gestion@eveoniris.com');
        static::assertNotNull($mail);
        $this->assertStringNotContainsString('DD-', (string) $mail->getSubject());
        $lien = $this->lienConfirmation();
        $this->assertStringContainsString('_hash=', $lien);
        $this->assertStringContainsString('_expiration=', $lien);
        $this->assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->derniereDemande()->getStatut());
    }

    public function testCsrfInvalideRefuse(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('POST', '/mes-donnees/demande', ['_token' => $this->jetonInvalide(), 'type' => 'export']);

        $this->assertRefuse();
        $this->assertEmailCount(0);
    }

    public function testValeurInconnueRejeteeProprement(): void
    {
        $this->client->loginUser($this->user);
        $this->poster(['type' => 'inconnu']);

        $this->assertResponseStatusCodeSame(303);
        $this->assertEmailCount(0);
        $this->assertNull($this->em()->getRepository(DemandeDonnees::class)->findOneBy(['user' => $this->user->getId()]));
    }

    public function testInactiviteNiProposeeNiPostable(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/mes-donnees');
        $this->assertSelectorNotExists('input[name="type"][value="inactivite"]');

        $this->poster(['type' => 'inactivite']);

        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(0, $this->nombreMails('Confirmez'));
        $this->assertNull($this->em()->getRepository(DemandeDonnees::class)->findOneBy(['user' => $this->user->getId()]));
    }

    public function testUneDemandeEstUneManifestation(): void
    {
        $id = (int) $this->user->getId();
        $connexion = static::getContainer()->get(Connection::class);
        $connexion->executeStatement("UPDATE user SET derniere_manifestation_at = '2020-01-01 00:00:00', alerte_inactivite_at = '2020-12-01 00:00:00' WHERE id = ?", [$id]);

        $this->creerDemande($this->user);

        $ligne = $connexion->fetchAssociative('SELECT derniere_manifestation_at, alerte_inactivite_at FROM user WHERE id = ?', [$id]);
        $this->assertGreaterThan('2026-01-01', (string) self::nonNull($ligne)['derniere_manifestation_at']);
        $this->assertNull(self::nonNull($ligne)['alerte_inactivite_at']);
    }

    public function testConfirmationDExportSeulGenereLeZipEtEnvoieLeMailPret(): void
    {
        $this->client->loginUser($this->user);
        $this->exportPret();

        $demande = $this->derniereDemande();
        $this->assertSame(DemandeDonneesStatut::EXECUTEE, $demande->getStatut());
        $export = $this->em()->getRepository(ExportDonnees::class)->findOneBy(['demande' => $demande->getId()]);
        $this->assertInstanceOf(ExportDonnees::class, $export);
        $this->assertSame(0, $export->getTelechargements());
    }

    public function testConfirmationDEffacementAttendLeDelaiDeRetractation(): void
    {
        $this->client->loginUser($this->user);
        $this->poster(['type' => 'effacement_total', 'export_jours' => '7']);
        $this->assertStringContainsString('24', $this->texteConfirmation);

        $this->client->request('GET', $this->lienConfirmation());

        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(0, $this->nombreMails('prêt'));
        $this->assertSame(DemandeDonneesStatut::CONFIRMEE, $this->derniereDemande()->getStatut());
    }

    public function testConfirmationDEffacementAvecExportGenereLExportSansExecuterLaDemande(): void
    {
        $this->client->loginUser($this->user);
        $this->poster(['type' => 'effacement_total', 'export_avant' => '1', 'export_jours' => '7']);

        $this->client->request('GET', $this->lienConfirmation());

        $this->assertResponseStatusCodeSame(303);
        $mail = $this->mailParSujet('prêt');
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertStringContainsString('avant', (string) $mail->getTextBody());
        $this->assertStringContainsString('attend votre téléchargement', (string) $mail->getTextBody());
        $demande = $this->derniereDemande();
        $this->assertSame(DemandeDonneesStatut::CONFIRMEE, $demande->getStatut());
        $this->assertInstanceOf(ExportDonnees::class, $this->em()->getRepository(ExportDonnees::class)->findOneBy(['demande' => $demande->getId()]));
    }

    public function testLienAltereRefuse(): void
    {
        $this->client->loginUser($this->user);
        $this->poster(['type' => 'export', 'export_jours' => '7']);
        $lien = $this->lienConfirmation();
        $this->client->request('GET', substr($lien, 0, -1) . (str_ends_with($lien, 'a') ? 'b' : 'a'));

        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(0, $this->nombreMails('prêt'));
        $this->assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->derniereDemande()->getStatut());
    }

    public function testLienNonSigneRefuse(): void
    {
        $this->client->loginUser($this->user);
        $demande = $this->creerDemande($this->user);
        $this->client->request('GET', '/mes-donnees/confirmer/' . $demande->getId());

        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
    }

    public function testLienExpireRefuse(): void
    {
        $this->client->loginUser($this->user);
        $demande = $this->creerDemande($this->user);
        $id = $demande->getId();
        $lien = static::getContainer()
            ->get(UriSigner::class)
            ->sign('http://localhost/mes-donnees/confirmer/' . $id, new DateTimeImmutable('-1 hour'));
        $this->client->request('GET', '/mes-donnees/confirmer/' . $id . '?' . parse_url($lien, PHP_URL_QUERY));

        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'expiré');
    }

    public function testUnAutreUtilisateurNePeutPasConfirmer(): void
    {
        $this->client->loginUser($this->user);
        $this->poster(['type' => 'export', 'export_jours' => '7']);
        $lien = $this->lienConfirmation();

        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', $lien);

        // Refus expliqué (lien valide, mauvais compte) plutôt qu'une page d'accès refusé muette.
        $this->assertResponseRedirects('/mes-donnees', 303);
        $this->assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->derniereDemande()->getStatut());
        $this->assertSame(0, $this->nombreMails('prêt'));
    }

    public function testTelechargementDuZip(): void
    {
        $this->client->loginUser($this->user);
        $lien = $this->exportPret();

        $this->client->request('GET', $lien);

        $this->assertResponseIsSuccessful();
        $reponse = $this->client->getResponse();
        $this->assertInstanceOf(BinaryFileResponse::class, $reponse);
        $this->assertStringContainsString('application/zip', (string) $reponse->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=donnees-DD-', (string) $reponse->headers->get('Content-Disposition'));
        $export = $this->em()->getRepository(ExportDonnees::class)->findOneBy([]);
        static::assertNotNull($export);
        $this->assertSame(1, $export->getTelechargements());
    }

    public function testUnAutreUtilisateurNePeutPasTelecharger(): void
    {
        $this->client->loginUser($this->user);
        $lien = $this->exportPret();

        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', $lien);

        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/mes-donnees/export/' . str_repeat('0', 64));
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRevocationInvalideLeLien(): void
    {
        $this->client->loginUser($this->user);
        $lien = $this->exportPret();
        $export = $this->em()->getRepository(ExportDonnees::class)->findOneBy([]);
        static::assertNotNull($export);
        $id = $export->getId();

        $this->client->request('GET', '/mes-donnees');
        $this->assertSelectorTextContains('body', 'Révoquer');
        $this->client->request('POST', '/mes-donnees/export/' . $id . '/revoquer', ['_token' => $this->jetonCsrf('mes_donnees_revoquer_' . $id)]);

        $this->assertResponseStatusCodeSame(303);
        $this->client->request('GET', $lien);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testUnAutreUtilisateurNePeutPasRevoquer(): void
    {
        $this->client->loginUser($this->user);
        $this->exportPret();
        $id = self::nonNull($this->em()->getRepository(ExportDonnees::class)->findOneBy([]))->getId();

        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', '/mes-donnees');
        $this->client->request('POST', '/mes-donnees/export/' . $id . '/revoquer', ['_token' => $this->jetonCsrf('mes_donnees_revoquer_' . $id)]);

        $this->assertRefuse();
        $this->em()->clear();
        $this->assertNull(self::nonNull($this->em()->find(ExportDonnees::class, $id))->getRevoqueLe());
    }

    public function testAnnulation(): void
    {
        $this->client->loginUser($this->user);
        $this->poster(['type' => 'effacement_total', 'export_jours' => '7']);
        $id = $this->derniereDemande()->getId();

        $crawler = $this->client->request('GET', '/mes-donnees');
        $jeton = (string) $crawler->filter('form[action="/mes-donnees/' . $id . '/annuler"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/mes-donnees/' . $id . '/annuler', ['_token' => $jeton]);

        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(DemandeDonneesStatut::ANNULEE, $this->derniereDemande()->getStatut());
    }

    public function testUnAutreUtilisateurNePeutPasAnnuler(): void
    {
        $demande = $this->creerDemande($this->user);
        $id = $demande->getId();

        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', '/mes-donnees');
        $this->client->request('POST', '/mes-donnees/' . $id . '/annuler', ['_token' => $this->jetonCsrf('mes_donnees_annuler_' . $id)]);

        $this->assertRefuse();
        $this->assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut());
    }

    public function testDeuxiemeDemandeRefuseeTantQuUneEstOuverte(): void
    {
        $this->client->loginUser($this->user);
        $jeton = $this->jetonFormulaire();
        $this->client->request('POST', '/mes-donnees/demande', ['_token' => $jeton, 'type' => 'export', 'export_jours' => '7']);
        $this->client->request('POST', '/mes-donnees/demande', ['_token' => $jeton, 'type' => 'effacement_total', 'export_jours' => '7']);

        $this->assertResponseStatusCodeSame(303);
        $this->assertLessThanOrEqual(1, $this->nombreMails('Confirmez'));
        $this->em()->clear();
        $this->assertCount(1, $this->em()->getRepository(DemandeDonnees::class)->findBy(['user' => $this->user->getId()]));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'déjà en cours');
    }
}
