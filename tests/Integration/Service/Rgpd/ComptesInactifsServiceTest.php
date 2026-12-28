<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Rgpd;

use App\Tests\Support\NonNull;
use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Service\Rgpd\AnonymisationService;
use App\Service\Rgpd\CompteInactif;
use App\Service\Rgpd\ComptesInactifsService;
use App\Service\Rgpd\DemandeDonneesMailer;
use App\Service\Rgpd\DemandeDonneesService;
use App\Service\Rgpd\ManifestationService;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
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
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Purge des comptes inactifs : seuils, délai après alerte, exclusions, simulation, lot, registre.
 * La date de référence est passée en paramètre ($now) pour voyager dans le temps.
 */
#[Group('integration')]
// @mago-expect lint:too-many-methods
final class ComptesInactifsServiceTest extends KernelTestCase
{
    use NonNull;

    private const string SUJET = 'anonymisé pour inactivité';

    private Connection $db;
    private EntityManagerInterface $em;
    private ComptesInactifsService $service;
    private DateTimeImmutable $t0;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->db = $container->get(Connection::class);
        $this->em = $container->get(EntityManagerInterface::class);
        $this->service = $container->get(ComptesInactifsService::class);
        $this->t0 = new DateTimeImmutable('2027-06-01 10:00:00');
    }

    /** @return iterable<string, array{bool, string, ?string}> */
    public static function seuils(): iterable
    {
        yield 'vide, 11 mois moins un jour' => [false, '-11 months +1 day', null];
        yield 'vide, 11 mois et un jour' => [false, '-11 months -1 day', ComptesInactifsService::ALERTER];
        yield 'joueur, 2 ans' => [true, '-2 years', null];
        yield 'joueur, 4 ans 11 mois moins un jour' => [true, '-4 years -11 months +1 day', null];
        yield 'joueur, 4 ans 11 mois et un jour' => [true, '-4 years -11 months -1 day', ComptesInactifsService::ALERTER];
    }

    #[DataProvider('seuils')]
    public function testSeuilsDAlerte(bool $joueur, string $derniere, ?string $attendu): void
    {
        $user = $this->compte($joueur, $derniere);

        $compte = $this->compteDans($this->service->analyser($this->t0), $user);

        static::assertSame($attendu, $compte?->decision);
        if (null !== $compte) {
            static::assertSame($joueur ? ComptesInactifsService::PROFIL_JOUEUR : ComptesInactifsService::PROFIL_VIDE, $compte->profil);
        }
    }

    public function testCompteAvecEtatCivilSansPersonnageEstVide(): void
    {
        $user = UserFactory::createOne(['etatCivil' => EtatCivilFactory::new()]);
        $this->dates($user, '-11 months -1 day');

        static::assertSame(ComptesInactifsService::PROFIL_VIDE, $this->compteDans($this->service->analyser($this->t0), $user)?->profil);
    }

    public function testPersonnagePrincipalSeulCompteCommePersonnage(): void
    {
        $user = UserFactory::createOne(['etatCivil' => EtatCivilFactory::new()]);
        $personnage = PersonnageFactory::createOne();
        $this->db->executeStatement('UPDATE personnage SET user_id = NULL WHERE id = ?', [$personnage->getId()]);
        $this->db->executeStatement('UPDATE user SET personnage_id = ? WHERE id = ?', [$personnage->getId(), $user->getId()]);
        $this->dates($user, '-2 years');

        static::assertNull($this->compteDans($this->service->analyser($this->t0), $user), 'Joueur à 2 ans : rien à faire.');
    }

    public function testCompteSansAucuneDateEstAlerteDAbord(): void
    {
        $user = $this->compte(true, null);

        $compte = $this->compteDans($this->service->analyser($this->t0), $user);

        static::assertSame(ComptesInactifsService::ALERTER, $compte?->decision);
        static::assertEquals($this->t0->modify('+30 days'), $compte->echeance);
    }

    public function testAnonymisationTrenteJoursApresLAlerte(): void
    {
        $user = $this->compte(false, '-3 years', alerte: '+0 day');

        static::assertSame(ComptesInactifsService::ATTENDRE, $this->compteDans($this->service->analyser($this->t0->modify('+29 days')), $user)?->decision);
        static::assertSame(ComptesInactifsService::ANONYMISER, $this->compteDans($this->service->analyser($this->t0->modify('+30 days')), $user)?->decision);
    }

    public function testAlerteDUnAncienProfilNeComptePas(): void
    {
        // Alerte envoyée quand le compte était vide ; il a depuis un état civil et un personnage.
        $user = $this->compte(true, '-2 years', alerte: '-1 year');

        static::assertNull($this->compteDans($this->service->analyser($this->t0), $user));
    }

    /** @return iterable<string, array{string}> */
    public static function exclusions(): iterable
    {
        yield 'rôle orga' => [ComptesInactifsService::EXCLU_ROLE];
        yield 'GN à venir' => [ComptesInactifsService::EXCLU_GN_A_VENIR];
        yield 'demande ouverte' => [ComptesInactifsService::EXCLU_DEMANDE_OUVERTE];
    }

    #[DataProvider('exclusions')]
    public function testExclusions(string $exclusion): void
    {
        $user = $this->compte(false, '-3 years', alerte: '-2 months', roles: ComptesInactifsService::EXCLU_ROLE === $exclusion ? ['ROLE_ORGA'] : []);
        if (ComptesInactifsService::EXCLU_GN_A_VENIR === $exclusion) {
            ParticipantFactory::createOne(['user' => $user, 'gn' => GnFactory::new(['date_fin' => DateTime::createFromImmutable($this->t0->modify('+2 months'))])]);
        }
        if (ComptesInactifsService::EXCLU_DEMANDE_OUVERTE === $exclusion) {
            $this->em->persist(new DemandeDonnees(DemandeDonneesType::EXPORT, str_repeat('a', 64), $user, $this->t0));
            $this->em->flush();
        }

        $bilan = $this->purger($this->service, $this->t0, true, 60);

        static::assertSame($exclusion, $this->compteDans($bilan['analyse'], $user)?->decision);
        static::assertNotContains($user->getId(), $bilan['anonymises']);
        static::assertStringStartsNotWith('supprime-', $this->ligne($user)['email']);
    }

    public function testRoleBetaTestResteDansLaPurge(): void
    {
        $user = $this->compte(false, '-11 months -1 day', roles: ['ROLE_BETA_TEST']);

        static::assertSame(ComptesInactifsService::ALERTER, $this->compteDans($this->service->analyser($this->t0), $user)?->decision);
    }

    public function testCompteDejaAnonymiseIgnore(): void
    {
        $user = $this->compte(false, '-3 years', alerte: '-2 months');
        $this->db->executeStatement("UPDATE user SET email = CONCAT('supprime-', id, '@invalid') WHERE id = ?", [$user->getId()]);

        static::assertNull($this->compteDans($this->service->analyser($this->t0), $user));
    }

    public function testCompteDesactiveEstAlerteAvecLeContact(): void
    {
        $user = $this->compte(false, '-11 months -1 day');
        $this->db->executeStatement('UPDATE user SET isEnabled = 0 WHERE id = ?', [$user->getId()]);

        $bilan = $this->purger($this->service, $this->t0, true, 60);

        static::assertSame([$user->getId()], $bilan['alertes']);
        $mail = $this->mails()[0];
        static::assertStringContainsString('désactivé', (string) $mail->getTextBody());
        static::assertStringContainsString('gestion@eveoniris.com', (string) $mail->getTextBody());
        static::assertStringContainsString('sans attendre', (string) $mail->getTextBody());
        static::assertStringNotContainsString('/mes-donnees', (string) $mail->getTextBody(), 'Connexion impossible : pas de renvoi vers la page.');
        static::assertStringNotContainsString('/mes-donnees', (string) $mail->getHtmlBody());
    }

    public function testSimulationNEcritRienNiNEnvoie(): void
    {
        $aAlerter = $this->compte(false, '-11 months -1 day');
        $aAnonymiser = $this->compte(false, '-3 years', alerte: '-2 months');

        $bilan = $this->purger($this->service, $this->t0, false, 60);

        static::assertSame([$aAnonymiser->getId()], $bilan['anonymises']);
        static::assertSame([$aAlerter->getId()], $bilan['alertes']);
        static::assertNull($this->ligne($aAlerter)['alerte_inactivite_at']);
        static::assertStringStartsNotWith('supprime-', $this->ligne($aAnonymiser)['email']);
        static::assertSame([], $this->mails());
        static::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM demande_donnees WHERE type = 'inactivite'"));
    }

    public function testAlerteEnvoyeeUneSeuleFois(): void
    {
        $user = $this->compte(false, '-11 months -1 day');

        $bilan = $this->purger($this->service, $this->t0, true, 60);

        static::assertSame([$user->getId()], $bilan['alertes']);
        static::assertSame($this->t0->format('Y-m-d H:i:s'), $this->ligne($user)['alerte_inactivite_at']);
        $mails = $this->mails();
        static::assertCount(1, $mails);
        static::assertSame($user->getEmail(), $mails[0]->getTo()[0]->getAddress());
        static::assertStringContainsString('/login', (string) $mails[0]->getTextBody());
        static::assertStringContainsString('/mes-donnees', (string) $mails[0]->getTextBody());
        static::assertStringContainsString('/mes-donnees', (string) $mails[0]->getHtmlBody());
        static::assertStringContainsString($this->t0->modify('+30 days')->format('d/m/Y'), (string) $mails[0]->getTextBody());

        $deuxieme = $this->purger($this->service, $this->t0->modify('+1 day'), true, 60);

        static::assertSame([], $deuxieme['alertes']);
        static::assertSame(ComptesInactifsService::ATTENDRE, $this->compteDans($deuxieme['analyse'], $user)?->decision);
        static::assertCount(1, $this->mails());
    }

    public function testAnonymisationCompleteAvecRegistreEtHeritier(): void
    {
        $user = $this->compte(true, '-6 years', alerte: '-2 months');
        $email = $user->getEmail();
        $personnage = $this->db->fetchOne('SELECT id FROM personnage WHERE user_id = ?', [$user->getId()]);
        $nom = $this->db->fetchOne('SELECT nom FROM personnage WHERE id = ?', [$personnage]);
        $heritier = ParticipantFactory::createOne(['user' => UserFactory::new(), 'gn' => GnFactory::new(['date_fin' => DateTime::createFromImmutable($this->t0->modify('-1 year'))])]);
        $this->db->executeStatement('UPDATE participant SET personnage_releve_id = ? WHERE id = ?', [$personnage, $heritier->getId()]);

        $bilan = $this->purger($this->service, $this->t0, true, 60);

        static::assertSame([$user->getId()], $bilan['anonymises']);
        static::assertSame([], $bilan['erreurs']);
        static::assertSame(sprintf('supprime-%d@invalid', $user->getId()), $this->ligne($user)['email']);
        static::assertSame(0, (int) $this->ligne($user)['isEnabled']);
        static::assertNull($this->db->fetchOne('SELECT nom FROM etat_civil WHERE id = (SELECT etat_civil_id FROM user WHERE id = ?)', [$user->getId()]));
        $perso = $this->db->fetchAssociative('SELECT nom, user_id FROM personnage WHERE id = ?', [$personnage]);
        static::assertNull(self::nonNull($perso)['user_id'], 'Personnage délié du compte.');
        static::assertSame($nom, self::nonNull($perso)['nom'], 'Nom conservé, même avec un héritier.');
        static::assertSame([], $this->mails(), 'Aucun mail à l\'anonymisation.');

        $this->em->clear();
        $demande = $this->em->getRepository(DemandeDonnees::class)->findOneBy(['user' => $user->getId(), 'type' => DemandeDonneesType::INACTIVITE]);
        static::assertInstanceOf(DemandeDonnees::class, $demande);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $demande->getStatut());
        static::assertSame(static::getContainer()->get(DemandeDonneesService::class)->pseudonymiser($email), $demande->getIdentifiantPseudonyme());
        static::assertSame('delier', $demande->getPerimetre()['personnage_par_defaut']);
        static::assertSame(ComptesInactifsService::PROFIL_JOUEUR, $demande->getPerimetre()['profil']);
        static::assertNotEmpty($demande->getRapport());
        static::assertEquals($this->t0, $demande->getExecuteeLe());

        $deuxieme = $this->purger($this->service, $this->t0->modify('+1 day'), true, 60);
        static::assertNull($this->compteDans($deuxieme['analyse'], $user), 'Idempotent : un compte anonymisé sort de la purge.');
        static::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM demande_donnees WHERE type = 'inactivite' AND user_id = ?", [$user->getId()]));
    }

    public function testManifestationApresLAnalyseAnnuleLAnonymisation(): void
    {
        $user = $this->compte(false, '-3 years', alerte: '-2 months');
        $compte = $this->compteDans($this->service->analyser($this->t0), $user);
        static::assertSame(ComptesInactifsService::ANONYMISER, $compte?->decision);

        static::getContainer()
            ->get(ManifestationService::class)
            ->enregistrer((int) $user->getId(), $this->t0, true);

        try {
            $this->service->anonymiser($compte, $this->t0);
            static::fail('Anonymisation attendue refusée.');
        } catch (RuntimeException) {
        }

        static::assertStringStartsNotWith('supprime-', $this->ligne($user)['email']);
        static::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM demande_donnees WHERE type = 'inactivite' AND user_id = ?", [$user->getId()]));
    }

    public function testLotBorneAnonymisationsEtAlertes(): void
    {
        $aAnonymiser = $this->compte(false, '-3 years', alerte: '-2 months');
        $premier = $this->compte(false, '-2 years');
        $second = $this->compte(false, '-18 months');

        $bilan = $this->purger($this->service, $this->t0, true, 2);

        static::assertSame([$aAnonymiser->getId()], $bilan['anonymises']);
        static::assertSame([$premier->getId()], $bilan['alertes'], 'Les plus anciens d\'abord, dans la limite du lot.');
        static::assertNull($this->ligne($second)['alerte_inactivite_at']);
        static::assertCount(1, $this->mails());
    }

    public function testReconnexionApresAlerteAnnuleLaPurge(): void
    {
        $user = $this->compte(false, '-11 months -1 day');
        $this->purger($this->service, $this->t0, true, 60);
        static::assertNotNull($this->ligne($user)['alerte_inactivite_at']);

        static::getContainer()
            ->get(ManifestationService::class)
            ->enregistrer((int) $user->getId(), $this->t0->modify('+10 days'), true);

        static::assertNull($this->ligne($user)['alerte_inactivite_at']);
        static::assertNull($this->compteDans($this->service->analyser($this->t0->modify('+31 days')), $user));
    }

    public function testMailEnEchecNePosePasLAlerte(): void
    {
        $user = $this->compte(false, '-11 months -1 day');
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new RuntimeException('SMTP indisponible'));
        $container = static::getContainer();
        $service = new ComptesInactifsService(
            $this->em,
            new AnonymisationService($this->db),
            $container->get(DemandeDonneesService::class),
            new DemandeDonneesMailer($container->get(Environment::class), $mailer, $container->get(UrlGeneratorInterface::class)),
            new NullLogger(),
        );

        $bilan = $this->purger($service, $this->t0, true, 60);

        static::assertSame([], $bilan['alertes']);
        static::assertSame(['RuntimeException'], array_values($bilan['erreurs']));
        static::assertNull($this->ligne($user)['alerte_inactivite_at']);
        static::assertSame(ComptesInactifsService::ALERTER, $this->compteDans($service->analyser($this->t0->modify('+60 days')), $user)?->decision, 'Jamais d\'anonymisation sans alerte réussie.');
    }

    public function testCompteSansAdresseValideNEstNiAlerteNiAnonymise(): void
    {
        $user = $this->compte(false, '-3 years');
        $this->db->executeStatement("UPDATE user SET email = 'pas-une-adresse', email_contact = NULL WHERE id = ?", [$user->getId()]);

        $bilan = $this->purger($this->service, $this->t0, true, 60);

        static::assertSame(ComptesInactifsService::SANS_ADRESSE, $this->compteDans($bilan['analyse'], $user)?->decision);
        static::assertSame([], $bilan['alertes']);
        static::assertSame([], $this->mails());
    }

    public function testInitialisationPrendLaTraceLaPlusRecente(): void
    {
        $user = UserFactory::createOne();
        $vierge = UserFactory::createOne();
        $id = (int) $user->getId();
        $this->db->executeStatement("UPDATE user SET creation_date = '2019-01-01 00:00:00', derniere_manifestation_at = NULL WHERE id = ?", [$id]);
        $this->db->executeStatement('UPDATE user SET creation_date = NULL, derniere_manifestation_at = NULL WHERE id = ?', [$vierge->getId()]);
        $this->db->executeStatement("INSERT INTO login_history (identifier, date, success, method, ip_anonymized, user_id) VALUES ('x', '2022-05-01 00:00:00', 1, 'web', 0, ?)", [$id]);
        $this->db->executeStatement("INSERT INTO login_history (identifier, date, success, method, ip_anonymized, user_id) VALUES ('x', '2024-05-01 00:00:00', 1, 'switch_user', 0, ?)", [$id]);
        $this->db->executeStatement("INSERT INTO login_history (identifier, date, success, method, ip_anonymized, user_id) VALUES ('x', '2024-06-01 00:00:00', 0, 'web', 0, ?)", [$id]);
        ParticipantFactory::createOne([
            'user' => $user,
            'gn' => GnFactory::new(['date_fin' => new DateTime('2023-03-01 00:00:00'), 'date_debut' => new DateTime('2023-02-27 00:00:00')]),
            'subscription_date' => new DateTime('2022-09-01 00:00:00'),
        ]);

        static::getContainer()->get(ManifestationService::class)->initialiser($this->t0);

        static::assertSame('2023-03-01 00:00:00', $this->ligne($user)['derniere_manifestation_at'], 'Fin du GN, pas la prise de contrôle ni l\'échec.');
        static::assertNull($this->ligne($vierge)['derniere_manifestation_at']);
    }

    /**
     * Les factories créent aussi des comptes annexes (héritier, scénariste...) sans date de manifestation :
     * ils sont rendus récents pour que seuls les comptes du test soient traités.
     *
     * @return array{analyse: array<string, list<CompteInactif>>, anonymises: list<int>, alertes: list<int>, erreurs: array<int, string>}
     */
    private function purger(ComptesInactifsService $service, DateTimeImmutable $now, bool $appliquer, int $lot): array
    {
        $this->db->executeStatement('UPDATE user SET derniere_manifestation_at = ? WHERE derniere_manifestation_at IS NULL', [$now->format('Y-m-d H:i:s')]);

        return $service->purger($now, $appliquer, $lot);
    }

    /** @param list<string> $roles */
    private function compte(bool $joueur, ?string $derniere, ?string $alerte = null, array $roles = []): User
    {
        $user = UserFactory::createOne(['roles' => $roles] + ($joueur ? ['etatCivil' => EtatCivilFactory::new()] : []));
        if ($joueur) {
            PersonnageFactory::createOne(['user' => $user]);
        }
        $this->dates($user, $derniere, $alerte);

        return $user;
    }

    private function dates(User $user, ?string $derniere, ?string $alerte = null): void
    {
        $this->db->executeStatement('UPDATE user SET derniere_manifestation_at = ?, alerte_inactivite_at = ? WHERE id = ?', [
            null === $derniere ? null : $this->t0->modify($derniere)->format('Y-m-d H:i:s'),
            null === $alerte ? null : $this->t0->modify($alerte)->format('Y-m-d H:i:s'),
            $user->getId(),
        ]);
    }

    /** @param array<string, list<CompteInactif>> $analyse */
    private function compteDans(array $analyse, User $user): ?CompteInactif
    {
        foreach ($analyse as $comptes) {
            foreach ($comptes as $compte) {
                if ($compte->id === $user->getId()) {
                    return $compte;
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function ligne(User $user): array
    {
        return (array) $this->db->fetchAssociative('SELECT * FROM user WHERE id = ?', [$user->getId()]);
    }

    /** @return list<Email> */
    private function mails(): array
    {
        return array_values(array_filter(self::getMailerMessages(), static fn ($message): bool => $message instanceof Email && str_contains((string) $message->getSubject(), self::SUJET)));
    }
}
