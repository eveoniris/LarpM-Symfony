<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Dépouillement : condition d'apprentissage d'une technologie (issue 262).
 */
final class Version20261230100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute technologie.condition_apprentissage';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE technologie ADD condition_apprentissage LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE technologie DROP condition_apprentissage');
    }
}
