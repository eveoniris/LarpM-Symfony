<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gestion du stock : les rôles ROLE_STOCK_<CODE> deviennent ROLE_STOCK_LOCALISATION, avec les localisations confiées dans
 * stock_localisation_responsable. Les comptes concernés gardent exactement les mêmes droits.
 */
final class Version20261228210000 extends AbstractMigration
{
    private const string ROLE = 'ROLE_STOCK_LOCALISATION';
    private const string PREFIXE = 'ROLE_STOCK_';

    public function getDescription(): string
    {
        return 'Gestion du stock : ROLE_STOCK_LOCALISATION remplace les rôles ROLE_STOCK_<CODE>';
    }

    public function up(Schema $schema): void
    {
        foreach ($this->comptes($schema) as $id => $roles) {
            $codes = [];
            foreach ($roles as $role) {
                if (str_starts_with($role, self::PREFIXE) && !in_array($role, [self::ROLE, 'ROLE_STOCK_ADMIN'], true)) {
                    $codes[$role] = substr($role, strlen(self::PREFIXE));
                }
            }
            if ([] === $codes) {
                continue;
            }

            // La liste des responsables était indicative : pour ces comptes, elle devient exactement celle des rôles.
            $this->addSql('UPDATE stock_localisation_responsable SET actif = 0 WHERE responsable_id = ?', [$id]);
            foreach ($codes as $code) {
                $this->addSql('INSERT INTO stock_localisation_responsable (localisation_id, responsable_id, actif) SELECT l.id, ?, 1 FROM stock_localisation l WHERE UPPER(l.code) = ? ON DUPLICATE KEY UPDATE actif = 1', [
                    $id,
                    $code,
                ]);
            }
            $this->enregistrer($id, [...array_diff($roles, array_keys($codes)), self::ROLE]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach ($this->comptes($schema) as $id => $roles) {
            if (!in_array(self::ROLE, $roles, true)) {
                continue;
            }
            $codes = $this->connection->fetchFirstColumn('SELECT l.code FROM stock_localisation_responsable r JOIN stock_localisation l ON l.id = r.localisation_id WHERE r.responsable_id = ? AND r.actif = 1', [
                $id,
            ]);
            $this->enregistrer($id, [...array_diff($roles, [self::ROLE]), ...array_map(static fn (string $code): string => self::PREFIXE . strtoupper($code), $codes)]);
        }
    }

    /**
     * @return array<int, list<string>> id du compte => rôles
     */
    private function comptes(Schema $schema): array
    {
        $comptes = [];
        if ($schema->hasTable('user')) {
            foreach ($this->connection->fetchAllKeyValue("SELECT id, roles FROM user WHERE roles LIKE '%ROLE\\_STOCK\\_%'") as $id => $json) {
                $comptes[(int) $id] = array_values(array_map(strval(...), (array) json_decode((string) $json, associative: true, flags: JSON_THROW_ON_ERROR)));
            }
        }

        return $comptes;
    }

    /**
     * @param array<array-key, string> $roles
     */
    private function enregistrer(int $id, array $roles): void
    {
        $this->addSql('UPDATE user SET roles = ? WHERE id = ?', [json_encode(array_values(array_unique($roles)), JSON_THROW_ON_ERROR), $id]);
    }
}
