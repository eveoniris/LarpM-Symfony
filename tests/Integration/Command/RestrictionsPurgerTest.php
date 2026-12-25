<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Support\NonNull;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Commande app:restrictions:purger : effacement six mois après le dernier GN ou la dernière saisie.
 */
#[Group('integration')]
class RestrictionsPurgerTest extends KernelTestCase
{
    use NonNull;

    private CommandTester $commande;
    private Connection $connection;
    private int $restriction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->commande = new CommandTester((new Application(self::nonNull(self::$kernel)))->find('app:restrictions:purger'));
        $this->connection = static::getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM user_has_restriction');
        $this->connection->executeStatement('UPDATE user SET restrictions_saisies_le = NULL');
        $this->connection->insert('restriction', ['label' => 'Gluten', 'discr' => 'extended', 'auteur_id' => UserFactory::createOne()->getId()]);
        $this->restriction = (int) $this->connection->lastInsertId();
    }

    /**
     * Utilisateur avec une restriction saisie à $saisie, inscrit aux GN finissant aux dates données.
     */
    private function utilisateur(?string $saisie, ?string ...$finsDeGn): int
    {
        $user = UserFactory::createOne();
        foreach ($finsDeGn as $fin) {
            $gn = GnFactory::createOne(['date_fin' => null === $fin ? null : new DateTime($fin)]);
            ParticipantFactory::createOne(['gn' => $gn, 'user' => $user, 'subscription_date' => new DateTime('-2 years')]);
        }
        $this->connection->insert('user_has_restriction', ['user_id' => $user->getId(), 'restriction_id' => $this->restriction]);
        $this->connection->update('user', ['restrictions_saisies_le' => null === $saisie ? null : (new DateTime($saisie))->format('Y-m-d H:i:s')], ['id' => $user->getId()]);

        return self::nonNull($user->getId());
    }

    private function aDesRestrictions(int $userId): bool
    {
        return (bool) $this->connection->fetchOne('SELECT COUNT(*) FROM user_has_restriction WHERE user_id = ?', [$userId]);
    }

    public function testSimulationNeModifieRien(): void
    {
        $ancien = $this->utilisateur('-2 years', '-1 year');

        $this->commande->execute([]);

        $this->commande->assertCommandIsSuccessful();
        static::assertStringContainsString('1 utilisateur(s) seraient purgés', $this->commande->getDisplay());
        static::assertTrue($this->aDesRestrictions($ancien));
    }

    public function testApplyNEffaceQueSixMoisApresLeDernierGnEtLaDerniereSaisie(): void
    {
        $users = [
            'dernierGnAncien' => $this->utilisateur('-2 years', '-3 years', '-1 year'),
            'gnRecent' => $this->utilisateur('-2 years', '-3 years', '-2 months'),
            'gnAVenir' => $this->utilisateur('-2 years', '-3 years', '+2 months'),
            'gnSansDate' => $this->utilisateur('-2 years', null),
            'saisieRecente' => $this->utilisateur('-1 month', '-2 years'),
            'jamaisJoueAncien' => $this->utilisateur('-7 months'),
            'jamaisJoueRecent' => $this->utilisateur('-5 months'),
            'sansDateNiGn' => $this->utilisateur(null),
        ];

        $this->commande->execute(['--apply' => true]);

        $this->commande->assertCommandIsSuccessful();
        static::assertStringContainsString('3 utilisateur(s) purgé(s)', $this->commande->getDisplay());
        foreach (['dernierGnAncien', 'jamaisJoueAncien', 'sansDateNiGn'] as $purge) {
            static::assertFalse($this->aDesRestrictions($users[$purge]), $purge);
            static::assertNull($this->connection->fetchOne('SELECT restrictions_saisies_le FROM user WHERE id = ?', [$users[$purge]]), $purge);
        }
        foreach (['gnRecent', 'gnAVenir', 'gnSansDate', 'saisieRecente', 'jamaisJoueRecent'] as $garde) {
            static::assertTrue($this->aDesRestrictions($users[$garde]), $garde);
        }
    }

    public function testUnDelaiInferieurASixMoisEstRefuse(): void
    {
        $this->commande->execute(['--mois' => '3', '--apply' => true]);

        static::assertSame(Command::INVALID, $this->commande->getStatusCode());
    }
}
