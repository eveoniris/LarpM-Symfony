<?php

declare(strict_types=1);

namespace App\Tests\Functional\Groupe;

use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\GroupeGn;
use App\Entity\Participant;
use App\Entity\ParticipantHasRestauration;
use App\Entity\PersonnageLangues;
use App\Entity\Restauration;
use App\Entity\User;
use App\Enum\CompetenceFamilyType;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\GroupeLangueFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Restauration d'un groupe (synthèse des choix de ses participants) et enveloppes joueurs dans les synthèses d'enveloppes :
 * bons à glisser et petit matériel.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
final class RestaurationGroupeTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Gn $gn;
    private Groupe $groupe;
    private GroupeGn $session;

    /** @var array<string, Restauration> */
    private array $restaurations = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        EspeceFactory::createOne(['nom' => 'Humain']);
        $this->gn = GnFactory::createOne(['label' => 'GN du Gué', 'actif' => true]);
        $this->groupe = GroupeFactory::createOne(['nom' => 'Gardiens du Gué']);
        $this->session = GroupeGnFactory::createOne(['groupe' => $this->groupe, 'gn' => $this->gn]);
    }

    public function testLaPageDuGroupeAdditionneLesRestaurationsDeSesParticipants(): void
    {
        $this->inscrire('Zoé', ['Carte de boissons' => 3, 'REPAS Végétarien' => 1]);
        $this->inscrire('Yvon', ['Carte de boissons' => 1]);
        $this->inscrire('Xavier', []);
        $autre = GroupeGnFactory::createOne(['groupe' => GroupeFactory::createOne(), 'gn' => $this->gn]);
        $this->inscrire('Étranger', ['Carte de boissons' => 5], $autre);

        $this->connecter('ROLE_SCENARISTE');
        $crawler = $this->client->request('GET', $this->url('restauration'));

        static::assertResponseIsSuccessful();
        static::assertSame(['Carte de boissons' => '4', 'REPAS Végétarien' => '1', 'Participants sans restauration' => '1'], $this->lire($crawler->filter('ul.list-group li'), 'span', 'strong'));
        static::assertAnySelectorTextContains('td', 'Carte de boissons x 3');
        static::assertAnySelectorTextContains('td', 'Aucune restauration');
        static::assertSelectorTextNotContains('body', 'Étranger');
    }

    public function testOnPeutConsulterUneSessionPrecedente(): void
    {
        $ancien = GnFactory::createOne(['label' => 'Ancien GN', 'actif' => false]);
        $this->inscrire('Vétéran', ['Carte de boissons' => 2], GroupeGnFactory::createOne(['groupe' => $this->groupe, 'gn' => $ancien]));
        $this->inscrire('Zoé', []);

        $this->connecter('ROLE_SCENARISTE');
        $this->client->request('GET', $this->url('restauration'));
        static::assertAnySelectorTextContains('td', 'Zoé');
        static::assertSelectorTextNotContains('body', 'Vétéran');

        $this->client->clickLink('Ancien GN');
        static::assertResponseIsSuccessful();
        static::assertAnySelectorTextContains('td', 'Vétéran');
        static::assertSelectorTextNotContains('table', 'Zoé');
    }

    public function testLaPageEstReserveeAuxScenaristes(): void
    {
        $this->connecter('ROLE_USER');
        $this->client->request('GET', $this->url('restauration'));
        static::assertResponseRedirects('/access_denied');
    }

    public function testUnGroupeSansSessionSAffiche(): void
    {
        $this->connecter('ROLE_SCENARISTE');
        $this->client->request('GET', '/groupe/' . (string) GroupeFactory::createOne()->getId() . '/restauration');

        static::assertResponseIsSuccessful();
        static::assertAnySelectorTextContains('div', 'aucune session de jeu');
    }

    /** Seules les restaurations cochées « bon » vont dans l'enveloppe. */
    public function testLaSyntheseDuGroupeListeLesBonsEtLePetitMateriel(): void
    {
        $this->preparerLesEnveloppes();

        $this->connecter('ROLE_SCENARISTE');
        $crawler = $this->client->request('GET', $this->url('synthese-enveloppe'));

        static::assertResponseIsSuccessful();
        static::assertSame(['Carte de boissons' => '4', 'REPAS Végétarien' => '1'], $this->bloc($crawler, 'Bons (enveloppes joueurs)'));
        static::assertSame(
            [
                'Bandeau blanc' => '2',
                'Bandeau rougeâtre (ou blanc tâché de rouge)' => '2',
                'Bracelet bleu (Langues du Gué)' => '1',
                'Carte Alchimiste / Herboriste' => '1',
            ],
            $this->bloc($crawler, 'Petit matériel (enveloppes joueurs)'),
        );
    }

    /** Le total du GN compte aussi les participants sans groupe, additionnés à part. */
    public function testLaSyntheseGeneraleTotaliseToutLeGn(): void
    {
        $this->preparerLesEnveloppes();
        $this->inscrire('Solitaire', ['Carte de boissons' => 2], session: null);

        $this->connecter('ROLE_SCENARISTE');
        $crawler = $this->client->request('GET', '/groupe/syntheses-enveloppe');

        static::assertResponseIsSuccessful();
        $blocs = $crawler->filter('.groupe-block');
        static::assertStringContainsString('Total des enveloppes joueurs - GN du Gué', $blocs->eq(0)->text());
        static::assertSame(['Carte de boissons' => '6', 'REPAS Végétarien' => '1'], $this->bloc($blocs->eq(0), 'Bons (enveloppes joueurs)'));
        static::assertSame('3', $this->bloc($blocs->eq(0), 'Petit matériel (enveloppes joueurs)')['Bandeau blanc']);
        static::assertSame(['Carte de boissons' => '4', 'REPAS Végétarien' => '1'], $this->bloc($blocs->eq(1), 'Bons (enveloppes joueurs)'));
    }

    public function testLaCaseBonSeCocheSurLaRestauration(): void
    {
        $this->inscrire('Zoé', ['Petit-déjeuner' => 1]);
        $id = $this->restaurations['Petit-déjeuner']->getId();

        $this->connecter('ROLE_ADMIN');
        $this->client->request('GET', '/restauration/' . $id . '/update');
        static::assertResponseIsSuccessful();
        $this->client->submitForm('Sauvegarder', ['restauration[bonEnveloppe]' => true]);
        static::assertResponseRedirects('/restauration/list');

        $this->em->clear();
        static::assertTrue($this->em->find(Restauration::class, $id)?->isBonEnveloppe());
    }

    /** Un joueur voit l'enveloppe du groupe et la sienne, jamais celle d'un autre joueur ni le cumul des personnages. */
    public function testUnJoueurDeLaSessionNeVoitQueLEnveloppeDuGroupeEtLaSienne(): void
    {
        $zoe = $this->inscrire('Zoé', ['Carte de boissons' => 3]);
        $this->inscrire('Yvon', ['Carte de boissons' => 1]);

        $this->connecter('ROLE_SCENARISTE');
        $this->client->request('GET', $this->url('detail/enveloppe'));
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Perso de Zoé');
        static::assertSelectorTextContains('body', 'Perso de Yvon');
        static::assertSelectorTextContains('body', 'Cumul groupe + PJ');

        $this->connecterJoueur($zoe);
        $crawler = $this->client->request('GET', $this->url('detail/enveloppe'));
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Votre enveloppe');
        static::assertSelectorTextContains('body', 'Perso de Zoé');
        static::assertSame(['Carte de boissons' => '3'], $this->bloc($crawler, 'Bons (enveloppes joueurs)'));
        static::assertSelectorTextNotContains('body', 'Perso de Yvon');
        static::assertSelectorTextNotContains('body', 'Cumul groupe + PJ');
    }

    public function testLOngletEnveloppeEstFermeAuxAnciensMembres(): void
    {
        $ancien = GnFactory::createOne(['label' => 'Ancien GN', 'actif' => false]);
        $groupe = GroupeFactory::createOne();
        $veteran = $this->inscrire('Vétéran', [], GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $ancien]));
        $url = '/groupe/' . (string) $groupe->getId() . '/detail/';

        // Dernière session du groupe, mais sur un GN qui n'est plus actif
        $this->connecterJoueur($veteran);
        $this->client->request('GET', $url . 'enveloppe');
        static::assertResponseRedirects('/access_denied');

        // Puis le groupe repart sans ce joueur : il garde la page du groupe, pas l'enveloppe
        GroupeGnFactory::createOne(['groupe' => $this->em->find(Groupe::class, $groupe->getId()), 'gn' => $this->em->find(Gn::class, $this->gn->getId())]);
        $this->connecterJoueur($veteran);
        $this->client->request('GET', $url . 'enveloppe');
        static::assertResponseRedirects('/access_denied');
        $this->client->request('GET', $url . 'detail');
        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('a[href*="/detail/enveloppe"]');
    }

    /** Les gabarits d'impression du même dossier ne s'ouvrent pas comme un onglet. */
    public function testUnOngletInconnuRameneAuDetail(): void
    {
        $zoe = $this->inscrire('Zoé', []);

        $this->connecterJoueur($zoe);
        $this->client->request('GET', $this->url('detail/printAllGroupe'));
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('.nav-tabs .nav-link.active', 'Détail');
    }

    /** Être membre d'un groupe n'ouvre pas les pages d'un autre, même en passant sa propre session dans l'adresse. */
    public function testLaSessionDUnAutreGroupeNeDonneAucunDroit(): void
    {
        $autre = GroupeGnFactory::createOne(['groupe' => GroupeFactory::createOne(), 'gn' => $this->gn]);
        $intrus = $this->inscrire('Intrus', [], $autre);

        $this->connecterJoueur($intrus);
        $this->client->request('GET', $this->url(\sprintf('detail/detail/gn/%d/groupeGn/%d', $this->gn->getId(), $autre->getId())));
        static::assertResponseStatusCodeSame(404);
    }

    /** Le code et les adresses d'une session sont réservés à ses participants. */
    public function testUnAncienMembreNeVoitPasLesContactsDeLaSessionEnCours(): void
    {
        $this->session->setCode('GUE42');
        $ancien = GnFactory::createOne(['label' => 'Ancien GN', 'actif' => false]);
        $veteran = $this->inscrire('Vétéran', [], GroupeGnFactory::createOne(['groupe' => $this->groupe, 'gn' => $ancien]));
        $zoe = $this->inscrire('Zoé', []);
        $email = (string) $zoe->getUser()?->getEmail();
        $url = $this->url('detail/membres?gn=' . (string) $this->gn->getId());

        $this->connecterJoueur($zoe);
        $this->client->request('GET', $url);
        static::assertSelectorTextContains('body', 'GUE42');
        static::assertSelectorTextContains('body', $email);

        $this->connecterJoueur($veteran);
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful();
        static::assertSelectorTextNotContains('body', 'GUE42');
        static::assertSelectorTextNotContains('body', $email);
    }

    private function preparerLesEnveloppes(): void
    {
        $zoe = $this->inscrire('Zoé', ['Carte de boissons' => 3, 'REPAS Végétarien' => 1, 'Petit-déjeuner' => 1]);
        $this->inscrire('Yvon', ['Carte de boissons' => 1]);

        // Deux langues de la même couleur : un seul bracelet ; une langue secrète : aucun
        $langues = GroupeLangueFactory::createOne(['label' => 'Langues du Gué', 'couleur' => 'bleu']);
        foreach ([false, false, true] as $secret) {
            $this->em->persist(
                (new PersonnageLangues())
                    ->setPersonnage($zoe->getPersonnage())
                    ->setLangue(LangueFactory::createOne(['diffusion' => 2, 'secret' => $secret, 'groupeLangue' => $langues]))
                    ->setSource('ADMIN'),
            );
        }

        $famille = CompetenceFamilyType::HERBALISM->getId();
        $this->em->getConnection()->insert('competence_family', ['id' => $famille, 'label' => CompetenceFamilyType::HERBALISM->value, 'discr' => 'extended']);
        $personnage = $zoe->getPersonnage();
        static::assertNotNull($personnage);
        $herboristerie = CompetenceFactory::createOne([
            'competenceFamily' => $this->em->find(CompetenceFamily::class, $famille),
            'level' => LevelFactory::createOne(['index' => 1]),
        ]);
        $herboristerie->addPersonnage($personnage);
        $personnage->addCompetence($herboristerie);
        $this->em->flush();
        $this->em->clear();
    }

    /** @param array<string, int> $prises quantité par restauration */
    private function inscrire(string $nom, array $prises, GroupeGn|false|null $session = false): Participant
    {
        $session = false === $session ? $this->session : $session;
        $user = UserFactory::createOne(['etatCivil' => EtatCivilFactory::createOne(['nom' => $nom, 'date_naissance' => new DateTime('1990-05-17')])]);
        $participant = ParticipantFactory::createOne([
            'gn' => $session?->getGn() ?? $this->gn,
            'groupeGn' => $session,
            'user' => $user,
            'personnage' => PersonnageFactory::createOne(['nom' => 'Perso de ' . $nom, 'user' => $user]),
        ]);
        foreach ($prises as $label => $quantite) {
            $this->restaurations[$label] ??= (new Restauration())
                ->setLabel($label)
                ->setBonEnveloppe('Petit-déjeuner' !== $label)
                ->setDescription('');
            $this->em->persist($this->restaurations[$label]);
            foreach (range(1, $quantite) as $_) {
                $this->em->persist(
                    (new ParticipantHasRestauration())
                        ->setDate(new DateTime())
                        ->setParticipant($participant)
                        ->setRestauration($this->restaurations[$label]),
                );
            }
        }
        $this->em->flush();

        return $participant;
    }

    private function connecter(string $role): void
    {
        $this->em->clear();
        $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
    }

    private function connecterJoueur(Participant $participant): void
    {
        $id = $participant->getUser()?->getId();
        $this->em->clear();
        $this->client->loginUser($this->em->find(User::class, $id) ?? static::fail('Participant sans utilisateur'));
    }

    private function url(string $page): string
    {
        return '/groupe/' . (string) $this->groupe->getId() . '/' . $page;
    }

    /** @return array<string, string> quantités du premier bloc portant ce titre */
    private function bloc(Crawler $page, string $titre): array
    {
        $colonne = $page
            ->filter('.col')
            ->reduce(static fn (Crawler $c): bool => str_contains($c->filter('.section-title')->text(), $titre))
            ->first();

        return $this->lire($colonne->filter('tr'), 'td:first-child', 'td:last-child');
    }

    /** @return array<string, string> */
    private function lire(Crawler $lignes, string $cle, string $valeur): array
    {
        $lus = [];
        foreach ($lignes as $noeud) {
            $ligne = new Crawler($noeud);
            $lus[$ligne->filter($cle)->text()] = $ligne->filter($valeur)->text();
        }

        return $lus;
    }
}
