<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Corrige les écarts entre le schéma et le mapping laissés par les migrations
 * antérieures : une clause en échec faisait sauter tout l'ALTER sans erreur.
 *
 * Chaque instruction dépend de l'état réel de la base. Les erreurs ne sont pas
 * interceptées, et les données bloquantes (orphelins, dates nulles) sont
 * contrôlées avant toute modification.
 */
final class Version20261224120000 extends AbstractMigration
{
    /**
     * Clés étrangères attendues : [table, colonne, table référencée, nom].
     */
    private const array FOREIGN_KEYS = [
        ['groupe_has_item', 'item_id', 'item', 'FK_D3E5F531126F525E'],
        ['personnage_has_item', 'item_id', 'item', 'FK_356CD1EF126F525E'],
        ['intrigue_has_document', 'intrigue_id', 'intrigue', 'FK_848DB804631F6BDE'],
        ['intrigue_has_evenement', 'intrigue_id', 'intrigue', 'FK_B5719C3C631F6BDE'],
        ['intrigue_has_evenement', 'evenement_id', 'evenement', 'FK_B5719C3CFD02F13'],
        ['intrigue_has_groupe', 'intrigue_id', 'intrigue', 'FK_347A1255631F6BDE'],
        ['intrigue_has_groupe_secondaire', 'intrigue_id', 'intrigue', 'FK_5C689C98631F6BDE'],
        ['intrigue_has_lieu', 'intrigue_id', 'intrigue', 'FK_928B0219631F6BDE'],
        ['intrigue_has_modification', 'intrigue_id', 'intrigue', 'FK_5172570C631F6BDE'],
        ['intrigue_has_objectif', 'intrigue_id', 'intrigue', 'FK_BE1C5A23631F6BDE'],
        ['intrigue_has_objectif', 'objectif_id', 'objectif', 'FK_BE1C5A23157D1AD4'],
        ['origine_bonus', 'territoire_id', 'territoire', 'FK_BE693547D0F97A8'],
    ];

    public function getDescription(): string
    {
        return 'Aligne le schéma sur le mapping : types, clés étrangères manquantes, user.is_enabled';
    }

    public function isTransactional(): bool
    {
        // MySQL valide implicitement chaque instruction DDL.
        return false;
    }

    public function up(Schema $schema): void
    {
        $missing = array_values(array_filter(
            self::FOREIGN_KEYS,
            fn (array $fk): bool => !$this->foreignKeyExists($fk[0], $fk[1], $fk[2]),
        ));
        $this->abortOnOrphans($missing);
        $this->abortOnZeroDates();

        $this->changeIntrigueIdType('INT');

        foreach (['groupe_has_item', 'personnage_has_item'] as $table) {
            if (!str_contains($this->column($table, 'item_id')['COLUMN_TYPE'], 'unsigned')) {
                $this->addSql(\sprintf('ALTER TABLE %s CHANGE item_id item_id INT UNSIGNED NOT NULL', $table));
            }
        }

        // Dates « 0000-00-00 » héritées : MySQL refuse de reconstruire la table avec.
        if ($this->countZeroDates('origine_bonus', 'creation_date') > 0) {
            $this->addSql(
                'UPDATE origine_bonus SET creation_date = NULL WHERE CAST(creation_date AS CHAR) LIKE \'0000%\'',
            );
        }

        foreach ($missing as [$table, $column, $referenced, $name]) {
            $this->addSql(\sprintf(
                'ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (id)',
                $table,
                $name,
                $column,
                $referenced,
            ));
        }

        if (str_contains($this->column('competence_attribute', 'competence_id')['EXTRA'], 'auto_increment')) {
            $this->changeCompetenceIdDefinition('INT NOT NULL');
        }

        // Colonne héritée, remplacée par isEnabled : ses valeurs sont perdues.
        if ($this->columnExists('user', 'is_enabled')) {
            $this->addSql('ALTER TABLE `user` DROP is_enabled');
        }

        if ('NO' === $this->column('user', 'creation_date')['IS_NULLABLE']) {
            $this->addSql('ALTER TABLE `user` CHANGE creation_date creation_date DATETIME DEFAULT NULL');
        }

        if ('' !== $this->column('user', 'roles')['COLUMN_COMMENT']) {
            $this->addSql('ALTER TABLE `user` CHANGE roles roles JSON NOT NULL');
        }

        if ($this->indexExists('ip_bloquee', 'idx_ip_bloquee_created_by')) {
            $this->addSql('ALTER TABLE ip_bloquee RENAME INDEX idx_ip_bloquee_created_by TO IDX_6E4B7075B03A8386');
        }
    }

    /**
     * Ne restaure ni les valeurs de user.is_enabled, ni les dates « 0000-00-00 »,
     * ni le NOT NULL de user.creation_date (des comptes ont pu être créés sans
     * date depuis).
     */
    public function down(Schema $schema): void
    {
        foreach (self::FOREIGN_KEYS as [$table, $column, $referenced, $name]) {
            if ($this->foreignKeyExists($table, $column, $referenced)) {
                $this->addSql(\sprintf('ALTER TABLE %s DROP FOREIGN KEY %s', $table, $name));
            }
        }

        // Les clés de intrigue_has_* sont supprimées ci-dessus : seules les autres sont recréées.
        $this->changeIntrigueIdType('INT UNSIGNED', array_column(self::FOREIGN_KEYS, 3));

        foreach (['groupe_has_item', 'personnage_has_item'] as $table) {
            $this->addSql(\sprintf('ALTER TABLE %s CHANGE item_id item_id INT NOT NULL', $table));
        }

        $this->changeCompetenceIdDefinition('INT NOT NULL AUTO_INCREMENT');

        if (!$this->columnExists('user', 'is_enabled')) {
            $this->addSql('ALTER TABLE `user` ADD is_enabled TINYINT DEFAULT NULL');
        }

        if ($this->indexExists('ip_bloquee', 'IDX_6E4B7075B03A8386')) {
            $this->addSql('ALTER TABLE ip_bloquee RENAME INDEX IDX_6E4B7075B03A8386 TO idx_ip_bloquee_created_by');
        }
    }

    /**
     * La colonne porte une clé étrangère (erreur 1832). Le type ne change pas,
     * les contrôles peuvent donc être suspendus le temps de l'instruction.
     */
    private function changeCompetenceIdDefinition(string $definition): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        $this->addSql(\sprintf('ALTER TABLE competence_attribute CHANGE competence_id competence_id %s', $definition));
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * @param list<array{string, string, string, string}> $foreignKeys
     */
    private function abortOnOrphans(array $foreignKeys): void
    {
        $orphans = [];
        foreach ($foreignKeys as [$table, $column, $referenced]) {
            $count = (int) $this->connection->fetchOne(\sprintf(
                'SELECT COUNT(*) FROM %1$s c LEFT JOIN %3$s p ON p.id = c.%2$s WHERE c.%2$s IS NOT NULL AND p.id IS NULL',
                $table,
                $column,
                $referenced,
            ));
            if ($count > 0) {
                $orphans[] = \sprintf('%s.%s : %d', $table, $column, $count);
            }
        }

        $this->abortIf(
            [] !== $orphans,
            'Lignes orphelines à corriger avant la migration (aucune modification faite) : '.implode(', ', $orphans),
        );
    }

    /**
     * Les autres tables reconstruites ne doivent contenir aucune date
     * « 0000-00-00 » : leur correction demande une décision au cas par cas.
     */
    private function abortOnZeroDates(): void
    {
        $tables = array_values(array_unique([
            ...array_column(self::FOREIGN_KEYS, 0),
            'competence_attribute',
            'intrigue',
            'ip_bloquee',
            'relecture',
            'user',
        ]));

        /** @var list<array{TABLE_NAME: string, COLUMN_NAME: string}> $columns */
        $columns = $this->connection->fetchAllAssociative(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN (\'date\', \'datetime\', \'timestamp\') AND TABLE_NAME IN (?)',
            [$tables],
            [ArrayParameterType::STRING],
        );

        $invalid = [];
        foreach ($columns as ['TABLE_NAME' => $table, 'COLUMN_NAME' => $column]) {
            if ('origine_bonus' === $table) {
                continue;
            }

            $count = $this->countZeroDates($table, $column);
            if ($count > 0) {
                $invalid[] = \sprintf('%s.%s : %d', $table, $column, $count);
            }
        }

        $this->abortIf(
            [] !== $invalid,
            'Dates « 0000-00-00 » à corriger avant la migration (aucune modification faite) : '.implode(', ', $invalid),
        );
    }

    private function countZeroDates(string $table, string $column): int
    {
        return (int) $this->connection->fetchOne(\sprintf(
            'SELECT COUNT(*) FROM `%s` WHERE CAST(`%s` AS CHAR) LIKE \'0000%%\'',
            $table,
            $column,
        ));
    }

    /**
     * Change le type de intrigue.id et des colonnes qui le référencent.
     *
     * @param list<string> $dropped clés déjà supprimées, à ne pas recréer
     */
    private function changeIntrigueIdType(string $type, array $dropped = []): void
    {
        $isUnsigned = str_contains($this->column('intrigue', 'id')['COLUMN_TYPE'], 'unsigned');
        if ($isUnsigned === str_contains($type, 'UNSIGNED')) {
            return;
        }

        /** @var list<array{TABLE_NAME: string, COLUMN_NAME: string, CONSTRAINT_NAME: string, DELETE_RULE: string, UPDATE_RULE: string}> $references */
        $references = $this->connection->fetchAllAssociative(
            'SELECT k.TABLE_NAME, k.COLUMN_NAME, k.CONSTRAINT_NAME, r.DELETE_RULE, r.UPDATE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME = \'intrigue\'',
        );
        $references = array_filter(
            $references,
            static fn (array $reference): bool => !\in_array($reference['CONSTRAINT_NAME'], $dropped, true),
        );

        foreach ($references as $reference) {
            $this->addSql(\sprintf(
                'ALTER TABLE %s DROP FOREIGN KEY %s',
                $reference['TABLE_NAME'],
                $reference['CONSTRAINT_NAME'],
            ));
        }

        $this->addSql(\sprintf('ALTER TABLE intrigue CHANGE id id %s AUTO_INCREMENT NOT NULL', $type));

        foreach ($references as $reference) {
            $nullability = 'YES' === $this->column($reference['TABLE_NAME'], $reference['COLUMN_NAME'])['IS_NULLABLE']
                ? 'DEFAULT NULL'
                : 'NOT NULL';
            $this->addSql(\sprintf(
                'ALTER TABLE %1$s CHANGE %2$s %2$s %3$s %4$s',
                $reference['TABLE_NAME'],
                $reference['COLUMN_NAME'],
                $type,
                $nullability,
            ));
            $this->addSql(\sprintf(
                'ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES intrigue (id) ON DELETE %s ON UPDATE %s',
                $reference['TABLE_NAME'],
                $reference['CONSTRAINT_NAME'],
                $reference['COLUMN_NAME'],
                $reference['DELETE_RULE'],
                $reference['UPDATE_RULE'],
            ));
        }
    }

    /**
     * @return array{COLUMN_TYPE: string, IS_NULLABLE: string, EXTRA: string, COLUMN_COMMENT: string}
     */
    private function column(string $table, string $column): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT COLUMN_TYPE, IS_NULLABLE, EXTRA, COLUMN_COMMENT FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column],
        );
        $this->abortIf(false === $row, \sprintf('Colonne %s.%s introuvable', $table, $column));

        /** @var array{COLUMN_TYPE: string, IS_NULLABLE: string, EXTRA: string, COLUMN_COMMENT: string} $row */
        return $row;
    }

    private function columnExists(string $table, string $column): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column],
        );
    }

    private function foreignKeyExists(string $table, string $column, string $referenced): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ?',
            [$table, $column, $referenced],
        );
    }

    private function indexExists(string $table, string $index): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index],
        );
    }
}
