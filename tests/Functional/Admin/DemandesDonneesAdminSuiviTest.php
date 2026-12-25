<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Support\NonNull;
use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Entity\LogAction;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Enum\LogActionType;
use App\Service\Rgpd\DemandeDonneesService;
use App\Service\Rgpd\ExportLienService;
use App\Tests\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Suivi admin des demandes RGPD : explication des blocages, renvoi du lien de confirmation (jamais de confirmation
 * à la place de la personne), reprise des exports jamais générés, recherche par e-mail, mail « traitée ».
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
class DemandesDonneesAdminSuiviTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;

    private int $compteur = 0;

    protected function setUp(): void
    {
        $this->client = static::createClient();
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

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function connecter(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_ADMIN']]));
    }

    private function personne(): User
    {
        return UserFactory::createOne(['roles' => ['ROLE_USER'], 'email' => 'suivi.' . ++$this->compteur . '.rgpd@example.org']);
    }

    /** @param array<string, mixed> $perimetre */
    private function demande(DemandeDonneesType $type, ?User $user = null, array $perimetre = []): DemandeDonnees
    {
        $user ??= $this->personne();
        $empreinte = static::getContainer()->get(DemandeDonneesService::class)->pseudonymiser($user->getEmail());
        $demande = new DemandeDonnees($type, $empreinte, $user, new DateTimeImmutable('2026-12-01 10:00:00'));
        $demande->setPerimetre($perimetre + ['blocs' => ['identite'], 'personnages' => [], 'personnage_par_defaut' => 'delier', 'export_avant' => false, 'export_jours' => 7]);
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

    private function jetonCsrf(string $id, string $page = '/admin/donnees-personnelles'): string
    {
        $this->client->request('GET', $page);
        $requete = new Request();
        $requete->setSession($this->client->getRequest()->getSession());
        $container = $this->client->getContainer();
        $container->get('request_stack')->push($requete);

        return $container->get(CsrfTokenManagerInterface::class)->getToken($id)->getValue();
    }

    private function poster(DemandeDonnees $demande, string $action): void
    {
        $jeton = $this->jetonCsrf('admin_donnees_' . $demande->getId(), '/admin/donnees-personnelles/' . $demande->getId());
        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/' . $action, ['_token' => $jeton]);
    }

    private function recharger(DemandeDonnees $demande): DemandeDonnees
    {
        $this->em()->clear();

        return self::nonNull($this->em()->find(DemandeDonnees::class, $demande->getId()));
    }

    /** @return list<Email> */
    private function mailsParSujet(string $fragment): array
    {
        return array_values(array_filter($this->getMailerMessages(), static fn ($message): bool => $message instanceof Email && str_contains((string) $message->getSubject(), $fragment)));
    }

    private function jetonInvalide(): string
    {
        return 'invalide';
    }

    private function page(): string
    {
        return html_entity_decode((string) $this->client->getResponse()->getContent(), ENT_QUOTES);
    }

    public function testDemandeEnAttenteDeConfirmationExpliqueQuiDoitAgir(): void
    {
        $demande = $this->demande(DemandeDonneesType::EFFACEMENT_TOTAL);
        $this->connecter();

        $this->client->request('GET', '/admin/donnees-personnelles/' . $demande->getId());

        static::assertResponseIsSuccessful();
        $html = $this->page();
        static::assertStringContainsString('n\'a pas encore confirmé', $html);
        static::assertStringContainsString('ne peut pas confirmer à sa place', $html);
        static::assertStringContainsString('La personne concernée', $html);
        static::assertStringContainsString('Renvoyer le mail de confirmation', $html);
        static::assertStringNotContainsString('Traiter maintenant', $html);
        static::assertStringNotContainsString(self::nonNull($demande->getUser())->getEmail(), $html);
    }

    public function testRenvoiDuLienDeConfirmationALaPersonneSansConfirmer(): void
    {
        $demande = $this->demande(DemandeDonneesType::EFFACEMENT_TOTAL);
        $email = self::nonNull($demande->getUser())->getEmail();
        $this->connecter();

        $this->poster($demande, 'renvoyer-confirmation');

        static::assertResponseRedirects('/admin/donnees-personnelles/' . $demande->getId());
        $mails = $this->mailsParSujet('Confirmez');
        static::assertCount(1, $mails);
        static::assertSame($email, $mails[0]->getTo()[0]->getAddress());
        static::assertMatchesRegularExpression('#/mes-donnees/confirmer/' . $demande->getId() . '\?\S*_hash=#', (string) $mails[0]->getTextBody());
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->recharger($demande)->getStatut(), 'l\'admin ne confirme pas à la place de la personne');
        $logs = $this->em()->getRepository(LogAction::class)->findBy(['type' => LogActionType::DEMANDE_DONNEES->value]);
        static::assertCount(1, $logs);
        static::assertSame('renvoi_confirmation', $logs[0]->getData()['action'] ?? null);
    }

    public function testRenvoiRefuseSiLaDemandeNAttendPasDeConfirmation(): void
    {
        $demande = $this->confirmee($this->demande(DemandeDonneesType::EFFACEMENT_TOTAL));
        $this->connecter();

        $this->poster($demande, 'renvoyer-confirmation');

        static::assertResponseRedirects('/admin/donnees-personnelles/' . $demande->getId());
        static::assertSame([], $this->mailsParSujet('Confirmez'));
    }

    public function testRenvoiCsrfInvalideRejete(): void
    {
        $demande = $this->demande(DemandeDonneesType::EFFACEMENT_TOTAL);
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles/' . $demande->getId() . '/renvoyer-confirmation', ['_token' => $this->jetonInvalide()]);

        static::assertResponseStatusCodeSame(403);
    }

    public function testExportConfirmeMaisJamaisGenereEstReprisParLAdmin(): void
    {
        // Reproduit l'échec de génération à la confirmation : la demande reste « confirmée » sans export.
        $demande = $this->confirmee($this->demande(DemandeDonneesType::EXPORT));
        $this->connecter();

        $this->client->request('GET', '/admin/donnees-personnelles/' . $demande->getId());
        static::assertStringContainsString('jamais généré', $this->page());

        $this->poster($demande, 'traiter');

        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->recharger($demande)->getStatut());
        static::assertCount(1, $this->mailsParSujet('prêt'));
        static::assertInstanceOf(ExportDonnees::class, $this->em()->getRepository(ExportDonnees::class)->findOneBy(['demande' => $demande->getId()]));
    }

    public function testEffacementAvecExportPrealableJamaisGenereNeResteBloque(): void
    {
        $demande = $this->confirmee($this->demande(DemandeDonneesType::EFFACEMENT_PARTIEL, null, ['export_avant' => true]));
        $this->connecter();

        $this->poster($demande, 'traiter');

        $demande = $this->recharger($demande);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $demande->getStatut(), 'l\'effacement attend le téléchargement de l\'export');
        static::assertCount(1, $this->mailsParSujet('prêt'));
        static::assertInstanceOf(ExportDonnees::class, $this->em()->getRepository(ExportDonnees::class)->findOneBy(['demande' => $demande->getId()]));

        $this->client->request('GET', '/admin/donnees-personnelles/' . $demande->getId());
        static::assertStringContainsString('attend que la personne télécharge', $this->page());
    }

    public function testDesactivationTraiteeParLAdminEnvoieLeMailTraitee(): void
    {
        $demande = $this->confirmee($this->demande(DemandeDonneesType::DESACTIVATION));
        $email = self::nonNull($demande->getUser())->getEmail();
        $this->connecter();

        $this->poster($demande, 'traiter');

        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->recharger($demande)->getStatut());
        $mails = $this->mailsParSujet('a été traitée');
        static::assertCount(1, $mails);
        static::assertSame($email, $mails[0]->getTo()[0]->getAddress());
    }

    public function testRechercheParEmailDeContactEtAncienneAdresse(): void
    {
        $user = $this->personne();
        $user->setEmailContact('contact.suivi@example.net');
        $this->em()->flush();
        $demande = $this->demande(DemandeDonneesType::EXPORT, $user);
        $autre = $this->demande(DemandeDonneesType::EXPORT);
        $ancienne = $user->getEmail();
        // L'adresse de connexion a changé depuis la demande : l'empreinte du registre la retrouve quand même.
        $user->setEmail('nouvelle.' . $ancienne);
        $this->em()->flush();
        $this->connecter();

        foreach (['contact.suivi@example.net', 'CONTACT.suivi@example.net', $ancienne, 'nouvelle.' . $ancienne] as $saisie) {
            $jeton = $this->jetonCsrf('admin_donnees_recherche');
            $this->client->request('POST', '/admin/donnees-personnelles', ['_token' => $jeton, 'email' => $saisie]);

            static::assertResponseIsSuccessful();
            $html = $this->page();
            static::assertStringContainsString($demande->getReference(), $html, $saisie);
            static::assertStringNotContainsString($autre->getReference(), $html, $saisie);
            static::assertStringNotContainsString($saisie, $html, 'l\'adresse saisie n\'est pas réaffichée');
        }
    }

    public function testRechercheParEmailCsrfObligatoire(): void
    {
        $this->connecter();

        $this->client->request('POST', '/admin/donnees-personnelles', ['_token' => $this->jetonInvalide(), 'email' => 'x@example.org']);

        static::assertResponseStatusCodeSame(403);
    }
}
