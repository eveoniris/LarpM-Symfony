<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Support\NonNull;
use App\Entity\Restriction;
use App\Service\RestrictionsReferentiel;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Commande app:restrictions:fusionner : reprise des anciennes valeurs vers la liste fermée.
 */
#[Group('integration')]
class RestrictionsFusionnerTest extends KernelTestCase
{
    use NonNull;

    private CommandTester $commande;
    private Connection $connection;
    private int $auteur;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->commande = new CommandTester((new Application(self::nonNull(self::$kernel)))->find('app:restrictions:fusionner'));
        $this->connection = static::getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM user_has_restriction');
        $this->connection->executeStatement('DELETE FROM restriction');
        $this->auteur = UserFactory::createOne()->getId();
    }

    private function ancienneValeur(int $id, string $label): void
    {
        $this->connection->insert('restriction', [
            'id' => $id,
            'label' => $label,
            'discr' => 'extended',
            'auteur_id' => $this->auteur,
        ]);
    }

    private function choisir(int $userId, int ...$restrictionIds): void
    {
        foreach ($restrictionIds as $restrictionId) {
            $this->connection->insert('user_has_restriction', ['user_id' => $userId, 'restriction_id' => $restrictionId]);
        }
    }

    /** @return list<string> */
    private function codesDe(int $userId): array
    {
        return $this->connection->fetchFirstColumn('SELECT r.code FROM user_has_restriction uhr JOIN restriction r ON r.id = uhr.restriction_id WHERE uhr.user_id = ? ORDER BY r.code', [$userId]);
    }

    /** @return array{fruitsDeMer: int, crustaces: int, aucuneEtLactose: int, blague: int} */
    private function jeu(): array
    {
        $this->ancienneValeur(7, 'Lactose');
        $this->ancienneValeur(14, 'Fruits de mer');
        $this->ancienneValeur(23, 'Crustacés et coquillages');
        $this->ancienneValeur(114, 'Aucune');
        $this->ancienneValeur(152, 'Une blague');

        $users = [
            'fruitsDeMer' => UserFactory::createOne()->getId(),
            'crustaces' => UserFactory::createOne()->getId(),
            'aucuneEtLactose' => UserFactory::createOne()->getId(),
            'blague' => UserFactory::createOne()->getId(),
        ];
        $this->choisir((int) $users['fruitsDeMer'], 14);
        $this->choisir((int) $users['crustaces'], 14, 23);
        $this->choisir((int) $users['aucuneEtLactose'], 114, 7);
        $this->choisir((int) $users['blague'], 152);
        $this->connection->executeStatement('UPDATE user SET restrictions_saisies_le = NOW()');

        return $users;
    }

    public function testSimulationNeModifieRien(): void
    {
        $this->jeu();

        $this->commande->execute([]);

        $this->commande->assertCommandIsSuccessful();
        static::assertStringContainsString('Simulation', $this->commande->getDisplay());
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM restriction'));
        static::assertSame(6, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user_has_restriction'));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user WHERE restrictions_saisies_le IS NULL'));
    }

    public function testApplyFusionneSansDoublonEtDemandeUneReconfirmation(): void
    {
        $users = $this->jeu();

        $this->commande->execute(['--apply' => true]);

        $this->commande->assertCommandIsSuccessful();
        // Fruits de mer = crustacés + mollusques, sans doublon quand deux anciennes valeurs se recouvrent.
        static::assertSame(['CRUSTACES', 'MOLLUSQUES'], $this->codesDe($users['fruitsDeMer']));
        static::assertSame(['CRUSTACES', 'MOLLUSQUES'], $this->codesDe($users['crustaces']));
        // « Aucune » est exclusive : retirée quand il y a une vraie restriction.
        static::assertSame(['LACTOSE'], $this->codesDe($users['aucuneEtLactose']));
        // Une blague ne laisse rien : l'utilisateur devra saisir à nouveau.
        static::assertSame([], $this->codesDe($users['blague']));

        // Seule la liste retenue reste, avec un code, une catégorie et un ordre.
        static::assertSame(\count(RestrictionsReferentiel::LISTE), (int) $this->connection->fetchOne('SELECT COUNT(*) FROM restriction'));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM restriction WHERE code IS NULL OR categorie IS NULL'));
        static::assertSame([Restriction::CODE_AUCUNE, Restriction::CODE_AUTRE], [
            $this->connection->fetchOne('SELECT code FROM restriction ORDER BY ordre LIMIT 1'),
            $this->connection->fetchOne('SELECT code FROM restriction ORDER BY ordre DESC LIMIT 1'),
        ]);

        // Tout le monde reconfirme.
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user WHERE restrictions_saisies_le IS NOT NULL'));
    }

    public function testRelancerApresLaRepriseNeChangeRien(): void
    {
        $users = $this->jeu();
        $this->commande->execute(['--apply' => true]);
        $this->connection->executeStatement('UPDATE user SET restrictions_saisies_le = NOW() WHERE id = ?', [$users['crustaces']]);

        $this->commande->execute(['--apply' => true]);

        $this->commande->assertCommandIsSuccessful();
        static::assertStringContainsString('Rien à reprendre', $this->commande->getDisplay());
        static::assertSame(['CRUSTACES', 'MOLLUSQUES'], $this->codesDe($users['crustaces']));
        // La confirmation donnée après la reprise est conservée.
        static::assertNotNull($this->connection->fetchOne('SELECT restrictions_saisies_le FROM user WHERE id = ?', [$users['crustaces']]));
        static::assertSame(\count(RestrictionsReferentiel::LISTE), (int) $this->connection->fetchOne('SELECT COUNT(*) FROM restriction'));
    }

    public function testUneValeurSansCorrespondanceBloqueLaReprise(): void
    {
        $this->jeu();
        $this->ancienneValeur(999_999, 'Valeur ajoutée après l\'extract');

        $this->commande->execute(['--apply' => true]);

        static::assertSame(Command::FAILURE, $this->commande->getStatusCode());
        static::assertStringContainsString('999999', $this->commande->getDisplay());
        static::assertSame(6, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM restriction'));
    }
}
