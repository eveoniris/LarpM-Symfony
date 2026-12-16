<?php

declare(strict_types=1);

namespace App\Tests\Functional\MesDonnees;

use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Service\Rgpd\ExportLienService;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Suivi côté personne : accusé après confirmation, mail d'annulation, renvoi du lien, lien ouvert depuis un autre compte.
 * Les mails sont filtrés par sujet (le compteur du client dépend des redémarrages du noyau).
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
class MesDonneesSuiviTest extends WebTestCase
{
    private KernelBrowser $client;

    private User $user;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $this->client->loginUser($this->user);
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

    /** @return list<Email> */
    private function mailsParSujet(string $fragment): array
    {
        return array_values(array_filter($this->getMailerMessages(), static fn ($message): bool => $message instanceof Email && str_contains((string) $message->getSubject(), $fragment)));
    }

    /** Crée la demande par le formulaire et renvoie le chemin du lien signé reçu. */
    private function demander(string $type, bool $exportAvant = false): string
    {
        $crawler = $this->client->request('GET', '/mes-donnees');
        $jeton = (string) $crawler->filter('form[action="/mes-donnees/demande"] input[name="_token"]')->attr('value');
        $donnees = ['_token' => $jeton, 'type' => $type, 'export_jours' => '7'] + ($exportAvant ? ['export_avant' => '1'] : []);
        $this->client->request('POST', '/mes-donnees/demande', $donnees);

        return $this->dernierLien();
    }

    private function dernierLien(): string
    {
        $mails = $this->mailsParSujet('Confirmez');
        static::assertNotSame([], $mails, 'mail de confirmation attendu');
        static::assertSame(1, preg_match('#https?://[^\s/]+(/mes-donnees/confirmer/\d+\?\S+)#', (string) $mails[array_key_last($mails)]->getTextBody(), $m));

        return $m[1];
    }

    private function derniereDemande(): DemandeDonnees
    {
        $this->em()->clear();
        $demande = $this->em()->getRepository(DemandeDonnees::class)->findOneBy(['user' => $this->user->getId()], ['id' => 'DESC']);
        static::assertInstanceOf(DemandeDonnees::class, $demande);

        return $demande;
    }

    private function jetonInvalide(): string
    {
        return 'invalide';
    }

    private function page(): string
    {
        return html_entity_decode((string) $this->client->getResponse()->getContent(), ENT_QUOTES);
    }

    public function testAccuseApresConfirmationDEffacement(): void
    {
        $this->client->request('GET', $this->demander('effacement_total'));

        $demande = $this->derniereDemande();
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $demande->getStatut());
        $mails = $this->mailsParSujet('bien enregistrée');
        static::assertCount(1, $mails);
        $texte = (string) $mails[0]->getTextBody();
        static::assertStringContainsString($demande->getReference(), (string) $mails[0]->getSubject());
        static::assertSame($this->user->getEmail(), $mails[0]->getTo()[0]->getAddress());
        static::assertStringContainsString($demande->getExecutableApres()?->format('d/m/Y à H:i') ?? 'x', $texte);
        static::assertStringContainsString('annuler', $texte);
        static::assertStringContainsString('24 heures', $texte);
        static::assertStringContainsString('/mes-donnees', $texte);
    }

    public function testAccuseApresConfirmationDeDesactivationSansPromesseDe24h(): void
    {
        $this->client->request('GET', $this->demander('desactivation'));

        $mails = $this->mailsParSujet('bien enregistrée');
        static::assertCount(1, $mails);
        $texte = (string) $mails[0]->getTextBody();
        static::assertStringContainsString('prochain traitement quotidien', $texte);
        static::assertStringNotContainsString('24 heures', $texte);
    }

    public function testPasDAccusePourUnExportSeulLeMailPretEnTientLieu(): void
    {
        $this->client->request('GET', $this->demander('export'));

        static::assertSame([], $this->mailsParSujet('bien enregistrée'));
        static::assertCount(1, $this->mailsParSujet('prêt'));
    }

    public function testAnnulationEnvoieUnMail(): void
    {
        $this->demander('effacement_total');
        $demande = $this->derniereDemande();
        $crawler = $this->client->request('GET', '/mes-donnees');
        $jeton = (string) $crawler->filter('form[action="/mes-donnees/' . $demande->getId() . '/annuler"] input[name="_token"]')->attr('value');

        $this->client->request('POST', '/mes-donnees/' . $demande->getId() . '/annuler', ['_token' => $jeton]);

        static::assertSame(DemandeDonneesStatut::ANNULEE, $this->derniereDemande()->getStatut());
        $mails = $this->mailsParSujet('est annulée');
        static::assertCount(1, $mails);
        static::assertStringContainsString($demande->getReference(), (string) $mails[0]->getSubject());
        static::assertSame($this->user->getEmail(), $mails[0]->getTo()[0]->getAddress());
    }

    public function testRenvoiDuLienDepuisMesDonnees(): void
    {
        $this->demander('desactivation');
        $demande = $this->derniereDemande();
        $crawler = $this->client->request('GET', '/mes-donnees');
        $formulaire = $crawler->filter('form[action="/mes-donnees/' . $demande->getId() . '/renvoyer"]');
        static::assertCount(1, $formulaire);

        $this->client->request('POST', '/mes-donnees/' . $demande->getId() . '/renvoyer', ['_token' => (string) $formulaire->filter('input[name="_token"]')->attr('value')]);

        static::assertResponseStatusCodeSame(303);
        $this->client->request('GET', $this->dernierLien());
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->derniereDemande()->getStatut());
    }

    public function testRenvoiCsrfInvalideRefuse(): void
    {
        $this->demander('desactivation');
        $demande = $this->derniereDemande();

        $this->client->request('POST', '/mes-donnees/' . $demande->getId() . '/renvoyer', ['_token' => $this->jetonInvalide()]);

        static::assertContains($this->client->getResponse()->getStatusCode(), [302, 403]);
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->derniereDemande()->getStatut());
    }

    public function testUnAutreCompteNePeutPasRenvoyerLeLien(): void
    {
        $this->demander('desactivation');
        $demande = $this->derniereDemande();
        $avant = count($this->mailsParSujet('Confirmez'));
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/mes-donnees');

        // Jeton CSRF valide dans la session de l'autre compte : seul le contrôle du propriétaire refuse.
        $requete = new Request();
        $requete->setSession($this->client->getRequest()->getSession());
        $container = $this->client->getContainer();
        $container->get('request_stack')->push($requete);
        $jeton = $container
            ->get(CsrfTokenManagerInterface::class)
            ->getToken('mes_donnees_renvoyer_' . $demande->getId())
            ->getValue();
        $this->client->request('POST', '/mes-donnees/' . $demande->getId() . '/renvoyer', ['_token' => $jeton]);

        $reponse = $this->client->getResponse();
        static::assertTrue(403 === $reponse->getStatusCode() || str_contains((string) $reponse->headers->get('Location'), 'access_denied'), 'refus attendu, reçu ' . $reponse->getStatusCode());
        static::assertLessThanOrEqual($avant, count($this->mailsParSujet('Confirmez')));
    }

    public function testLienOuvertAvecLeCompteDUnAdministrateurExpliqueLeRefus(): void
    {
        $lien = $this->demander('effacement_total');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_ADMIN']]));

        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        static::assertStringContainsString('concerne un autre compte', $this->page());
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->derniereDemande()->getStatut());
        static::assertSame([], $this->mailsParSujet('bien enregistrée'));
    }

    public function testLienInvalideProposeLeRenvoi(): void
    {
        $lien = $this->demander('desactivation');
        $lien = (string) preg_replace('/_expiration=\d+/', '_expiration=1', $lien);

        $this->client->request('GET', $lien);
        $this->client->followRedirect();

        static::assertStringContainsString('n\'est pas valide', $this->page());
        static::assertStringContainsString('Renvoyer le lien de confirmation', $this->page());
        static::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $this->derniereDemande()->getStatut());
    }
}
