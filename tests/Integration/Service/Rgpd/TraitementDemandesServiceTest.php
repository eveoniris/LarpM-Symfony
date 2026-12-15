<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use App\Repository\DemandeDonneesRepository;
use App\Service\Rgpd\AnonymisationService;
use App\Service\Rgpd\DemandeDonneesMailer;
use App\Service\Rgpd\ResultatTraitement;
use App\Service\Rgpd\TraitementDemandesService;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;

/**
 * Exécution des demandes confirmées, avec voyage dans le temps via $now.
 */
#[Group('integration')]
// @mago-expect lint:too-many-methods
final class TraitementDemandesServiceTest extends KernelTestCase
{
    private Connection $db;
    private EntityManagerInterface $em;
    private TraitementDemandesService $service;
    private DateTimeImmutable $t0;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->db = $container->get(Connection::class);
        $this->em = $container->get(EntityManagerInterface::class);
        $this->t0 = new DateTimeImmutable('2026-12-15 10:00:00');
        $this->service = new TraitementDemandesService(
            $this->em,
            $container->get(DemandeDonneesRepository::class),
            new AnonymisationService($this->db),
            $container->get(DemandeDonneesMailer::class),
            new NullLogger(),
        );
    }

    public function testRetractationDe24hRespectee(): void
    {
        $user = $this->creerUser();
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_PARTIEL, [DonneesBloc::IDENTITE]);

        $resultats = $this->service->traiter($this->t0->modify('+23 hours'), true);

        static::assertSame(ResultatTraitement::ATTEND_RETRACTATION, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->statut($demande));
        static::assertNotNull($this->etatCivil($user)['nom']);
        static::assertCount(0, self::getMailerMessages());

        $resultats = $this->service->traiter($this->t0->modify('+25 hours'), true);

        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->statut($demande));
        static::assertNull($this->etatCivil($user)['nom']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function exportsLiberes(): iterable
    {
        yield 'téléchargé' => ['telecharge'];
        yield 'expiré' => ['expire'];
        yield 'révoqué' => ['revoque'];
    }

    public function testExportAvantAttendLeTelechargement(): void
    {
        $user = $this->creerUser();
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_PARTIEL, [DonneesBloc::IDENTITE], exportAvant: true);
        $export = $this->export($demande);
        $plusTard = $this->t0->modify('+3 days');

        $resultats = $this->service->traiter($plusTard, true);

        static::assertSame(ResultatTraitement::ATTEND_EXPORT, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->statut($demande));
        static::assertNotNull($this->etatCivil($user)['nom']);
        static::assertCount(0, self::getMailerMessages());
        static::assertSame(0, $export->getTelechargements());
    }

    #[DataProvider('exportsLiberes')]
    public function testExportAvantPuisEffacement(string $cas): void
    {
        $user = $this->creerUser();
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_PARTIEL, [DonneesBloc::IDENTITE], exportAvant: true);
        $export = $this->export($demande);
        $maintenant = $this->t0->modify('+3 days');

        match ($cas) {
            'telecharge' => $export->marquerTelecharge($maintenant),
            'revoque' => $export->invalider($maintenant),
            default => $maintenant = $this->t0->modify('+8 days'),
        };
        $this->em->flush();

        $resultats = $this->service->traiter($maintenant, true);

        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[0]->action);
        static::assertNull($this->etatCivil($user)['nom']);
    }

    public function testParticipationAVenirSuspendPuisRelancePuisReprend(): void
    {
        $user = $this->creerUser();
        $futur = GnFactory::createOne(['date_fin' => new DateTime('2027-03-01')]);
        ParticipantFactory::createOne(['user' => $user, 'gn' => $futur]);
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_TOTAL, []);
        $jour1 = $this->t0->modify('+25 hours');

        $resultats = $this->service->traiter($jour1, true);

        static::assertSame(ResultatTraitement::SUSPENDUE_PARTICIPATION, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::SUSPENDUE, $this->statut($demande));
        static::assertEquals($jour1->modify('+7 days'), $this->demandeFraiche($demande)->getRelanceLe());
        static::assertNotNull($this->etatCivil($user)['nom']);
        static::assertStringNotContainsString('supprime-', (string) $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));

        $mails = self::getMailerMessages();
        static::assertCount(2, $mails);
        static::assertSame($user->getEmail(), $mails[0]->getTo()[0]->getAddress());
        static::assertSame('gestion@eveoniris.com', $mails[1]->getTo()[0]->getAddress());
        $alerte = $mails[1]->getTextBody() . $mails[1]->getSubject();
        static::assertStringContainsString($demande->getReference(), $alerte);
        static::assertStringNotContainsString($user->getEmail(), $alerte);
        static::assertStringNotContainsString('Dupont', $alerte);

        // Pas de nouveau mail avant la date de relance.
        $resultats = $this->service->traiter($jour1->modify('+3 days'), true);
        static::assertSame(ResultatTraitement::ATTEND_RELANCE, $resultats[0]->action);
        static::assertCount(2, self::getMailerMessages());

        // À la relance : mêmes mails, nouvelle échéance à +7 jours, toujours rien de modifié.
        $relance = $jour1->modify('+7 days');
        $resultats = $this->service->traiter($relance, true);
        static::assertSame(ResultatTraitement::SUSPENDUE_PARTICIPATION, $resultats[0]->action);
        static::assertCount(4, self::getMailerMessages());
        static::assertEquals($relance->modify('+7 days'), $this->demandeFraiche($demande)->getRelanceLe());
        static::assertNotNull($this->etatCivil($user)['nom']);

        // Le GN est passé : la demande reprend et s'exécute.
        $resultats = $this->service->traiter(new DateTimeImmutable('2027-03-05 10:00:00'), true);
        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->statut($demande));
        static::assertNull($this->etatCivil($user)['nom']);
    }

    public function testHeritierExecutionPartielleSuspensionPuisRepli(): void
    {
        $user = $this->creerUser();
        $heritier = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Original']);
        $gnPasse = GnFactory::createOne(['date_fin' => new DateTime('2026-01-01')]);
        $participant = ParticipantFactory::createOne(['user' => $heritier, 'gn' => $gnPasse]);
        $this->db->executeStatement('UPDATE participant SET personnage_releve_id = ? WHERE id = ?', [$personnage->getId(), $participant->getId()]);
        $this->db->executeStatement("UPDATE personnage SET materiel = 'matos', photo = 'p.jpg' WHERE id = ?", [$personnage->getId()]);
        $this->db->insert('personnage_background', [
            'text' => 'histoire',
            'visibility' => 'PUBLIC',
            'creation_date' => '2026-01-01 00:00:00',
            'update_date' => '2026-01-01 00:00:00',
            'personnage_id' => $personnage->getId(),
            'user_id' => $user->getId(),
            'gn_id' => $gnPasse->getId(),
            'discr' => $this->em->getClassMetadata(\App\Entity\PersonnageBackground::class)->discriminatorValue,
        ]);
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_TOTAL, [], defaut: PersonnageChoix::ANONYMISER);
        $jour1 = $this->t0->modify('+25 hours');
        $ancienEmail = $user->getEmail();

        $resultats = $this->service->traiter($jour1, true);

        static::assertSame(ResultatTraitement::SUSPENDUE_HERITIER, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::SUSPENDUE, $this->statut($demande));
        static::assertNull($this->etatCivil($user)['nom'], 'le reste est traité');
        static::assertSame('Original', $this->personnage($personnage->getId())['nom']);
        static::assertSame($ancienEmail, $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]), 'la clôture du compte est différée');
        $mails = self::getMailerMessages();
        static::assertCount(1, $mails);
        static::assertSame($ancienEmail, $mails[0]->getTo()[0]->getAddress());
        static::assertStringContainsString($demande->getReference(), (string) $mails[0]->getTextBody());

        // Avant 7 jours : rien ne bouge, aucun mail.
        $resultats = $this->service->traiter($jour1->modify('+3 days'), true);
        static::assertSame(ResultatTraitement::ATTEND_HERITIER, $resultats[0]->action);
        static::assertCount(1, self::getMailerMessages());

        // Après 7 jours : repli, personnage détaché, nom conservé, textes retirés, compte clôturé.
        $resultats = $this->service->traiter($jour1->modify('+7 days'), true);

        static::assertSame(ResultatTraitement::REPLI_HERITIER, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->statut($demande));
        $p = $this->personnage($personnage->getId());
        static::assertNull($p['user_id']);
        static::assertSame('Original', $p['nom']);
        static::assertNull($p['materiel']);
        static::assertSame('', $p['photo']);
        static::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM personnage_background WHERE personnage_id = ?', [$personnage->getId()]));
        static::assertSame('supprime-' . $user->getId() . '@invalid', $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));
        $final = self::getMailerMessages()[1];
        static::assertSame($ancienEmail, $final->getTo()[0]->getAddress());
        static::assertStringContainsString('nom conservé', (string) $final->getTextBody());
        $rapport = $this->demandeFraiche($demande)->getRapport();
        static::assertNotNull($rapport);
        static::assertSame([], array_filter($rapport, static fn (array $l): bool => AnonymisationService::EN_ATTENTE === $l['statut'] && str_starts_with($l['bloc'], 'personnages #')));
    }

    public function testHeritierDebloqueAvantLeRepliEstAnonymise(): void
    {
        $user = $this->creerUser();
        $heritier = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Original']);
        $gnPasse = GnFactory::createOne(['date_fin' => new DateTime('2026-01-01')]);
        $participant = ParticipantFactory::createOne(['user' => $heritier, 'gn' => $gnPasse]);
        $this->db->executeStatement('UPDATE participant SET personnage_substitution_id = ? WHERE id = ?', [$personnage->getId(), $participant->getId()]);
        $this->demande($user, DemandeDonneesType::EFFACEMENT_TOTAL, [], defaut: PersonnageChoix::ANONYMISER);
        $jour1 = $this->t0->modify('+25 hours');
        $this->service->traiter($jour1, true);

        $this->db->executeStatement('UPDATE participant SET personnage_substitution_id = NULL WHERE id = ?', [$participant->getId()]);
        $resultats = $this->service->traiter($jour1->modify('+1 day'), true);

        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[0]->action);
        $p = $this->personnage($personnage->getId());
        static::assertSame('Personnage #' . $personnage->getId(), $p['nom']);
        static::assertNull($p['user_id']);
        static::assertSame('supprime-' . $user->getId() . '@invalid', $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));
    }

    public function testFinNormaleEnregistreLeRapportEtEnvoieLeMailFinalALAncienneAdresse(): void
    {
        $user = $this->creerUser();
        $ancienEmail = $user->getEmail();
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_TOTAL, []);

        $resultats = $this->service->traiter($this->t0->modify('+25 hours'), true);

        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[0]->action);
        $frais = $this->demandeFraiche($demande);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $frais->getStatut());
        static::assertNotNull($frais->getExecuteeLe());
        static::assertNotEmpty($frais->getRapport());
        static::assertSame('supprime-' . $user->getId() . '@invalid', $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));

        $mails = self::getMailerMessages();
        static::assertCount(1, $mails);
        static::assertInstanceOf(Email::class, $mails[0]);
        static::assertSame($ancienEmail, $mails[0]->getTo()[0]->getAddress());
        static::assertSame('gestion@eveoniris.com', $mails[0]->getReplyTo()[0]->getAddress());
        static::assertStringNotContainsString($demande->getReference(), $mails[0]->getSubject());
        $texte = (string) $mails[0]->getTextBody();
        static::assertStringContainsString($demande->getReference(), $texte);
        static::assertStringContainsString('Identité', $texte);
        static::assertStringContainsString('Anonymisé', $texte);
        static::assertStringContainsString('10 ans', $texte);
        static::assertStringContainsString('gestion@eveoniris.com', $texte);
    }

    public function testDemandeTermineeNEstJamaisRetraitee(): void
    {
        $user = $this->creerUser();
        $this->demande($user, DemandeDonneesType::EFFACEMENT_TOTAL, []);
        $this->service->traiter($this->t0->modify('+25 hours'), true);
        static::assertCount(1, self::getMailerMessages());

        $resultats = $this->service->traiter($this->t0->modify('+3 days'), true);

        static::assertSame([], $resultats);
        static::assertCount(1, self::getMailerMessages());
    }

    public function testDesactivationNAttendNiRetractationNiGnAVenir(): void
    {
        $user = $this->creerUser();
        $futur = GnFactory::createOne(['date_fin' => new DateTime('2027-03-01')]);
        ParticipantFactory::createOne(['user' => $user, 'gn' => $futur]);
        $demande = $this->demande($user, DemandeDonneesType::DESACTIVATION, []);

        $resultats = $this->service->traiter($this->t0->modify('+1 minute'), true);

        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->statut($demande));
        static::assertSame(0, (int) $this->db->fetchOne('SELECT isEnabled FROM user WHERE id = ?', [$user->getId()]));
        static::assertNotNull($this->etatCivil($user)['nom'], 'aucune donnée effacée');
        static::assertSame($user->getEmail(), $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));
        $mails = self::getMailerMessages();
        static::assertCount(1, $mails);
        static::assertSame($user->getEmail(), $mails[0]->getTo()[0]->getAddress());
        static::assertStringContainsString('Désactivé', (string) $mails[0]->getTextBody());
    }

    public function testScenaristesNotifiesSansDoublonNiDonneesPersonnelles(): void
    {
        $user = $this->creerUser();
        $s1 = UserFactory::createOne();
        $s2 = UserFactory::createOne();
        $groupe = GroupeFactory::createOne(['nom' => 'Les Loups']);
        $gnPasse = GnFactory::createOne(['date_fin' => new DateTime('2026-01-01')]);
        $groupeGn = GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $gnPasse]);
        $p1 = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Conan Test']);
        $p2 = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Valeria Test']);
        $conserve = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Gardé']);
        ParticipantFactory::createOne(['user' => $user, 'gn' => $gnPasse, 'groupeGn' => $groupeGn, 'personnage' => $p1]);
        $this->db->executeStatement('UPDATE personnage SET scenariste_id = ? WHERE id IN (?, ?)', [$s1->getId(), $p1->getId(), $p2->getId()]);
        $this->db->executeStatement('UPDATE personnage SET scenariste_id = ? WHERE id = ?', [$s2->getId(), $conserve->getId()]);
        $this->db->executeStatement('UPDATE `groupe` SET scenariste_id = ? WHERE id = ?', [$s2->getId(), $groupe->getId()]);
        $demande = $this->demande(
            $user,
            DemandeDonneesType::EFFACEMENT_PARTIEL,
            [DonneesBloc::PERSONNAGES],
            choix: [$conserve->getId() => PersonnageChoix::CONSERVER],
            defaut: PersonnageChoix::DELIER,
        );

        $this->service->traiter($this->t0->modify('+25 hours'), true);

        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->statut($demande));
        $notifs = $this->db->fetchAllAssociative('SELECT user_id, text FROM notification WHERE text LIKE ? ORDER BY user_id', ['%' . $demande->getReference() . '%']);
        static::assertCount(2, $notifs);
        $parUser = array_column($notifs, 'text', 'user_id');
        static::assertStringContainsString('Conan Test', $parUser[$s1->getId()]);
        static::assertStringContainsString('Valeria Test', $parUser[$s1->getId()]);
        static::assertStringContainsString('Les Loups', $parUser[$s1->getId()]);
        static::assertStringNotContainsString('Gardé', $parUser[$s1->getId()]);
        static::assertStringContainsString('Conan Test', $parUser[$s2->getId()], 'le scénariste du groupe est concerné');
        static::assertStringNotContainsString('Valeria Test', $parUser[$s2->getId()]);
        static::assertStringContainsString('drives', $parUser[$s1->getId()]);

        $mails = self::getMailerMessages();
        $destinataires = array_map(static fn ($m): string => $m->getTo()[0]->getAddress(), $mails);
        sort($destinataires);
        $attendus = [$s1->getEmail(), $s2->getEmail(), $user->getEmail()];
        sort($attendus);
        static::assertSame($attendus, $destinataires);
        foreach ($mails as $mail) {
            if ($mail->getTo()[0]->getAddress() === $user->getEmail()) {
                continue;
            }
            $contenu = $mail->getSubject() . $mail->getTextBody() . $mail->getHtmlBody();
            static::assertStringNotContainsString($user->getEmail(), $contenu);
            static::assertStringNotContainsString('Dupont', $contenu);
            static::assertStringNotContainsString('Jean', $contenu);
        }
    }

    public function testSimulationNEcritRienEtNEnvoieRien(): void
    {
        $user = $this->creerUser();
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_TOTAL, []);
        $apresRetractation = $this->t0->modify('+25 hours');

        $resultats = $this->service->traiter($apresRetractation, false);

        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[0]->action);
        static::assertStringContainsString('exécuterait', $resultats[0]->libelle);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->statut($demande));
        static::assertNotNull($this->etatCivil($user)['nom']);
        static::assertStringNotContainsString('supprime-', (string) $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));
        static::assertNull($this->demandeFraiche($demande)->getRapport());
        static::assertCount(0, self::getMailerMessages());
    }

    public function testSimulationSuspensionParticipationNeChangeRien(): void
    {
        $user = $this->creerUser();
        $futur = GnFactory::createOne(['date_fin' => new DateTime('2027-03-01')]);
        ParticipantFactory::createOne(['user' => $user, 'gn' => $futur]);
        $demande = $this->demande($user, DemandeDonneesType::EFFACEMENT_TOTAL, []);

        $resultats = $this->service->traiter($this->t0->modify('+25 hours'), false);

        static::assertSame(ResultatTraitement::SUSPENDUE_PARTICIPATION, $resultats[0]->action);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->statut($demande));
        static::assertNull($this->demandeFraiche($demande)->getRelanceLe());
        static::assertCount(0, self::getMailerMessages());
    }

    public function testUneDemandeEnErreurNEmpecchePasLesSuivantes(): void
    {
        $casse = $this->creerUser();
        $bon = $this->creerUser();
        $demandeCassee = $this->demande($casse, DemandeDonneesType::EFFACEMENT_PARTIEL, [DonneesBloc::IDENTITE]);
        $demandeBonne = $this->demande($bon, DemandeDonneesType::EFFACEMENT_PARTIEL, [DonneesBloc::IDENTITE]);
        $idCasse = $casse->getId();
        $anonymisation = new class($this->db, $idCasse) extends AnonymisationService {
            public function __construct(
                Connection $connection,
                private readonly int $idCasse,
            ) {
                parent::__construct($connection);
            }

            // @mago-expect lint:excessive-parameter-list
            public function executer(
                int $userId,
                array $blocs,
                array $choixPersonnages = [],
                PersonnageChoix $choixParDefaut = PersonnageChoix::CONSERVER,
                bool $simulation = false,
                ?DateTimeImmutable $now = null,
            ): array {
                if ($userId === $this->idCasse) {
                    throw new \RuntimeException('Panne simulée');
                }

                return parent::executer($userId, $blocs, $choixPersonnages, $choixParDefaut, $simulation, $now);
            }
        };
        $service = new TraitementDemandesService(
            $this->em,
            static::getContainer()->get(DemandeDonneesRepository::class),
            $anonymisation,
            static::getContainer()->get(DemandeDonneesMailer::class),
            new NullLogger(),
        );

        $resultats = $service->traiter($this->t0->modify('+25 hours'), true);

        static::assertCount(2, $resultats);
        static::assertSame(ResultatTraitement::ERREUR, $resultats[0]->action);
        static::assertStringContainsString('Panne simulée', (string) $resultats[0]->erreur);
        static::assertSame(DemandeDonneesStatut::CONFIRMEE, $this->statut($demandeCassee));
        static::assertNotNull($this->etatCivil($casse)['nom']);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $this->statut($demandeBonne));
        static::assertSame(ResultatTraitement::EXECUTEE, $resultats[1]->action);
    }

    public function testFindATraiter(): void
    {
        $repo = static::getContainer()->get(DemandeDonneesRepository::class);
        $a = $this->demande($this->creerUser(), DemandeDonneesType::EFFACEMENT_PARTIEL, [DonneesBloc::IDENTITE]);
        $b = $this->demande($this->creerUser(), DemandeDonneesType::DESACTIVATION, []);
        $export = $this->demande($this->creerUser(), DemandeDonneesType::EXPORT, []);
        $suspendue = $this->demande($this->creerUser(), DemandeDonneesType::EFFACEMENT_TOTAL, []);
        $suspendue->suspendre($this->t0);
        $executee = $this->demande($this->creerUser(), DemandeDonneesType::EFFACEMENT_TOTAL, []);
        $executee->marquerExecutee(false, null, $this->t0);
        $enAttente = new DemandeDonnees(DemandeDonneesType::EFFACEMENT_TOTAL, str_repeat('c', 64), $this->creerUser(), $this->t0);
        $this->em->persist($enAttente);
        $this->em->flush();

        $ids = array_map(static fn (DemandeDonnees $d): ?int => $d->getId(), $repo->findATraiter($this->t0->modify('+1 day')));

        static::assertContains($a->getId(), $ids);
        static::assertContains($b->getId(), $ids);
        static::assertContains($suspendue->getId(), $ids);
        static::assertNotContains($export->getId(), $ids);
        static::assertNotContains($executee->getId(), $ids);
        static::assertNotContains($enAttente->getId(), $ids);
        static::assertSame([], $repo->findATraiter($this->t0->modify('-1 day')), 'rien de confirmé avant la date de référence');
    }

    /**
     * @param list<DonneesBloc>           $blocs
     * @param array<int, PersonnageChoix> $choix
     */
    // @mago-expect lint:excessive-parameter-list
    private function demande(User $user, DemandeDonneesType $type, array $blocs, bool $exportAvant = false, array $choix = [], PersonnageChoix $defaut = PersonnageChoix::CONSERVER): DemandeDonnees
    {
        $demande = new DemandeDonnees($type, str_repeat('a', 64), $user, $this->t0->modify('-1 hour'));
        $demande->setPerimetre([
            'blocs' => array_map(static fn (DonneesBloc $b): string => $b->value, $blocs),
            'personnages' => array_map(static fn (PersonnageChoix $c): string => $c->value, $choix),
            'personnage_par_defaut' => $defaut->value,
            'export_avant' => $exportAvant,
            'export_jours' => 7,
        ]);
        $this->em->persist($demande);
        $this->em->flush();
        $demande->confirmer($this->t0);
        $this->em->flush();

        return $demande;
    }

    private function export(DemandeDonnees $demande): ExportDonnees
    {
        $export = new ExportDonnees($demande, hash('sha256', 'jeton' . $demande->getId()), 'x.zip', 7, $this->t0);
        $this->em->persist($export);
        $this->em->flush();

        return $export;
    }

    private function statut(DemandeDonnees $demande): DemandeDonneesStatut
    {
        return $this->demandeFraiche($demande)->getStatut();
    }

    private function demandeFraiche(DemandeDonnees $demande): DemandeDonnees
    {
        $this->em->refresh($demande);

        return $demande;
    }

    private function creerUser(): User
    {
        $user = UserFactory::createOne([
            'etatCivil' => EtatCivilFactory::new(['nom' => 'Dupont', 'prenom' => 'Jean']),
        ]);
        $this->db->executeStatement("UPDATE etat_civil SET telephone = '0102030405', probleme_medicaux = 'asthme' WHERE id = ?", [$user->getEtatCivil()->getId()]);

        return $user;
    }

    /** @return array<string, mixed> */
    private function etatCivil(User $user): array
    {
        return $this->db->fetchAssociative('SELECT e.* FROM etat_civil e JOIN user u ON u.etat_civil_id = e.id WHERE u.id = ?', [$user->getId()]);
    }

    /** @return array<string, mixed> */
    private function personnage(int $id): array
    {
        return $this->db->fetchAssociative('SELECT * FROM personnage WHERE id = ?', [$id]);
    }
}
