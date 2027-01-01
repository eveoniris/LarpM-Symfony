<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Rgpd;

use App\Tests\Support\NonNull;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\PersonnageBackground;
use App\Entity\Restriction;
use App\Entity\User;
use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use App\Service\Rgpd\AnonymisationService;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Effacement des données personnelles : valeurs vérifiées en SQL direct après exécution du service.
 */
#[Group('integration')]
// @mago-expect lint:kan-defect
// @mago-expect lint:too-many-methods
class AnonymisationServiceTest extends KernelTestCase
{
    use NonNull;

    private Connection $db;
    private EntityManagerInterface $em;
    private AnonymisationService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->db = $container->get(Connection::class);
        $this->em = $container->get(EntityManagerInterface::class);
        $this->service = new AnonymisationService($this->db);
    }

    public function testIdentiteVideLEtatCivil(): void
    {
        $user = $this->creerUser();

        $rapport = $this->service->executer((int) $user->getId(), [DonneesBloc::IDENTITE]);

        $row = $this->etatCivil($user);
        foreach (['nom', 'prenom', 'telephone', 'personne_a_prevenir', 'tel_pap', 'photo', 'date_naissance'] as $col) {
            static::assertNull($row[$col], $col);
        }
        $ligne = $this->ligne($rapport, 'identite');
        static::assertSame(AnonymisationService::ANONYMISE, $ligne['statut']);
    }

    public function testSanteVideMedicalRestrictionsEtParticipant(): void
    {
        $user = $this->creerUser();
        $gn = GnFactory::createOne(['date_fin' => new DateTime('-2 days')]);
        $participant = ParticipantFactory::createOne(['user' => $user, 'gn' => $gn]);
        $this->db->executeStatement("UPDATE participant SET couchage = 'lit', special = 'allergie' WHERE id = :id", ['id' => $participant->getId()]);
        $restrictionId = $this->insere('restriction', [
            'label' => 'Sans gluten test',
            'auteur_id' => $user->getId(),
            'ordre' => 1,
            'actif' => 1,
            'discr' => $this->discr(Restriction::class),
        ]);
        $this->db->insert('user_has_restriction', ['user_id' => $user->getId(), 'restriction_id' => $restrictionId]);

        $rapport = $this->service->executer((int) $user->getId(), [DonneesBloc::SANTE]);

        static::assertNull($this->etatCivil($user)['probleme_medicaux']);
        static::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM user_has_restriction WHERE user_id = ?', [$user->getId()]));
        static::assertNull($this->db->fetchOne('SELECT restrictions_saisies_le FROM user WHERE id = ?', [$user->getId()]) ?? null);
        $p = $this->db->fetchAssociative('SELECT couchage, special FROM participant WHERE id = ?', [$participant->getId()]);
        static::assertNull(self::nonNull($p)['couchage']);
        static::assertNull(self::nonNull($p)['special']);
        static::assertSame(AnonymisationService::SUPPRIME, $this->ligne($rapport, 'sante')['statut']);
    }

    public function testCoordonneesVideContactDiscordTheme(): void
    {
        $user = $this->creerUser();

        $this->service->executer((int) $user->getId(), [DonneesBloc::COORDONNEES]);

        $row = $this->db->fetchAssociative('SELECT email_contact, discord_pseudo, discord_id, ui_theme, trombineUrl FROM user WHERE id = ?', [$user->getId()]);
        foreach ($row as $col => $value) {
            static::assertNull($value, $col);
        }
        // La préférence de notification revient à sa valeur par défaut.
        static::assertSame(1, (int) $this->db->fetchOne('SELECT notification_email FROM user WHERE id = ?', [$user->getId()]));
    }

    public function testPersonnagesSelonLeChoix(): void
    {
        $user = $this->creerUser();
        $delie = PersonnageFactory::createOne(['user' => $user]);
        $textes = PersonnageFactory::createOne(['user' => $user]);
        $anonyme = PersonnageFactory::createOne(['user' => $user]);
        $conserve = PersonnageFactory::createOne(['user' => $user]);
        $gn = GnFactory::createOne(['date_fin' => new DateTime('-2 days')]);

        foreach ([$delie, $textes, $anonyme, $conserve] as $p) {
            $this->db->executeStatement("UPDATE personnage SET materiel = 'matos', photo = 'p.jpg', trombineUrl = 't.jpg', surnom = 'Surnom' WHERE id = ?", [$p->getId()]);
        }
        foreach ([$textes, $anonyme] as $p) {
            $this->insere('personnage_background', [
                'text' => 'histoire',
                'visibility' => 'PUBLIC',
                'creation_date' => '2026-01-01 00:00:00',
                'update_date' => '2026-01-01 00:00:00',
                'personnage_id' => $p->getId(),
                'user_id' => $user->getId(),
                'gn_id' => $gn->getId(),
                'discr' => $this->discr(PersonnageBackground::class),
            ]);
        }

        $rapport = $this->service->executer(
            (int) $user->getId(),
            [DonneesBloc::PERSONNAGES],
            [
                (int) $delie->getId() => PersonnageChoix::DELIER,
                (int) $textes->getId() => PersonnageChoix::SUPPRIMER_TEXTES,
                (int) $anonyme->getId() => PersonnageChoix::ANONYMISER,
                (int) $conserve->getId() => PersonnageChoix::CONSERVER,
            ],
        );

        $d = $this->personnage((int) $delie->getId());
        static::assertNull($d['user_id']);
        static::assertSame('matos', $d['materiel']);

        $t = $this->personnage((int) $textes->getId());
        static::assertSame((string) $user->getId(), (string) $t['user_id']);
        static::assertNull($t['materiel']);
        static::assertSame('', $t['photo']);
        static::assertSame(0, $this->backgrounds((int) $textes->getId()));

        $a = $this->personnage((int) $anonyme->getId());
        static::assertNull($a['user_id']);
        static::assertSame('Personnage #' . $anonyme->getId(), $a['nom']);
        static::assertNull($a['surnom']);
        static::assertNull($a['materiel']);
        static::assertSame('', $a['photo']);
        static::assertSame(0, $this->backgrounds((int) $anonyme->getId()));

        $c = $this->personnage((int) $conserve->getId());
        static::assertSame((string) $user->getId(), (string) $c['user_id']);
        static::assertSame('matos', $c['materiel']);

        static::assertSame(AnonymisationService::CONSERVE, $this->ligne($rapport, 'personnages #' . $conserve->getId())['statut']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function colonnesHeritier(): iterable
    {
        yield 'relève' => ['personnage_releve_id'];
        yield 'substitution' => ['personnage_substitution_id'];
    }

    #[DataProvider('colonnesHeritier')]
    public function testHeritierBloqueAnonymiserMaisPasDelier(string $colonne): void
    {
        $user = $this->creerUser();
        $heritier = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Original']);
        $gn = GnFactory::createOne(['date_fin' => new DateTime('-2 days')]);
        $participant = ParticipantFactory::createOne(['user' => $heritier, 'gn' => $gn]);
        $this->db->executeStatement(sprintf('UPDATE participant SET %s = ? WHERE id = ?', $colonne), [$personnage->getId(), $participant->getId()]);

        $rapport = $this->service->executer((int) $user->getId(), [DonneesBloc::PERSONNAGES], [(int) $personnage->getId() => PersonnageChoix::ANONYMISER]);

        static::assertSame(AnonymisationService::EN_ATTENTE, $this->ligneParPrefixe($rapport, 'personnages #')['statut']);
        $p = $this->personnage((int) $personnage->getId());
        static::assertSame('Original', $p['nom']);
        static::assertSame((string) $user->getId(), (string) $p['user_id']);

        $rapport = $this->service->executer((int) $user->getId(), [DonneesBloc::PERSONNAGES], [(int) $personnage->getId() => PersonnageChoix::DELIER]);

        static::assertSame(AnonymisationService::ANONYMISE, $this->ligneParPrefixe($rapport, 'personnages #')['statut']);
        static::assertNull($this->personnage((int) $personnage->getId())['user_id']);
    }

    public function testParticipationAVenirBloqueToutLaDemande(): void
    {
        $user = $this->creerUser();
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $futur = GnFactory::createOne(['date_fin' => new DateTime('+30 days')]);
        ParticipantFactory::createOne(['user' => $user, 'gn' => $futur]);

        $rapport = $this->service->executer((int) $user->getId(), DonneesBloc::cases(), [(int) $personnage->getId() => PersonnageChoix::DELIER], PersonnageChoix::DELIER);

        static::assertCount(1, $rapport);
        static::assertSame(AnonymisationService::EN_ATTENTE, $rapport[0]['statut']);
        static::assertNotNull($this->etatCivil($user)['nom']);
        static::assertNotNull($this->personnage($personnage->getId())['user_id']);
        static::assertNotNull($this->personnage((int) $personnage->getId())['user_id']);
        static::assertStringNotContainsString(AnonymisationService::PREFIXE_EMAIL, (string) $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));
    }

    public function testGnPasseNeBloquePas(): void
    {
        $user = $this->creerUser();
        $passe = GnFactory::createOne(['date_fin' => new DateTime('-10 days')]);
        ParticipantFactory::createOne(['user' => $user, 'gn' => $passe]);

        $rapport = $this->service->executer((int) $user->getId(), DonneesBloc::cases());

        static::assertGreaterThan(1, count($rapport));
        static::assertNull($this->etatCivil($user)['nom']);
        static::assertSame('supprime-' . $user->getId() . '@invalid', $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));
    }

    public function testMessages(): void
    {
        $user = $this->creerUser();
        $autre = UserFactory::createOne();
        $recu = $this->message((int) $autre->getId(), (int) $user->getId());
        $envoye = $this->message((int) $user->getId(), (int) $autre->getId());
        $this->insere('notification', [
            'text' => 'Bonjour',
            'date' => '2026-01-01 00:00:00',
            'user_id' => $user->getId(),
            'discr' => $this->discr(Notification::class),
        ]);

        $this->service->executer((int) $user->getId(), [DonneesBloc::MESSAGES]);

        static::assertFalse($this->db->fetchOne('SELECT id FROM message WHERE id = ?', [$recu]));
        $row = $this->db->fetchAssociative('SELECT id, auteur, destinataire FROM message WHERE id = ?', [$envoye]);
        static::assertNotFalse($row);
        static::assertNull($row['auteur']);
        static::assertSame((string) $autre->getId(), (string) $row['destinataire']);
        static::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM notification WHERE user_id = ?', [$user->getId()]));
    }

    public function testCompteEtIdempotence(): void
    {
        $user = $this->creerUser();
        $this->insere('api_client', [
            'name' => 'client test',
            'client_id' => 'cid-' . $user->getId(),
            'secret_hash' => str_repeat('a', times: 64),
            'active' => 1,
            'created_at' => '2026-01-01 00:00:00',
            'user_id' => $user->getId(),
        ]);

        $rapport = $this->service->executer((int) $user->getId(), [DonneesBloc::COMPTE]);

        $row = $this->db->fetchAssociative('SELECT email, username, isEnabled, confirmationToken FROM user WHERE id = ?', [$user->getId()]);
        static::assertSame('supprime-' . $user->getId() . '@invalid', self::nonNull($row)['email']);
        static::assertSame('supprime-' . $user->getId(), self::nonNull($row)['username']);
        static::assertSame(0, (int) $row['isEnabled']);
        static::assertNull($row['confirmationToken']);
        static::assertSame(1, (int) $this->db->fetchOne('SELECT notification_email FROM user WHERE id = ?', [$user->getId()]));
        static::assertSame(0, (int) $this->db->fetchOne('SELECT active FROM api_client WHERE user_id = ?', [$user->getId()]));
        static::assertSame(AnonymisationService::ANONYMISE, $this->ligne($rapport, 'compte')['statut']);

        $rapport = $this->service->executer((int) $user->getId(), [DonneesBloc::COMPTE]);

        $ligne = $this->ligne($rapport, 'compte');
        static::assertSame(AnonymisationService::CONSERVE, $ligne['statut']);
        static::assertSame('Compte déjà clôturé', $ligne['detail']);
    }

    public function testSimulationRenvoieLeRapportSansModifierLaBase(): void
    {
        $user = $this->creerUser();
        $avant = $this->etatCivil($user)['nom'];
        static::assertNotNull($avant);

        $simule = $this->service->executer((int) $user->getId(), DonneesBloc::cases(), simulation: true);

        static::assertSame($avant, $this->etatCivil($user)['nom']);
        static::assertStringNotContainsString(AnonymisationService::PREFIXE_EMAIL, (string) $this->db->fetchOne('SELECT email FROM user WHERE id = ?', [$user->getId()]));

        $reel = $this->service->executer((int) $user->getId(), DonneesBloc::cases());

        static::assertSame($simule, $reel);
        static::assertNull($this->etatCivil($user)['nom']);
    }

    public function testBilletterie(): void
    {
        $user = $this->creerUser();
        $gn = GnFactory::createOne(['date_fin' => new DateTime('-2 days')]);
        $id = $this->insere('billet_sync', [
            'attendee_id' => 'att-' . $user->getId(),
            'order_id' => 'ORD-42',
            'email' => 'joueur@example.test',
            'nom' => 'Dupont',
            'confiance' => 'haute',
            'etat' => 'valide',
            'raw_data' => '{"a":1}',
            'synchronise_le' => '2026-01-01 00:00:00',
            'gn_id' => $gn->getId(),
            'user_id' => $user->getId(),
        ]);

        $this->service->executer((int) $user->getId(), [DonneesBloc::BILLETTERIE]);

        $row = $this->db->fetchAssociative('SELECT email, nom, raw_data, order_id FROM billet_sync WHERE id = ?', [$id]);
        static::assertNull(self::nonNull($row)['email']);
        static::assertNull(self::nonNull($row)['nom']);
        static::assertNull($row['raw_data']);
        static::assertSame('ORD-42', $row['order_id']);
    }

    private function creerUser(): User
    {
        $user = UserFactory::createOne([
            'etatCivil' => EtatCivilFactory::new(['nom' => 'Dupont', 'prenom' => 'Jean']),
        ]);
        $this->db->executeStatement("UPDATE etat_civil SET telephone = '0102030405', personne_a_prevenir = 'Marie', tel_pap = '0607080910', photo = 'id.jpg',"
        . " date_naissance = '1990-01-01 00:00:00', probleme_medicaux = 'asthme' WHERE id = ?", [self::nonNull($user->getEtatCivil())->getId()]);
        $this->db->executeStatement("UPDATE user SET email_contact = 'c@example.test', discord_pseudo = 'pseudo', discord_id = '123', ui_theme = 'dark', notification_email = 0,"
        . " trombineUrl = 'tr.jpg', confirmationToken = 'tok' WHERE id = ?", [$user->getId()]);

        return $user;
    }

    /** @return array<string, mixed> */
    private function etatCivil(User $user): array
    {
        return self::nonNull($this->db->fetchAssociative('SELECT e.* FROM etat_civil e JOIN user u ON u.etat_civil_id = e.id WHERE u.id = ?', [$user->getId()]));
    }

    /** @return array<string, mixed> */
    private function personnage(int $id): array
    {
        return self::nonNull($this->db->fetchAssociative('SELECT * FROM personnage WHERE id = ?', [$id]));
    }

    private function backgrounds(int $personnageId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM personnage_background WHERE personnage_id = ?', [$personnageId]);
    }

    private function message(int $auteur, int $destinataire): int
    {
        return $this->insere('message', [
            'title' => 'Sujet',
            'text' => 'Texte',
            'creation_date' => '2026-01-01 00:00:00',
            'update_date' => '2026-01-01 00:00:00',
            'lu' => 0,
            'archived' => 0,
            'important' => 0,
            'auteur' => $auteur,
            'destinataire' => $destinataire,
            'discr' => $this->discr(Message::class),
        ]);
    }

    /** @param array<string, mixed> $data */
    private function insere(string $table, array $data): int
    {
        $this->db->insert($table, $data);

        return (int) $this->db->lastInsertId();
    }

    private function discr(string $class): string
    {
        $meta = $this->em->getClassMetadata($class);

        return (string) ($meta->discriminatorValue ?? 'extended');
    }

    /**
     * @param list<array{bloc: string, statut: string, detail: string, raison: string}> $rapport
     *
     * @return array{bloc: string, statut: string, detail: string, raison: string}
     */
    private function ligne(array $rapport, string $bloc): array
    {
        foreach ($rapport as $ligne) {
            if ($ligne['bloc'] === $bloc) {
                return $ligne;
            }
        }
        static::fail(sprintf('Aucune ligne pour le bloc "%s" dans le rapport.', $bloc));
    }

    /**
     * @param list<array{bloc: string, statut: string, detail: string, raison: string}> $rapport
     *
     * @return array{bloc: string, statut: string, detail: string, raison: string}
     */
    private function ligneParPrefixe(array $rapport, string $prefixe): array
    {
        foreach ($rapport as $ligne) {
            if (str_starts_with($ligne['bloc'], $prefixe)) {
                return $ligne;
            }
        }
        static::fail(sprintf('Aucune ligne commençant par "%s".', $prefixe));
    }
}
